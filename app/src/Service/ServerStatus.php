<?php
declare(strict_types=1);
namespace Fpanel\Service;

/** Server Status — lightweight snapshot of the VPS (no daemon). */
final class ServerStatus
{
    public static function snapshot(): array
    {
        $up = (float)@file_get_contents('/proc/uptime');
        $days = (int)floor($up / 86400);
        $hrs  = (int)floor(($up % 86400) / 3600);
        $min  = (int)floor(($up % 3600) / 60);

        $memTotal = 0; $memAvail = 0;
        foreach (file('/proc/meminfo', FILE_IGNORE_NEW_LINES) ?: [] as $ln) {
            if (preg_match('/^MemTotal:\s+(\d+)/', $ln, $m)) { $memTotal = (int)$m[1]; }
            if (preg_match('/^MemAvailable:\s+(\d+)/', $ln, $m)) { $memAvail = (int)$m[1]; }
        }
        $services = [];
        foreach (['nginx', 'mariadb', 'php8.3-fpm', 'nsd', 'pure-ftpd', 'redis-server', 'fail2ban', 'fpanel-ferretdb'] as $s) {
            $out = [];
            exec('systemctl is-active ' . escapeshellarg($s) . ' 2>/dev/null', $out);
            $services[$s] = trim((string)($out[0] ?? 'unknown'));
        }
        return [
            'uptime' => ($days > 0 ? $days . 'd ' : '') . $hrs . 'h ' . $min . 'm',
            'load' => implode(' / ', array_map(static fn ($v) => number_format((float)$v, 2), sys_getloadavg() ?: [0, 0, 0])),
            'cores' => (int)(@shell_exec('nproc') ?: 1),
            'mem_total_kb' => $memTotal, 'mem_avail_kb' => $memAvail,
            'disk_free' => (float)@disk_free_space('/'), 'disk_total' => (float)@disk_total_space('/'),
            'services' => $services,
            'hostname' => (string)(gethostname() ?: 'fpanel'),
            'ip' => Stats::publicIp(),
            'php' => PHP_VERSION,
            'kernel' => (string)@shell_exec('uname -r'),
        ];
    }
}
