<?php
declare(strict_types=1);
namespace Fpanel\Service;

use Fpanel\Database\Connection;
use Fpanel\Support\Audit;

/** Web Disk (WebDAV, port 2078) — on-demand, account-level basic auth + folders. */
final class WebDisk
{
    private const HELPER = '/usr/local/sbin/fpanel-webdisk';
    public const HTPASSWD = '/etc/fpanel/webdisk.htpasswd';
    public const MAP_CONF = '/etc/nginx/conf.d/fpanel-webdisk-accounts.conf';

    public static function available(): bool
    {
        return is_executable(self::HELPER);
    }

    public static function enabled(): bool
    {
        if (!self::available()) { return false; }
        $out = [];
        exec('sudo -n ' . escapeshellarg(self::HELPER) . ' status 2>&1', $out);
        return trim(implode('', $out)) === 'enabled';
    }

    public static function set(bool $on): array
    {
        $out = [];
        exec('sudo -n ' . escapeshellarg(self::HELPER) . ' ' . ($on ? 'enable' : 'disable') . ' 2>&1', $out, $rc);
        if ($rc !== 0) {
            return ['ok' => false, 'error' => trim(implode(' ', $out)) ?: 'Failed to change Web Disk state.'];
        }
        if ($on) {
            $r = self::syncSystem();
            if (!$r['ok']) {
                return ['ok' => false, 'error' => (string)$r['error']];
            }
        }
        return ['ok' => true, 'error' => null];
    }

    /** Additional Web Disk accounts owned by a panel user. */
    public static function listing(int $userId): array
    {
        return Connection::all(
            'SELECT a.id, a.name, a.rel_dir, a.permissions, a.domain_id, a.created_at,
                    COALESCE(d.name, \'\') AS domain
               FROM webdisk_accounts a LEFT JOIN domains d ON d.id = a.domain_id
              WHERE a.user_id = :u ORDER BY a.name',
            ['u' => $userId]
        );
    }

    public static function homeFor(string $username, string $relDir): ?string
    {
        $base = FileManager::home($username);
        $rel  = trim(str_replace('\\', '/', $relDir), '/');
        if (str_contains($rel, '..')) {
            return null;
        }
        $abs  = $rel === '' ? $base : $base . '/' . $rel;
        $real = realpath($abs);
        $homeReal = realpath($base);
        if ($real === false || $homeReal === false || !is_dir($real)) {
            return null;
        }
        if ($real !== $homeReal && !str_starts_with($real, $homeReal . '/')) {
            return null;
        }
        return $real;
    }

    public static function createAccount(int $userId, string $username, string $domainIdRaw, string $subUser, string $pass, string $pass2, string $relDir, string $perms): array
    {
        $subUser = strtolower(trim($subUser));
        if (!preg_match('/^[a-z0-9][a-z0-9_.-]{1,24}$/', $subUser)) {
            return ['ok' => false, 'error' => 'Username: 2–25 characters, lowercase letters, digits, dot, dash, underscore.'];
        }
        if (strlen($pass) < 8) {
            return ['ok' => false, 'error' => 'Password must be at least 8 characters.'];
        }
        if ($pass !== $pass2) {
            return ['ok' => false, 'error' => 'The two passwords do not match.'];
        }
        $perms = $perms === 'ro' ? 'ro' : 'rw';
        $domainId = (int)$domainIdRaw;
        $d = Connection::one('SELECT id, name FROM domains WHERE id = :i AND user_id = :u', ['i' => $domainId, 'u' => $userId]);
        if ($d === null) {
            return ['ok' => false, 'error' => 'Select one of your domains.'];
        }
        $login = $subUser . '@' . strtolower((string)$d['name']);
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_.@-]{1,63}$/', $login) !== 1) {
            return ['ok' => false, 'error' => 'That username cannot be combined with the selected domain.'];
        }
        $exists = (int)Connection::value('SELECT COUNT(*) FROM webdisk_accounts WHERE name = :n', ['n' => $login]);
        if ($exists > 0) {
            return ['ok' => false, 'error' => 'That Web Disk account already exists.'];
        }
        $abs = self::homeFor($username, $relDir);
        if ($abs === null) {
            return ['ok' => false, 'error' => 'Directory must be an existing folder inside your home directory.'];
        }
        $homeBase = realpath(FileManager::home($username)) ?: FileManager::home($username);
        $cleanRel = trim(substr($abs, strlen($homeBase)), '/');
        $hash = self::hash($pass);
        try {
            Connection::insert('webdisk_accounts', [
                'user_id' => $userId, 'name' => $login, 'domain_id' => $domainId,
                'rel_dir' => $cleanRel, 'permissions' => $perms, 'password_hash' => $hash,
            ]);
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => 'Could not save the Web Disk account: ' . $e->getMessage()];
        }
        $sync = self::syncSystem();
        if (!$sync['ok']) {
            Connection::run('DELETE FROM webdisk_accounts WHERE name = :n', ['n' => $login]);
            self::syncSystem();
            return ['ok' => false, 'error' => (string)$sync['error']];
        }
        Audit::log('webdisk.create', $userId, $username, 'webdisk', $login, '', 'ok', ['dir' => $cleanRel, 'perm' => $perms]);
        return ['ok' => true, 'error' => null, 'login' => $login];
    }

    /** @return array{ok:bool,error:?string} */
    public static function setPassword(int $userId, string $username, string $idRaw, string $pass, string $pass2): array
    {
        $id = (int)$idRaw;
        if ($id === 0) {
            return self::setUser($username, $pass);
        }
        $row = Connection::one('SELECT id, name FROM webdisk_accounts WHERE id = :i AND user_id = :u', ['i' => $id, 'u' => $userId]);
        if ($row === null) {
            return ['ok' => false, 'error' => 'Web Disk account not found.'];
        }
        if (strlen($pass) < 8) {
            return ['ok' => false, 'error' => 'Password must be at least 8 characters.'];
        }
        if ($pass !== $pass2) {
            return ['ok' => false, 'error' => 'The two passwords do not match.'];
        }
        Connection::run('UPDATE webdisk_accounts SET password_hash = :h WHERE id = :i',
            ['h' => self::hash($pass), 'i' => $id]);
        $r = self::syncSystem();
        return ['ok' => $r['ok'], 'error' => $r['error']];
    }

    /** @return array{ok:bool,error:?string} */
    public static function setPermissions(int $userId, int $idRaw, string $perms): array
    {
        $row = Connection::one('SELECT id, name FROM webdisk_accounts WHERE id = :i AND user_id = :u',
            ['i' => (int)$idRaw, 'u' => $userId]);
        if ($row === null) {
            return ['ok' => false, 'error' => 'Web Disk account not found.'];
        }
        $perms = $perms === 'ro' ? 'ro' : 'rw';
        Connection::run('UPDATE webdisk_accounts SET permissions = :p WHERE id = :i', ['p' => $perms, 'i' => (int)$idRaw]);
        $r = self::syncSystem();
        return ['ok' => $r['ok'], 'error' => $r['error']];
    }

    /** @return array{ok:bool,error:?string} */
    public static function setDirectory(int $userId, string $username, int $idRaw, string $relDir): array
    {
        $row = Connection::one('SELECT id, name FROM webdisk_accounts WHERE id = :i AND user_id = :u',
            ['i' => $idRaw, 'u' => $userId]);
        if ($row === null) {
            return ['ok' => false, 'error' => 'Web Disk account not found.'];
        }
        $abs = self::homeFor($username, $relDir);
        if ($abs === null) {
            return ['ok' => false, 'error' => 'Directory must be an existing folder inside your home directory.'];
        }
        $homeBase = realpath(FileManager::home($username)) ?: FileManager::home($username);
        $cleanRel = trim(substr($abs, strlen($homeBase)), '/');
        Connection::run('UPDATE webdisk_accounts SET rel_dir = :r WHERE id = :i', ['r' => $cleanRel, 'i' => $idRaw]);
        $r = self::syncSystem();
        return ['ok' => $r['ok'], 'error' => $r['error']];
    }

    /** @return array{ok:bool,error:?string} */
    public static function delete(int $userId, int $idRaw): array
    {
        $row = Connection::one('SELECT id, name FROM webdisk_accounts WHERE id = :i AND user_id = :u',
            ['i' => $idRaw, 'u' => $userId]);
        if ($row === null) {
            return ['ok' => false, 'error' => 'Web Disk account not found.'];
        }
        Connection::run('DELETE FROM webdisk_accounts WHERE id = :i', ['i' => $idRaw]);
        $r = self::syncSystem();
        if (!$r['ok']) {
            return ['ok' => false, 'error' => $r['error']];
        }
        Audit::log('webdisk.delete', $userId, '', 'webdisk', (string)$row['name'], '', 'ok', []);
        return ['ok' => true, 'error' => null];
    }

    /** Add/update the main Web Disk account in htpasswd and render nginx maps. */
    public static function setUser(string $username, string $password): array
    {
        if (!preg_match('/^[a-zA-Z0-9._-]{1,32}$/', $username)) {
            return ['ok' => false, 'error' => 'Invalid username for Web Disk.'];
        }
        if (strlen($password) < 8) {
            return ['ok' => false, 'error' => 'Web Disk password must be at least 8 characters.'];
        }
        $r = self::syncSystem([$username => self::hash($password)]);
        if (!$r['ok']) {
            return ['ok' => false, 'error' => (string)$r['error']];
        }
        $uid = (int)Connection::value('SELECT id FROM users WHERE username = :u', ['u' => $username]);
        Audit::log('webdisk.password', $uid, $username, 'webdisk', $username, '', 'ok', []);
        return ['ok' => true, 'error' => null];
    }

    /**
     * Rebuild /etc/fpanel/webdisk.htpasswd + nginx login→folder maps.
     * Main-account hashes already in htpasswd are preserved unless overridden.
     *
     * @param array<string,string> $mainUpdates login => {SHA} hash
     * @return array{ok:bool,error:?string}
     */
    public static function syncSystem(array $mainUpdates = []): array
    {
        if (!self::available()) {
            return ['ok' => false, 'error' => 'Web Disk helper is not installed.'];
        }
        $existing = is_readable(self::HTPASSWD) ? (file(self::HTPASSWD, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : [];
        $lines = [];
        $seen = [];
        foreach ($existing as $ln) {
            [$login] = explode(':', $ln, 2) + [''];
            if ($login === '' || str_contains($login, '@')) {
                continue;
            }
            if (isset($mainUpdates[$login])) {
                continue;
            }
            $lines[$login] = $ln;
            $seen[$login] = true;
        }
        foreach ($mainUpdates as $login => $hash) {
            $lines[$login] = $login . ':' . $hash;
            $seen[$login] = true;
        }
        $accounts = Connection::all(
            'SELECT a.name, a.password_hash, a.rel_dir, a.permissions, u.username
               FROM webdisk_accounts a JOIN users u ON u.id = a.user_id ORDER BY a.name'
        );
        foreach ($accounts as $a) {
            $lines[(string)$a['name']] = (string)$a['name'] . ':' . (string)$a['password_hash'];
        }

        // nginx user → home folder / read-only map. Every panel user gets the
        // primary Web Disk account mapped to their own home.
        $mapLines = [];
        $users = Connection::all('SELECT username FROM users ORDER BY username');
        foreach ($users as $u) {
            $home = FileManager::home((string)$u['username']);
            if (is_dir($home)) {
                $mapLines[] = $u['username'] . "\t" . realpath($home) . "\trw";
            }
        }
        foreach ($accounts as $a) {
            $abs = self::homeFor((string)$a['username'], (string)$a['rel_dir']);
            if ($abs === null) {
                continue;
            }
            $mapLines[] = $a['name'] . "\t" . $abs . "\t" . ($a['permissions'] === 'ro' ? 'ro' : 'rw');
        }

        $payload = implode("\n", array_values($lines)) . "\n---MAP---\n" . implode("\n", $mapLines) . "\n";
        $desc = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $proc = @proc_open(['sudo', '-n', self::HELPER, 'apply'], $desc, $pipes);
        if (!is_resource($proc)) {
            return ['ok' => false, 'error' => 'Failed to run the Web Disk helper.'];
        }
        fwrite($pipes[0], $payload);
        fclose($pipes[0]);
        $out = trim((string)stream_get_contents($pipes[1]));
        $err = trim((string)stream_get_contents($pipes[2]));
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);
        if ($code !== 0) {
            return ['ok' => false, 'error' => $err !== '' ? $err : ($out !== '' ? $out : 'Could not apply Web Disk settings.')];
        }
        return ['ok' => true, 'error' => null];
    }

    private static function hash(string $pass): string
    {
        return '{SHA}' . base64_encode(sha1($pass, true));
    }
}
