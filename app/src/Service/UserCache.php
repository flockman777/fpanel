<?php
declare(strict_types=1);
namespace Fpanel\Service;

/**
 * Per-account cache services: Redis, Valkey and Memcached.
 *
 * Each panel account gets its own user-level daemon listening on a private
 * unix socket under <home>/.local/apps/run/<service>.sock, with its own
 * data directory and memory limit. Nothing is shared with other accounts and
 * no root access is needed (the panel runs as www-data, which owns the home).
 */
final class UserCache
{
    public const SVCS = [
        'redis' => [
            'label' => 'Redis', 'bin' => '/usr/bin/redis-server', 'default_mb' => 128,
            'desc' => 'A personal Redis instance running on a unix socket for your account. Use it as a cache, session store, or message broker — fast, secure, and isolated to your user.',
        ],
        'valkey' => [
            'label' => 'Valkey', 'bin' => '/usr/bin/valkey-server', 'default_mb' => 128,
            'desc' => 'A personal Valkey instance running on a unix socket for your account. Use it as a cache, session store, or message broker — fast, secure, and isolated to your user.',
        ],
        'memcached' => [
            'label' => 'Memcached', 'bin' => '/usr/bin/memcached', 'default_mb' => 64,
            'desc' => 'A high-performance in-memory key-value store on a unix socket. Speed up your applications by caching database queries and rendered page content.',
        ],
    ];

    public const MEM_OPTIONS = [64, 128, 256, 512];

    private static function username(string $username): string
    {
        if (!preg_match('/^[A-Za-z0-9._-]{1,64}$/', $username) || str_contains($username, '..')) {
            throw new \InvalidArgumentException('Invalid account name.');
        }
        return $username;
    }

    public static function home(string $username): string
    {
        return '/var/www/' . self::username($username);
    }

    public static function base(string $username): string
    {
        return self::home($username) . '/.local/apps';
    }

    /** @return array{base:string,sock:string,dir:string,data:string,pid:string,conf:string,log:string,meta:string} */
    public static function paths(string $username, string $svc): array
    {
        $base = self::base($username);
        $dir  = $base . '/' . $svc;
        return [
            'base' => $base,
            'sock' => $base . '/run/' . $svc . '.sock',
            'dir'  => $dir,
            'data' => $dir . '/data',
            'pid'  => $dir . '/' . $svc . '.pid',
            'conf' => $dir . '/' . $svc . '.conf',
            'log'  => $dir . '/' . $svc . '.log',
            'meta' => $dir . '/meta.json',
        ];
    }

    public static function available(string $svc): bool
    {
        return isset(self::SVCS[$svc]) && is_executable(self::SVCS[$svc]['bin']);
    }

    /** @return array{installed:bool,memory_mb:int} */
    private static function meta(string $username, string $svc): array
    {
        $p = self::paths($username, $svc);
        $default = self::SVCS[$svc]['default_mb'];
        $installed = $svc === 'memcached' ? false : true;
        if (is_file($p['meta'])) {
            $j = json_decode((string)@file_get_contents($p['meta']), true);
            if (is_array($j)) {
                if (isset($j['installed'])) {
                    $installed = (bool)$j['installed'];
                }
                $mb = (int)($j['memory_mb'] ?? $default);
                if (in_array($mb, self::MEM_OPTIONS, true)) {
                    $default = $mb;
                }
            }
        }
        if ($svc !== 'memcached' && !is_executable(self::SVCS[$svc]['bin'])) {
            $installed = false;
        }
        return ['installed' => $installed, 'memory_mb' => $default];
    }

    private static function writeMeta(string $username, string $svc, array $meta): void
    {
        $p = self::paths($username, $svc);
        self::ensureDirs($username, $svc);
        @file_put_contents($p['meta'], json_encode($meta) . "\n", LOCK_EX);
        @chmod($p['meta'], 0600);
    }

    private static function ensureDirs(string $username, string $svc): void
    {
        $home = self::home($username);
        if (!is_dir($home)) {
            @mkdir($home, 0750, true);
        }
        $p = self::paths($username, $svc);
        foreach ([$p['base'], $p['base'] . '/run', $p['dir'], $p['data']] as $d) {
            if (!is_dir($d)) {
                @mkdir($d, 0750, true);
            }
        }
    }

    private static function pidInfo(string $username, string $svc): array
    {
        $p = self::paths($username, $svc);
        if (!is_file($p['pid'])) {
            return ['pid' => null, 'alive' => false];
        }
        $pid = (int)trim((string)@file_get_contents($p['pid']));
        if ($pid <= 1) {
            return ['pid' => null, 'alive' => false];
        }
        $alive = is_dir('/proc/' . $pid);
        if ($alive && function_exists('posix_kill')) {
            $alive = @posix_kill($pid, 0);
        }
        if ($alive && !file_exists($p['sock'])) {
            // Give a daemon that is still starting a moment to create its socket.
            $alive = false;
        }
        return ['pid' => $alive ? $pid : null, 'alive' => $alive];
    }

    /** @return array<string,mixed> */
    public static function status(string $username, string $svc): array
    {
        $meta = self::meta($username, $svc);
        $p = self::paths($username, $svc);
        $info = self::pidInfo($username, $svc);
        return [
            'svc'         => $svc,
            'label'       => self::SVCS[$svc]['label'],
            'bin_ok'      => self::available($svc),
            'installed'   => $meta['installed'],
            'running'     => $info['alive'],
            'pid'         => $info['pid'],
            'socket'      => $p['sock'],
            'data_dir'    => $p['data'],
            'data_bytes'  => self::dirSize($p['data']),
            'memory_mb'   => $meta['memory_mb'],
            'samples'     => self::samples($username, $svc),
        ];
    }

    /** @return array<string,string> language => snippet */
    public static function samples(string $username, string $svc): array
    {
        $sock = self::paths($username, $svc)['sock'];
        if ($svc === 'memcached') {
            return [
                'PHP' => "\$mc = new Memcached();\n\$mc->addServer('{$sock}', 0);",
                'Python' => "from pymemcache.client.base import Client\nmc = Client('unix:{$sock}')",
                'Node.js' => "const Memcached = require('memcached');\nconst mc = new Memcached('unix:{$sock}');",
            ];
        }
        $q = $sock;
        return [
            'PHP' => "\$redis = new Redis();\n\$redis->connect('{$q}');",
            'Python' => "import redis\nr = redis.Redis(unix_socket_path='{$q}')",
            'Node.js' => "const Redis = require('ioredis');\nconst redis = new Redis('{$q}');",
        ];
    }

    private static function renderConf(string $username, string $svc, int $memMb): string
    {
        $p = self::paths($username, $svc);
        $name = $svc; // binary name; config grammar is identical for redis/valkey
        return "# Generated by FPanel for {$username} ({$svc})\n"
            . "port 0\n"
            . "unixsocket {$p['sock']}\n"
            . "unixsocketperm 700\n"
            . "daemonize yes\n"
            . "pidfile {$p['pid']}\n"
            . "dir {$p['data']}\n"
            . "dbfilename dump.rdb\n"
            . "save 900 1\n"
            . "save 300 10\n"
            . "save 60 10000\n"
            . "appendonly no\n"
            . "maxmemory {$memMb}mb\n"
            . "maxmemory-policy allkeys-lru\n"
            . "logfile {$p['log']}\n"
            . "databases 16\n"
            . "protected-mode no\n"
            . "bind 127.0.0.1\n"
            . "tcp-backlog 32\n";
    }

    /** @return array{ok:bool,error:?string} */
    public static function installMemcached(string $username, int $memoryMb): array
    {
        if (!in_array($memoryMb, self::MEM_OPTIONS, true)) {
            return ['ok' => false, 'error' => 'Invalid memory limit.'];
        }
        if (!self::available('memcached')) {
            return ['ok' => false, 'error' => 'The memcached binary is not installed on this server.'];
        }
        self::writeMeta($username, 'memcached', ['installed' => true, 'memory_mb' => $memoryMb]);
        return self::start($username, 'memcached');
    }

    /** @return array{ok:bool,error:?string} */
    public static function start(string $username, string $svc): array
    {
        if (!self::available($svc)) {
            return ['ok' => false, 'error' => 'The ' . self::SVCS[$svc]['label'] . ' binary is not installed.'];
        }
        $meta = self::meta($username, $svc);
        if (!$meta['installed']) {
            return ['ok' => false, 'error' => self::SVCS[$svc]['label'] . ' is not installed for your account yet.'];
        }
        $p = self::paths($username, $svc);
        $cur = self::pidInfo($username, $svc);
        if ($cur['alive']) {
            return ['ok' => true, 'error' => null];
        }
        self::ensureDirs($username, $svc);
        @unlink($p['pid']);
        @unlink($p['sock']);
        $bin = self::SVCS[$svc]['bin'];
        if ($svc === 'memcached') {
            $cmd = escapeshellarg($bin) . ' -d -s ' . escapeshellarg($p['sock'])
                 . ' -a 700 -m ' . (int)$meta['memory_mb']
                 . ' -p 0 -U 0 -c 256 -t 2 -P ' . escapeshellarg($p['pid'])
                 . ' 2>&1';
        } else {
            @file_put_contents($p['conf'], self::renderConf($username, $svc, (int)$meta['memory_mb']), LOCK_EX);
            @chmod($p['conf'], 0600);
            $cmd = escapeshellarg($bin) . ' ' . escapeshellarg($p['conf']) . ' 2>&1';
        }
        $out = [];
        exec($cmd, $out, $rc);
        $ok = false;
        for ($i = 0; $i < 30; $i++) {
            usleep(100000);
            if (self::pidInfo($username, $svc)['alive']) {
                $ok = true;
                break;
            }
        }
        if (!$ok) {
            $log = '';
            if (is_file($p['log'])) {
                $lines = @file($p['log'], FILE_IGNORE_NEW_LINES) ?: [];
                $log = implode(' ', array_slice($lines, -3));
            }
            $msg = trim(implode(' ', $out));
            if ($msg === '') {
                $msg = $log;
            }
            return ['ok' => false, 'error' => 'Could not start ' . self::SVCS[$svc]['label'] . ($msg !== '' ? ': ' . substr($msg, 0, 300) : '.')];
        }
        return ['ok' => true, 'error' => null];
    }

    /** @return array{ok:bool,error:?string} */
    public static function stop(string $username, string $svc): array
    {
        $p = self::paths($username, $svc);
        $cur = self::pidInfo($username, $svc);
        if ($cur['alive'] && $cur['pid'] !== null) {
            $pid = $cur['pid'];
            if (function_exists('posix_kill')) {
                @posix_kill($pid, 15); // SIGTERM (Redis/Valkey save the dataset)
            } else {
                @exec('kill -TERM ' . (int)$pid . ' 2>/dev/null');
            }
            for ($i = 0; $i < 50; $i++) {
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

    /** @return array{ok:bool,error:?string} */
    public static function setMemory(string $username, string $svc, int $memoryMb): array
    {
        if (!in_array($memoryMb, self::MEM_OPTIONS, true)) {
            return ['ok' => false, 'error' => 'Invalid memory limit.'];
        }
        $meta = self::meta($username, $svc);
        if (!$meta['installed']) {
            return ['ok' => false, 'error' => 'Install the service first.'];
        }
        $meta['memory_mb'] = $memoryMb;
        self::writeMeta($username, $svc, $meta);
        return ['ok' => true, 'error' => null];
    }

    /** @return array{ok:bool,error:?string,bytes:int} */
    public static function flush(string $username, string $svc): array
    {
        $p = self::paths($username, $svc);
        if (!self::pidInfo($username, $svc)['alive']) {
            return ['ok' => false, 'error' => 'The service is not running.', 'bytes' => 0];
        }
        $fp = @stream_socket_client('unix://' . $p['sock'], $errno, $errstr, 2.0);
        if ($fp === false) {
            return ['ok' => false, 'error' => 'Cannot connect to the socket: ' . $errstr, 'bytes' => 0];
        }
        stream_set_timeout($fp, 2);
        if ($svc === 'memcached') {
            fwrite($fp, "flush_all\r\n");
            $reply = (string)fgets($fp, 128);
            fclose($fp);
            return str_starts_with($reply, 'OK')
                ? ['ok' => true, 'error' => null, 'bytes' => 0]
                : ['ok' => false, 'error' => 'Unexpected reply: ' . trim($reply), 'bytes' => 0];
        }
        fwrite($fp, "*1\r\n\$8\r\nFLUSHALL\r\n");
        $reply = (string)fgets($fp, 128);
        fclose($fp);
        return str_starts_with($reply, '+OK')
            ? ['ok' => true, 'error' => null, 'bytes' => 0]
            : ['ok' => false, 'error' => 'Unexpected reply: ' . trim($reply), 'bytes' => 0];
    }

    /** Stop the service and remove its configuration; persistent data is kept. */
    public static function uninstall(string $username, string $svc): array
    {
        self::stop($username, $svc);
        $p = self::paths($username, $svc);
        @unlink($p['conf']);
        @unlink($p['pid']);
        @unlink($p['log']);
        @unlink($p['sock']);
        if ($svc === 'memcached') {
            @unlink($p['meta']);
        } else {
            $meta = self::meta($username, $svc);
            $meta['installed'] = true;
            self::writeMeta($username, $svc, $meta);
        }
        return ['ok' => true, 'error' => null];
    }

    public static function dirSize(string $dir): int
    {
        if (!is_dir($dir)) {
            return 0;
        }
        $bytes = 0;
        $n = 0;
        try {
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::LEAVES_ONLY
            );
            foreach ($it as $f) {
                if ($f->isFile() && !$f->isLink()) {
                    $bytes += (int)$f->getSize();
                    if (++$n > 5000) {
                        break;
                    }
                }
            }
        } catch (\Throwable $e) {
            return $bytes;
        }
        return $bytes;
    }
}
