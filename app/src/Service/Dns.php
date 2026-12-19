<?php
declare(strict_types=1);
namespace Fpanel\Service;

use Fpanel\Database\Connection;
use Fpanel\Support\Audit;

/**
 * Authoritative DNS (NSD) — the panel's Zone Editor.
 *
 * Records live in SQLite (dns_records); the zone file is regenerated from the
 * database and NSD is reloaded through a small root helper. Every write is
 * checked with nsd-checkzone before the reload, and the old file is restored
 * if the zone does not parse.
 */
final class Dns
{
    public const ZONE_DIR = '/etc/nsd/zones';
    public const HELPER   = '/usr/local/sbin/fpanel-dns';

    public static function available(): bool
    {
        return is_executable(self::HELPER) && is_dir(self::ZONE_DIR);
    }

    public static function zones(): array
    {
        return Connection::all('SELECT * FROM dns_zones ORDER BY name');
    }

    public static function records(int $zoneId): array
    {
        return Connection::all(
            'SELECT * FROM dns_records WHERE zone_id = :z ORDER BY name, type, id',
            ['z' => $zoneId]
        );
    }

    public static function ensureZone(string $name, string $ip): int
    {
        $row = Connection::one('SELECT id FROM dns_zones WHERE name = :n', ['n' => $name]);
        if ($row !== null) {
            return (int)$row['id'];
        }
        $id = Connection::insert('dns_zones', ['name' => $name, 'ip' => $ip, 'serial' => 1]);
        foreach ([
            ['@', 'A', $ip, 300],
            ['www', 'A', $ip, 300],
            ['*', 'A', $ip, 300],
            ['@', 'NS', 'ns1.' . $name, 300],
            ['@', 'NS', 'ns2.' . $name, 300],
            ['ns1', 'A', $ip, 300],
        ] as [$n, $t, $c, $ttl]) {
            Connection::insert('dns_records', ['zone_id' => $id, 'name' => $n, 'type' => $t, 'content' => $c, 'ttl' => $ttl, 'priority' => null]);
        }
        self::writeZone((int)$id);
        return $id;
    }

    /** @return array{ok:bool,error?:?string} */
    public static function addRecord(int $zoneId, string $name, string $type, string $content, int $ttl = 300, ?int $priority = null): array
    {
        $type = strtoupper(trim($type));
        $name = strtolower(trim($name));
        if ($name === '') { $name = '@'; }
        if (!in_array($type, ['A', 'AAAA', 'CNAME', 'TXT', 'MX'], true)) {
            return ['ok' => false, 'error' => 'Unsupported record type (A, AAAA, CNAME, TXT, MX).'];
        }
        if (!preg_match('/^(@|\\*|[a-z0-9_]([a-z0-9_.-]*[a-z0-9])?)$/', $name)) {
            return ['ok' => false, 'error' => 'Invalid record name. Use @ for the root or a label like www.'];
        }
        $content = trim($content);
        if ($content === '' || preg_match('/[\\n\\r;]/', $content)) {
            return ['ok' => false, 'error' => 'Invalid record content.'];
        }
        if ($type === 'A' && filter_var($content, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            return ['ok' => false, 'error' => 'An A record needs an IPv4 address.'];
        }
        if ($type === 'AAAA' && filter_var($content, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
            return ['ok' => false, 'error' => 'An AAAA record needs an IPv6 address.'];
        }
        if ($type === 'MX' && filter_var($content, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) === false) {
            return ['ok' => false, 'error' => 'An MX record needs a hostname.'];
        }
        $z = Connection::one('SELECT * FROM dns_zones WHERE id = :i', ['i' => $zoneId]);
        if ($z === null) {
            return ['ok' => false, 'error' => 'Zone not found.'];
        }
        Connection::insert('dns_records', [
            'zone_id' => $zoneId, 'name' => $name, 'type' => $type,
            'content' => $content, 'ttl' => max(60, min(86400, $ttl)), 'priority' => $priority,
        ]);
        return self::apply($zoneId);
    }

    public static function deleteRecord(int $zoneId, int $recordId): array
    {
        $rec = Connection::one('SELECT * FROM dns_records WHERE id = :i AND zone_id = :z', ['i' => $recordId, 'z' => $zoneId]);
        if ($rec === null) {
            return ['ok' => false, 'error' => 'Record not found.'];
        }
        if (in_array((string)$rec['type'], ['SOA', 'NS'], true)) {
            return ['ok' => false, 'error' => 'NS records are managed by the server and cannot be deleted here.'];
        }
        Connection::run('DELETE FROM dns_records WHERE id = :i', ['i' => $recordId]);
        return self::apply($zoneId);
    }

    /**
     * Dynamic DNS: point $host (inside one of our zones) at $ip.
     * Creates the A record if missing, updates it otherwise, then reloads NSD.
     */
    public static function setHostIp(string $host, string $ip): array
    {
        $host = strtolower(rtrim(trim($host), '.'));
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            return ['ok' => false, 'error' => 'Invalid IPv4 address.'];
        }
        $zone = null;
        foreach (self::zones() as $z) {
            $zn = strtolower((string)$z['name']);
            if ($host === $zn || str_ends_with($host, '.' . $zn)) {
                $zone = $z;
                break;
            }
        }
        if ($zone === null) {
            return ['ok' => false, 'error' => 'Host is not inside any zone managed here.'];
        }
        $zn   = (string)$zone['name'];
        $name = $host === $zn ? '@' : substr($host, 0, -strlen('.' . $zn));
        $zid  = (int)$zone['id'];
        $rec  = Connection::one(
            "SELECT id FROM dns_records WHERE zone_id = :z AND name = :n AND type = 'A'",
            ['z' => $zid, 'n' => $name]
        );
        if ($rec !== null) {
            Connection::run('UPDATE dns_records SET content = :c WHERE id = :i', ['c' => $ip, 'i' => (int)$rec['id']]);
        } else {
            Connection::insert('dns_records', ['zone_id' => $zid, 'name' => $name, 'type' => 'A', 'content' => $ip, 'ttl' => 60, 'priority' => null]);
        }
        $r = self::apply($zid);
        return $r['ok'] ? ['ok' => true, 'host' => $host, 'ip' => $ip] : $r;
    }

    /** Rebuild the zone file from the DB, check it, then ask NSD to reload. */
    private static function apply(int $zoneId): array
    {
        $zone = Connection::one('SELECT * FROM dns_zones WHERE id = :i', ['i' => $zoneId]);
        if ($zone === null) {
            return ['ok' => false, 'error' => 'Zone not found.'];
        }
        $old = self::zonePath((string)$zone['name']);
        $bak = is_file($old) ? (string)file_get_contents($old) : null;
        $serial = (int)$zone['serial'] + 1;
        Connection::run('UPDATE dns_zones SET serial = :s WHERE id = :i', ['s' => $serial, 'i' => $zoneId]);
        try {
            self::writeZone($zoneId);
        } catch (\Throwable $e) {
            Connection::run('UPDATE dns_zones SET serial = :s WHERE id = :i', ['s' => $serial - 1, 'i' => $zoneId]);
            if ($bak !== null) { @file_put_contents($old, $bak); }
            return ['ok' => false, 'error' => $e->getMessage()];
        }
        return ['ok' => true, 'error' => null];
    }

    /** Render + validate + install the zone file, then reload NSD. */
    private static function writeZone(int $zoneId): void
    {
        $zone = Connection::one('SELECT * FROM dns_zones WHERE id = :i', ['i' => $zoneId]);
        if ($zone === null) {
            throw new \RuntimeException('Zone not found.');
        }
        $name = (string)$zone['name'];
        $recs = self::records($zoneId);
        $out  = "\$TTL 300\n";
        $out .= "@ IN SOA ns1.{$name}. hostmaster.{$name}. (\n";
        $out .= "\t" . (int)$zone['serial'] . " ; serial\n\t3600 ; refresh\n\t600 ; retry\n\t86400 ; expire\n\t300 ) ; minimum\n";
        foreach ($recs as $r) {
            $prio = $r['priority'] !== null ? (int)$r['priority'] . ' ' : '';
            // Target names of NS/MX/CNAME must be absolute, otherwise BIND/NSD
            // append the zone origin and you end up with ns1.example.com.example.com.
            $content = (string)$r['content'];
            if (in_array($r['type'], ['NS', 'MX', 'CNAME'], true) && !str_ends_with($content, '.')) {
                $content .= '.';
            }
            $out .= $r['name'] . "\t" . (int)$r['ttl'] . "\tIN\t" . $r['type'] . "\t" . $prio . $content . "\n";
        }
        $path = self::zonePath($name);
        $tmp  = $path . '.new';
        if (@file_put_contents($tmp, $out) === false) {
            throw new \RuntimeException('Failed to write the zone file.');
        }
        [$rc, $msg] = self::priv([$tmp]);
        if ($rc !== 0) {
            @unlink($tmp);
            throw new \RuntimeException('Zone check failed: ' . trim($msg));
        }
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            throw new \RuntimeException('Failed to install the zone file.');
        }
        @chown($path, 'root');
        @chgrp($path, 'nsd');
        @chmod($path, 0644);
        [$rc2, $msg2] = self::priv(['reload']);
        if ($rc2 !== 0) {
            throw new \RuntimeException('NSD reload failed: ' . trim($msg2));
        }
    }

    private static function zonePath(string $name): string
    {
        return self::ZONE_DIR . '/' . $name . '.zone';
    }

    /** @return array{0:int,1:string} */
    private static function priv(array $args): array
    {
        $cmd = 'sudo -n ' . escapeshellarg(self::HELPER);
        foreach ($args as $a) {
            $cmd .= ' ' . escapeshellarg($a);
        }
        $out = [];
        exec($cmd . ' 2>&1', $out, $rc);
        return [$rc, implode(' ', $out)];
    }
}
