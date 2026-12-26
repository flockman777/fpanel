<?php
declare(strict_types=1);
namespace Fpanel\Service;

use Fpanel\Database\Connection;
use Fpanel\Support\Audit;

/** Remote MySQL access (cPanel: Databases > Remote Database Access). */
final class RemoteDb
{
    private const HELPER = '/usr/local/sbin/fpanel-dbremote';

    public static function available(): bool
    {
        return is_executable(self::HELPER);
    }

    public static function enabled(): bool
    {
        if (!self::available()) {
            return false;
        }
        $out = [];
        exec('sudo -n ' . escapeshellarg(self::HELPER) . ' status 2>&1', $out);
        return str_contains(implode(' ', $out), '0.0.0.0');
    }

    public static function set(bool $on): array
    {
        $out = [];
        exec('sudo -n ' . escapeshellarg(self::HELPER) . ' ' . ($on ? 'enable' : 'disable') . ' 2>&1', $out, $rc);
        return $rc === 0 ? ['ok' => true, 'error' => null] : ['ok' => false, 'error' => trim(implode(' ', $out)) ?: 'Could not change remote access.'];
    }

    public static function hosts(int $userId): array
    {
        try {
            return Connection::all(
                'SELECT id, host, comment, created_at FROM remote_db_hosts WHERE user_id = :u ORDER BY host',
                ['u' => $userId]
            );
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** @return array{ok:bool,error?:?string} */
    public static function addAccessHost(int $userId, string $username, string $host, string $comment = ''): array
    {
        $host = trim($host);
        if (!preg_match('/^[a-zA-Z0-9._%:-]{1,64}$/', $host)) {
            return ['ok' => false, 'error' => 'Host must be an IP address, hostname, or % wildcard (max 64 characters).'];
        }
        if (in_array(strtolower($host), ['localhost', '127.0.0.1', '::1'], true)) {
            return ['ok' => false, 'error' => 'Localhost already has access; enter a remote IP, hostname or %.'];
        }
        $comment = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $comment) ?? '');
        if (strlen($comment) > 255) {
            $comment = substr($comment, 0, 255);
        }
        if ((int)Connection::value('SELECT COUNT(*) FROM remote_db_hosts WHERE user_id = :u AND host = :h',
                ['u' => $userId, 'h' => $host]) > 0) {
            return ['ok' => false, 'error' => 'That access host already exists.'];
        }
        $wasEnabled = self::enabled();
        if (!self::enabled()) {
            $set = self::set(true);
            if (!$set['ok']) {
                return ['ok' => false, 'error' => 'Could not enable remote MySQL: ' . (string)$set['error']];
            }
        }
        try {
            Connection::insert('remote_db_hosts', ['user_id' => $userId, 'host' => $host, 'comment' => $comment]);
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => 'Could not save the access host: ' . $e->getMessage()];
        }
        // Replicate every database user of this account at the allowed host with
        // the same password hash, then apply that database's privileges.
        $rows = Connection::all(
            'SELECT u.name, u.host AS uhost, u.privileges, d.name AS db
               FROM db_users u JOIN databases d ON d.id = u.database_id
               JOIN users us ON us.id = d.user_id WHERE us.id = :u',
            ['u' => $userId]
        );
        $cloned = [];
        $grants = 0;
        foreach ($rows as $r) {
            $physUser = MariaDb::physUser($username, (string)$r['name']);
            if (!isset($cloned[$physUser])) {
                $c = MariaDb::helper(['clone-host', $physUser, (string)($r['uhost'] ?: 'localhost'), $host]);
                if (!$c['ok']) {
                    continue;
                }
                $cloned[$physUser] = true;
            }
            $privs = trim((string)$r['privileges']);
            if ($privs !== '') {
                $g = MariaDb::helper(['grant', $physUser, $host, MariaDb::physDb($username, (string)$r['db']), $privs]);
                if ($g['ok']) {
                    $grants++;
                }
            }
        }
        Audit::log('db.remote_add', $userId, $username, 'remote_db', $host, '', 'ok', ['comment' => $comment]);
        return ['ok' => true, 'error' => null, 'grants' => $grants];
    }

    /** @return array{ok:bool,error?:?string} */
    public static function updateComment(int $userId, int $hostId, string $comment): array
    {
        $row = Connection::one('SELECT * FROM remote_db_hosts WHERE id = :i AND user_id = :u', ['i' => $hostId, 'u' => $userId]);
        if ($row === null) {
            return ['ok' => false, 'error' => 'Access host not found.'];
        }
        $comment = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $comment) ?? '');
        if (strlen($comment) > 255) {
            $comment = substr($comment, 0, 255);
        }
        Connection::run('UPDATE remote_db_hosts SET comment = :c WHERE id = :i', ['c' => $comment, 'i' => $hostId]);
        return ['ok' => true, 'error' => null];
    }

    /** @return array{ok:bool,error?:?string} */
    public static function removeAccessHost(int $userId, string $username, int $hostId): array
    {
        $row = Connection::one('SELECT * FROM remote_db_hosts WHERE id = :i AND user_id = :u', ['i' => $hostId, 'u' => $userId]);
        if ($row === null) {
            return ['ok' => false, 'error' => 'Access host not found.'];
        }
        $host = (string)$row['host'];
        $rows = Connection::all(
            'SELECT u.name, u.host AS uhost FROM db_users u JOIN databases d ON d.id = u.database_id
              WHERE d.user_id = :u',
            ['u' => $userId]
        );
        $dropped = [];
        foreach ($rows as $r) {
            $phys = MariaDb::physUser($username, (string)$r['name']);
            if (isset($dropped[$phys])) { continue; }
            MariaDb::helper(['drop-user', $phys, $host]);
            $dropped[$phys] = true;
        }
        Connection::run('DELETE FROM remote_db_hosts WHERE id = :i', ['i' => $hostId]);
        if ((int)Connection::value('SELECT COUNT(*) FROM remote_db_hosts WHERE user_id = :u', ['u' => $userId]) === 0) {
            self::set(false);
        }
        Audit::log('db.remote_remove', $userId, $username, 'remote_db', $host, '', 'ok', []);
        return ['ok' => true, 'error' => null];
    }

    /** Legacy per-database-user remote grant (kept for API compatibility). */
    public static function addHost(string $username, int $dbUserId, string $host): array
    {
        $row = Connection::one(
            'SELECT u.id, u.name AS uname, u.host, u.privileges, d.name AS db, d.user_id
               FROM db_users u JOIN databases d ON d.id = u.database_id
              WHERE u.id = :i AND d.user_id = (SELECT id FROM users WHERE username = :u)',
            ['i' => $dbUserId, 'u' => $username]
        );
        if ($row === null) {
            return ['ok' => false, 'error' => 'Database user not found.'];
        }
        $host = trim($host);
        if (!preg_match('/^[a-z0-9._%-]{1,64}$/', $host)) {
            return ['ok' => false, 'error' => 'Host must be an IP, hostname or % (max 64 chars).'];
        }
        if ($host === 'localhost') {
            return ['ok' => false, 'error' => 'Use a remote host (IP, hostname or %), not localhost.'];
        }
        $physUser = MariaDb::physUser($username, (string)$row['uname']);
        $physDb   = MariaDb::physDb($username, (string)$row['db']);
        $pass = bin2hex(random_bytes(9)) . 'Aa9';
        $r = MariaDb::helper(['create-user', $physUser, $host], $pass);
        if (!$r['ok']) {
            return ['ok' => false, 'error' => 'Create user failed: ' . (string)$r['error']];
        }
        $r = MariaDb::helper(['grant', $physUser, $host, $physDb, (string)$row['privileges']]);
        if (!$r['ok']) {
            return ['ok' => false, 'error' => 'Grant failed: ' . (string)$r['error']];
        }
        return ['ok' => true, 'error' => null, 'user' => $physUser, 'pass' => $pass, 'host' => $host, 'db' => $physDb];
    }
}
