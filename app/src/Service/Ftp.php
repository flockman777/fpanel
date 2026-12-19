<?php
declare(strict_types=1);
namespace Fpanel\Service;

use Fpanel\Database\Connection;
use Fpanel\Support\Audit;

/**
 * FTP Accounts — pure-ftpd virtual users (pure-pw), chrooted to the account's
 * document root. No Unix login is created for FTP users.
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
            'SELECT id, name, home, created_at FROM ftp_accounts WHERE user_id = :u ORDER BY name',
            ['u' => $userId]
        );
    }

    /** @return array{ok:bool,error?:?string} */
    public static function create(int $userId, string $username, string $ftpUser, string $pass, string $pass2): array
    {
        if (!self::available()) {
            return ['ok' => false, 'error' => 'FTP support is not installed on this server.'];
        }
        if (!preg_match('/^[a-z0-9][a-z0-9_]{2,15}$/', $ftpUser)) {
            return ['ok' => false, 'error' => 'FTP username: 3–16 characters, lowercase letters, digits and underscore.'];
        }
        if (strlen($pass) < 8) {
            return ['ok' => false, 'error' => 'Password must be at least 8 characters.'];
        }
        if ($pass !== $pass2) {
            return ['ok' => false, 'error' => 'The two passwords do not match.'];
        }
        if (Connection::value('SELECT id FROM ftp_accounts WHERE name = :n', ['n' => $ftpUser]) !== null) {
            return ['ok' => false, 'error' => 'That FTP username already exists.'];
        }
        $home = FileManager::home($username);
        if (!is_dir($home)) {
            return ['ok' => false, 'error' => 'Your home directory does not exist yet.'];
        }
        [$rc, $out] = self::run(['add', $ftpUser, $username], $pass . "\n" . $pass2 . "\n");
        if ($rc !== 0) {
            return ['ok' => false, 'error' => trim($out) !== '' ? trim($out) : 'The FTP account could not be created.'];
        }
        try {
            Connection::insert('ftp_accounts', [
                'user_id' => $userId, 'name' => $ftpUser, 'home' => $home,
            ]);
        } catch (\Throwable $e) {
            self::run(['del', $ftpUser], '');
            return ['ok' => false, 'error' => $e->getMessage()];
        }
        Audit::log('ftp.create', $userId, $username, 'ftp', 0, '', 'ok', ['name' => $ftpUser]);
        return ['ok' => true, 'error' => null];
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

    public static function delete(int $userId, int $ftpId): array
    {
        $row = Connection::one('SELECT * FROM ftp_accounts WHERE id = :i AND user_id = :u', ['i' => $ftpId, 'u' => $userId]);
        if ($row === null) {
            return ['ok' => false, 'error' => 'FTP account not found.'];
        }
        [$rc, $out] = self::run(['del', (string)$row['name']], '');
        if ($rc !== 0) {
            return ['ok' => false, 'error' => trim($out) ?: 'Failed to delete the FTP account.'];
        }
        Connection::run('DELETE FROM ftp_accounts WHERE id = :i', ['i' => $ftpId]);
        return ['ok' => true, 'error' => null];
    }

    /** @return array{0:int,1:string} */
    private static function run(array $args, string $stdin): array
    {
        $cmd = 'sudo -n ' . escapeshellarg(self::HELPER);
        foreach ($args as $a) {
            $cmd .= ' ' . escapeshellarg($a);
        }
        $desc = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $proc = proc_open($cmd, $desc, $pipes);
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
        return [$rc, trim($out . "\n" . $err)];
    }
}
