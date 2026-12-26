<?php
declare(strict_types=1);
namespace Fpanel\Service;

/**
 * MongoDB-compatible server per panel account.
 *
 * Uses the open-source FerretDB v1 binary (Apache-2.0, SQLite backend) already
 * installed on the server. Each activated account gets its own process on a
 * private unix socket with its own SQLite data directory; nothing is exposed
 * on TCP. (FerretDB v1 has no user authentication, so access control is the
 * filesystem permission of the account's private socket.)
 */
final class Ferret
{
    private const BIN = '/usr/local/bin/ferretdb1';

    public static function running(): bool
    {
        $out = [];
        exec('systemctl is-active fpanel-ferretdb 2>/dev/null', $out);
        return trim(implode('', $out)) === 'active';
    }

    public static function version(): string
    {
        $out = [];
        @exec(self::BIN . ' --version 2>&1', $out);
        foreach ($out as $line) {
            if (preg_match('/version:\s*(\S+)/', $line, $m)) {
                return $m[1];
            }
        }
        return '';
    }

    private static function username(string $username): string
    {
        if (!preg_match('/^[A-Za-z0-9._-]{1,64}$/', $username) || str_contains($username, '..')) {
            throw new \InvalidArgumentException('Invalid account name.');
        }
        return $username;
    }

    /** @return array{sock:string,dir:string,data:string,state:string,pid:string,log:string,meta:string} */
    public static function paths(string $username): array
    {
        $base = '/var/www/' . self::username($username) . '/.local/apps';
        $dir  = $base . '/mongodb';
        return [
            'sock'  => $base . '/run/mongodb.sock',
            'dir'   => $dir,
            'data'  => $dir . '/data',
            'state' => $dir . '/state',
            'pid'   => $dir . '/mongodb.pid',
            'log'   => $dir . '/mongodb.log',
            'meta'  => $dir . '/meta.json',
        ];
    }

    private static function ensureDirs(string $username): void
    {
        $home = '/var/www/' . self::username($username);
        if (!is_dir($home)) {
            @mkdir($home, 0750, true);
        }
        $p = self::paths($username);
        foreach ([$p['dir'], $p['data'], $p['state'], dirname($p['sock'])] as $d) {
            if (!is_dir($d)) {
                @mkdir($d, 0750, true);
            }
        }
    }

    private static function activated(string $username): bool
    {
        $p = self::paths($username);
        if (!is_file($p['meta'])) {
            return false;
        }
        $j = json_decode((string)@file_get_contents($p['meta']), true);
        return is_array($j) && !empty($j['active']);
    }

    private static function pidAlive(string $username): array
    {
        $p = self::paths($username);
        if (!is_file($p['pid'])) {
            return ['pid' => null, 'alive' => false];
        }
        $pid = (int)trim((string)@file_get_contents($p['pid']));
        if ($pid <= 1) {
            return ['pid' => null, 'alive' => false];
        }
        $alive = is_dir('/proc/' . $pid);
        if ($alive && !file_exists($p['sock'])) {
            $alive = false;
        }
        return ['pid' => $alive ? $pid : null, 'alive' => $alive];
    }

    /** @return array<string,mixed> */
    public static function status(string $username): array
    {
        $p = self::paths($username);
        $info = self::pidAlive($username);
        $sock = $p['sock'];
        return [
            'binary'    => is_executable(self::BIN),
            'activated' => self::activated($username),
            'running'   => $info['alive'],
            'pid'       => $info['pid'],
            'socket'    => $sock,
            'uri'       => 'mongodb://' . rawurlencode($sock) . '/',
            'data_dir'  => $p['data'],
            'data_bytes'=> UserCache::dirSize($p['data']),
            'version'   => self::version(),
        ];
    }

    /** @return array{ok:bool,error:?string} */
    public static function activate(string $username): array
    {
        if (!is_executable(self::BIN)) {
            return ['ok' => false, 'error' => 'The MongoDB-compatible server binary is not installed.'];
        }
        self::ensureDirs($username);
        $p = self::paths($username);
        @file_put_contents($p['meta'], json_encode(['active' => true]) . "\n", LOCK_EX);
        @chmod($p['meta'], 0600);
        return self::start($username);
    }

    /** @return array{ok:bool,error:?string} */
    public static function start(string $username): array
    {
        if (!is_executable(self::BIN)) {
            return ['ok' => false, 'error' => 'The MongoDB-compatible server binary is not installed.'];
        }
        if (!self::activated($username)) {
            return ['ok' => false, 'error' => 'MongoDB is not active for your account yet.'];
        }
        $cur = self::pidAlive($username);
        if ($cur['alive']) {
            return ['ok' => true, 'error' => null];
        }
        self::ensureDirs($username);
        $p = self::paths($username);
        @unlink($p['pid']);
        @unlink($p['sock']);
        @file_put_contents($p['log'], '');
        $cmd = 'nohup ' . escapeshellarg(self::BIN)
             . ' --handler=sqlite'
             . ' --sqlite-url=' . escapeshellarg('file:' . $p['data'] . '/')
             . ' --state-dir=' . escapeshellarg($p['state'])
             . ' --listen-addr=' . escapeshellarg('')
             . ' --listen-unix=' . escapeshellarg($p['sock'])
             . ' --debug-addr=' . escapeshellarg('')
             . ' --telemetry=disable'
             . ' >> ' . escapeshellarg($p['log']) . ' 2>&1 < /dev/null &'
             . ' echo $! > ' . escapeshellarg($p['pid']);
        exec($cmd);
        $ok = false;
        for ($i = 0; $i < 50; $i++) {
            usleep(100000);
            if (self::pidAlive($username)['alive']) {
                $ok = true;
                break;
            }
        }
        if (!$ok) {
            $lines = @file($p['log'], FILE_IGNORE_NEW_LINES) ?: [];
            $msg = implode(' ', array_slice($lines, -3));
            @unlink($p['pid']);
            @unlink($p['sock']);
            return ['ok' => false, 'error' => 'Could not start MongoDB' . ($msg !== '' ? ': ' . substr($msg, 0, 300) : '.')];
        }
        return ['ok' => true, 'error' => null];
    }

    /** @return array{ok:bool,error:?string} */
    public static function stop(string $username): array
    {
        $p = self::paths($username);
        $cur = self::pidAlive($username);
        if ($cur['alive'] && $cur['pid'] !== null) {
            $pid = $cur['pid'];
            if (function_exists('posix_kill')) {
                @posix_kill($pid, 15);
            } else {
                @exec('kill -TERM ' . (int)$pid . ' 2>/dev/null');
            }
            for ($i = 0; $i < 40; $i++) {
                usleep(100000);
                if (!is_dir('/proc/' . $pid)) {
                    break;
                }
            }
            if (is_dir('/proc/' . $pid) && function_exists('posix_kill')) {
                @posix_kill($pid, 9);
                usleep(200000);
            }
        }
        @unlink($p['pid']);
        @unlink($p['sock']);
        return ['ok' => true, 'error' => null];
    }

    /** Stop the server and remove its configuration; the data directory stays. */
    public static function deactivate(string $username): array
    {
        self::stop($username);
        $p = self::paths($username);
        @unlink($p['meta']);
        @unlink($p['pid']);
        @unlink($p['sock']);
        return ['ok' => true, 'error' => null];
    }
}
