<?php
declare(strict_types=1);
namespace Fpanel\Service;

use Fpanel\Database\Connection;
use Fpanel\Support\Audit;

/**
 * MySQL/MariaDB database & user management.
 *
 * PHP never talks to MariaDB directly as root. All operations go through
 * the root helper /usr/local/sbin/fpanel-dbadmin (see sudoers), which
 * validates its own arguments. That way the MariaDB root credentials cannot
 * leak through a config file, the source, or a SQLite dump.
 *
 * Tenant isolation: physical names always start with the username, so a user
 * can never collide with or read another user's database.
 */
final class MariaDb
{
    private const HELPER  = '/usr/local/sbin/fpanel-dbadmin';
    private const HOST    = 'localhost';
    private const CHARSET = 'utf8mb4';
    private const COLLATION = 'utf8mb4_unicode_ci';
    private const KEYFILE = '/etc/fpanel/app-key';

    /** Default privileges for a database user (enough for WordPress etc.). */
    public const PRIVS = 'SELECT,INSERT,UPDATE,DELETE,CREATE,DROP,ALTER,INDEX,'
                      . 'REFERENCES,CREATE TEMPORARY TABLES,LOCK TABLES';

    /** The full list offered by cPanel's Manage User Privileges screen. */
    public const PRIVS_ALL = 'SELECT,INSERT,UPDATE,DELETE,CREATE,DROP,ALTER,INDEX,'
        . 'REFERENCES,CREATE TEMPORARY TABLES,LOCK TABLES,CREATE VIEW,SHOW VIEW,'
        . 'TRIGGER,EVENT,EXECUTE,ALTER ROUTINE,CREATE ROUTINE';
    public const PRIV_LIST = [
        'ALTER', 'ALTER ROUTINE', 'CREATE', 'CREATE ROUTINE', 'CREATE TEMPORARY TABLES',
        'CREATE VIEW', 'DELETE', 'DROP', 'EVENT', 'EXECUTE', 'INDEX', 'INSERT',
        'LOCK TABLES', 'REFERENCES', 'SELECT', 'SHOW VIEW', 'TRIGGER', 'UPDATE',
    ];

    /** Options the user may pick in the form (ALL PRIVILEGES excluded). */
    public const PRIV_CHOICES = [
        'READ ONLY'  => 'SELECT',
        'READ WRITE' => 'SELECT,INSERT,UPDATE,DELETE',
        'STANDARD'   => self::PRIVS,
        'ALL'        => self::PRIVS_ALL,
    ];

    // ---------------------------------------------------------------- helper

    /**
     * Run the root helper.
     *
     * Passwords go through STDIN, not argv: argv can be read by other
     * processes on this machine through `ps`.
     */
    public static function helper(array $args, ?string $stdin = null): array
    {
        if (!is_executable(self::HELPER)) {
            return ['ok' => false, 'error' => 'The MariaDB helper is not installed on the server.'];
        }
        $cmd = array_merge(['sudo', '-n', self::HELPER], $args);
        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $pipes = [];
        $proc  = @proc_open($cmd, $descriptors, $pipes);
        if (!is_resource($proc)) {
            return ['ok' => false, 'error' => 'Failed to run the MariaDB helper.'];
        }
        if ($stdin !== null) {
            fwrite($pipes[0], $stdin . "\n");
        }
        fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);

        $out = trim((string)$out);
        $err = trim((string)$err);
        if ($code !== 0) {
            // The helper prefixes messages meant for the user with "ERR: ".
            $msg = $err !== '' ? $err : 'The MariaDB operation failed.';
            $msg = preg_replace('/^ERR:\s*/', '', $msg) ?: $msg;
            // Drop driver noise so the message to the user stays concise.
            $msg = preg_replace('/^(ERROR \d+ \(\w+\):.*)$/m', '', $msg) ?: $msg;
            return ['ok' => false, 'error' => trim($msg) ?: 'The MariaDB operation failed.'];
        }
        return ['ok' => true, 'error' => null, 'out' => $out];
    }

    // ------------------------------------------------------------- encryption

    /**
     * Encryption key for stored database user passwords.
     *
     * A DB password cannot be stored as a hash: PHP/WordPress need the plain
     * text password to connect. So it is encrypted (sodium secretbox), not
     * hashed. Otherwise the user could never use their database.
     */
    private static function key(): ?string
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache !== '' ? $cache : null;
        }
        if (!is_readable(self::KEYFILE)) {
            $cache = '';
            return null;
        }
        $raw = trim((string)@file_get_contents(self::KEYFILE));
        $key = $raw !== '' ? (string)base64_decode($raw, true) : false;
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            $cache = '';
            return null;
        }
        return $cache = $key;
    }

    private static function encrypt(string $plain): ?string
    {
        $key = self::key();
        if ($key === null) {
            return null;
        }
        // The nonce must be random per encryption and stored with the ciphertext.
        // The same nonce with the same message leaks the contents.
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, $key));
    }

    private static function decrypt(string $blob): ?string
    {
        $key = self::key();
        if ($key === null) {
            return null;
        }
        $raw = base64_decode($blob, true);
        $min = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES;
        if ($raw === false || strlen($raw) < $min) {
            return null;
        }
        $nonce   = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $payload = substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plain   = sodium_crypto_secretbox_open($payload, $nonce, $key);
        return $plain === false ? null : $plain;
    }

    // ------------------------------------------------------------------ name

    /** Physical database name: <username>_<db>, cut to 32 chars (MySQL limit). */
    public static function physDb(string $username, string $name): string
    {
        $n = $username . '_' . $name;
        return strlen($n) > 32 ? substr($n, 0, 32) : $n;
    }

    /** Physical user name: <username>_<dbuser>, cut to 16 chars (MySQL limit). */
    public static function physUser(string $username, string $name): string
    {
        $n = $username . '_' . $name;
        return strlen($n) > 16 ? substr($n, 0, 16) : $n;
    }

    /** Logical name shown to the user (without the tenant prefix). */
    public static function shortName(string $phys, string $username): string
    {
        $prefix = $username . '_';
        return str_starts_with($phys, $prefix) ? substr($phys, strlen($prefix)) : $phys;
    }

    // ----------------------------------------------------------------- kuota

    public static function quota(string $username): array
    {
        $row = Connection::one(
            'SELECT p.max_databases, p.max_db_users FROM users u
               LEFT JOIN packages p ON p.id = u.package_id WHERE u.username = :u',
            ['u' => $username]
        );
        $uid = (int)Connection::value('SELECT id FROM users WHERE username = :u', ['u' => $username]);
        return [
            'user_id' => $uid,
            'max_db'    => (int)($row['max_databases'] ?? 0),
            'max_users' => (int)($row['max_db_users']  ?? 0),
            'used_db'   => (int)Connection::value(
                'SELECT COUNT(*) FROM databases WHERE user_id = :u', ['u' => $uid]),
            'used_users' => (int)Connection::value(
                'SELECT COUNT(*) FROM db_users WHERE database_id IN
                   (SELECT id FROM databases WHERE user_id = :u)', ['u' => $uid]),
        ];
    }

    // ------------------------------------------------------------------ create

    /**
     * Create one database + one MySQL user in a single action.
     *
     * Order matters: the MariaDB objects are created FIRST, then recorded in
     * SQLite. If the recording fails, the created objects are dropped
     * (rollback) so no orphan database is left unseen by the panel.
     */
    public static function create(string $username, string $dbName, string $userName, string $privKey = 'STANDARD'): array
    {
        if (($e = Validator::username($username)) !== null) {
            return ['ok' => false, 'error' => $e];
        }
        // Deliberately NOT strtolower(): silently turning "Toko" into "toko"
        // makes the user think they created a different database. Better to
        // reject it with a clear message, consistent with the HTML form pattern.
        $dbName = trim($dbName);
        if (($e = Validator::dbName($dbName)) !== null) {
            return ['ok' => false, 'error' => $e];
        }
        if (($e = self::reservedName($dbName)) !== null) {
            return ['ok' => false, 'error' => $e];
        }
        $userName = trim($userName);
        if (($e = self::validDbUserName($userName)) !== null) {
            return ['ok' => false, 'error' => $e];
        }
        $privs = self::PRIV_CHOICES[$privKey] ?? null;
        if ($privs === null) {
            return ['ok' => false, 'error' => 'Unknown privilege level.'];
        }

        $q = self::quota($username);
        if ($q['user_id'] === 0) {
            return ['ok' => false, 'error' => 'User not found.'];
        }
        if ($q['max_db'] > 0 && $q['used_db'] >= $q['max_db']) {
            return ['ok' => false, 'error' => "Database quota is full ({$q['used_db']}/{$q['max_db']})."];
        }
        if ($q['max_users'] > 0 && $q['used_users'] >= $q['max_users']) {
            return ['ok' => false, 'error' => "Database user quota is full ({$q['used_users']}/{$q['max_users']})."];
        }

        // The logical name must be unique per user; the physical name is certainly
        // unique because it starts with the username.
        $dup = Connection::value(
            'SELECT COUNT(*) FROM databases WHERE user_id = :u AND name = :n',
            ['u' => $q['user_id'], 'n' => $dbName]);
        if ((int)$dup > 0) {
            return ['ok' => false, 'error' => "Database {$dbName} already exists."];
        }

        $physDb   = self::physDb($username, $dbName);
        $physUser = self::physUser($username, $userName);
        $password = self::randomPassword();

        $r = self::helper(['create-db', $physDb, self::CHARSET, self::COLLATION]);
        if (!$r['ok']) {
            return $r;
        }
        $r = self::helper(['create-user', $physUser, self::HOST], $password);
        if (!$r['ok']) {
            self::helper(['drop-db', $physDb]);   // do not leave a database without a user
            return $r;
        }
        $r = self::helper(['grant', $physUser, self::HOST, $physDb, $privs]);
        if (!$r['ok']) {
            self::helper(['drop-user', $physUser, self::HOST]);
            self::helper(['drop-db', $physDb]);
            return $r;
        }

        $enc = self::encrypt($password);
        if ($enc === null) {
            // No app-key: do not store a password that can never be opened
            // again. Roll everything back.
            self::helper(['drop-user', $physUser, self::HOST]);
            self::helper(['drop-db', $physDb]);
            return ['ok' => false, 'error' => 'App key unavailable; the password cannot be stored safely.'];
        }

        try {
            $dbId = Connection::insert('databases', [
                'user_id'   => $q['user_id'],
                'name'      => $dbName,
                'quota_mb'  => 0,          // 0 = no explicit limit
                'used_mb'   => 0,
                'charset'   => self::CHARSET,
            ]);
            Connection::insert('db_users', [
                'database_id'   => $dbId,
                'name'          => $userName,
                'password_hash' => $enc,      // sodium ciphertext, not a hash
                'host'          => self::HOST,
                'privileges'    => $privs,
            ]);
        } catch (\Throwable $e) {
            self::helper(['drop-user', $physUser, self::HOST]);
            self::helper(['drop-db', $physDb]);
            return ['ok' => false, 'error' => 'Failed to save the database: ' . $e->getMessage()];
        }

        return ['ok' => true, 'error' => null, 'db_id' => $dbId,
                'db' => $dbName, 'user' => $userName, 'password' => $password];
    }

    // ------------------------------------------------------------------ delete

    /** Delete a database + every MySQL user attached to it. */
    public static function delete(string $username, int $dbId): array
    {
        $row = self::owned($username, $dbId);
        if ($row === null) {
            return ['ok' => false, 'error' => 'Database not found.'];
        }
        $physDb   = self::physDb($username, (string)$row['name']);
        $dbUserId = (int)$row['id'];

        // MySQL users must be removed first: if the database is dropped while its
        // grants still exist, MariaDB leaves the grant orphaned.
        $users = Connection::all('SELECT name, host FROM db_users WHERE database_id = :d',
            ['d' => $dbUserId]);
        foreach ($users as $u) {
            self::helper(['drop-user', self::physUser($username, (string)$u['name']),
                (string)($u['host'] ?: self::HOST)]);
        }

        $r = self::helper(['drop-db', $physDb]);
        if (!$r['ok']) {
            return $r;
        }
        Connection::run('DELETE FROM db_users WHERE database_id = :d', ['d' => $dbUserId]);
        Connection::run('DELETE FROM databases WHERE id = :i', ['i' => $dbUserId]);
        return ['ok' => true, 'error' => null];
    }

    // ------------------------------------------------------------------ user

    /** Create an empty database (without a user), like cPanel's Create New Database. */
    public static function createDatabaseOnly(string $username, string $dbName): array
    {
        if (($e = Validator::username($username)) !== null) {
            return ['ok' => false, 'error' => $e];
        }
        $dbName = trim($dbName);
        if (($e = Validator::dbName($dbName)) !== null) {
            return ['ok' => false, 'error' => $e];
        }
        if (($e = self::reservedName($dbName)) !== null) {
            return ['ok' => false, 'error' => $e];
        }
        $q = self::quota($username);
        if ($q['user_id'] === 0) {
            return ['ok' => false, 'error' => 'User not found.'];
        }
        if ($q['max_db'] > 0 && $q['used_db'] >= $q['max_db']) {
            return ['ok' => false, 'error' => "Database quota is full ({$q['used_db']}/{$q['max_db']})."];
        }
        $dup = Connection::value('SELECT COUNT(*) FROM databases WHERE user_id = :u AND name = :n',
            ['u' => $q['user_id'], 'n' => $dbName]);
        if ((int)$dup > 0) {
            return ['ok' => false, 'error' => "Database {$dbName} already exists."];
        }
        $physDb = self::physDb($username, $dbName);
        $r = self::helper(['create-db', $physDb, self::CHARSET, self::COLLATION]);
        if (!$r['ok']) {
            return $r;
        }
        try {
            $id = Connection::insert('databases', [
                'user_id' => $q['user_id'], 'name' => $dbName, 'quota_mb' => 0,
                'used_mb' => 0, 'charset' => self::CHARSET,
            ]);
        } catch (\Throwable $e) {
            self::helper(['drop-db', $physDb]);
            return ['ok' => false, 'error' => 'Failed to save the database: ' . $e->getMessage()];
        }
        return ['ok' => true, 'error' => null, 'db_id' => $id, 'db' => $dbName];
    }

    /** Check or repair all tables in a database. */
    public static function maintenance(string $username, int $dbId, bool $repair = false): array
    {
        $row = self::owned($username, $dbId);
        if ($row === null) {
            return ['ok' => false, 'error' => 'Database not found.'];
        }
        $phys = self::physDb($username, (string)$row['name']);
        $r = self::helper([$repair ? 'repair-db' : 'check-db', $phys]);
        if (!$r['ok']) {
            return ['ok' => false, 'error' => $r['error']];
        }
        return ['ok' => true, 'error' => null, 'output' => (string)($r['out'] ?? '')];
    }

    /** Rename a database (moves all tables to the new physical name). */
    public static function renameDatabase(string $username, int $dbId, string $newName): array
    {
        $row = self::owned($username, $dbId);
        if ($row === null) {
            return ['ok' => false, 'error' => 'Database not found.'];
        }
        $newName = trim($newName);
        if (($e = Validator::dbName($newName)) !== null) {
            return ['ok' => false, 'error' => $e];
        }
        if (($e = self::reservedName($newName)) !== null) {
            return ['ok' => false, 'error' => $e];
        }
        if ($newName === (string)$row['name']) {
            return ['ok' => true, 'error' => null];
        }
        $dup = Connection::value('SELECT COUNT(*) FROM databases WHERE user_id = :u AND name = :n',
            ['u' => (int)$row['user_id'], 'n' => $newName]);
        if ((int)$dup > 0) {
            return ['ok' => false, 'error' => "Database {$newName} already exists."];
        }
        $oldPhys = self::physDb($username, (string)$row['name']);
        $newPhys = self::physDb($username, $newName);
        $r = self::helper(['rename-db', $oldPhys, $newPhys]);
        if (!$r['ok']) {
            return ['ok' => false, 'error' => $r['error']];
        }
        Connection::run('UPDATE databases SET name = :n WHERE id = :i', ['n' => $newName, 'i' => $dbId]);
        // Grants are database-scoped in MariaDB: move each user's privileges too.
        foreach (Connection::all('SELECT name, host, privileges FROM db_users WHERE database_id = :d', ['d' => $dbId]) as $u) {
            $physUser = self::physUser($username, (string)$u['name']);
            $privs = trim((string)$u['privileges']);
            if ($privs !== '') {
                self::helper(['grant', $physUser, (string)($u['host'] ?: self::HOST), $newPhys, $privs]);
            }
        }
        return ['ok' => true, 'error' => null, 'name' => $newName];
    }

    /** Add an extra MySQL user to an existing database (optionally with chosen password). */
    public static function addUser(string $username, int $dbId, string $userName, string $privKey = 'STANDARD',
                                   ?string $password = null, ?string $customPrivs = null): array
    {
        $row = self::owned($username, $dbId);
        if ($row === null) {
            return ['ok' => false, 'error' => 'Database not found.'];
        }
        $userName = trim($userName);
        if (($e = self::validDbUserName($userName)) !== null) {
            return ['ok' => false, 'error' => $e];
        }
        if ($customPrivs !== null) {
            $privs = self::normalizePrivs($customPrivs);
            if ($privs === null) {
                return ['ok' => false, 'error' => 'Unknown privilege list.'];
            }
        } else {
            $privs = self::PRIV_CHOICES[$privKey] ?? null;
            if ($privs === null) {
                return ['ok' => false, 'error' => 'Unknown privilege level.'];
            }
        }
        $q = self::quota($username);
        if ($q['max_users'] > 0 && $q['used_users'] >= $q['max_users']) {
            return ['ok' => false, 'error' => "Database user quota is full ({$q['used_users']}/{$q['max_users']})."];
        }
        $dup = Connection::value('SELECT COUNT(*) FROM db_users WHERE database_id = :d AND name = :n',
            ['d' => $dbId, 'n' => $userName]);
        if ((int)$dup > 0) {
            return ['ok' => false, 'error' => "User {$userName} already exists on this database."];
        }
        $any = Connection::value(
            'SELECT COUNT(*) FROM db_users u JOIN databases d ON d.id = u.database_id WHERE d.user_id = :u AND u.name = :n',
            ['u' => (int)$row['user_id'], 'n' => $userName]
        );
        if ((int)$any > 0) {
            return ['ok' => false, 'error' => "User {$userName} already exists. Use “Add User To Database” to grant access to another database."];
        }
        if ($password !== null) {
            if (strlen($password) < 8 || strlen($password) > 128) {
                return ['ok' => false, 'error' => 'Password must be 8–128 characters.'];
            }
            $password = (string)$password;
        } else {
            $password = self::randomPassword();
        }

        $physDb   = self::physDb($username, (string)$row['name']);
        $physUser = self::physUser($username, $userName);

        $r = self::helper(['create-user', $physUser, self::HOST], $password);
        if (!$r['ok']) {
            return $r;
        }
        $r = self::helper(['grant', $physUser, self::HOST, $physDb, $privs]);
        if (!$r['ok']) {
            self::helper(['drop-user', $physUser, self::HOST]);
            return $r;
        }
        $enc = self::encrypt($password);
        if ($enc === null) {
            self::helper(['drop-user', $physUser, self::HOST]);
            return ['ok' => false, 'error' => 'App key unavailable.'];
        }
        try {
            Connection::insert('db_users', [
                'database_id'   => (int)$row['id'],
                'name'          => $userName,
                'password_hash' => $enc,
                'host'          => self::HOST,
                'privileges'    => $privs,
            ]);
        } catch (\Throwable $e) {
            self::helper(['drop-user', $physUser, self::HOST]);
            return ['ok' => false, 'error' => 'Failed to save the user: ' . $e->getMessage()];
        }
        return ['ok' => true, 'error' => null, 'user' => $userName, 'password' => $password];
    }

    /** Grant an existing database username access to another database. */
    public static function attachUser(string $username, int $dbId, int $sourceUserId, string $privKey = 'STANDARD'): array
    {
        $target = self::owned($username, $dbId);
        if ($target === null) {
            return ['ok' => false, 'error' => 'Database not found.'];
        }
        $src = Connection::one(
            'SELECT u.* FROM db_users u JOIN databases d ON d.id = u.database_id
              WHERE u.id = :i AND d.user_id = :u',
            ['i' => $sourceUserId, 'u' => (int)$target['user_id']]
        );
        if ($src === null) {
            return ['ok' => false, 'error' => 'Database user not found.'];
        }
        $privs = self::PRIV_CHOICES[$privKey] ?? null;
        if ($privs === null) {
            return ['ok' => false, 'error' => 'Unknown privilege level.'];
        }
        $dup = Connection::value('SELECT COUNT(*) FROM db_users WHERE database_id = :d AND name = :n',
            ['d' => $dbId, 'n' => (string)$src['name']]);
        if ((int)$dup > 0) {
            return ['ok' => false, 'error' => 'That user already has access to this database.'];
        }
        $physDb = self::physDb($username, (string)$target['name']);
        $physUser = self::physUser($username, (string)$src['name']);
        $host = (string)($src['host'] ?: self::HOST);
        $r = self::helper(['grant', $physUser, $host, $physDb, $privs]);
        if (!$r['ok']) {
            return $r;
        }
        // Make sure the physical user exists locally (legacy/missing accounts).
        if (!self::serverHasUser($username, (string)$src['name'])) {
            $plain = self::decrypt((string)$src['password_hash']);
            if ($plain === null) {
                self::helper(['revoke', $physUser, $host, $physDb]);
                return ['ok' => false, 'error' => 'The user password cannot be opened.'];
            }
            self::helper(['create-user', $physUser, $host], $plain);
            self::helper(['grant', $physUser, $host, $physDb, $privs]);
        }
        try {
            Connection::insert('db_users', [
                'database_id' => $dbId, 'name' => (string)$src['name'],
                'password_hash' => (string)$src['password_hash'], 'host' => $host,
                'privileges' => $privs,
            ]);
        } catch (\Throwable $e) {
            self::helper(['revoke', $physUser, $host, $physDb]);
            return ['ok' => false, 'error' => 'Failed to save the grant: ' . $e->getMessage()];
        }
        Audit::log('db.user_attach', (int)$target['user_id'], $username, 'dbuser', (string)$src['name'], '', 'ok', ['db' => (string)$target['name']]);
        return ['ok' => true, 'error' => null];
    }

    /** Replace a user's privileges on one database with the ticked set. */
    public static function setPrivileges(string $username, int $dbId, int $dbUserId, array $privs): array
    {
        $db = self::owned($username, $dbId);
        if ($db === null) {
            return ['ok' => false, 'error' => 'Database not found.'];
        }
        $row = Connection::one('SELECT * FROM db_users WHERE id = :i AND database_id = :d', ['i' => $dbUserId, 'd' => $dbId]);
        if ($row === null) {
            return ['ok' => false, 'error' => 'Database user not found.'];
        }
        $clean = [];
        foreach ($privs as $p) {
            $u = strtoupper(trim((string)$p));
            if ($u === 'ALL PRIVILEGES' || $u === 'ALL') {
                $clean = self::PRIV_LIST;
                break;
            }
            if (in_array($u, self::PRIV_LIST, true)) {
                $clean[] = $u;
            }
        }
        $clean = array_values(array_unique($clean));
        $ordered = array_values(array_intersect(self::PRIV_LIST, $clean));
        $sqlPrivs = implode(',', $ordered);
        $physDb = self::physDb($username, (string)$db['name']);
        $physUser = self::physUser($username, (string)$row['name']);
        $host = (string)($row['host'] ?: self::HOST);
        $r = self::helper(['revoke', $physUser, $host, $physDb]);
        if (!$r['ok']) {
            return ['ok' => false, 'error' => $r['error']];
        }
        if ($sqlPrivs !== '') {
            $r = self::helper(['grant', $physUser, $host, $physDb, $sqlPrivs]);
            if (!$r['ok']) {
                return ['ok' => false, 'error' => $r['error']];
            }
        }
        Connection::run('UPDATE db_users SET privileges = :p WHERE id = :i', ['p' => $sqlPrivs, 'i' => $dbUserId]);
        Audit::log('db.privileges', (int)$db['user_id'], $username, 'dbuser', (string)$row['name'], '', 'ok', ['db' => (string)$db['name'], 'privs' => $sqlPrivs]);
        return ['ok' => true, 'error' => null];
    }

    /** Change the password of one database username across all its databases. */
    public static function setUserPassword(string $username, string $logicalName, string $newPass): array
    {
        if (strlen($newPass) < 8 || strlen($newPass) > 128) {
            return ['ok' => false, 'error' => 'Password must be 8–128 characters.'];
        }
        $rows = Connection::all(
            'SELECT u.* FROM db_users u JOIN databases d ON d.id = u.database_id
              WHERE d.user_id = (SELECT id FROM users WHERE username = :u) AND u.name = :n',
            ['u' => $username, 'n' => $logicalName]
        );
        if ($rows === []) {
            return ['ok' => false, 'error' => 'Database user not found.'];
        }
        $physUser = self::physUser($username, $logicalName);
        $host = (string)($rows[0]['host'] ?: self::HOST);
        $r = self::helper(['set-password', $physUser, $host], $newPass);
        if (!$r['ok']) {
            return ['ok' => false, 'error' => $r['error']];
        }
        $enc = self::encrypt($newPass);
        if ($enc === null) {
            return ['ok' => false, 'error' => 'App key unavailable.'];
        }
        Connection::run(
            'UPDATE db_users SET password_hash = :h WHERE name = :n AND database_id IN
               (SELECT id FROM databases WHERE user_id = (SELECT id FROM users WHERE username = :u))',
            ['h' => $enc, 'n' => $logicalName, 'u' => $username]
        );
        return ['ok' => true, 'error' => null];
    }

    /** Rename a database username (all grants move with it). */
    public static function renameUser(string $username, string $oldName, string $newName): array
    {
        $newName = trim($newName);
        if (($e = self::validDbUserName($newName)) !== null) {
            return ['ok' => false, 'error' => $e];
        }
        $rows = Connection::all(
            'SELECT u.* FROM db_users u JOIN databases d ON d.id = u.database_id
              WHERE d.user_id = (SELECT id FROM users WHERE username = :u) AND u.name = :n',
            ['u' => $username, 'n' => $oldName]
        );
        if ($rows === []) {
            return ['ok' => false, 'error' => 'Database user not found.'];
        }
        if ($newName === $oldName) {
            return ['ok' => true, 'error' => null];
        }
        $dup = (int)Connection::value(
            'SELECT COUNT(*) FROM db_users u JOIN databases d ON d.id = u.database_id
              WHERE d.user_id = (SELECT id FROM users WHERE username = :u) AND u.name = :n',
            ['u' => $username, 'n' => $newName]
        );
        if ($dup > 0) {
            return ['ok' => false, 'error' => "User {$newName} already exists."];
        }
        $oldPhys = self::physUser($username, $oldName);
        $newPhys = self::physUser($username, $newName);
        $host = (string)($rows[0]['host'] ?: self::HOST);
        $r = self::helper(['rename-user', $oldPhys, $newPhys, $host]);
        if (!$r['ok']) {
            return ['ok' => false, 'error' => $r['error']];
        }
        Connection::run(
            'UPDATE db_users SET name = :new WHERE name = :old AND database_id IN
               (SELECT id FROM databases WHERE user_id = (SELECT id FROM users WHERE username = :u))',
            ['new' => $newName, 'old' => $oldName, 'u' => $username]
        );
        return ['ok' => true, 'error' => null];
    }

    /** Delete a username from every database it has access to. */
    public static function deleteAccount(string $username, string $logicalName): array
    {
        $rows = Connection::all(
            'SELECT u.* FROM db_users u JOIN databases d ON d.id = u.database_id
              WHERE d.user_id = (SELECT id FROM users WHERE username = :u) AND u.name = :n',
            ['u' => $username, 'n' => $logicalName]
        );
        if ($rows === []) {
            return ['ok' => false, 'error' => 'Database user not found.'];
        }
        $physUser = self::physUser($username, $logicalName);
        $host = (string)($rows[0]['host'] ?: self::HOST);
        $r = self::helper(['drop-user', $physUser, $host]);
        if (!$r['ok']) {
            return ['ok' => false, 'error' => $r['error']];
        }
        Connection::run(
            'DELETE FROM db_users WHERE name = :n AND database_id IN
               (SELECT id FROM databases WHERE user_id = (SELECT id FROM users WHERE username = :u))',
            ['n' => $logicalName, 'u' => $username]
        );
        return ['ok' => true, 'error' => null];
    }

    public static function deleteUser(string $username, int $dbId, int $dbUserId): array
    {
        $db = self::owned($username, $dbId);
        if ($db === null) {
            return ['ok' => false, 'error' => 'Database not found.'];
        }
        $row = Connection::one(
            'SELECT * FROM db_users WHERE id = :i AND database_id = :d',
            ['i' => $dbUserId, 'd' => (int)$db['id']]);
        if ($row === null) {
            return ['ok' => false, 'error' => 'Database user not found.'];
        }
        // The last user may not be deleted: otherwise the database could not be
        // used by any application at all.
        $total = (int)Connection::value('SELECT COUNT(*) FROM db_users WHERE database_id = :d',
            ['d' => (int)$db['id']]);
        if ($total <= 1) {
            return ['ok' => false, 'error' => 'The last user cannot be deleted. Delete the whole database instead.'];
        }
        $physUser = self::physUser($username, (string)$row['name']);
        $host = (string)($row['host'] ?: self::HOST);
        $other = (int)Connection::value('SELECT COUNT(*) FROM db_users WHERE name = :n AND host = :h AND id <> :i',
            ['n' => (string)$row['name'], 'h' => $host, 'i' => $dbUserId]);
        if ($other > 0) {
            $physDb = self::physDb($username, (string)$db['name']);
            $r = self::helper(['revoke', $physUser, $host, $physDb]);
            if (!$r['ok']) {
                return $r;
            }
        } else {
            $r = self::helper(['drop-user', $physUser, $host]);
            if (!$r['ok']) {
                return $r;
            }
        }
        Connection::run('DELETE FROM db_users WHERE id = :i', ['i' => $dbUserId]);
        return ['ok' => true, 'error' => null];
    }

    /** Normalise a comma separated or array privilege list; null if invalid. */
    private static function normalizePrivs(string|array $privs): ?string
    {
        $items = is_array($privs) ? $privs : explode(',', $privs);
        $out = [];
        foreach ($items as $p) {
            $u = strtoupper(trim((string)$p));
            if ($u === '') { continue; }
            if ($u === 'ALL' || $u === 'ALL PRIVILEGES') {
                $out = self::PRIV_LIST;
                break;
            }
            if (!in_array($u, self::PRIV_LIST, true)) {
                return null;
            }
            $out[] = $u;
        }
        $ordered = array_values(array_intersect(self::PRIV_LIST, array_values(array_unique($out))));
        return implode(',', $ordered);
    }

    /** Database user password, shown once right after creation. */
    public static function reveal(string $username, int $dbId, int $dbUserId): array
    {
        if (self::owned($username, $dbId) === null) {
            return ['ok' => false, 'error' => 'Database not found.'];
        }
        $row = Connection::one(
            'SELECT password_hash FROM db_users WHERE id = :i AND database_id = :d',
            ['i' => $dbUserId, 'd' => $dbId]);
        if ($row === null) {
            return ['ok' => false, 'error' => 'Database user not found.'];
        }
        $plain = self::decrypt((string)$row['password_hash']);
        if ($plain === null) {
            return ['ok' => false, 'error' => 'The password cannot be opened (app key changed?).'];
        }
        return ['ok' => true, 'error' => null, 'password' => $plain];
    }

    // ------------------------------------------------------------------ misc

    /** The user's own database row, or null. Prevents IDOR. */
    private static function owned(string $username, int $dbId): ?array
    {
        $uid = (int)Connection::value('SELECT id FROM users WHERE username = :u', ['u' => $username]);
        if ($uid === 0) {
            return null;
        }
        return Connection::one('SELECT * FROM databases WHERE id = :i AND user_id = :u',
            ['i' => $dbId, 'u' => $uid]);
    }

    /** Update used_mb from the real size in MariaDB. Called during listing. */
    public static function refreshSize(string $username, array $databases): array
    {
        foreach ($databases as $d) {
            $phys = self::physDb($username, (string)$d['name']);
            $r = self::helper(['size', $phys]);
            if (!$r['ok']) {
                continue;
            }
            $bytes = (int)$r['out'];
            $mb    = (int)ceil($bytes / 1048576);
            if ($mb !== (int)$d['used_mb']) {
                Connection::run('UPDATE databases SET used_mb = :m WHERE id = :i',
                    ['m' => $mb, 'i' => (int)$d['id']]);
                $d['used_mb'] = $mb;
            }
        }
        return $databases;
    }

    public static function listing(string $username): array
    {
        $uid = (int)Connection::value('SELECT id FROM users WHERE username = :u', ['u' => $username]);
        if ($uid === 0) {
            return ['ok' => false, 'error' => 'User not found.'];
        }
        $dbs = Connection::all(
            'SELECT * FROM databases WHERE user_id = :u ORDER BY name', ['u' => $uid]);
        $dbs = self::refreshSize($username, $dbs);
        foreach ($dbs as $i => $d) {
            $dbs[$i]['users'] = Connection::all(
                'SELECT id, name, host, privileges FROM db_users WHERE database_id = :d ORDER BY name',
                ['d' => (int)$d['id']]);
            $dbs[$i]['server'] = self::HOST;
        }
        return ['ok' => true, 'error' => null, 'databases' => $dbs, 'quota' => self::quota($username)];
    }

    public static function health(): array
    {
        $r = self::helper(['ping']);
        return $r['ok']
            ? ['ok' => true, 'error' => null]
            : ['ok' => false, 'error' => 'MariaDB cannot be reached: ' . $r['error']];
    }

    // ------------------------------------------------------------- internal

    /**
     * Names of MariaDB system databases may not be used as logical names.
     *
     * The helper filters too, but only physical names: "mysql" becomes
     * "admin_mysql" and thus escapes the deny-list. Here the logical name is
     * rejected so a user never sees a database called "mysql" in their panel.
     */
    private static function reservedName(string $n): ?string
    {
        if (in_array(strtolower($n), ['mysql', 'information_schema', 'performance_schema', 'sys', 'test'], true)) {
            return "'{$n}' is a system database name and may not be used.";
        }
        return null;
    }

    /** Checked through the helper: does this object really exist on the MariaDB server? */
    public static function serverExists(string $username, string $name): bool
    {
        $r = self::helper(['exists', self::physDb($username, $name)]);
        return $r['ok'] && trim($r['out']) === '1';
    }

    public static function serverHasUser(string $username, string $name): bool
    {
        $r = self::helper(['has-user', self::physUser($username, $name), self::HOST]);
        return $r['ok'] && trim($r['out']) === '1';
    }

    private static function validDbUserName(string $n): ?string
    {
        if ($n === '') {
            return 'Database user name is required.';
        }
        // A 16-char limit so <username>_<n> always fits the MySQL limit.
        if (!preg_match('/^[a-z0-9_]{1,16}$/', $n)) {
            return 'Database user name: lowercase letters, digits, underscore, max 16 characters.';
        }
        return null;
    }

    /**
     * Random password for MySQL users.
     *
     * Avoids characters that need escaping in SQL and characters that are
     * often mistyped when pasted into wp-config.
     */
    private static function randomPassword(int $len = 20): string
    {
        $sets = ['abcdefghijkmnopqrstuvwxyz', 'ABCDEFGHJKLMNPQRSTUVWXYZ', '23456789', '!@#%*?-_'];
        $all  = implode('', $sets);
        $pw   = '';
        // Guarantee each character class appears at least once.
        foreach ($sets as $s) {
            $pw .= $s[random_int(0, strlen($s) - 1)];
        }
        for ($i = strlen($pw); $i < $len; $i++) {
            $pw .= $all[random_int(0, strlen($all) - 1)];
        }
        // Shuffle the order: a tidy "upper-lower-digit-symbol" pattern at the
        // start is ironically easy to guess.
        for ($i = strlen($pw) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$pw[$i], $pw[$j]] = [$pw[$j], $pw[$i]];
        }
        return $pw;
    }
}
