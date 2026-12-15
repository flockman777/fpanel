<?php
declare(strict_types=1);
namespace Fpanel\Service;

/**
 * Awstats replacement — GoAccess reads the per-domain nginx access log on
 * demand (no daemon, no persistent database) and renders an HTML report.
 */
final class GoAccess
{
    public static function available(): bool
    {
        return is_executable('/usr/bin/goaccess');
    }

    /**
     * Run GoAccess for one domain and return the HTML report (or an error).
     * Limited to the last 50,000 lines so a busy site cannot stall the VPS.
     *
     * @return array{ok:bool,html?:string,error?:?string}
     */
    public static function report(string $domain, int $lines = 50000): array
    {
        if (!self::available()) {
            return ['ok' => false, 'error' => 'goaccess is not installed on this server.'];
        }
        $log = DomainLogs::logPath($domain, 'access');
        if ($log === null) {
            return ['ok' => false, 'error' => 'No access log for this domain yet.'];
        }
        // GoAccess needs a readable log; the panel's logs are root:root 0644.
        $tmpIn  = tempnam(sys_get_temp_dir(), 'fp-ga-') ;
        // GoAccess picks the report format from the output extension.
        $tmpOut = tempnam(sys_get_temp_dir(), 'fp-ga-') . '.html';
        if ($tmpIn === false || $tmpOut === false) {
            return ['ok' => false, 'error' => 'Cannot create temp files.'];
        }
        // Tail the log into a temp file (GoAccess is strict about formats).
        $tail = DomainLogs::tail($domain, 'access', max(100, min(200000, $lines)));
        $fh = fopen($tmpIn, 'wb');
        foreach ((array)($tail['lines'] ?? []) as $ln) { fwrite($fh, $ln . "\n"); }
        fclose($fh);

        // GoAccess writes its temp db under $HOME; www-data cannot write to the docroot.
        $cmd = 'HOME=/tmp /usr/bin/goaccess ' . escapeshellarg($tmpIn)
             . ' --log-format=COMBINED --no-progress'
             . ' --html-report-title=' . escapeshellarg($domain)
             . ' -o ' . escapeshellarg($tmpOut) . ' 2>&1';
        $out = [];
        exec($cmd, $out, $rc);
        $html = (string)@file_get_contents($tmpOut);
        @unlink($tmpIn);
        @unlink($tmpOut);
        if ($rc !== 0 || $html === '') {
            return ['ok' => false, 'error' => 'GoAccess failed: ' . trim(implode(' ', $out))];
        }
        return ['ok' => true, 'html' => $html, 'error' => null];
    }
}
