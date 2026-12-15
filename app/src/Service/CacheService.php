<?php
declare(strict_types=1);
namespace Fpanel\Service;

/** Optional cache services (Redis / Valkey / Memcached) — on-demand only. */
final class CacheService
{
    private const HELPER = '/usr/local/sbin/fpanel-cache';

    public static function available(): bool
    {
        return is_executable(self::HELPER);
    }

    /** @return array<string,string> service => active|inactive|failed|missing */
    public static function status(): array
    {
        $out = ['redis' => 'missing', 'valkey' => 'missing', 'memcached' => 'missing'];
        if (!self::available()) {
            return $out;
        }
        $lines = [];
        exec('sudo -n ' . escapeshellarg(self::HELPER) . ' status 2>&1', $lines);
        foreach ($lines as $ln) {
            if (preg_match('/^(redis-server|valkey-server|memcached)=(\S+)$/', trim($ln), $m)) {
                $key = $m[1] === 'redis-server' ? 'redis' : ($m[1] === 'valkey-server' ? 'valkey' : 'memcached');
                $out[$key] = $m[2] === 'active' ? 'active' : ($m[2] === 'inactive' ? 'inactive' : $m[2]);
            }
        }
        return $out;
    }

    public static function set(string $svc, bool $on): array
    {
        if (!in_array($svc, ['redis', 'valkey', 'memcached'], true)) {
            return ['ok' => false, 'error' => 'Unknown service.'];
        }
        if (!self::available()) {
            return ['ok' => false, 'error' => 'The cache helper is not installed.'];
        }
        $cmd = 'sudo -n ' . escapeshellarg(self::HELPER) . ' ' . ($on ? 'enable' : 'disable') . ' ' . escapeshellarg($svc) . ' 2>&1';
        $out = [];
        exec($cmd, $out, $rc);
        return $rc === 0
            ? ['ok' => true, 'error' => null]
            : ['ok' => false, 'error' => trim(implode(' ', $out)) ?: 'Failed to change the service state.'];
    }
}
