<?php
declare(strict_types=1);
namespace Fpanel\Service;

/** Runtime Manager: detect installed language runtimes/version managers. */
final class Runtimes
{
    public const RUNTIMES = [
        'node'   => ['Node.js',    'node',   ['node', '-v']],
        'python' => ['Python',     'python3',['python3', '--version']],
        'php'    => ['PHP',        'php',    ['php', '-v']],
        'bun'    => ['Bun',        'bun',    ['bun', '--version']],
        'deno'   => ['Deno',       'deno',   ['deno', '--version']],
        'ruby'   => ['Ruby',       'ruby',   ['ruby', '-v']],
        'go'     => ['Go',         'go',     ['go', 'version']],
        'rust'   => ['Rust',       'rustc',  ['rustc', '--version']],
        'perl'   => ['Perl',       'perl',   ['perl', '-v']],
        'pear'   => ['PEAR',       'pear',   ['pear', 'version']],
    ];

    /** App runtime kinds that can be registered as a systemd-backed app. */
    public const APP_KINDS = [
        'node'   => ['label' => 'Node.js', 'runtime' => 'node',   'entry' => 'server.js'],
        'python' => ['label' => 'Python',  'runtime' => 'python', 'entry' => 'wsgi.py'],
        'bun'    => ['label' => 'Bun',     'runtime' => 'bun',    'entry' => 'server.js'],
        'deno'   => ['label' => 'Deno',    'runtime' => 'deno',   'entry' => 'main.ts'],
        'ruby'   => ['label' => 'Ruby',    'runtime' => 'ruby',   'entry' => 'app.rb'],
        'go'     => ['label' => 'Go',      'runtime' => 'go',     'entry' => 'main.go'],
        'rust'   => ['label' => 'Rust',    'runtime' => 'rust',   'entry' => 'src/main.rs'],
    ];

    /** App kinds with availability and version for the UI. */
    public static function forApp(): array
    {
        $det = self::detect();
        $out = [];
        foreach (self::APP_KINDS as $kind => $meta) {
            $r = $det[$meta['runtime']] ?? ['installed' => false, 'version' => '', 'path' => ''];
            $out[$kind] = $meta + [
                'installed' => (bool)($r['installed'] ?? false),
                'version'   => (string)($r['version'] ?? ''),
                'path'      => (string)($r['path'] ?? ''),
            ];
        }
        return $out;
    }

    public static function versionFor(string $kind): string
    {
        $all = self::forApp();
        return (string)($all[$kind]['version'] ?? '');
    }

    public static function installedAppKinds(): array
    {
        return array_keys(array_filter(self::forApp(),
            static fn (array $r): bool => (bool)$r['installed']));
    }

    /** @return array<string,array{name:string,installed:bool,version:string,path:string}> */
    public static function detect(): array
    {
        $out = [];
        foreach (self::RUNTIMES as $key => [$name, $bin, $cmd]) {
            $path = self::which($bin);
            $ver  = '';
            if ($path !== '') {
                $lines = [];
                @exec(escapeshellarg($path) . ' ' . implode(' ', array_slice($cmd, 1)) . ' 2>&1', $lines);
                $verbatim = trim(implode(' ', array_slice($lines, 0, 2)));
                if (preg_match('/(\d+\.\d+(?:\.\d+)?)/', $verbatim, $m)) { $ver = $m[1]; }
                else { $ver = substr($verbatim, 0, 40); }
            }
            $out[$key] = ['name' => $name, 'installed' => $path !== '', 'version' => $ver, 'path' => $path];
        }
        return $out;
    }

    private static function which(string $bin): string
    {
        $out = [];
        @exec('command -v ' . escapeshellarg($bin) . ' 2>/dev/null', $out);
        return trim((string)($out[0] ?? ''));
    }
}
