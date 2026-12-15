<?php
declare(strict_types=1);
namespace Fpanel\Service;

/** On-demand malware scan of the account home with ClamAV (no daemon needed). */
final class Scanner
{
    private const HELPER = '/usr/local/sbin/fpanel-clamd';

    public static function available(): bool
    {
        return is_executable(self::HELPER) && is_executable('/usr/bin/clamscan');
    }

    /** @return array{ok:bool,output?:string,infected?:int,error?:?string} */
    public static function scan(string $username): array
    {
        if (!self::available()) {
            return ['ok' => false, 'error' => 'ClamAV or the scan helper is not installed.'];
        }
        $cmd = 'sudo -n ' . escapeshellarg(self::HELPER) . ' scan ' . escapeshellarg($username) . ' 2>&1';
        $out = [];
        exec($cmd, $out, $rc);
        $txt = implode("\n", $out);
        $infected = preg_match_all('/FOUND$/', $txt) ?: 0;
        return ['ok' => $rc === 0, 'output' => trim($txt), 'infected' => (int)$infected,
                'error' => $rc === 0 ? null : 'The scan did not finish cleanly.'];
    }
}
