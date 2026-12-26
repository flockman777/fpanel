<?php
declare(strict_types=1);
namespace Fpanel\Service;

use Fpanel\Database\Connection;
use Fpanel\Support\Audit;

/**
 * cPanel-style partial backups: home directory tarballs + database SQL dumps,
 * downloadable and restorable from the Backup / Backup Wizard pages.
 */
final class PartialBackup
{
    private const MAX_UPLOAD = 536870912; // 512 MB

    public static function dirFor(string $username): string
    {
        $safe = preg_replace('/[^a-zA-Z0-9._-]/', '', $username) ?: 'user';
        $dir = FPANEL_ROOT . '/var/backups/' . $safe;
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        return $dir;
    }

    /** @return array{ok:bool,error?:?string,path?:string,name?:string,size?:int} */
    public static function homeBackup(string $username): array
    {
        $home = FileManager::home($username);
        if (!is_dir($home)) {
            return ['ok' => false, 'error' => 'Home directory not found.'];
        }
        $dir = self::dirFor($username);
        if (!is_dir($dir) || !is_writable($dir)) {
            return ['ok' => false, 'error' => 'Backup directory is not writable.'];
        }
        $name = 'home-' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $username) . '-' . gmdate('Ymd-His') . '.tar.gz';
        $out = $dir . '/' . $name;
        $proc = proc_open(['tar', '-C', $home, '-czf', $out, '.'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($proc)) {
            return ['ok' => false, 'error' => 'Could not start tar.'];
        }
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $rc = proc_close($proc);
        if ($rc !== 0 || !is_file($out)) {
            @unlink($out);
            return ['ok' => false, 'error' => 'Home backup failed: ' . trim((string)$err)];
        }
        Audit::log('backup.partial_home', self::uid($username), $username, 'backup', $name, '', 'ok', ['size' => filesize($out)]);
        return ['ok' => true, 'error' => null, 'path' => $out, 'name' => $name, 'size' => (int)filesize($out)];
    }

    /** @return array{ok:bool,error?:?string,restored?:int} */
    public static function homeRestore(string $username, array $file): array
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'Choose a backup file to upload.'];
        }
        $tmp = (string)($file['tmp_name'] ?? '');
        $orig = (string)($file['name'] ?? 'backup.tar.gz');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            return ['ok' => false, 'error' => 'Upload failed.'];
        }
        if ((int)($file['size'] ?? 0) > self::MAX_UPLOAD) {
            return ['ok' => false, 'error' => 'Backup file is too large (max 512 MB).'];
        }
        if (!preg_match('/\.(tar\.gz|tgz|tar)$/i', $orig)) {
            return ['ok' => false, 'error' => 'Home directory backups must be .tar.gz, .tgz or .tar files.'];
        }
        $home = FileManager::home($username);
        if (!is_dir($home)) {
            return ['ok' => false, 'error' => 'Home directory not found.'];
        }
        // Inspect archive entries before extracting anything.
        $list = self::tarList($tmp);
        if (!$list['ok']) {
            return ['ok' => false, 'error' => $list['error']];
        }
        foreach ($list['entries'] as $entry) {
            $clean = str_replace('\\', '/', $entry);
            if ($clean === '' || $clean === '.' || $clean === './') {
                continue;
            }
            if (str_starts_with($clean, '/') || preg_match('#(^|/)\.\.(/|$)#', $clean)) {
                return ['ok' => false, 'error' => 'Backup contains an unsafe path: ' . $entry];
            }
        }
        $work = self::dirFor($username) . '/restore-' . bin2hex(random_bytes(6));
        if (!@mkdir($work, 0700, true)) {
            return ['ok' => false, 'error' => 'Could not create restore workspace.'];
        }
        $proc = proc_open(['tar', '-xf', $tmp, '--no-same-owner', '--no-same-permissions', '-C', $work],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($proc)) {
            self::rmTree($work);
            return ['ok' => false, 'error' => 'Could not start tar.'];
        }
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $rc = proc_close($proc);
        if ($rc !== 0) {
            self::rmTree($work);
            return ['ok' => false, 'error' => 'Could not extract backup: ' . trim((string)$err)];
        }
        $src = $work;
        $top = array_values(array_diff(@scandir($work) ?: [], ['.', '..']));
        if (count($top) === 1 && is_dir($work . '/' . $top[0]) && !is_link($work . '/' . $top[0])) {
            $only = (string)$top[0];
            if (in_array($only, [$username, basename($home), 'home', 'public_html'], true) || str_starts_with($only, $username . '_')) {
                $src = $work . '/' . $only;
            }
        }
        $count = self::copyTree($src, $home);
        self::rmTree($work);
        Audit::log('backup.restore_home', self::uid($username), $username, 'backup', $orig, '', 'ok', ['files' => $count]);
        return ['ok' => true, 'error' => null, 'restored' => $count];
    }

    /** @return array{ok:bool,error?:?string,entries?:array<int,string>} */
    private static function tarList(string $file): array
    {
        $isGz = str_ends_with(strtolower($file), '.gz') || str_ends_with(strtolower($file), '.tgz');
        $proc = proc_open(['tar', '-tzf', $file], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($proc)) {
            return ['ok' => false, 'error' => 'Could not inspect backup archive.'];
        }
        $out = (string)stream_get_contents($pipes[1]);
        $err = (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $rc = proc_close($proc);
        if ($rc !== 0) {
            return ['ok' => false, 'error' => 'Not a valid .tar.gz backup: ' . trim($err)];
        }
        $entries = array_values(array_filter(explode("\n", $out), static fn (string $l): bool => $l !== ''));
        // Reject symlinks/hardlinks/devices in the verbose listing.
        $proc = proc_open(['tar', '-tvzf', $file], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (is_resource($proc)) {
            $vout = (string)stream_get_contents($pipes[1]);
            fclose($pipes[1]); fclose($pipes[2]);
            proc_close($proc);
            foreach (explode("\n", $vout) as $line) {
                if ($line === '') { continue; }
                $c = $line[0];
                if (in_array($c, ['l', 'h', 'c', 'b', 'p'], true)) {
                    return ['ok' => false, 'error' => 'Backups containing links or special files cannot be restored.'];
                }
            }
        }
        return ['ok' => true, 'error' => null, 'entries' => $entries];
    }

    private static function copyTree(string $src, string $dest): int
    {
        $count = 0;
        $items = @scandir($src) ?: [];
        foreach ($items as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $s = $src . '/' . $name;
            $d = $dest . '/' . $name;
            if (is_link($s)) {
                continue;
            }
            if (is_dir($s)) {
                if (!is_dir($d)) {
                    @mkdir($d, 0755, true);
                }
                $count += self::copyTree($s, $d);
            } elseif (is_file($s)) {
                @copy($s, $d);
                @chmod($d, 0644);
                $count++;
            }
        }
        return $count;
    }

    private static function rmTree(string $dir): void
    {
        if (!is_dir($dir) || is_link($dir)) {
            @unlink($dir);
            return;
        }
        foreach (@scandir($dir) ?: [] as $name) {
            if ($name === '.' || $name === '..') { continue; }
            $p = $dir . '/' . $name;
            if (is_dir($p) && !is_link($p)) {
                self::rmTree($p);
            } else {
                @unlink($p);
            }
        }
        @rmdir($dir);
    }

    private static function uid(string $username): int
    {
        return (int)Connection::value('SELECT id FROM users WHERE username = :u', ['u' => $username]);
    }

    /** Owned database row, or null. */
    public static function ownedDatabase(string $username, int $dbId): ?array
    {
        $uid = (int)Connection::value('SELECT id FROM users WHERE username = :u', ['u' => $username]);
        if ($uid === 0) {
            return null;
        }
        $row = Connection::one('SELECT * FROM databases WHERE id = :i AND user_id = :u', ['i' => $dbId, 'u' => $uid]);
        return $row ?: null;
    }

    /** @return array{ok:bool,error?:?string,path?:string,name?:string} */
    public static function dbBackup(string $username, int $dbId): array
    {
        $row = self::ownedDatabase($username, $dbId);
        if ($row === null) {
            return ['ok' => false, 'error' => 'Database not found.'];
        }
        $dir = self::dirFor($username);
        $phys = MariaDb::physDb($username, (string)$row['name']);
        $name = 'db-' . $phys . '-' . gmdate('Ymd-His') . '.sql.gz';
        $out = $dir . '/' . $name;
        $proc = proc_open(['sudo', '-n', '/usr/local/sbin/fpanel-dbadmin', 'dump-db', $phys],
            [1 => ['file', $out, 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($proc)) {
            return ['ok' => false, 'error' => 'Could not start database backup.'];
        }
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[2]);
        $rc = proc_close($proc);
        if ($rc !== 0 || !is_file($out) || filesize($out) === 0) {
            @unlink($out);
            return ['ok' => false, 'error' => 'Database backup failed: ' . trim((string)$err)];
        }
        Audit::log('backup.partial_db', self::uid($username), $username, 'database', $phys, '', 'ok', ['size' => filesize($out)]);
        return ['ok' => true, 'error' => null, 'path' => $out, 'name' => $name];
    }

    /** @return array{ok:bool,error?:?string} */
    public static function dbRestore(string $username, int $dbId, array $file): array
    {
        $row = self::ownedDatabase($username, $dbId);
        if ($row === null) {
            return ['ok' => false, 'error' => 'Database not found.'];
        }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['ok' => false, 'error' => 'Choose a database backup file to upload.'];
        }
        $tmp = (string)($file['tmp_name'] ?? '');
        $orig = (string)($file['name'] ?? 'backup.sql');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            return ['ok' => false, 'error' => 'Upload failed.'];
        }
        if ((int)($file['size'] ?? 0) > self::MAX_UPLOAD) {
            return ['ok' => false, 'error' => 'Database backup is too large (max 512 MB).'];
        }
        $gz = str_ends_with(strtolower($orig), '.gz');
        if (!preg_match('/\.(sql|sql\.gz)$/i', $orig)) {
            return ['ok' => false, 'error' => 'Database backups must be .sql or .sql.gz files.'];
        }
        $src = $gz ? @gzopen($tmp, 'rb') : @fopen($tmp, 'rb');
        if ($src === false) {
            return ['ok' => false, 'error' => 'Could not read the uploaded backup.'];
        }
        $phys = MariaDb::physDb($username, (string)$row['name']);
        $proc = proc_open(['sudo', '-n', '/usr/local/sbin/fpanel-dbadmin', 'import-db', $phys],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($proc)) {
            if ($gz) { gzclose($src); } else { fclose($src); }
            return ['ok' => false, 'error' => 'Could not start the database import helper.'];
        }
        // Read output after closing stdin; db errors are usually short.
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);
        $outBuf = ''; $errBuf = '';
        while (!feof($src)) {
            $chunk = $gz ? gzread($src, 65536) : fread($src, 65536);
            if ($chunk === false || $chunk === '') {
                break;
            }
            fwrite($pipes[0], $chunk);
            $outBuf .= (string)stream_get_contents($pipes[1]);
            $errBuf .= (string)stream_get_contents($pipes[2]);
        }
        if ($gz) { gzclose($src); } else { fclose($src); }
        fclose($pipes[0]);
        $out = $outBuf . (string)stream_get_contents($pipes[1]);
        $err = $errBuf . (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]); fclose($pipes[2]);
        $rc = proc_close($proc);
        if ($rc !== 0) {
            return ['ok' => false, 'error' => 'Database restore failed: ' . trim($err !== '' ? $err : $out)];
        }
        Audit::log('backup.restore_db', self::uid($username), $username, 'database', $phys, '', 'ok', ['file' => $orig]);
        return ['ok' => true, 'error' => null];
    }
}
