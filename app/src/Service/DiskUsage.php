<?php
declare(strict_types=1);
namespace Fpanel\Service;

/**
 * Disk usage per folder / per domain.
 *
 * Reads the account's home directory only. Sizes are computed on demand with a
 * bounded walk (max entries) so the panel stays responsive on a small VPS.
 */
final class DiskUsage
{
    public const MAX_ENTRIES = 20000;

    /**
     * @return array{
     *   total:int, dirs:array<int,array{name:string,path:string,bytes:int,files:int,hidden:bool}>,
     *   loose_bytes:int, loose_files:int, hidden_bytes:int, hidden_files:int, hidden_dirs:int,
     *   capped:bool
     * }
     */
    public static function breakdown(string $username): array
    {
        $home = FileManager::home($username);
        $out  = [
            'total' => 0, 'dirs' => [], 'capped' => false,
            'loose_bytes' => 0, 'loose_files' => 0,
            'hidden_bytes' => 0, 'hidden_files' => 0, 'hidden_dirs' => 0,
        ];
        if (!is_dir($home)) {
            return $out;
        }
        $entries = 0;
        $entriesTop = @scandir($home, SCANDIR_SORT_ASCENDING) ?: [];
        foreach ($entriesTop as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $abs = $home . '/' . $name;
            if (is_link($abs) || !is_dir($abs)) {
                if (is_file($abs)) {
                    $sz = (int)(@filesize($abs) ?: 0);
                    $out['total'] += $sz;
                    $out['loose_bytes'] += $sz;
                    $out['loose_files']++;
                }
                continue;
            }
            [$bytes, $files, $hitCap] = self::walk($abs, $entries);
            $hidden = str_starts_with($name, '.');
            $out['dirs'][] = [
                'name' => $name, 'path' => $name, 'bytes' => $bytes,
                'files' => $files, 'hidden' => $hidden,
            ];
            $out['total'] += $bytes;
            if ($hidden) {
                $out['hidden_bytes'] += $bytes;
                $out['hidden_files'] += $files;
                $out['hidden_dirs']++;
            }
            if ($hitCap) {
                $out['capped'] = true;
            }
        }
        return $out;
    }

    /**
     * Direct children of one folder (used by the expandable tree in the UI).
     *
     * @return array{ok:bool,error:?string,path:string,items:array<int,array{name:string,path:string,is_dir:bool,bytes:int,files:int}>}
     */
    public static function children(string $username, string $rel): array
    {
        $rel = trim(str_replace('\\', '/', $rel), '/');
        $abs = FileManager::resolve($username, $rel);
        $home = realpath(FileManager::home($username)) ?: FileManager::home($username);
        $absReal = $abs !== null ? (realpath($abs) ?: $abs) : '';
        if ($abs === null || $absReal === '' || !is_dir($absReal)
            || ($absReal !== $home && !str_starts_with($absReal, $home . '/'))) {
            return ['ok' => false, 'error' => 'Folder not found.', 'path' => $rel, 'items' => []];
        }
        $items = self::listChildren($username, $absReal, $rel);
        return ['ok' => true, 'error' => null, 'path' => $rel, 'items' => $items];
    }

    /** @return array<int,array{name:string,path:string,is_dir:bool,bytes:int,files:int}> */
    private static function listChildren(string $username, string $absDir, string $relDir): array
    {
        $home = FileManager::home($username);
        $homeReal = realpath($home) ?: $home;
        $items = [];
        $entries = 0;
        foreach (@scandir($absDir, SCANDIR_SORT_ASCENDING) ?: [] as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $abs = $absDir . '/' . $name;
            if (is_link($abs)) {
                continue;
            }
            $rel = $relDir === '' ? $name : $relDir . '/' . $name;
            if (is_dir($abs)) {
                [$bytes, $files] = self::walk($abs, $entries);
                $items[] = ['name' => $name, 'path' => $rel, 'is_dir' => true, 'bytes' => $bytes, 'files' => $files];
            } elseif (is_file($abs)) {
                $items[] = ['name' => $name, 'path' => $rel, 'is_dir' => false,
                            'bytes' => (int)(@filesize($abs) ?: 0), 'files' => 1];
            }
        }
        usort($items, static function (array $a, array $b): int {
            if ($a['is_dir'] !== $b['is_dir']) {
                return $a['is_dir'] ? -1 : 1;
            }
            return strcasecmp($a['name'], $b['name']);
        });
        return $items;
    }

    /** Sum size (recursively) of a folder inside a user's home. */
    public static function folderBytes(string $username, string $rel): int
    {
        $abs = FileManager::resolve($username, $rel);
        if ($abs === null || !is_dir($abs) || is_link($abs)) {
            return 0;
        }
        $entries = 0;
        return self::walk($abs, $entries)[0];
    }

    /** @return array{0:int,1:int,2:bool} bytes, files, capped */
    private static function walk(string $dir, int &$entries): array
    {
        $bytes = 0;
        $files = 0;
        $capped = false;
        try {
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::SELF_FIRST
            );
            foreach ($it as $f) {
                if ($f->isLink()) {
                    continue;
                }
                if (++$entries > self::MAX_ENTRIES) {
                    $capped = true;
                    break;
                }
                if ($f->isFile()) {
                    $bytes += (int)$f->getSize();
                    $files++;
                }
            }
        } catch (\Throwable $e) {
            // Unreadable subfolder: report what we could read.
        }
        return [$bytes, $files, $capped];
    }
}
