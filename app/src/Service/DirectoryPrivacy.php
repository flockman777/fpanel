<?php
declare(strict_types=1);
namespace Fpanel\Service;

use Fpanel\Database\Connection;
use Fpanel\Support\Audit;

/**
 * Directory Privacy (cPanel: Files > Directory Privacy).
 *
 * Writes an nginx-compatible htpasswd file and rebuilds the domain's vhost so
 * the folder is protected by auth_basic. No extra daemon: nginx does the work.
 */
final class DirectoryPrivacy
{
    /** Where the panel keeps the htpasswd files (www-data writable). */
    public const DIR = '/etc/fpanel/htpasswd';

    public static function listFor(int $domainId): array
    {
        return Connection::all(
            'SELECT id, path, user, created_at FROM dir_privacy WHERE domain_id = :i ORDER BY path, user',
            ['i' => $domainId]
        );
    }

    /**
     * Protect a folder. $rel is relative to the domain docroot, '' or '/' = whole site.
     * Returns ['ok'=>bool,'error'=>?string].
     */
    public static function protect(int $userId, string $username, int $domainId, string $rel, string $user, string $pass): array
    {
        $d = Connection::one('SELECT * FROM domains WHERE id = :i AND user_id = :u', ['i' => $domainId, 'u' => $userId]);
        if ($d === null) {
            return ['ok' => false, 'error' => 'Domain not found.'];
        }
        $rel = trim($rel);
        $rel = trim($rel, '/');
        if ($rel !== '' && !preg_match('#^[A-Za-z0-9._/-]+$#', $rel)) {
            return ['ok' => false, 'error' => 'The folder may only contain letters, digits, dot, dash, underscore and slash.'];
        }
        if (str_contains($rel, '..')) {
            return ['ok' => false, 'error' => 'The folder may not contain "..".'];
        }
        if (!preg_match('/^[A-Za-z0-9._-]{1,32}$/', $user)) {
            return ['ok' => false, 'error' => 'Username may only contain letters, digits, dot, dash and underscore (max 32).'];
        }
        if (strlen($pass) < 6) {
            return ['ok' => false, 'error' => 'Password must be at least 6 characters.'];
        }
        $docroot = rtrim((string)$d['docroot'], '/');
        $abs     = $rel === '' ? $docroot : $docroot . '/' . $rel;
        if (!is_dir($abs)) {
            return ['ok' => false, 'error' => 'That folder does not exist in the document root.'];
        }

        if (!is_dir(self::DIR) && !@mkdir(self::DIR, 0750, true) && !is_dir(self::DIR)) {
            return ['ok' => false, 'error' => 'Cannot create ' . self::DIR];
        }
        $file = self::DIR . '/' . $domainId . '-' . substr(hash('sha256', $rel), 0, 12) . '.htpasswd';

        // Keep existing users in that folder, add/update this one.
        $lines = is_file($file) ? (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: []) : [];
        $kept  = [];
        foreach ($lines as $line) {
            [$u] = explode(':', $line, 2) + [''];
            if ($u !== $user && $u !== '') {
                $kept[] = $line;
            }
        }
        $kept[] = $user . ':' . self::crypt($pass);
        if (@file_put_contents($file, implode("\n", $kept) . "\n") === false) {
            return ['ok' => false, 'error' => 'Failed to write ' . $file];
        }
        @chmod($file, 0640);
        @chgrp($file, 'www-data');

        try {
            Connection::run(
                'INSERT INTO dir_privacy (domain_id, path, user, hash, file) VALUES (:d, :p, :u, :h, :f)
                 ON CONFLICT(domain_id, path, user) DO UPDATE SET hash = excluded.hash, file = excluded.file',
                ['d' => $domainId, 'p' => $rel, 'u' => $user, 'h' => $kept[count($kept) - 1], 'f' => $file]
            );
            self::redeploy($userId, $domainId);
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
        Audit::log('files.privacy', $userId, $username, 'domain', $domainId, '', 'ok', ['path' => $rel, 'user' => $user]);
        return ['ok' => true, 'error' => null];
    }

    /** Remove the protection for one folder (all users in it). */
    public static function unprotect(int $userId, int $domainId, string $rel): array
    {
        $rel  = trim($rel, '/');
        $rows = Connection::all(
            'SELECT * FROM dir_privacy WHERE domain_id = :d AND path = :p', ['d' => $domainId, 'p' => $rel]
        );
        if ($rows === []) {
            return ['ok' => false, 'error' => 'That folder is not protected.'];
        }
        $file = (string)$rows[0]['file'];
        Connection::run('DELETE FROM dir_privacy WHERE domain_id = :d AND path = :p', ['d' => $domainId, 'p' => $rel]);
        @unlink($file);
        try {
            self::redeploy($userId, $domainId);
        } catch (\Throwable $e) {
            return ['ok' => false, 'error' => $e->getMessage()];
        }
        return ['ok' => true, 'error' => null];
    }

    /** apache-compatible {SSHA} is supported by nginx too; keep it simple: SHA-1 base64. */
    private static function crypt(string $pass): string
    {
        return '{SHA}' . base64_encode(sha1($pass, true));
    }

    private static function redeploy(int $userId, int $domainId): void
    {
        $row = Connection::one('SELECT * FROM domains WHERE id = :i AND user_id = :u', ['i' => $domainId, 'u' => $userId]);
        if ($row === null) {
            throw new \RuntimeException('Domain not found.');
        }
        $user = Connection::one('SELECT username FROM users WHERE id = :i', ['i' => $userId]);
        DomainManager::rebuildFor((string)($user['username'] ?? ''), $row);
    }
}
