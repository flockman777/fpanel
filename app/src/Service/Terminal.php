<?php
declare(strict_types=1);
namespace Fpanel\Service;

use Fpanel\Database\Connection;

/** On-demand web terminal (ttyd) behind the panel nginx, token in the path. */
final class Terminal
{
    private const HELPER = '/usr/local/sbin/fpanel-terminal';

    public static function available(): bool
    {
        return is_executable(self::HELPER) && is_executable('/usr/bin/ttyd');
    }

    public static function running(): bool
    {
        if (!self::available()) { return false; }
        $out = [];
        exec('sudo -n ' . escapeshellarg(self::HELPER) . ' status 2>&1', $out);
        return trim(implode('', $out)) === 'running';
    }

    public static function token(): string
    {
        return (string)(Connection::value("SELECT value FROM settings WHERE key = 'terminal_token'") ?? '');
    }

    public static function start(): array
    {
        if (!self::available()) {
            return ['ok' => false, 'error' => 'ttyd is not installed on this server.'];
        }
        $token = bin2hex(random_bytes(16));
        $out = [];
        exec('sudo -n ' . escapeshellarg(self::HELPER) . ' start ' . escapeshellarg($token) . ' 2>&1', $out, $rc);
        if ($rc !== 0) {
            return ['ok' => false, 'error' => 'Could not start the terminal: ' . trim(implode(' ', $out))];
        }
        Connection::run(
            "INSERT INTO settings (key, value, updated_at) VALUES ('terminal_token', :v, :t)
             ON CONFLICT(key) DO UPDATE SET value = :v2, updated_at = :t2",
            ['v' => $token, 't' => gmdate('c'), 'v2' => $token, 't2' => gmdate('c')]
        );
        return ['ok' => true, 'error' => null, 'url' => '/terminal/' . $token . '/'];
    }

    public static function stop(): array
    {
        $out = [];
        exec('sudo -n ' . escapeshellarg(self::HELPER) . ' stop 2>&1', $out, $rc);
        Connection::run("DELETE FROM settings WHERE key = 'terminal_token'");
        return $rc === 0 ? ['ok' => true, 'error' => null] : ['ok' => false, 'error' => trim(implode(' ', $out))];
    }
}
