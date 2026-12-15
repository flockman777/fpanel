<?php
declare(strict_types=1);
namespace Fpanel\Service;

use Fpanel\Database\Connection;
use Fpanel\Support\Audit;

/**
 * PostgreSQL databases (cPanel: Databases > PostgreSQL Databases).
 * Kept OFF by default on small VPS: the admin can start the service from the
 * page; until then only a friendly message is shown. Runs SQL through the
 * `postgres` OS user via `runuser` with strict identifier validation.
 */
final class Postgres
{
    public static function serviceActive(): bool
    {
        $out = [];
        exec('systemctl is-active postgresql 2>/dev/null', $out);
        return trim(implode('', $out)) === 'active';
    }

    public static function available(): bool
    {
        return is_executable('/usr/bin/psql');
    }

    /** @return array{ok:bool,error?:?string} */
    public static function start(): array
    {
        $out = [];
        exec('sudo -n /usr/local/sbin/fpanel-pg start 2>&1', $out, $rc);
        return $rc === 0 ? ['ok' => true, 'error' => null] : ['ok' => false, 'error' => trim(implode(' ', $out))];
    }

    public static function stop(): array
    {
        $out = [];
        exec('sudo -n /usr/local/sbin/fpanel-pg stop 2>&1', $out, $rc);
        return $rc === 0 ? ['ok' => true, 'error' => null] : ['ok' => false, 'error' => trim(implode(' ', $out))];
    }

    /** @return array<int,array{name:string,owner:string,size:string}> */
    public static function listing(string $username): array
    {
        if (!self::serviceActive()) {
            return [];
        }
        $prefix = self::prefix($username);
        $sql = "SELECT datname AS name, pg_get_userbyid(datdba) AS owner, pg_size_pretty(pg_database_size(datname)) AS size
                  FROM pg_database WHERE datname LIKE '{$prefix}%' ORDER BY datname";
        $r = self::psql($sql);
        $out = [];
        foreach (array_filter(explode("\n", (string)($r['out'] ?? ''))) as $line) {
            $c = explode('|', trim($line));
            if (count($c) >= 3) { $out[] = ['name' => $c[0], 'owner' => $c[1], 'size' => $c[2]]; }
        }
        return $out;
    }

    public static function create(int $userId, string $username, string $name, string $pass): array
    {
        if (!self::serviceActive()) {
            return ['ok' => false, 'error' => 'PostgreSQL is stopped. Start it first.'];
        }
        $name = strtolower(trim($name));
        if (!preg_match('/^[a-z][a-z0-9_]{2,31}$/', $name)) {
            return ['ok' => false, 'error' => 'Database name: 3–32 chars, lowercase letters, digits, underscore.'];
        }
        if (strlen($pass) < 8) {
            return ['ok' => false, 'error' => 'Password must be at least 8 characters.'];
        }
        $db  = self::prefix($username) . $name;
        $usr = self::prefix($username) . $name;
        if (self::exists($db)) {
            return ['ok' => false, 'error' => 'That database already exists.'];
        }
        $hasRole = trim((string)(self::psql("SELECT 1 FROM pg_roles WHERE rolname='{$usr}'")['out'] ?? '')) !== '';
        if (!$hasRole) {
            $r = self::psql("CREATE ROLE {$usr} LOGIN PASSWORD '" . str_replace("'", "''", $pass) . "'");
            if (!$r['ok']) { return ['ok' => false, 'error' => $r['error']]; }
        } else {
            $r = self::psql("ALTER ROLE {$usr} WITH LOGIN PASSWORD '" . str_replace("'", "''", $pass) . "'");
            if (!$r['ok']) { return ['ok' => false, 'error' => $r['error']]; }
        }
        $r = self::psql("CREATE DATABASE {$db} OWNER {$usr}");
        if (!$r['ok']) { return ['ok' => false, 'error' => $r['error']]; }
        Connection::insert('pg_databases', ['user_id' => $userId, 'name' => $name, 'dbname' => $db, 'dbuser' => $usr]);
        Audit::log('pg.create', $userId, $username, 'pg', 0, '', 'ok', ['db' => $db]);
        return ['ok' => true, 'error' => null, 'db' => $db, 'user' => $usr];
    }

    public static function delete(int $userId, int $dbId): array
    {
        $row = Connection::one('SELECT * FROM pg_databases WHERE id = :i AND user_id = :u', ['i' => $dbId, 'u' => $userId]);
        if ($row === null) {
            return ['ok' => false, 'error' => 'Database not found.'];
        }
        $db = (string)$row['dbname'];
        $usr = (string)$row['dbuser'];
        if (!preg_match('/^[a-z0-9_]+$/', $db) || !preg_match('/^[a-z0-9_]+$/', $usr)) {
            return ['ok' => false, 'error' => 'Invalid stored name.'];
        }
        self::psql("DROP DATABASE IF EXISTS {$db}");
        self::psql("DROP ROLE IF EXISTS {$usr}");
        Connection::run('DELETE FROM pg_databases WHERE id = :i', ['i' => $dbId]);
        return ['ok' => true, 'error' => null];
    }

    private static function prefix(string $username): string
    {
        $u = strtolower(preg_replace('/[^a-z0-9]/i', '', $username) ?? 'user');
        return substr($u, 0, 16) . '_';
    }

    private static function exists(string $db): bool
    {
        $r = self::psql("SELECT 1 FROM pg_database WHERE datname='{$db}'");
        return trim((string)($r['out'] ?? '')) !== '';
    }

    /** @return array{ok:bool,out?:string,error?:?string} */
    private static function psql(string $sql): array
    {
        $cmd = 'sudo -n /usr/local/sbin/fpanel-pg sql ' . escapeshellarg($sql) . ' 2>&1';
        $out = [];
        exec($cmd, $out, $rc);
        $txt = trim(implode("\n", $out));
        return $rc === 0 ? ['ok' => true, 'out' => $txt, 'error' => null] : ['ok' => false, 'error' => $txt];
    }
}
