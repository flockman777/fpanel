<?php
declare(strict_types=1);
namespace Fpanel\Service;

use Fpanel\Support\Audit;

/**
 * File Manager: filesystem operations inside the user's docroot.
 *
 * Every path from a request is treated as UNTRUSTED. All
 * operations go through resolve(), which refuses to leave the user's home, including
 * via symlink (path traversal through a symlink is the classic way out of
 * the docroot even when there is no '..' in the input).
 */
final class FileManager
{
    public const MAX_UPLOAD = 64 * 1024 * 1024;   // 64 MB per file

    /** Names the user may not use (they can break the application). */
    private const RESERVED = ['.htaccess', '.user.ini', '.ssh', '..', '.'];

    public static function home(string $username): string
    {
        return Vhost::WWW_ROOT . '/' . $username;
    }

    /**
     * Turn a relative path from a request into a safe absolute path.
     * Return null if it escapes the user's home.
     */
    public static function resolve(string $username, string $rel): ?string
    {
        $home = self::home($username);
        if ($rel === '' || $rel === '/') {
            $rel = '.';
        }

        // Normalize without touching the filesystem first, so a path that does not
        // exist yet can still be checked.
        $parts = [];
        foreach (explode('/', str_replace('\\', '/', $rel)) as $seg) {
            if ($seg === '' || $seg === '.') {
                continue;
            }
            if ($seg === '..') {
                array_pop($parts);
                continue;
            }
            $parts[] = $seg;
        }

        $abs = $home . ($parts === [] ? '' : '/' . implode('/', $parts));

        // Final check: the path must stay inside the home after symlinks
        // are resolved too. realpath() only works if the path already exists, so
        // for new paths we rely on the normalization above.
        $real = realpath($abs);
        if ($real !== false) {
            $realHome = realpath($home);
            if ($realHome === false || !str_starts_with($real, $realHome . '/') && $real !== $realHome) {
                return null;   // escaped via symlink
            }
            return $real;
        }

        $realHome = realpath($home);
        return $realHome === false ? null : $abs;
    }

    /** Validate a single-segment file/folder name. */
    public static function validName(string $name): ?string
    {
        $name = trim($name);
        if ($name === '' || $name === '.' || $name === '..') {
            return null;
        }
        if (str_contains($name, '/') || str_contains($name, '\\') || str_contains($name, "\0")) {
            return null;
        }
        if (in_array($name, self::RESERVED, true)) {
            return null;
        }
        if (strlen($name) > 255) {
            return null;
        }
        return $name;
    }

    /** Folder contents: directories first, then files. */
    /**
     * Directory tree for the left panel. Limited depth and limited width so a
     * shared 1 GB VPS never walks a huge docroot on every request.
     *
     * @return array<int,array{name:string,path:string,children:array}>
     */
    public static function tree(string $username, string $rel = '.', int $depth = 2): array
    {
        $base = self::resolve($username, $rel);
        if ($base === null || !is_dir($base)) {
            return [];
        }
        $out = [];
        $entries = @scandir($base, SCANDIR_SORT_ASCENDING) ?: [];
        $n = 0;
        foreach ($entries as $name) {
            if ($name === '.' || $name === '..' || $name[0] === '.') {
                continue;
            }
            if (++$n > 60) {
                break; // keep the request small
            }
            $abs = $base . '/' . $name;
            if (is_link($abs) || !is_dir($abs)) {
                continue;
            }
            if (str_contains($abs, '/node_modules')) {
                continue;
            }
            $childRel = $rel === '.' || $rel === '' ? $name : $rel . '/' . $name;
            $out[] = [
                'name'     => $name,
                'path'     => $childRel,
                'children' => $depth > 1 ? self::tree($username, $childRel, $depth - 1) : [],
            ];
        }
        return $out;
    }

    public static function listing(string $username, string $rel): array
    {
        $path = self::resolve($username, $rel);
        if ($path === null || !is_dir($path)) {
            return ['ok' => false, 'error' => 'Folder not found.'];
        }
        if (!is_readable($path)) {
            return ['ok' => false, 'error' => 'You do not have read permission for this folder.'];
        }

        $entries = @scandir($path) ?: [];
        $dirs = [];
        $files = [];
        foreach ($entries as $e) {
            if ($e === '.' || $e === '..') {
                continue;
            }
            $full = $path . '/' . $e;
            $isLink = is_link($full);
            $isDir  = is_dir($full);
            $row = [
                'name'     => $e,
                'is_dir'   => $isDir,
                'is_link'  => $isLink,
                'size'     => $isDir ? self::dirSize($full) : (int)(@filesize($full) ?: 0),
                'mtime'    => (int)(@filemtime($full) ?: 0),
                'mode'     => (string)@sprintf('%04o', @fileperms($full) & 0777),
                'readable' => is_readable($full),
                'writable' => is_writable($full),
                'hidden'   => str_starts_with($e, '.'),
            ];
            // Symlinks pointing outside the docroot are hidden so the user cannot
            // inspect the server through a link created earlier.
            if ($isLink) {
                $t = realpath($full);
                if ($t === false || !str_starts_with($t, (string)realpath(self::home($username)))) {
                    continue;
                }
            }
            if ($isDir) {
                $dirs[] = $row;
            } else {
                $files[] = $row;
            }
        }

        $cmp = static fn (array $a, array $b): int => strnatcasecmp($a['name'], $b['name']);
        usort($dirs, $cmp);
        usort($files, $cmp);

        // Breadcrumb from the relative path.
        $crumbs = [];
        $acc = '';
        if ($rel !== '' && $rel !== '.' && $rel !== '/') {
            $crumbs[] = ['label' => 'Home', 'path' => ''];
            foreach (array_filter(explode('/', trim($rel, '/'))) as $seg) {
                $acc = $acc === '' ? $seg : $acc . '/' . $seg;
                $crumbs[] = ['label' => $seg, 'path' => $acc];
            }
        } else {
            $crumbs[] = ['label' => 'Home', 'path' => ''];
        }

        return [
            'ok'        => true,
            'path'      => $rel === '' ? '.' : $rel,
            'dirs'      => $dirs,
            'files'     => $files,
            'crumbs'    => $crumbs,
            'parent'    => $rel === '' || $rel === '.' || $rel === '/' ? null : self::parent($rel),
        ];
    }

    private static function parent(string $rel): ?string
    {
        $rel = trim($rel, '/');
        if ($rel === '') {
            return null;
        }
        $p = dirname($rel);
        return ($p === '.' || $p === '/') ? '' : $p;
    }

    public static function mkdir(string $username, string $rel, string $name): array
    {
        $name = self::validName($name);
        if ($name === null) {
            return ['ok' => false, 'error' => 'Invalid folder name.'];
        }
        $base = self::resolve($username, $rel);
        if ($base === null || !is_dir($base)) {
            return ['ok' => false, 'error' => 'The destination folder does not exist.'];
        }
        $target = $base . '/' . $name;
        if (file_exists($target)) {
            return ['ok' => false, 'error' => 'That name already exists.'];
        }
        if (!@mkdir($target, 0755)) {
            return ['ok' => false, 'error' => 'Failed to create the folder.'];
        }
        @chown($target, 'www-data');
        return ['ok' => true, 'error' => null, 'name' => $name];
    }

    public static function rename(string $username, string $rel, string $from, string $to): array
    {
        $from = self::validName($from);
        $to   = self::validName($to);
        if ($from === null || $to === null) {
            return ['ok' => false, 'error' => 'Invalid name.'];
        }
        $base = self::resolve($username, $rel);
        if ($base === null || !is_dir($base)) {
            return ['ok' => false, 'error' => 'The folder does not exist.'];
        }
        $src = $base . '/' . $from;
        $dst = $base . '/' . $to;
        if (!file_exists($src)) {
            return ['ok' => false, 'error' => 'The source does not exist.'];
        }
        if (file_exists($dst)) {
            return ['ok' => false, 'error' => 'The target already exists.'];
        }
        if (!@rename($src, $dst)) {
            return ['ok' => false, 'error' => 'Failed to rename.'];
        }
        return ['ok' => true, 'error' => null];
    }

    public static function delete(string $username, string $rel, array $names): array
    {
        $base = self::resolve($username, $rel);
        if ($base === null || !is_dir($base)) {
            return ['ok' => false, 'error' => 'The folder does not exist.'];
        }
        $deleted = 0;
        $failed  = [];
        foreach ($names as $n) {
            $n = self::validName((string)$n);
            if ($n === null) {
                continue;
            }
            $target = $base . '/' . $n;
            if (!file_exists($target)) {
                continue;
            }
            $ok = is_dir($target) && !is_link($target)
                ? self::rmTree($target)
                : @unlink($target);
            $ok ? $deleted++ : $failed[] = $n;
        }
        return [
            'ok'      => $failed === [],
            'error'   => $failed === []
                ? null
                : 'Failed to delete: ' . implode(', ', array_slice($failed, 0, 5)),
            'deleted' => $deleted,
        ];
    }

    private static function rmTree(string $dir): bool
    {
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        $ok = true;
        foreach ($it as $f) {
            $r = $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
            if (!$r && file_exists($f->getPathname())) {
                $ok = false;
            }
        }
        return @rmdir($dir) && $ok;
    }

    /**
     * Change permissions. $mode is OCTAL like 0644 (a PHP value), not the
     * decimal number "644" from a form. 0644 in PHP = 420 decimal, so the
     * valid limit is 0777 = 511, not 777.
     */
    public static function chmod(string $username, string $rel, string $name, int $mode): array
    {
        $name = self::validName($name);
        if ($name === null) {
            return ['ok' => false, 'error' => 'Invalid name.'];
        }
        if ($mode < 0 || $mode > 0777) {
            return ['ok' => false, 'error' => 'Invalid mode.'];
        }
        // setuid/setgid/sticky must not pass through from the user UI.
        $mode &= 0777;
        $base = self::resolve($username, $rel);
        if ($base === null) {
            return ['ok' => false, 'error' => 'The folder does not exist.'];
        }
        $target = $base . '/' . $name;
        if (!file_exists($target)) {
            return ['ok' => false, 'error' => 'The file does not exist.'];
        }
        if (!@chmod($target, $mode)) {
            return ['ok' => false, 'error' => 'Failed to change permissions.'];
        }
        return ['ok' => true, 'error' => null, 'mode' => sprintf('%04o', $mode)];
    }

    /** Fetch the contents of a text file for editing in the panel. */
    public static function readText(string $username, string $rel, string $name, int $maxBytes = 1048576): array
    {
        $name = self::validName($name);
        if ($name === null) {
            return ['ok' => false, 'error' => 'Invalid name.'];
        }
        $base = self::resolve($username, $rel);
        if ($base === null) {
            return ['ok' => false, 'error' => 'The folder does not exist.'];
        }
        $target = $base . '/' . $name;
        if (!is_file($target)) {
            return ['ok' => false, 'error' => 'Not a regular file.'];
        }
        $size = (int)(@filesize($target) ?: 0);
        if ($size > $maxBytes) {
            return ['ok' => false, 'error' => 'The file is too large to edit (max 1 MB).'];
        }
        $body = @file_get_contents($target);
        if ($body === false) {
            return ['ok' => false, 'error' => 'Failed to read the file.'];
        }
        return ['ok' => true, 'error' => null, 'name' => $name, 'body' => $body, 'size' => $size];
    }

    public static function writeText(string $username, string $rel, string $name, string $body): array
    {
        $name = self::validName($name);
        if ($name === null) {
            return ['ok' => false, 'error' => 'Invalid name.'];
        }
        $base = self::resolve($username, $rel);
        if ($base === null) {
            return ['ok' => false, 'error' => 'The folder does not exist.'];
        }
        $target = $base . '/' . $name;
        $oldMode = is_file($target) ? (@fileperms($target) & 0777) : null;
        // Browsers submit textarea newlines as CRLF. Keep the file's original
        // line-ending style so editing a LF file does not turn it into CRLF
        // (and a CRLF file stays CRLF).
        $crlf = false;
        if (is_file($target)) {
            $head = @file_get_contents($target, false, null, 0, 65536);
            $crlf = is_string($head) && str_contains($head, "\r\n");
        }
        if ($crlf) {
            $body = str_replace(["\r\n", "\r", "\n"], ["\n", "\n", "\r\n"], $body);
        } else {
            $body = str_replace(["\r\n", "\r"], "\n", $body);
        }
        if (@file_put_contents($target, $body) === false) {
            return ['ok' => false, 'error' => 'Failed to save the file.'];
        }
        @chown($target, 'www-data');
        @chmod($target, $oldMode ?? 0644);
        return ['ok' => true, 'error' => null];
    }

    public static function newFile(string $username, string $rel, string $name): array
    {
        $name = self::validName($name);
        if ($name === null) {
            return ['ok' => false, 'error' => 'Invalid file name.'];
        }
        $base = self::resolve($username, $rel);
        if ($base === null) {
            return ['ok' => false, 'error' => 'The folder does not exist.'];
        }
        $target = $base . '/' . $name;
        if (file_exists($target)) {
            return ['ok' => false, 'error' => 'The file already exists.'];
        }
        if (@file_put_contents($target, '') === false) {
            return ['ok' => false, 'error' => 'Failed to create the file.'];
        }
        @chown($target, 'www-data');
        @chmod($target, 0644);
        return ['ok' => true, 'error' => null];
    }

    /** Total size of the user's home in bytes. */
    public static function usedBytes(string $username): int
    {
        $home = self::home($username);
        if (!is_dir($home)) {
            return 0;
        }
        $total = 0;
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($home, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($it as $f) {
            if ($f->isFile()) {
                $total += $f->getSize();
            }
        }
        return $total;
    }

    /**
     * Copy a file or folder into $relTo.
     *
     * A folder has its whole contents copied (recursively), not its symlinks. If
     * symlinks were copied as-is, a user could copy a symlink that
     * points to /etc and then read it through the File Manager.
     */
    public static function copy(string $username, string $relFrom, string $name, string $relTo, ?string $newName = null): array
    {
        $name = self::validName($name);
        if ($name === null) {
            return ['ok' => false, 'error' => 'Invalid name.'];
        }
        $from = self::resolve($username, $relFrom);
        // An empty destination means "the same folder". Without this, resolve('')
        // returns the home, so copying without picking a folder silently
        // drops the file in the root - far from what the user expects.
        $to   = $relTo === '' ? $from : self::resolve($username, $relTo);
        if ($from === null || $to === null || !is_dir($from) || !is_dir($to)) {
            return ['ok' => false, 'error' => 'The destination folder does not exist.'];
        }
        $src = $from . '/' . $name;
        if (!file_exists($src) || is_link($src)) {
            return ['ok' => false, 'error' => 'The file or folder does not exist.'];
        }

        $destName = $newName === null || $newName === '' ? $name : self::validName($newName);
        if ($destName === null) {
            return ['ok' => false, 'error' => 'Invalid destination name.'];
        }
        $dst = $to . '/' . $destName;

        // A folder must not be moved/copied into itself.
        if (is_dir($src) && (str_starts_with($dst . '/', rtrim($src, '/') . '/'))) {
            return ['ok' => false, 'error' => 'Cannot copy a folder into itself.'];
        }
        if (file_exists($dst)) {
            return ['ok' => false, 'error' => 'A file with that name already exists at the destination.'];
        }
        if (!self::copyTree($src, $dst)) {
            return ['ok' => false, 'error' => 'Failed to copy.'];
        }
        @chown($dst, 'www-data');
        return ['ok' => true, 'error' => null];
    }

    /** Move a file/folder to another folder (rename within one folder = copy+delete). */
    public static function move(string $username, string $relFrom, string $name, string $relTo, ?string $newName = null): array
    {
        $name = self::validName($name);
        if ($name === null) {
            return ['ok' => false, 'error' => 'Invalid name.'];
        }
        $from = self::resolve($username, $relFrom);
        // An empty destination means "the same folder". Without this, resolve('')
        // returns the home, so copying without picking a folder silently
        // drops the file in the root - far from what the user expects.
        $to   = $relTo === '' ? $from : self::resolve($username, $relTo);
        if ($from === null || $to === null || !is_dir($from) || !is_dir($to)) {
            return ['ok' => false, 'error' => 'The destination folder does not exist.'];
        }
        $src = $from . '/' . $name;
        if (!file_exists($src) || is_link($src)) {
            return ['ok' => false, 'error' => 'The file or folder does not exist.'];
        }
        $destName = $newName === null || $newName === '' ? $name : self::validName($newName);
        if ($destName === null) {
            return ['ok' => false, 'error' => 'Invalid destination name.'];
        }
        $dst = $to . '/' . $destName;
        if (is_dir($src) && str_starts_with(rtrim($dst, '/') . '/', rtrim($src, '/') . '/')) {
            return ['ok' => false, 'error' => 'Cannot move a folder into itself.'];
        }
        if (file_exists($dst)) {
            return ['ok' => false, 'error' => 'A file with that name already exists at the destination.'];
        }
        // rename() is atomic and only works within one filesystem.
        if (!@rename($src, $dst)) {
            return ['ok' => false, 'error' => 'Failed to move.'];
        }
        @chown($dst, 'www-data');
        return ['ok' => true, 'error' => null];
    }

    /** Recursive copy that skips symlinks so nothing leaks out of the home. */
    private static function copyTree(string $src, string $dst): bool
    {
        if (is_link($src)) {
            return false;   // never replicate a symlink
        }
        if (is_file($src)) {
            return @copy($src, $dst);
        }
        if (!is_dir($src)) {
            return false;
        }
        if (!@mkdir($dst, 0755, true) && !is_dir($dst)) {
            return false;
        }
        @chmod($dst, 0755);
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        $ok = true;
        foreach ($it as $f) {
            $target = $dst . '/' . substr($f->getPathname(), strlen($src) + 1);
            if ($f->isLink()) {
                continue;   // skip symlinks, do not follow them
            }
            if ($f->isDir()) {
                $ok = @mkdir($target, 0755, true) && $ok;
                @chmod($target, 0755);
            } elseif ($f->isFile()) {
                $ok = @copy($f->getPathname(), $target) && $ok;
            }
        }
        return $ok;
    }

    /** Archive a folder/file into a .zip, then delete the source. */
    public static function zip(string $username, string $rel, string $name): array
    {
        $name = self::validName($name);
        if ($name === null) {
            return ['ok' => false, 'error' => 'Invalid name.'];
        }
        $base = self::resolve($username, $rel);
        if ($base === null || !is_dir($base)) {
            return ['ok' => false, 'error' => 'The folder does not exist.'];
        }
        $src = $base . '/' . $name;
        if (!file_exists($src) || is_link($src)) {
            return ['ok' => false, 'error' => 'The file or folder does not exist.'];
        }

        $zipPath = $base . '/' . $name . '.zip';
        if (file_exists($zipPath)) {
            return ['ok' => false, 'error' => 'An archive with that name already exists.'];
        }
        $zip = new \ZipArchive();
        if ($zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            return ['ok' => false, 'error' => 'Failed to create the zip archive.'];
        }
        $files = 0;
        if (is_file($src)) {
            // Compress a single file: archive it under its own name so unzip
            // restores the file itself.
            if (!$zip->addFile($src, $name)) {
                $zip->close();
                @unlink($zipPath);
                return ['ok' => false, 'error' => 'Failed to add the file to the archive.'];
            }
            $files = 1;
        } else {
            $root = realpath($src);
            if ($root === false) {
                $zip->close();
                @unlink($zipPath);
                return ['ok' => false, 'error' => 'The target cannot be read.'];
            }
            try {
                $dir = new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS);
                $filter = new \RecursiveCallbackFilterIterator($dir, function ($cur) {
                    if ($cur->isLink()) {
                        return false;
                    }
                    if ($cur->isDir() && !$cur->isReadable()) {
                        return false;
                    }
                    return true;
                });
                $it = new \RecursiveIteratorIterator($filter, \RecursiveIteratorIterator::SELF_FIRST);
                foreach ($it as $f) {
                    $rel = $name . '/' . substr($f->getPathname(), strlen($root) + 1);
                    if ($f->isDir()) {
                        $zip->addEmptyDir($rel);
                    } elseif ($f->isReadable()) {
                        $zip->addFile($f->getPathname(), $rel);
                        $files++;
                    }
                }
            } catch (\UnexpectedValueException $e) {
                $zip->close();
                @unlink($zipPath);
                return ['ok' => false, 'error' => 'Cannot read directory while creating archive.'];
            }
        }
        $zip->close();
        if ($files === 0) {
            @unlink($zipPath);
            return ['ok' => false, 'error' => 'An empty folder cannot be archived.'];
        }
        @chown($zipPath, 'www-data');
        @chmod($zipPath, 0644);

        // The source is DELIBERATELY NOT deleted. Deleting the source with a single
        // click on "Compress" would destroy data without confirmation. If the user
        // really wants it deleted, there is a separate Delete button.
        return ['ok' => true, 'error' => null, 'zip' => $name . '.zip', 'source_kept' => true];
    }

    /** Extract a .zip into the current folder. Reject entry names that try to escape the folder. */
    public static function unzip(string $username, string $rel, string $name, string $destName = ''): array
    {
        $name = self::validName($name);
        if ($name === null) {
            return ['ok' => false, 'error' => 'Invalid name.'];
        }
        $base = self::resolve($username, $rel);
        if ($base === null || !is_dir($base)) {
            return ['ok' => false, 'error' => 'The folder does not exist.'];
        }
        $zipPath = $base . '/' . $name;
        if (!is_file($zipPath) || strtolower((string)pathinfo($zipPath, PATHINFO_EXTENSION)) !== 'zip') {
            return ['ok' => false, 'error' => 'The zip file was not found.'];
        }

        // The destination must be a single new folder name (or empty for the
        // current folder). Never append "null" and silently extract into $base
        // when the submitted name is a path or otherwise invalid.
        if ($destName === '') {
            $dest = $base;
        } else {
            $destFolder = self::validName($destName);
            if ($destFolder === null) {
                return ['ok' => false, 'error' => 'Invalid destination folder name.'];
            }
            $dest = $base . '/' . $destFolder;
        }
        if (!@mkdir($dest, 0755, true) && !is_dir($dest)) {
            return ['ok' => false, 'error' => 'The destination folder cannot be created.'];
        }
        $realDest = realpath($dest);
        if ($realDest === false) {
            return ['ok' => false, 'error' => 'The destination folder cannot be read.'];
        }

        $zip = new \ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return ['ok' => false, 'error' => 'The zip archive is corrupt or unreadable.'];
        }

        // Archives created by FPanel itself (zip()) store folder contents inside
        // one top-level folder, for example copy/a.txt. If extracted as-is, the
        // result is result/copy/a.txt - one level too deep. That prefix is
        // stripped so the contents go straight into the destination folder.
        // A single file archive (moved.txt) has no top-level folder and must
        // NOT be stripped, otherwise there would be nothing left to write.
        $firstSeg = [];
        $hasSlash = false;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $e = ltrim(str_replace('\\', '/', (string)$zip->getNameIndex($i)), '/');
            $seg = explode('/', $e)[0] ?? '';
            if ($seg !== '') {
                $firstSeg[$seg] = true;
                if (str_contains(rtrim($e, '/'), '/')) {
                    $hasSlash = true;
                }
            }
        }
        $strip = count($firstSeg) === 1 && $hasSlash ? (string)array_key_first($firstSeg) : null;

        $n = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = str_replace('\\', '/', (string)$zip->getNameIndex($i));

            // --- zip slip validation -----------------------------------------
            // Manual normalization. realpath() ONLY works for paths that
            // already exist, so for a new entry (../../etc/passwd) it
            // returns false and the guard would never trigger.
            if (str_contains($entry, "\0") || str_starts_with($entry, '/') || preg_match('#^[A-Za-z]:#', $entry)) {
                $zip->close();
                @rmdir($dest);
                return ['ok' => false, 'error' => 'Archive rejected: it contains an absolute path.'];
            }
            $stack = [];
            foreach (explode('/', $entry) as $seg) {
                if ($seg === '' || $seg === '.') {
                    continue;
                }
                if ($seg === '..') {
                    // Go up one level. If there is nothing left to go up from,
                    // this entry is really trying to escape the destination folder.
                    if ($stack === []) {
                        $zip->close();
                        @rmdir($dest);
                        return ['ok' => false, 'error' => 'Archive rejected: it tries to write outside the destination folder (zip slip).'];
                    }
                    array_pop($stack);
                    continue;
                }
                $stack[] = $seg;
            }
            if ($stack === []) {
                continue;   // "." entry or the stripped top-level folder
            }

            // Strip one top-level folder if the archive has a single root.
            $relative = $strip !== null && $stack[0] === $strip
                ? array_slice($stack, 1)
                : $stack;
            if ($relative === []) {
                continue;
            }
            $relPath = implode('/', $relative);

            // --- explicit write, not extractTo($dest, $entry) ----------------
            // extractTo() ALWAYS writes to $dest/<entry>, so the prefix
            // stripped above cannot be used. Files are written
            // manually to the already-audited relative path.
            $isDirEntry = str_ends_with($entry, '/') || !str_contains(basename($entry), '.');
            $outPath = $realDest . '/' . $relPath;
            // Last safety belt: the normalized result must stay inside the destination.
            if (!str_starts_with($outPath, $realDest . '/')) {
                $zip->close();
                @rmdir($dest);
                return ['ok' => false, 'error' => 'Archive rejected: an entry path escapes the destination folder.'];
            }
            if ($isDirEntry) {
                @mkdir($outPath, 0755, true);
                $n++;
                continue;
            }
            $parentDir = dirname($outPath);
            if (!is_dir($parentDir) && !@mkdir($parentDir, 0755, true)) {
                continue;
            }
            $stream = $zip->getStream($entry);
            if ($stream === false) {
                continue;
            }
            $fh = @fopen($outPath, 'wb');
            if ($fh === false) {
                fclose($stream);
                continue;
            }
            stream_copy_to_stream($stream, $fh);
            fclose($stream);
            fclose($fh);
            $n++;
        }
        $zip->close();
        if ($n === 0) {
            return ['ok' => false, 'error' => 'No files were extracted.'];
        }
        return ['ok' => true, 'error' => null, 'files' => $n, 'dest' => basename($realDest)];
    }

    /**
     * Prepare a download: return the absolute path + name, or null if the name/
     * path is unsafe. The return type is ?array because null is a valid result.
     */
    public static function download(string $username, string $rel, string $name): ?array
    {
        $name = self::validName($name);
        if ($name === null) {
            return null;
        }
        $base = self::resolve($username, $rel);
        if ($base === null || !is_dir($base)) {
            return null;
        }
        $path = $base . '/' . $name;
        if (!is_file($path) || is_link($path)) {
            return null;
        }
        $real = realpath($path);
        $realHome = realpath(self::home($username));
        if ($real === false || $realHome === false || !str_starts_with($real, $realHome . '/')) {
            return null;
        }
        return ['path' => $real, 'name' => $name, 'size' => filesize($real) ?: 0];
    }

    /**
     * Recursive byte size of a directory, capped so a huge tree cannot stall a
     * request. Symlinks are never followed (they may point outside the home).
     */
    public static function dirSize(string $path, int $maxNodes = 30000): int
    {
        $total = 0;
        $nodes = 0;
        try {
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::LEAVES_ONLY
            );
            foreach ($it as $f) {
                if (++$nodes > $maxNodes) {
                    break;
                }
                if ($f->isLink() || !$f->isFile()) {
                    continue;
                }
                $total += (int)$f->getSize();
            }
        } catch (\Throwable) {
            // Permission errors / races simply return what has been counted.
        }
        return $total;
    }

    /**
     * Search file/folder names under the home (scope "all") or one folder
     * (scope "current"). The walk never follows symlinks and is capped so a
     * shared VPS stays responsive.
     *
     * @return array{ok:bool,error:?string,query:string,scope:string,items:array<int,array<string,mixed>>,truncated:bool}
     */
    public static function search(string $username, string $query, string $scope = 'all', string $rel = ''): array
    {
        $query = trim($query);
        $scope = $scope === 'current' ? 'current' : 'all';
        $out = ['ok' => true, 'error' => null, 'query' => $query, 'scope' => $scope, 'items' => [], 'truncated' => false];
        if ($query === '') {
            return $out;
        }
        $home = realpath(self::home($username));
        if ($home === false || !is_dir($home)) {
            return ['ok' => false, 'error' => 'Home folder not found.', 'query' => $query, 'scope' => $scope, 'items' => [], 'truncated' => false];
        }
        $base = $scope === 'current' ? self::resolve($username, $rel) : $home;
        $realBase = $base !== null ? realpath($base) : false;
        if ($realBase === false || !is_dir($realBase)
            || ($realBase !== $home && !str_starts_with($realBase, $home . '/'))) {
            return ['ok' => false, 'error' => 'Folder not found.', 'query' => $query, 'scope' => $scope, 'items' => [], 'truncated' => false];
        }

        $needle = mb_strtolower($query);
        $maxItems = 200;
        $maxScan  = 20000;
        $scanned  = 0;
        $stack    = [[$realBase, 0]];
        while ($stack !== []) {
            [$dir, $depth] = array_pop($stack);
            $entries = @scandir($dir);
            if ($entries === false) {
                continue;
            }
            foreach ($entries as $name) {
                if ($name === '.' || $name === '..') {
                    continue;
                }
                if (++$scanned > $maxScan) {
                    $out['truncated'] = true;
                    break 2;
                }
                $full = $dir . '/' . $name;
                if (is_link($full)) {
                    continue;
                }
                $isDir = is_dir($full);
                if (mb_strpos(mb_strtolower($name), $needle) !== false) {
                    $relPath = ltrim(substr($full, strlen($home)), '/');
                    $dirRel  = str_replace('\\', '/', dirname($relPath));
                    if ($dirRel === '.') {
                        $dirRel = '';
                    }
                    $out['items'][] = [
                        'name'    => $name,
                        'path'    => $dirRel,
                        'rel'     => $relPath,
                        'is_dir'  => $isDir,
                        'is_link' => false,
                        'size'    => $isDir ? self::dirSize($full, 5000) : (int)(@filesize($full) ?: 0),
                        'mtime'   => (int)(@filemtime($full) ?: 0),
                        'mode'    => (string)@sprintf('%04o', @fileperms($full) & 0777),
                        'hidden'  => str_starts_with($name, '.'),
                    ];
                    if (count($out['items']) >= $maxItems) {
                        $out['truncated'] = true;
                        break 2;
                    }
                }
                // Hidden folders (.cache, .cargo, ...) and node_modules are not
                // descended into, so a search for "a" does not walk 20k cache files.
                // "Current Folder" is non-recursive: it only matches direct
                // children of the selected folder.
                if ($scope === 'all' && $isDir && $name[0] !== '.' && $name !== 'node_modules' && $depth < 10) {
                    $stack[] = [$full, $depth + 1];
                }
            }
        }
        return $out;
    }

    // ----------------------------------------------------------------- Trash
    // Deleted items are kept under var/trash/<user>/<id>/ (payload "item" +
    // meta.json), OUTSIDE the user's home, so they are not web-accessible and
    // cannot be reached by path traversal from the File Manager.

    private static function trashRoot(string $username): string
    {
        $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', $username) ?: 'user';
        return FPANEL_ROOT . '/var/trash/' . $safe;
    }

    private static function relPath(string $rel): string
    {
        $rel = trim(str_replace('\\', '/', $rel), '/');
        return $rel === '.' ? '' : $rel;
    }

    private static function nextTrashId(string $root): string
    {
        do {
            $id = date('YmdHis') . '-' . bin2hex(random_bytes(4));
        } while (file_exists($root . '/' . $id));
        return $id;
    }

    /** Move items to the Trash (recoverable). Use delete() for permanent removal. */
    public static function trashDelete(string $username, string $rel, array $names): array
    {
        $base = self::resolve($username, $rel);
        if ($base === null || !is_dir($base)) {
            return ['ok' => false, 'error' => 'The folder does not exist.', 'deleted' => 0];
        }
        $root = self::trashRoot($username);
        if (!is_dir($root) && !@mkdir($root, 0700, true) && !is_dir($root)) {
            return ['ok' => false, 'error' => 'The Trash folder cannot be created.', 'deleted' => 0];
        }
        $relClean = self::relPath($rel);
        $deleted = 0;
        $failed = [];
        foreach ($names as $raw) {
            $n = self::validName((string)$raw);
            if ($n === null) {
                continue;
            }
            $src = $base . '/' . $n;
            if (!file_exists($src) && !is_link($src)) {
                continue;
            }
            $id = self::nextTrashId($root);
            $entryDir = $root . '/' . $id;
            $payload  = $entryDir . '/item';
            if (!@mkdir($entryDir, 0700, true)) {
                $failed[] = $n;
                continue;
            }
            $isLink = is_link($src);
            $isDir  = is_dir($src) && !$isLink;
            $ok = @rename($src, $payload);
            if (!$ok) {
                // Cross-device fallback.
                if ($isLink || is_file($src)) {
                    $ok = @copy($src, $payload);
                    if ($ok) {
                        @unlink($src);
                    }
                } elseif ($isDir) {
                    $ok = self::copyTree($src, $payload) && self::rmTree($src);
                }
            }
            if (!$ok) {
                self::rmTree($entryDir);
                $failed[] = $n;
                continue;
            }
            $meta = [
                'id'         => $id,
                'name'       => $n,
                'path'       => $relClean,
                'is_dir'     => $isDir,
                'size'       => $isDir ? self::dirSize($payload) : (int)(@filesize($payload) ?: 0),
                'mtime'      => (int)(@filemtime($payload) ?: time()),
                'deleted_at' => time(),
                'mode'       => (string)@sprintf('%04o', @fileperms($payload) & 0777),
            ];
            if (@file_put_contents($entryDir . '/meta.json', json_encode($meta)) === false) {
                // Roll back so the item is not silently lost.
                @rename($payload, $src);
                self::rmTree($entryDir);
                $failed[] = $n;
                continue;
            }
            $deleted++;
        }
        return [
            'ok'      => $failed === [],
            'error'   => $failed === [] ? null : 'Failed to move to Trash: ' . implode(', ', array_slice($failed, 0, 5)),
            'deleted' => $deleted,
        ];
    }

    /** @return array<int,array<string,mixed>> Trash entries, newest first. */
    public static function trashList(string $username): array
    {
        $root = self::trashRoot($username);
        if (!is_dir($root)) {
            return [];
        }
        $items = [];
        foreach (@scandir($root) ?: [] as $id) {
            if ($id === '.' || $id === '..' || !preg_match('/^[A-Za-z0-9_-]+$/', $id)) {
                continue;
            }
            $entryDir = $root . '/' . $id;
            $metaFile = $entryDir . '/meta.json';
            $payload  = $entryDir . '/item';
            if (!is_file($metaFile) || (!file_exists($payload) && !is_link($payload))) {
                continue;
            }
            $m = json_decode((string)@file_get_contents($metaFile), true);
            if (!is_array($m)) {
                continue;
            }
            $m['id'] = $id;
            $m['name'] = (string)($m['name'] ?? $id);
            $m['path'] = self::relPath((string)($m['path'] ?? ''));
            $m['is_dir'] = !empty($m['is_dir']);
            $m['size'] = (int)($m['size'] ?? 0);
            $m['mtime'] = (int)($m['mtime'] ?? 0);
            $m['deleted_at'] = (int)($m['deleted_at'] ?? 0);
            $m['mode'] = (string)($m['mode'] ?? '----');
            $items[] = $m;
        }
        usort($items, static fn (array $a, array $b): int => [$b['deleted_at'], $a['name']] <=> [$a['deleted_at'], $b['name']]);
        return $items;
    }

    public static function trashCount(string $username): int
    {
        $root = self::trashRoot($username);
        if (!is_dir($root)) {
            return 0;
        }
        $n = 0;
        foreach (@scandir($root) ?: [] as $id) {
            if ($id !== '.' && $id !== '..' && is_file($root . '/' . $id . '/meta.json')) {
                $n++;
            }
        }
        return $n;
    }

    /** Restore Trash items to their original folder (home if that folder is gone). */
    public static function trashRestore(string $username, array $ids): array
    {
        $root = self::trashRoot($username);
        $restored = 0;
        $failed = [];
        foreach ($ids as $rawId) {
            $id = (string)$rawId;
            if (!preg_match('/^[A-Za-z0-9_-]+$/', $id)) {
                continue;
            }
            $entryDir = $root . '/' . $id;
            $metaFile = $entryDir . '/meta.json';
            $payload  = $entryDir . '/item';
            if (!is_file($metaFile) || (!file_exists($payload) && !is_link($payload))) {
                continue;
            }
            $m = json_decode((string)@file_get_contents($metaFile), true);
            if (!is_array($m)) {
                continue;
            }
            $name = self::validName((string)($m['name'] ?? ''));
            $origRel = self::relPath((string)($m['path'] ?? ''));
            if ($name === null) {
                $failed[] = $id;
                continue;
            }
            // If the original folder still exists restore there, otherwise to home.
            $destDir = $origRel === '' ? self::home($username) : self::resolve($username, $origRel);
            if ($destDir === null || !is_dir($destDir)) {
                $destDir = self::home($username);
            }
            if ($destDir === null || !is_dir($destDir)) {
                $failed[] = $name;
                continue;
            }
            $target = $destDir . '/' . $name;
            if (file_exists($target) || is_link($target)) {
                // Find a free name instead of overwriting existing data.
                $stem = pathinfo($name, PATHINFO_FILENAME);
                $ext  = pathinfo($name, PATHINFO_EXTENSION);
                $candidate = '';
                for ($i = 1; $i <= 500; $i++) {
                    $suffix = $i === 1 ? ' (restored)' : ' (restored ' . $i . ')';
                    $candidate = $stem . $suffix . ($ext !== '' ? '.' . $ext : '');
                    if (strlen($candidate) > 255) {
                        $stem = mb_substr($stem, 0, max(1, 250 - strlen($suffix) - strlen($ext)));
                        $candidate = $stem . $suffix . ($ext !== '' ? '.' . $ext : '');
                    }
                    if (!file_exists($destDir . '/' . $candidate) && !is_link($destDir . '/' . $candidate)) {
                        break;
                    }
                    $candidate = '';
                }
                if ($candidate === '') {
                    $failed[] = $name;
                    continue;
                }
                $target = $destDir . '/' . $candidate;
            }
            $ok = @rename($payload, $target);
            if (!$ok) {
                $ok = is_dir($payload) && !is_link($payload)
                    ? self::copyTree($payload, $target) && self::rmTree($payload)
                    : @copy($payload, $target) && @unlink($payload);
            }
            if (!$ok) {
                $failed[] = $name;
                continue;
            }
            @chown($target, 'www-data');
            @unlink($metaFile);
            @rmdir($entryDir);
            $restored++;
        }
        return [
            'ok'       => $failed === [],
            'error'    => $failed === [] ? null : 'Failed to restore: ' . implode(', ', array_slice($failed, 0, 5)),
            'restored' => $restored,
        ];
    }

    /** Permanently remove selected Trash entries. */
    public static function trashPurge(string $username, array $ids): array
    {
        $root = self::trashRoot($username);
        $purged = 0;
        $failed = [];
        foreach ($ids as $rawId) {
            $id = (string)$rawId;
            if (!preg_match('/^[A-Za-z0-9_-]+$/', $id)) {
                continue;
            }
            $entryDir = $root . '/' . $id;
            if (!is_dir($entryDir)) {
                continue;
            }
            if (self::rmTree($entryDir)) {
                $purged++;
            } else {
                $failed[] = $id;
            }
        }
        return [
            'ok'     => $failed === [],
            'error'  => $failed === [] ? null : 'Some Trash items could not be deleted.',
            'purged' => $purged,
        ];
    }

    /** Permanently delete everything in the Trash. */
    public static function emptyTrash(string $username): array
    {
        $root = self::trashRoot($username);
        if (!is_dir($root)) {
            return ['ok' => true, 'error' => null, 'purged' => 0];
        }
        $purged = 0;
        $failed = 0;
        foreach (@scandir($root) ?: [] as $id) {
            if ($id === '.' || $id === '..') {
                continue;
            }
            $entry = $root . '/' . $id;
            if (is_dir($entry)) {
                self::rmTree($entry) ? $purged++ : $failed++;
            } else {
                @unlink($entry) ? $purged++ : $failed++;
            }
        }
        return [
            'ok'     => $failed === 0,
            'error'  => $failed === 0 ? null : 'Some Trash items could not be deleted.',
            'purged' => $purged,
        ];
    }

    public static function humanSize(int $b): string
    {
        $u = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($b >= 1024 && $i < 4) {
            $b /= 1024;
            $i++;
        }
        return ($i === 0 ? (string)$b : number_format($b, 1)) . ' ' . $u[$i];
    }
}
