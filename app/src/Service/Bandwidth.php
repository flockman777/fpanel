<?php
declare(strict_types=1);
namespace Fpanel\Service;

use Fpanel\Database\Connection;

/** Bandwidth graphs built from real nginx access logs. */
final class Bandwidth
{
    public const LOG_DIR = '/var/log/nginx/fpanel';

    public static function report(string $username): array
    {
        $uid = (int)Connection::value('SELECT id FROM users WHERE username = :u', ['u' => $username]);
        $domains = Connection::all('SELECT id, name FROM domains WHERE user_id = :u ORDER BY name', ['u' => $uid]);
        $now = time();
        $hours = array_fill(0, 24, 0);
        $days = array_fill(0, 7, 0);
        $months = [];
        for ($i = 11; $i >= 0; $i--) {
            $months[date('Y-m', strtotime("-$i months", $now))] = 0;
        }
        $perDomain = [];
        $total = 0;
        $cut = $now - 370 * 86400;
        foreach ($domains as $d) {
            $name = (string)$d['name'];
            if (!preg_match('/^[a-z0-9.-]{1,190}$/i', $name)) { continue; }
            $base = self::LOG_DIR . '/' . $name . '.access.log';
            $files = [];
            if (is_file($base)) {
                $files[] = $base;
                foreach (glob($base . '.*') ?: [] as $f) { $files[] = $f; }
            }
            $domTotal = 0;
            $domMonth = [];
            foreach ($files as $f) {
                $isGz = str_ends_with($f, '.gz');
                $fh = $isGz ? @gzopen($f, 'rb') : @fopen($f, 'rb');
                if ($fh === false) { continue; }
                $buf = '';
                $maxRead = 2 * 1024 * 1024;
                $read = 0;
                while (!feof($fh) && $read < $maxRead) {
                    $chunk = $isGz ? gzread($fh, 65536) : fread($fh, 65536);
                    if ($chunk === false || $chunk === '') { break; }
                    $read += strlen($chunk);
                    $buf .= $chunk;
                    while (($pos = strpos($buf, "\n")) !== false) {
                        $line = substr($buf, 0, $pos);
                        $buf = substr($buf, $pos + 1);
                        if (!preg_match('/^\[([^\]]+)\] "([^"]*)" \d{3} (\S+)/', $line, $m)
                            && !preg_match('/\[([^\]]+)\] "([^"]*)" \d{3} (\S+)/', $line, $m)) {
                            if (!preg_match('/^(\S+) \S+ \S+ \[([^\]]+)\] "[^"]*" \d{3} (\S+)/', $line, $m)) { continue; }
                            $m = [$m[0], $m[2], '', $m[3]];
                        }
                        $ts = strtotime($m[1]);
                        if ($ts === false || $ts < $cut) { continue; }
                        $bytes = $m[3] === '-' ? 0 : (int)$m[3];
                        if ($bytes <= 0) { continue; }
                        $total += $bytes;
                        $domTotal += $bytes;
                        $mk = date('Y-m', $ts);
                        $months[$mk] = ($months[$mk] ?? 0) + $bytes;
                        $domMonth[$mk] = ($domMonth[$mk] ?? 0) + $bytes;
                        if ($ts >= $now - 24 * 3600) {
                            $idx = (int)floor(($ts - ($now - 24 * 3600)) / 3600);
                            if ($idx >= 0 && $idx < 24) { $hours[$idx] += $bytes; }
                        }
                        if ($ts >= $now - 7 * 86400) {
                            $idx = (int)floor(($ts - ($now - 7 * 86400)) / 86400);
                            if ($idx >= 0 && $idx < 7) { $days[$idx] += $bytes; }
                        }
                    }
                }
                if ($isGz) { gzclose($fh); } else { fclose($fh); }
            }
            $perDomain[] = ['domain' => $name, 'total' => $domTotal, 'month' => $domMonth];
        }
        usort($perDomain, static fn (array $a, array $b): int => $b['total'] <=> $a['total']);
        $curMonth = date('Y-m', $now);
        $prevMonth = date('Y-m', strtotime('-1 month', $now));
        return [
            'hours' => $hours, 'days' => $days, 'months' => $months,
            'domains' => $perDomain, 'total' => $total,
            'cur_month' => $curMonth, 'prev_month' => $prevMonth,
            'timezone' => date_default_timezone_get(),
        ];
    }
}
