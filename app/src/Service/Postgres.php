<?php
declare(strict_types=1);
namespace Fpanel\Service;

use Fpanel\Database\Connection;
use Fpanel\Support\Audit;

/**
 * PostgreSQL Manager — databases, users, privileges and SQL queries scoped to
 * the panel account. The service stays OFF by default on small VPS; the admin
 * starts it from the page. All SQL runs through /usr/local/sbin/fpanel-pg,
 * which validates every identifier; user SQL runs as the database owner role.
 */
final class Postgres
{
    private const HELPER = '/usr/local/sbin/fpanel-pg';

    public static function serviceActive(): bool
    {
        $out = [];
        exec('systemctl is-active postgresql 2>/dev/null', $out);
        return trim(implode('', $out)) === 'active';
    }

    public static function available(): bool
    {
        return is_executable('/usr/bin/psql') && is_executable(self::HELPER);
    }

    /** @return array{ok:bool,error?:?string} */
    public static function start(): array
    {
        $out = [];
        exec('sudo -n ' . escapeshellarg(self::HELPER) . ' start 2>&1', $out, $rc);
        return $rc === 0 ? ['ok' => true, 'error' => null] : ['ok' => false, 'error' => trim(implode(' ', $out))];
    }

    /** @return array{ok:bool,error?:?string} */
    public static function stop(): array
    {
        $out = [];
        exec('sudo -n ' . escapeshellarg(self::HELPER) . ' stop 2>&1', $out, $rc);
        return $rc === 0 ? ['ok' => true, 'error' => null] : ['ok' => false, 'error' => trim(implode(' ', $out))];
    }

    public static function serverVersion(): string
    {
        if (!self::serviceActive()) {
            return '';
        }
        $r = self::helper(['info']);
        if (!$r['ok']) {
            return '';
        }
        // server_version looks like "16.16 (Ubuntu ...)" — keep the numeric part.
        $v = trim((string)$r['out']);
        if (preg_match('/^([0-9]+(?:\.[0-9]+)*)/', $v, $m)) {
            return $m[1];
        }
        return $v;
    }

    public static function prefix(string $username): string
    {
        $u = strtolower(preg_replace('/[^a-z0-9]/i', '', $username) ?? 'user');
        return substr($u, 0, 16) . '_';
    }

    /** @return array<int,array{name:string,owner:string,size:string}> */
    public static function listing(string $username): array
    {
        if (!self::serviceActive()) {
            return [];
        }
        $r = self::helper(['dbs', self::prefix($username)]);
        if (!$r['ok']) {
            return [];
        }
        $out = [];
        foreach (array_filter(explode("\n", (string)$r['out'])) as $line) {
            $c = explode('|', trim($line));
            if (count($c) >= 3) {
                $out[] = ['name' => $c[0], 'owner' => $c[1], 'size' => $c[2]];
            }
        }
        return $out;
    }

    /** @return array<int,array{name:string,login:bool,owned:int}> */
    public static function roles(string $username): array
    {
        if (!self::serviceActive()) {
            return [];
        }
        $r = self::helper(['users', self::prefix($username)]);
        if (!$r['ok']) {
            return [];
        }
        $out = [];
        foreach (array_filter(explode("\n", (string)$r['out'])) as $line) {
            $c = explode('|', trim($line));
            if (count($c) >= 3) {
                $out[] = ['name' => $c[0], 'login' => $c[1] === 't', 'owned' => (int)$c[2]];
            }
        }
        return $out;
    }

    /** @return array<int,array{db:string,role:string,priv:string}> */
    public static function grants(string $username): array
    {
        if (!self::serviceActive()) {
            return [];
        }
        $r = self::helper(['grants', self::prefix($username)]);
        if (!$r['ok']) {
            return [];
        }
        $out = [];
        foreach (array_filter(explode("\n", (string)$r['out'])) as $line) {
            $c = explode('|', trim($line));
            if (count($c) >= 3) {
                $out[] = ['db' => $c[0], 'role' => $c[1], 'priv' => $c[2]];
            }
        }
        return $out;
    }

    /** @return array{ok:bool,error:?string,db?:string,user?:string} */
    public static function create(int $userId, string $username, string $name, string $pass): array
    {
        if (!self::serviceActive()) {
            return ['ok' => false, 'error' => 'PostgreSQL is stopped. Start it first.'];
        }
        $name = strtolower(trim($name));
        if (!preg_match('/^[a-z][a-z0-9_]{2,31}$/', $name)) {
            return ['ok' => false, 'error' => 'Database name: 3–32 chars, lowercase letters, digits, underscore.'];
        }
        if (!self::passOk($pass)) {
            return ['ok' => false, 'error' => self::passRule()];
        }
        $db  = self::prefix($username) . $name;
        $usr = self::prefix($username) . $name;
        if (!preg_match('/^[a-z][a-z0-9_]{0,62}$/', $db) || !preg_match('/^[a-z][a-z0-9_]{0,62}$/', $usr)) {
            return ['ok' => false, 'error' => 'The resulting database name is too long. Use a shorter name.'];
        }
        $r = self::helper(['create-db', $db, $usr, $pass]);
        if (!$r['ok']) {
            return ['ok' => false, 'error' => self::err($r['out'])];
        }
        Connection::insert('pg_databases', ['user_id' => $userId, 'name' => $name, 'dbname' => $db, 'dbuser' => $usr]);
        Audit::log('pg.create', $userId, $username, 'pg', 0, '', 'ok', ['db' => $db]);
        return ['ok' => true, 'error' => null, 'db' => $db, 'user' => $usr];
    }

    /** @return array{ok:bool,error:?string} */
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
        self::helper(['drop-db', $db]);
        self::helper(['drop-user', $usr]);
        Connection::run('DELETE FROM pg_databases WHERE id = :i', ['i' => $dbId]);
        return ['ok' => true, 'error' => null];
    }

    /** @return array{ok:bool,error:?string,role?:string} */
    public static function createUser(int $userId, string $username, string $name, string $pass): array
    {
        if (!self::serviceActive()) {
            return ['ok' => false, 'error' => 'PostgreSQL is stopped. Start it first.'];
        }
        $name = strtolower(trim($name));
        if (!preg_match('/^[a-z][a-z0-9_]{1,31}$/', $name)) {
            return ['ok' => false, 'error' => 'User name: 2–32 chars, lowercase letters, digits, underscore.'];
        }
        if (!self::passOk($pass)) {
            return ['ok' => false, 'error' => self::passRule()];
        }
        $role = self::prefix($username) . $name;
        if (!preg_match('/^[a-z][a-z0-9_]{0,62}$/', $role)) {
            return ['ok' => false, 'error' => 'The resulting user name is too long. Use a shorter name.'];
        }
        $r = self::helper(['create-user', $role, $pass]);
        if (!$r['ok']) {
            return ['ok' => false, 'error' => self::err($r['out'])];
        }
        Audit::log('pg.user.create', $userId, $username, 'pg_role', $role, '', 'ok', []);
        return ['ok' => true, 'error' => null, 'role' => $role];
    }

    /** @return array{ok:bool,error:?string} */
    public static function setPassword(int $userId, string $username, string $role, string $pass): array
    {
        if (!self::ownedRole($username, $role)) {
            return ['ok' => false, 'error' => 'Role not found in this account.'];
        }
        if (!self::passOk($pass)) {
            return ['ok' => false, 'error' => self::passRule()];
        }
        $r = self::helper(['set-password', $role, $pass]);
        if (!$r['ok']) {
            return ['ok' => false, 'error' => self::err($r['out'])];
        }
        Audit::log('pg.user.password', $userId, $username, 'pg_role', $role, '', 'ok', []);
        return ['ok' => true, 'error' => null];
    }

    /** @return array{ok:bool,error:?string} */
    public static function dropUser(int $userId, string $username, string $role): array
    {
        if (!self::ownedRole($username, $role)) {
            return ['ok' => false, 'error' => 'Role not found in this account.'];
        }
        $r = self::helper(['drop-user', $role]);
        if (!$r['ok']) {
            return ['ok' => false, 'error' => self::err($r['out'])];
        }
        Audit::log('pg.user.drop', $userId, $username, 'pg_role', $role, '', 'ok', []);
        return ['ok' => true, 'error' => null];
    }

    /** @return array{ok:bool,error:?string} */
    public static function privilege(int $userId, string $username, bool $grant, int $dbId, string $role, string $priv): array
    {
        if (!self::serviceActive()) {
            return ['ok' => false, 'error' => 'PostgreSQL is stopped. Start it first.'];
        }
        $row = Connection::one('SELECT * FROM pg_databases WHERE id = :i AND user_id = :u', ['i' => $dbId, 'u' => $userId]);
        if ($row === null) {
            return ['ok' => false, 'error' => 'Database not found.'];
        }
        if (!self::ownedRole($username, $role)) {
            return ['ok' => false, 'error' => 'Role not found in this account.'];
        }
        $priv = strtoupper(trim($priv));
        if (!in_array($priv, ['CONNECT', 'CREATE', 'TEMP', 'ALL'], true)) {
            return ['ok' => false, 'error' => 'Unknown privilege.'];
        }
        $r = self::helper([$grant ? 'grant' : 'revoke', (string)$row['dbname'], $role, $priv]);
        if (!$r['ok']) {
            return ['ok' => false, 'error' => self::err($r['out'])];
        }
        Audit::log('pg.privilege', $userId, $username, 'pg', $row['dbname'], '', 'ok', ['grant' => $grant, 'role' => $role, 'priv' => $priv]);
        return ['ok' => true, 'error' => null];
    }

    /** Re-apply every stored explicit grant (Synchronize Grants button). */
    public static function synchronizeGrants(string $username): array
    {
        if (!self::serviceActive()) {
            return ['ok' => false, 'error' => 'PostgreSQL is stopped. Start it first.'];
        }
        $count = 0;
        foreach (self::grants($username) as $g) {
            if (($g['role'] ?? '') === 'PUBLIC') { continue; }
            $r = self::helper(['grant', (string)$g['db'], (string)$g['role'], (string)$g['priv']]);
            if ($r['ok']) { $count++; }
        }
        return ['ok' => true, 'error' => null, 'count' => $count];
    }

    /**
     * Run one SQL statement from the browser as the selected database owner.
     * @return array{ok:bool,out:string,error:?string}
     */
    public static function query(int $userId, string $username, int $dbId, string $sql): array
    {
        if (!self::serviceActive()) {
            return ['ok' => false, 'out' => '', 'error' => 'PostgreSQL is stopped. Start it first.'];
        }
        $row = Connection::one('SELECT * FROM pg_databases WHERE id = :i AND user_id = :u', ['i' => $dbId, 'u' => $userId]);
        if ($row === null) {
            return ['ok' => false, 'out' => '', 'error' => 'Database not found.'];
        }
        $sql = trim($sql);
        if ($sql === '') {
            return ['ok' => false, 'out' => '', 'error' => 'Write a query first.'];
        }
        if (strlen($sql) > 8000) {
            return ['ok' => false, 'out' => '', 'error' => 'Query is too long (maximum 8,000 characters).'];
        }
        $r = self::helper(['query', (string)$row['dbname'], (string)$row['dbuser'], $sql]);
        Audit::log('pg.query', $userId, $username, 'pg', $row['dbname'], '', $r['ok'] ? 'ok' : 'error', ['len' => strlen($sql)]);
        if (!$r['ok']) {
            return ['ok' => false, 'out' => '', 'error' => self::err($r['out'])];
        }
        $out = (string)$r['out'];
        if (strlen($out) > 200000) {
            $out = substr($out, 0, 200000) . "\n… (output truncated)";
        }
        return ['ok' => true, 'out' => trim($out, "\n"), 'error' => null];
    }

    /** @return array{ok:bool,out:string} */
    private static function helper(array $args): array
    {
        $cmd = 'sudo -n ' . escapeshellarg(self::HELPER);
        foreach ($args as $a) {
            $cmd .= ' ' . escapeshellarg((string)$a);
        }
        $cmd .= ' 2>&1';
        $out = [];
        exec($cmd, $out, $rc);
        return ['ok' => $rc === 0, 'out' => trim(implode("\n", $out))];
    }

    private static function ownedRole(string $username, string $role): bool
    {
        $prefix = self::prefix($username);
        if (!str_starts_with($role, $prefix) || !preg_match('/^[a-z][a-z0-9_]{0,62}$/', $role)) {
            return false;
        }
        // The role must really exist under this account's prefix.
        foreach (self::roles($username) as $r) {
            if ($r['name'] === $role) {
                return true;
            }
        }
        return false;
    }

    private static function passOk(string $pass): bool
    {
        return (bool)preg_match('/^[A-Za-z0-9._@#%+=:-]{8,128}$/', $pass);
    }

    private static function passRule(): string
    {
        return 'Password: 8–128 characters using letters, digits and . _ @ # % + = : -';
    }

    private static function err(string $out): string
    {
        // Strip psql's generic "ERROR:" prefix noise only where helpful, keep detail.
        $first = trim(strtok($out, "\n") ?: $out);
        return $first !== '' ? $first : 'PostgreSQL command failed.';
    }
}
