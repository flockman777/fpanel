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
     * @return array{total:int, dirs:array<int,array{name:string,path:string,bytes:int,files:int}>, capped:bool}
     */
    public static function breakdown(string $username): array
    {
        $home = FileManager::home($username);
        $out  = ['total' => 0, 'dirs' => [], 'capped' => false];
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
                    $out['total'] += (int)(@filesize($abs) ?: 0);
                }
                continue;
            }
            [$bytes, $files, $hitCap] = self::walk($abs, $entries);
            $entries += $files;
            $out['dirs'][] = ['name' => $name, 'path' => $name, 'bytes' => $bytes, 'files' => $files];
            $out['total'] += $bytes;
            if ($hitCap) {
                $out['capped'] = true;
            }
        }
        usort($out['dirs'], static fn (array $a, array $b): int => $b['bytes'] <=> $a['bytes']);
        return $out;
    }

    /** @return array{0:int,1:int,2:bool} bytes, entries, capped */
    private static function walk(string $dir, int &$entries): array
    {
        $bytes = 0;
        $files = 0;
        $capped = false;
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
        return [$bytes, $files, $capped];
    }
}
