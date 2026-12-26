<?php
declare(strict_types=1);
namespace Fpanel\Service;

use Fpanel\Database\Connection;
use Fpanel\Support\Audit;

/**
 * Leech Protection — limits how many times the same username can log in to a
 * protected folder within a 2-hour window and optionally redirects abusers.
 * Authentication uses the folder's Directory Privacy htpasswd file.
 */
final class Leech
{
    public static function rules(int $domainId): array
    {
        return Connection::all('SELECT * FROM leech_rules WHERE domain_id = :d ORDER BY path', ['d' => $domainId]);
    }

    public static function forPath(int $domainId, string $path): ?array
    {
        $path = trim($path, '/');
        // Exact rule first, then nearest protected ancestor.
        $rows = Connection::all('SELECT * FROM leech_rules WHERE domain_id = :d AND enabled = 1 ORDER BY length(path) DESC', ['d' => $domainId]);
        foreach ($rows as $r) {
            $p = trim((string)$r['path'], '/');
            if ($p === $path || ($p !== '' && str_starts_with($path, $p . '/')) || $p === '') {
                return $r;
            }
        }
        return null;
    }

    /**
     * Create/update a rule for folder $rel (relative to docroot).
     * @return array{ok:bool,error?:?string}
     */
    public static function save(int $userId, string $username, int $domainId, string $rel,
                                int $maxLogins, string $redirectUrl, string $alertEmail,
                                bool $disableCompromised, bool $enabled = true): array
    {
        $d = Connection::one('SELECT * FROM domains WHERE id = :i AND user_id = :u', ['i' => $domainId, 'u' => $userId]);
        if ($d === null) {
            return ['ok' => false, 'error' => 'That folder is not inside a domain document root.'];
        }
        $rel = trim(str_replace('\\', '/', $rel), '/');
        if (str_contains($rel, '..')) {
            return ['ok' => false, 'error' => 'Invalid folder.'];
        }
        $docroot = rtrim(realpath((string)$d['docroot']) ?: (string)$d['docroot'], '/');
        $abs = $rel === '' ? $docroot : $docroot . '/' . $rel;
        if (!is_dir($abs) || (realpath($abs) !== $docroot && !str_starts_with((string)realpath($abs), $docroot . '/'))) {
            return ['ok' => false, 'error' => 'That folder does not exist inside the domain document root.'];
        }
        if ($maxLogins < 1 || $maxLogins > 100) {
            return ['ok' => false, 'error' => 'Logins allowed must be between 1 and 100.'];
        }
        $redirectUrl = trim($redirectUrl);
        if ($redirectUrl !== '' && !filter_var($redirectUrl, FILTER_VALIDATE_URL)) {
            return ['ok' => false, 'error' => 'Redirect URL must be a full http:// or https:// URL.'];
        }
        $alertEmail = trim($alertEmail);
        if ($alertEmail !== '' && !filter_var($alertEmail, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Email alert address is not valid.'];
        }
        Connection::run(
            'INSERT INTO leech_rules (domain_id, path, max_logins, redirect_url, alert_email, disable_compromised, enabled)
             VALUES (:d, :p, :m, :r, :e, :x, :n)
             ON CONFLICT(domain_id, path) DO UPDATE SET max_logins = excluded.max_logins,
               redirect_url = excluded.redirect_url, alert_email = excluded.alert_email,
               disable_compromised = excluded.disable_compromised, enabled = excluded.enabled',
            ['d' => $domainId, 'p' => $rel, 'm' => $maxLogins, 'r' => $redirectUrl,
             'e' => $alertEmail, 'x' => $disableCompromised ? 1 : 0, 'n' => $enabled ? 1 : 0]
        );
        try {
            DomainManager::rebuildFor($username, $d);
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => 'Saved, but nginx reload failed: ' . $e->getMessage()];
        }
        Audit::log('leech.save', $userId, $username, 'domain', $domainId, '', 'ok', ['path' => $rel, 'max' => $maxLogins]);
        return ['ok' => true, 'error' => null];
    }

    /** @return array{ok:bool,error?:?string} */
    public static function disable(int $userId, string $username, int $domainId, string $rel): array
    {
        $d = Connection::one('SELECT * FROM domains WHERE id = :i AND user_id = :u', ['i' => $domainId, 'u' => $userId]);
        if ($d === null) {
            return ['ok' => false, 'error' => 'Folder not found.'];
        }
        $rel = trim($rel, '/');
        Connection::run('UPDATE leech_rules SET enabled = 0 WHERE domain_id = :d AND path = :p', ['d' => $domainId, 'p' => $rel]);
        Connection::run('DELETE FROM leech_logins WHERE rule_id IN (SELECT id FROM leech_rules WHERE domain_id = :d AND path = :p)', ['d' => $domainId, 'p' => $rel]);
        try {
            DomainManager::rebuildFor($username, $d);
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
        Audit::log('leech.disable', $userId, $username, 'domain', $domainId, '', 'ok', ['path' => $rel]);
        return ['ok' => true, 'error' => null];
    }

    /** Find the htpasswd file for this folder (Directory Privacy). */
    public static function htpasswdFile(int $domainId, string $rel): ?array
    {
        $rel = trim($rel, '/');
        $row = Connection::one(
            'SELECT file FROM dir_privacy WHERE domain_id = :d AND path = :p LIMIT 1',
            ['d' => $domainId, 'p' => $rel]
        );
        return $row !== null ? ['file' => (string)$row['file']] : null;
    }

    /**
     * Called by nginx auth_request for a protected folder.
     * Returns HTTP status: 200 allowed, 401 bad/missing credentials, 403 limit exceeded.
     */
    public static function check(int $domainId, string $path, string $authHeader, string $ip): int
    {
        $rule = self::forPath($domainId, $path);
        if ($rule === null) {
            return 200;
        }
        $rulePath = trim((string)$rule['path'], '/');
        $hp = self::htpasswdFile($domainId, $rulePath);
        if ($hp === null && $rulePath !== '') {
            // nearest ancestor with a password file
            foreach (Connection::all('SELECT path, file FROM dir_privacy WHERE domain_id = :d ORDER BY length(path) DESC', ['d' => $domainId]) as $r) {
                if (trim((string)$r['path'], '/') === '' || str_starts_with($rulePath, trim((string)$r['path'], '/') . '/')) {
                    $hp = ['file' => (string)$r['file']];
                    break;
                }
            }
        }
        if ($hp === null || !is_readable($hp['file'])) {
            return 401;
        }
        if (!preg_match('/^Basic\s+([A-Za-z0-9+\/=]+)$/i', trim($authHeader), $m)) {
            return 401;
        }
        $decoded = base64_decode($m[1], true);
        if ($decoded === false || !str_contains($decoded, ':')) {
            return 401;
        }
        [$user, $pass] = explode(':', $decoded, 2);
        if (!preg_match('/^[A-Za-z0-9._-]{1,64}$/', $user)) {
            return 401;
        }
        $ok = false;
        foreach (file($hp['file'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            if (!str_starts_with($line, $user . ':')) { continue; }
            $hash = substr($line, strlen($user) + 1);
            if (str_starts_with($hash, '{SHA}')) {
                $want = '{SHA}' . base64_encode(sha1($pass, true));
                $ok = hash_equals($hash, $want);
                break;
            }
            $ok = password_verify($pass, $hash) || crypt($pass, $hash) === $hash;
            break;
        }
        if (!$ok) {
            return 401;
        }
        $now = time();
        $ruleId = (int)$rule['id'];
        $max = (int)$rule['max_logins'];
        Connection::run('DELETE FROM leech_logins WHERE rule_id = :r AND created_at < :old', ['r' => $ruleId, 'old' => $now - 86400]);
        $count = (int)Connection::value(
            'SELECT COUNT(*) FROM leech_logins WHERE rule_id = :r AND username = :u AND created_at > :cut',
            ['r' => $ruleId, 'u' => $user, 'cut' => $now - 7200]
        );
        if ($count >= $max) {
            if (!empty($rule['disable_compromised'])) {
                $lines = file($hp['file'], FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
                $kept = [];
                foreach ($lines as $ln) {
                    if (!str_starts_with($ln, $user . ':')) { $kept[] = $ln; }
                }
                @file_put_contents($hp['file'], $kept === [] ? '' : implode("\n", $kept) . "\n", LOCK_EX);
                @chmod($hp['file'], 0640);
            }
            return 403;
        }
        // A single browser session makes many HTTP requests; count at most one
        // login per username/IP every 5 minutes.
        $recent = (int)Connection::value(
            'SELECT COUNT(*) FROM leech_logins WHERE rule_id = :r AND username = :u AND ip = :ip AND created_at > :cut',
            ['r' => $ruleId, 'u' => $user, 'ip' => $ip, 'cut' => $now - 300]
        );
        if ($recent === 0) {
            Connection::insert('leech_logins', ['rule_id' => $ruleId, 'username' => $user, 'ip' => $ip, 'created_at' => $now]);
        }
        return 200;
    }
}
