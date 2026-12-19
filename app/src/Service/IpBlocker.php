<?php
declare(strict_types=1);
namespace Fpanel\Service;

/** IP Blocker — server-wide block list through ufw. */
final class IpBlocker
{
    private const HELPER = '/usr/local/sbin/fpanel-ipblock';

    public static function available(): bool
    {
        return is_executable(self::HELPER);
    }

    /** @return string[] */
    public static function listing(): array
    {
        if (!self::available()) { return []; }
        $out = [];
        exec('sudo -n ' . escapeshellarg(self::HELPER) . ' list 2>/dev/null', $out);
        return array_values(array_filter(array_map('trim', $out)));
    }

    public static function add(string $ip): array
    {
        if (!preg_match('/^[0-9a-fA-F:.]+(\/[0-9]{1,3})?$/', $ip)) {
            return ['ok' => false, 'error' => 'Enter an IP address or CIDR (e.g. 203.0.113.7 or 203.0.113.0/24).'];
        }
        $out = [];
        exec('sudo -n ' . escapeshellarg(self::HELPER) . ' add ' . escapeshellarg($ip) . ' 2>&1', $out, $rc);
        return $rc === 0 ? ['ok' => true, 'error' => null] : ['ok' => false, 'error' => trim(implode(' ', $out))];
    }

    public static function remove(string $ip): array
    {
        if (!preg_match('/^[0-9a-fA-F:.]+(\/[0-9]{1,3})?$/', $ip)) {
            return ['ok' => false, 'error' => 'Invalid IP address.'];
        }
        $out = [];
        exec('sudo -n ' . escapeshellarg(self::HELPER) . ' del ' . escapeshellarg($ip) . ' 2>&1', $out, $rc);
        return $rc === 0 ? ['ok' => true, 'error' => null] : ['ok' => false, 'error' => trim(implode(' ', $out))];
    }
}
