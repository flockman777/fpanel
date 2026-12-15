<?php
declare(strict_types=1);
namespace Fpanel\Service;

/**
 * Per-domain log access for the Metrics section (Raw Access, Errors, Visitors).
 * Reads the nginx logs the panel already writes — no new daemon.
 */
final class DomainLogs
{
    public const DIR = '/var/log/nginx/fpanel';

    public static function logPath(string $domain, string $kind): ?string
    {
        $slug = Vhost::slug($domain);
        if (!preg_match('/^[a-z0-9._-]+$/', $slug)) {
            return null;
        }
        $p = self::DIR . '/' . $slug . '.' . ($kind === 'error' ? 'error' : 'access') . '.log';
        return is_file($p) ? $p : null;
    }

    /** Last N lines of a log (bounded so a huge log never loads whole). */
    public static function tail(string $domain, string $kind, int $lines = 200): array
    {
        $p = self::logPath($domain, $kind);
        if ($p === null) {
            return ['ok' => false, 'error' => 'No log file for this domain yet.', 'lines' => []];
        }
        $lines = max(1, min(2000, $lines));
        $size  = (int)filesize($p);
        $fh    = @fopen($p, 'rb');
        if ($fh === false) {
            return ['ok' => false, 'error' => 'Cannot open the log file.', 'lines' => []];
        }
        // Read at most the last 512 KB.
        $max = 524288;
        if ($size > $max) {
            fseek($fh, -$max, SEEK_END);
        }
        $data = (string)stream_get_contents($fh);
        fclose($fh);
        $all = preg_split('/\r?\n/', rtrim($data)) ?: [];
        return ['ok' => true, 'error' => null, 'lines' => array_slice($all, -$lines)];
    }

    /** Simple visitor summary from the access log (top IPs, paths, status codes). */
    public static function visitors(string $domain, int $scan = 5000): array
    {
        $p = self::logPath($domain, 'access');
        if ($p === null) {
            return ['ok' => false, 'error' => 'No access log for this domain yet.', 'hits' => 0, 'ips' => [], 'paths' => [], 'codes' => []];
        }
        $scan = max(100, min(20000, $scan));
        $lines = array_slice((array)self::tail($domain, 'access', $scan)['lines'], -$scan);
        $hits = 0; $ips = []; $paths = []; $codes = [];
        foreach ($lines as $ln) {
            if (!preg_match('#^(\S+).*?"(?:GET|POST|HEAD|PUT|DELETE|OPTIONS) (\S+)[^"]*" (\d{3})#', $ln, $m)) {
                continue;
            }
            $hits++;
            $ips[$m[1]]   = ($ips[$m[1]] ?? 0) + 1;
            $paths[$m[2]] = ($paths[$m[2]] ?? 0) + 1;
            $codes[$m[3]] = ($codes[$m[3]] ?? 0) + 1;
        }
        arsort($ips); arsort($paths); ksort($codes);
        return ['ok' => true, 'error' => null, 'hits' => $hits,
                'ips' => array_slice($ips, 0, 10, true),
                'paths' => array_slice($paths, 0, 10, true),
                'codes' => $codes];
    }
}
