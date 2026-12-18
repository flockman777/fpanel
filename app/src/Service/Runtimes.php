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
