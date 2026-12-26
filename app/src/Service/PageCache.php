<?php
declare(strict_types=1);
namespace Fpanel\Service;

/**
 * nginx FastCGI page cache (the "Speed Booster" / "Nginx Cache" /
 * "WordPress Accelerator" feature). The cache lives on disk under
 * /var/cache/nginx/fpanel and is owned by www-data (same user as the panel),
 * so the panel can purge it without sudo.
 */
final class PageCache
{
    public const DIR = '/var/cache/nginx/fpanel';

    /** Files + bytes currently in the cache. */
    public static function stats(): array
    {
        $files = 0;
        $bytes = 0;
        if (is_dir(self::DIR)) {
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator(self::DIR, \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($it as $f) {
                if ($f->isFile()) {
                    $files++;
                    $bytes += (int)$f->getSize();
                }
            }
        }
        return ['files' => $files, 'bytes' => $bytes];
    }

    /**
     * Cached response counts grouped by host name (lowercase).
     * @return array<string,int>
     */
    public static function countsByDomain(): array
    {
        $counts = [];
        if (!is_dir(self::DIR)) {
            return $counts;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(self::DIR, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $f) {
            if (!$f->isFile()) {
                continue;
            }
            $fh = @fopen($f->getPathname(), 'rb');
            if ($fh === false) {
                continue;
            }
            $head = (string)fread($fh, 2048);
            fclose($fh);
            if (preg_match('/^KEY:\s*https?(?:GET|HEAD|POST|PUT|DELETE|OPTIONS|PATCH|TRACE|CONNECT)?([a-z0-9.-]+)/mi', $head, $m)) {
                $host = strtolower($m[1]);
                $counts[$host] = ($counts[$host] ?? 0) + 1;
            }
        }
        return $counts;
    }

    /** Purge several domains in one call (only the caller's own domains). */
    public static function purgeMany(array $domains): int
    {
        $removed = 0;
        foreach ($domains as $d) {
            $r = self::purge((string)$d);
            $removed += (int)$r['removed'];
        }
        return $removed;
    }

    /**
     * Delete cached responses. $domain = host name to purge only that site,
     * null/'' = purge everything.
     *
     * nginx stores the key in a "KEY: <scheme><method><host><uri>" header line
     * inside the cache file, so a byte scan for that prefix is reliable.
     */
    public static function purge(?string $domain = null): array
    {
        if (!is_dir(self::DIR)) {
            return ['ok' => true, 'removed' => 0, 'error' => null];
        }
        $needle = null;
        if ($domain !== null && $domain !== '') {
            $domain = strtolower(trim($domain));
            $needle = $domain;
        }
        $removed = 0;
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(self::DIR, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            if (!$f->isFile()) {
                continue;
            }
            $path = $f->getPathname();
            if ($needle === null) {
                if (@unlink($path)) {
                    $removed++;
                }
                continue;
            }
            // Read the first 512 bytes: the KEY header is at the top of the file.
            $fh = @fopen($path, 'rb');
            if ($fh === false) {
                continue;
            }
            $head = (string)fread($fh, 2048);
            fclose($fh);
            if (stripos($head, $needle) !== false) {
                if (@unlink($path)) {
                    $removed++;
                }
            }
        }
        return ['ok' => true, 'removed' => $removed, 'error' => null];
    }
}
