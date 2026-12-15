<?php
declare(strict_types=1);
namespace Fpanel\Service;

use Fpanel\Database\Connection;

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
        return $rc === 0 ? ['ok' => true, 'error' => null] : ['ok' => false, 'error' => trim(implode(' ', $out))];
    }

    /** Grant a DB user access from a specific host with a fresh password. */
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
