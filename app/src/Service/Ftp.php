<?php
declare(strict_types=1);
namespace Fpanel\Service;

use Fpanel\Database\Connection;
use Fpanel\Support\Audit;

/**
 * FTP Accounts — pure-ftpd virtual users (pure-pw), each chrooted to a folder
 * inside the panel account's home. No Unix login is created for FTP users.
 */
final class Ftp
{
    private const HELPER = '/usr/local/sbin/fpanel-ftp';

    public static function available(): bool
    {
        return is_executable(self::HELPER);
    }

    /** FTPS (explicit TLS on port 21) enabled through pure-ftpd's TLS option. */
    public static function tlsEnabled(): bool
    {
        $f = '/etc/pure-ftpd/conf/TLS';
        if (!is_readable($f)) {
            return false;
        }
        $v = trim((string)file_get_contents($f));
        return $v === '1' || $v === '2';
    }

    public static function listing(int $userId): array
    {
        return Connection::all(
            'SELECT f.id, f.name, f.home, f.domain_id, f.rel_dir, f.quota_mb, f.created_at,
                    COALESCE(d.name, \'\') AS domain
               FROM ftp_accounts f LEFT JOIN domains d ON d.id = f.domain_id
              WHERE f.user_id = :u ORDER BY f.name',
            ['u' => $userId]
        );
    }

    /** @return array{ok:bool,error?:?string,login?:string} */
    public static function create(int $userId, string $username, string $ftpUser, string $pass, string $pass2,
                                  int $domainId = 0, string $relDir = '', int $quotaMb = 0): array
    {
        if (!self::available()) {
            return ['ok' => false, 'error' => 'FTP support is not installed on this server.'];
        }
        $ftpUser = trim($ftpUser);
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_.@-]{1,63}$/', $ftpUser)) {
            return ['ok' => false, 'error' => 'FTP username: 2–64 characters, letters, digits, dot, dash, underscore and @.'];
        }
        if (strlen($pass) < 8) {
            return ['ok' => false, 'error' => 'Password must be at least 8 characters.'];
        }
        if ($pass !== $pass2) {
            return ['ok' => false, 'error' => 'The two passwords do not match.'];
        }
        if ($quotaMb < 0 || $quotaMb > 1048576) {
            return ['ok' => false, 'error' => 'Quota must be between 0 (unlimited) and 1,048,576 MB.'];
        }
        $domainName = '';
        if ($domainId > 0) {
            $d = Connection::one('SELECT id, name FROM domains WHERE id = :i AND user_id = :u', ['i' => $domainId, 'u' => $userId]);
            if ($d === null) {
                return ['ok' => false, 'error' => 'Select one of your domains.'];
            }
            $domainName = (string)$d['name'];
        }
        if (Connection::value('SELECT id FROM ftp_accounts WHERE name = :n', ['n' => $ftpUser]) !== null) {
            return ['ok' => false, 'error' => 'That FTP username already exists.'];
        }
        $homeBase = FileManager::home($username);
        $relDir = trim(str_replace('\\', '/', $relDir), '/');
        if (str_contains($relDir, '..')) {
            return ['ok' => false, 'error' => 'Directory must stay inside your home directory.'];
        }
        $abs = FileManager::resolve($username, $relDir);
        $homeReal = realpath($homeBase);
        if ($abs === null || $homeReal === false) {
            return ['ok' => false, 'error' => 'Directory must be inside your home directory.'];
        }
        $absReal = realpath($abs);
        if ($absReal === false) {
            // cPanel creates the FTP directory automatically when it does not exist yet.
            $parentReal = realpath(dirname($abs));
            if ($parentReal === false || !str_starts_with($parentReal, $homeReal . '/')
                || is_link(dirname($abs)) || is_file($abs)) {
                return ['ok' => false, 'error' => 'Directory must be inside your home directory.'];
            }
            if (!@mkdir($abs, 0755, false) && !is_dir($abs)) {
                return ['ok' => false, 'error' => 'Could not create the FTP directory.'];
            }
            $absReal = realpath($abs) ?: $abs;
        }
        if (!is_dir($absReal) || ($absReal !== $homeReal && !str_starts_with($absReal, $homeReal . '/')) || $absReal === $homeReal) {
            return ['ok' => false, 'error' => 'Directory must be a subfolder inside your home directory.'];
        }
        $cleanRel = trim(substr($absReal, strlen($homeReal)), '/');
        [$rc, $out] = self::run(['add', $ftpUser, $absReal, (string)$quotaMb], $pass . "\n" . $pass2 . "\n");
        if ($rc !== 0) {
            return ['ok' => false, 'error' => trim($out) !== '' ? trim($out) : 'The FTP account could not be created.'];
        }
        try {
            Connection::insert('ftp_accounts', [
                'user_id' => $userId, 'name' => $ftpUser, 'home' => $absReal,
                'domain_id' => $domainId > 0 ? $domainId : null,
                'rel_dir' => $cleanRel, 'quota_mb' => $quotaMb,
            ]);
        } catch (\Throwable $e) {
            self::run(['del', $ftpUser], '');
            return ['ok' => false, 'error' => $e->getMessage()];
        }
        Audit::log('ftp.create', $userId, $username, 'ftp', 0, '', 'ok', ['name' => $ftpUser, 'dir' => $cleanRel, 'quota' => $quotaMb, 'domain' => $domainName]);
        return ['ok' => true, 'error' => null, 'login' => $ftpUser];
    }

    public static function setPassword(int $userId, int $ftpId, string $pass, string $pass2): array
    {
        $row = Connection::one('SELECT * FROM ftp_accounts WHERE id = :i AND user_id = :u', ['i' => $ftpId, 'u' => $userId]);
        if ($row === null) {
            return ['ok' => false, 'error' => 'FTP account not found.'];
        }
        if (strlen($pass) < 8) {
            return ['ok' => false, 'error' => 'Password must be at least 8 characters.'];
        }
        if ($pass !== $pass2) {
            return ['ok' => false, 'error' => 'The two passwords do not match.'];
        }
        [$rc, $out] = self::run(['pass', (string)$row['name']], $pass . "\n" . $pass2 . "\n");
        if ($rc !== 0) {
            return ['ok' => false, 'error' => trim($out) ?: 'Failed to change the password.'];
        }
        return ['ok' => true, 'error' => null];
    }

    public static function setQuota(int $userId, int $ftpId, int $quotaMb): array
    {
        $row = Connection::one('SELECT * FROM ftp_accounts WHERE id = :i AND user_id = :u', ['i' => $ftpId, 'u' => $userId]);
        if ($row === null) {
            return ['ok' => false, 'error' => 'FTP account not found.'];
        }
        if ($quotaMb < 0 || $quotaMb > 1048576) {
            return ['ok' => false, 'error' => 'Quota must be between 0 (unlimited) and 1,048,576 MB.'];
        }
        [$rc, $out] = self::run(['quota', (string)$row['name'], (string)$quotaMb], '');
        if ($rc !== 0) {
            return ['ok' => false, 'error' => trim($out) ?: 'Failed to change the quota.'];
        }
        Connection::run('UPDATE ftp_accounts SET quota_mb = :q WHERE id = :i', ['q' => $quotaMb, 'i' => $ftpId]);
        Audit::log('ftp.quota', $userId, '', 'ftp', (string)$row['name'], '', 'ok', ['quota_mb' => $quotaMb]);
        return ['ok' => true, 'error' => null];
    }

    public static function delete(int $userId, int $ftpId): array
    {
        $row = Connection::one('SELECT * FROM ftp_accounts WHERE id = :i AND user_id = :u', ['i' => $ftpId, 'u' => $userId]);
        if ($row === null) {
            return ['ok' => false, 'error' => 'FTP account not found.'];
        }
        [$rc, $out] = self::run(['del', (string)$row['name']], '');
        if ($rc !== 0 && !str_contains(strtolower($out), 'unable to find')) {
            return ['ok' => false, 'error' => trim($out) ?: 'Failed to delete the FTP account.'];
        }
        Connection::run('DELETE FROM ftp_accounts WHERE id = :i', ['i' => $ftpId]);
        Audit::log('ftp.delete', $userId, '', 'ftp', (string)$row['name'], '', 'ok', []);
        return ['ok' => true, 'error' => null];
    }

    /** @return array{0:int,1:string} */
    private static function run(array $args, string $stdin): array
    {
        $cmd = ['sudo', '-n', self::HELPER];
        foreach ($args as $a) {
            $cmd[] = (string)$a;
        }
        $desc = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $proc = @proc_open($cmd, $desc, $pipes);
        if (!is_resource($proc)) {
            return [1, 'Failed to start the FTP helper.'];
        }
        fwrite($pipes[0], $stdin);
        fclose($pipes[0]);
        $out = (string)stream_get_contents($pipes[1]);
        $err = (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $rc = (int)proc_close($proc);
        $msg = trim($out . "\n" . $err);
        $msg = trim(preg_replace('/^Password:\s*$/m', '', $msg) ?? $msg);
        return [$rc, $msg];
    }
}
