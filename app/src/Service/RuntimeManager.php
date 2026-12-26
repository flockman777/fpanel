<?php
declare(strict_types=1);
namespace Fpanel\Service;

/**
 * Runtime Manager: install and manage multiple versions of language runtimes.
 *
 * All real work happens through the root helper /usr/local/sbin/fpanel-runtime,
 * which wraps mise with a fixed, isolated data directory
 * (/var/lib/fpanel/runtimes). PHP (www-data) never writes there directly.
 * Upstream version lists are cached under var/cache so page loads stay fast.
 */
final class RuntimeManager
{
    public const HELPER = '/usr/local/sbin/fpanel-runtime';
    public const MISE = '/usr/local/bin/mise';
    public const DATA = '/var/lib/fpanel/runtimes/data';
    public const SHIMS = self::DATA . '/shims';
    public const CACHE_TTL = 21600; // 6 hours
    /** How many stable releases are shown in the version <select> (all are cached). */
    public const DISPLAY_LIMIT = 20;

    /** Runtime metadata, in the same order as the cPanel Runtime Manager table. */
    public const RUNTIMES = [
        'node' => [
            'label' => 'Node.js',
            'slug' => 'nodejs',
            'title' => 'Node.js Runtime',
            'tagline' => 'JavaScript runtime',
            'description' => "JavaScript runtime built on Chrome's V8 engine. Install multiple versions with full npm and yarn support for your server-side applications.",
            'icon' => '/assets/img/langs/nodejs.svg',
            'version_label' => 'Version',
            'latest_label' => 'Latest Recommended',
            'check' => 'node --version',
            'features' => [
                ['node', 'JavaScript runtime built on Chrome\'s V8 engine'],
                ['npm', 'Package manager'],
                ['npx', 'Package runner'],
                ['yarn', 'Alternative package manager'],
                ['Express, Next.js, NestJS', 'and more'],
            ],
        ],
        'python' => [
            'label' => 'Python',
            'slug' => 'python',
            'title' => 'Python Runtime',
            'tagline' => 'Scripting language',
            'description' => 'Install multiple Python versions with pip and virtualenv support for Django, Flask, FastAPI, and other Python frameworks.',
            'icon' => '/assets/img/langs/python.svg',
            'version_label' => 'Version',
            'latest_label' => 'Latest Recommended',
            'check' => 'python3 --version',
            'features' => [
                ['python', 'High-level, general-purpose language'],
                ['pip', 'Package installer'],
                ['venv', 'Virtual environment support'],
                ['Django, Flask, FastAPI', 'Celery and more'],
            ],
        ],
        'go' => [
            'label' => 'Go',
            'slug' => 'go',
            'title' => 'Go Runtime',
            'tagline' => 'Compiled language',
            'description' => 'Fast, statically typed language for building reliable and efficient software. Install multiple Go versions with full module and toolchain support.',
            'icon' => '/assets/img/langs/go.svg',
            'version_label' => 'Version',
            'latest_label' => 'Latest Stable',
            'check' => 'go version',
            'features' => [
                ['go', 'Compiler and runtime'],
                ['go mod', 'Module management'],
                ['go build / go test', 'Build toolchain'],
                ['Gin, Echo, Fiber', 'gRPC and more'],
            ],
        ],
        'ruby' => [
            'label' => 'Ruby',
            'slug' => 'ruby',
            'title' => 'Ruby Runtime',
            'tagline' => 'Scripting language',
            'description' => 'Install multiple Ruby versions with full gem and bundler support for Rails, Sinatra, and other Ruby frameworks.',
            'icon' => '/assets/img/langs/ruby.svg',
            'version_label' => 'Version',
            'latest_label' => 'Latest Recommended',
            'check' => 'ruby --version',
            'features' => [
                ['ruby', 'Dynamic, object-oriented language'],
                ['gem', 'Package manager'],
                ['bundler', 'Dependency manager'],
                ['Rails, Sinatra, Hanami', 'and more'],
            ],
        ],
        'rust' => [
            'label' => 'Rust',
            'slug' => 'rust',
            'title' => 'Rust Programming Language',
            'tagline' => 'Systems language',
            'description' => 'Install Rust at user level with full cargo support. Build blazingly fast, memory-safe programs without a runtime or garbage collector.',
            'icon' => '/assets/img/langs/rust.svg',
            'version_label' => 'Channel',
            'latest_label' => 'Stable Recommended',
            'check' => 'rustc --version',
            'features' => [
                ['rustc', 'Rust compiler'],
                ['cargo', 'Build system and package manager'],
                ['rustfmt', 'Code formatter'],
                ['Memory-safe, zero-cost abstractions', 'no GC'],
            ],
        ],
        'bun' => [
            'label' => 'Bun',
            'slug' => 'bun',
            'title' => 'Bun Runtime',
            'tagline' => 'JS runtime',
            'description' => 'The incredibly fast JavaScript runtime, package manager, and bundler — all in one tool. Bun is a drop-in Node.js alternative with native TypeScript support and up to 3× faster execution speed.',
            'icon' => '/assets/img/langs/bun.svg',
            'version_label' => 'Version',
            'latest_label' => 'Latest Recommended',
            'check' => 'bun --version',
            'features' => [
                ['bun', 'Blazing fast JavaScript & TypeScript runtime (no config for TS)'],
                ['bun install', 'Up to 25× faster than npm, fully compatible'],
                ['bun build', 'Built-in bundler and transpiler for production'],
                ['bun test', 'Jest-compatible test runner, zero config'],
                ['Drop-in Node.js replacement', 'existing npm packages just work'],
            ],
        ],
        'deno' => [
            'label' => 'Deno',
            'slug' => 'deno',
            'title' => 'Deno Runtime',
            'tagline' => 'JS runtime',
            'description' => 'A secure, modern JavaScript and TypeScript runtime built on V8. Deno runs TypeScript natively, enforces explicit security permissions, and ships with built-in tools — no npm, no node_modules.',
            'icon' => '/assets/img/langs/deno.svg',
            'version_label' => 'Version',
            'latest_label' => 'Latest Recommended',
            'check' => 'deno --version',
            'features' => [
                ['TypeScript native', 'runs .ts files directly, no build step'],
                ['Secure by default', 'explicit file, network, and env access grants'],
                ['Built-in tools', 'formatter, linter, test runner, bundler included'],
                ['npm compatible', 'use npm packages via npm: specifier'],
                ['deno compile', 'create standalone single-file executables'],
            ],
        ],
    ];

    /** Card order on the Runtime Manager overview (matches the reference UI). */
    public const MANAGE_ORDER = ['rust', 'node', 'python', 'ruby', 'go', 'bun', 'deno'];

    public static function keyForSlug(string $slug): ?string
    {
        foreach (self::RUNTIMES as $key => $meta) {
            if ($meta['slug'] === $slug) {
                return $key;
            }
        }
        return null;
    }

    public static function isValidRuntime(string $key): bool
    {
        return isset(self::RUNTIMES[$key]);
    }

    public static function isValidVersion(string $version): bool
    {
        return preg_match('/^[0-9]+(\.[0-9]+){1,2}$/', $version) === 1;
    }

    /** Safe redirect target for a runtime detail page slug. */
    public static function backUrl(string $slug): string
    {
        $key = self::keyForSlug($slug);
        return $key !== null ? '/runtime-manager/' . self::RUNTIMES[$key]['slug'] : '/runtime-manager';
    }

    public static function ready(): bool
    {
        return is_executable(self::HELPER) && is_executable(self::MISE);
    }

    /** Version of the mise engine, or '' when unavailable. */
    public static function miseVersion(): string
    {
        static $ver = null;
        if ($ver !== null) {
            return $ver;
        }
        if (!self::ready()) {
            return $ver = '';
        }
        $r = self::helper(['version']);
        if (!$r['ok']) {
            return $ver = '';
        }
        $line = trim((string)strtok($r['out'], "\n"));
        // "2026.12.18 linux-x64 (2026-12-25)" -> "v2026.12.18"
        if (preg_match('/^([0-9]+(?:\.[0-9]+)+)/', $line, $m)) {
            return $ver = 'v' . $m[1];
        }
        return $ver = $line;
    }

    /**
     * Managed installations reported by mise.
     *
     * @return array{ok:bool,error:?string,items:array<string,array<int,array{version:string,active:bool,path:string}>>}
     */
    public static function managed(): array
    {
        $empty = ['ok' => false, 'error' => null, 'items' => []];
        if (!self::ready()) {
            $empty['error'] = 'The Runtime Manager engine is not installed on this server.';
            return $empty;
        }
        $r = self::helper(['list']);
        if (!$r['ok']) {
            $empty['error'] = (string)$r['error'];
            return $empty;
        }
        $json = json_decode($r['out'], true);
        if (!is_array($json)) {
            $empty['error'] = 'Could not read the managed runtime list.';
            return $empty;
        }
        $items = [];
        foreach (self::RUNTIMES as $key => $_meta) {
            $items[$key] = [];
            $rows = $json[$key] ?? [];
            if (!is_array($rows)) {
                continue;
            }
            foreach ($rows as $row) {
                if (!is_array($row) || empty($row['installed'])) {
                    continue;
                }
                $v = (string)($row['version'] ?? '');
                if (!self::isValidVersion($v)) {
                    continue;
                }
                $items[$key][] = [
                    'version' => $v,
                    'active' => !empty($row['active']),
                    'path' => (string)($row['install_path'] ?? ''),
                ];
            }
            usort($items[$key], static function (array $a, array $b): int {
                if ($a['active'] !== $b['active']) {
                    return $a['active'] ? -1 : 1;
                }
                return version_compare($b['version'], $a['version']);
            });
        }
        return ['ok' => true, 'error' => null, 'items' => $items];
    }

    /**
     * Stable upstream version list per runtime (newest first), cached on disk.
     *
     * @return array{ok:bool,error:?string,fetched_at:int,versions:array<string,array<int,string>>,stale:bool}
     */
    public static function versions(bool $refresh = false): array
    {
        $cacheFile = self::cacheFile();
        $cached = null;
        if (is_file($cacheFile)) {
            $raw = @file_get_contents($cacheFile);
            $data = is_string($raw) ? json_decode($raw, true) : null;
            if (is_array($data) && isset($data['versions']) && is_array($data['versions'])) {
                $cached = $data;
            }
        }
        $fresh = $cached !== null && (time() - (int)($cached['fetched_at'] ?? 0)) < self::CACHE_TTL;
        if (!$refresh && $fresh) {
            return [
                'ok' => true,
                'error' => null,
                'fetched_at' => (int)$cached['fetched_at'],
                'versions' => self::normalizeVersionMap((array)$cached['versions']),
                'stale' => false,
            ];
        }

        $out = ['ok' => false, 'error' => null, 'fetched_at' => 0, 'versions' => [], 'stale' => false];
        if (!self::ready()) {
            $out['error'] = 'The Runtime Manager engine is not installed on this server.';
        } else {
            $r = self::helper(['versions-all']);
            if ($r['ok']) {
                $map = [];
                foreach (explode("\n", $r['out']) as $line) {
                    $parts = explode("\t", trim($line));
                    if (count($parts) !== 2) {
                        continue;
                    }
                    [$key, $ver] = $parts;
                    if (!isset(self::RUNTIMES[$key]) || !self::isValidVersion($ver)) {
                        continue;
                    }
                    $map[$key][] = $ver;
                }
                $map = self::normalizeVersionMap($map);
                $hasAny = false;
                foreach ($map as $list) {
                    if ($list !== []) {
                        $hasAny = true;
                        break;
                    }
                }
                if ($hasAny) {
                    $out = [
                        'ok' => true,
                        'error' => null,
                        'fetched_at' => time(),
                        'versions' => $map,
                        'stale' => false,
                    ];
                    self::saveCache($cacheFile, $out);
                } else {
                    $out['error'] = 'No stable upstream versions could be loaded.';
                }
            } else {
                $out['error'] = (string)$r['error'];
            }
        }

        if (!$out['ok'] && $cached !== null) {
            // Keep the page usable with the previous list when upstream is unreachable.
            return [
                'ok' => true,
                'error' => $out['error'] !== null ? 'Showing cached versions: ' . $out['error'] : null,
                'fetched_at' => (int)($cached['fetched_at'] ?? 0),
                'versions' => self::normalizeVersionMap((array)$cached['versions']),
                'stale' => true,
            ];
        }
        return $out;
    }

    public static function install(string $key, string $version): array
    {
        if (!self::isValidRuntime($key)) {
            return ['ok' => false, 'error' => 'Unknown runtime.'];
        }
        $label = self::RUNTIMES[$key]['label'];
        $version = trim($version);
        if (!self::isValidVersion($version)) {
            return ['ok' => false, 'error' => 'Choose a valid version.'];
        }
        $all = self::versions(false);
        $known = (array)($all['versions'][$key] ?? []);
        if ($known !== [] && !in_array($version, $known, true)) {
            return ['ok' => false, 'error' => $label . ' ' . $version . ' is not a stable upstream release.'];
        }
        if (!self::ready()) {
            return ['ok' => false, 'error' => 'The Runtime Manager engine is not installed on this server.'];
        }
        $r = self::helper(['install', $key, $version]);
        if (!$r['ok']) {
            return ['ok' => false, 'error' => $r['error']];
        }
        return [
            'ok' => true,
            'error' => null,
            'message' => $label . ' ' . $version . ' installed and activated.',
        ];
    }

    public static function remove(string $key, string $version): array
    {
        if (!self::isValidRuntime($key)) {
            return ['ok' => false, 'error' => 'Unknown runtime.'];
        }
        $label = self::RUNTIMES[$key]['label'];
        $version = trim($version);
        if (!self::isValidVersion($version)) {
            return ['ok' => false, 'error' => 'Choose a valid version.'];
        }
        if (!self::ready()) {
            return ['ok' => false, 'error' => 'The Runtime Manager engine is not installed on this server.'];
        }
        $r = self::helper(['remove', $key, $version]);
        if (!$r['ok']) {
            return ['ok' => false, 'error' => $r['error']];
        }
        return [
            'ok' => true,
            'error' => null,
            'message' => $label . ' ' . $version . ' removed.',
        ];
    }

    /** Install/activate the newest stable upstream version of a runtime. */
    public static function updateToLatest(string $key): array
    {
        if (!self::isValidRuntime($key)) {
            return ['ok' => false, 'error' => 'Unknown runtime.'];
        }
        $all = self::versions(false);
        $latest = (string)($all['versions'][$key][0] ?? '');
        if ($latest === '') {
            return ['ok' => false, 'error' => 'Could not determine the latest release.'];
        }
        $m = self::managed();
        $active = '';
        foreach ((array)($m['items'][$key] ?? []) as $it) {
            if (!empty($it['active'])) {
                $active = (string)$it['version'];
                break;
            }
        }
        if ($active === $latest) {
            return ['ok' => false, 'error' => self::RUNTIMES[$key]['label'] . ' is already on the latest release (' . $latest . ').'];
        }
        $r = self::install($key, $latest);
        if (!$r['ok']) {
            return $r;
        }
        return [
            'ok' => true,
            'error' => null,
            'message' => self::RUNTIMES[$key]['label'] . ' updated to ' . $latest . '.',
        ];
    }

    public static function uninstallAll(): array
    {
        if (!self::ready()) {
            return ['ok' => false, 'error' => 'The Runtime Manager engine is not installed on this server.'];
        }
        $r = self::helper(['uninstall-all']);
        if (!$r['ok']) {
            return ['ok' => false, 'error' => $r['error']];
        }
        // Clear the cached version list as well; it is re-fetched on demand.
        @unlink(self::cacheFile());
        return [
            'ok' => true,
            'error' => null,
            'message' => 'Runtime Manager uninstalled: all managed runtimes were removed. Your project files were not changed.',
        ];
    }

    /**
     * Check every managed shim from the helper.
     *
     * @return array{ok:bool,error:?string,rows:array<int,array{runtime:string,label:string,command:string,output:string}>}
     */
    public static function verify(): array
    {
        if (!self::ready()) {
            return ['ok' => false, 'error' => 'The Runtime Manager engine is not installed on this server.', 'rows' => []];
        }
        $r = self::helper(['verify']);
        if (!$r['ok']) {
            return ['ok' => false, 'error' => (string)$r['error'], 'rows' => []];
        }
        $rows = [];
        foreach (explode("\n", $r['out']) as $line) {
            $line = trim($line);
            if ($line === '' || $line === 'EMPTY') {
                continue;
            }
            $parts = explode("\t", $line);
            if (count($parts) < 3) {
                continue;
            }
            $key = $parts[0];
            $rows[] = [
                'runtime' => $key,
                'label' => self::RUNTIMES[$key]['label'] ?? $key,
                'command' => $parts[1],
                'output' => $parts[2],
            ];
        }
        return ['ok' => true, 'error' => null, 'rows' => $rows];
    }

    /** Shell setup snippets shown in Bash / Zsh tabs. */
    public static function shellSnippet(string $shell): string
    {
        $rc = $shell === 'zsh' ? '~/.zshrc' : '~/.bashrc';
        $shims = self::SHIMS;
        return "# Add the Runtime Manager shims to your PATH:\n"
            . "export PATH=\"{$shims}:\$PATH\"\n\n"
            . "# Save the line above in ~/.bashrc (or ~/.zshrc), then reload:\n"
            . "source {$rc}";
    }

    /** Quick Start tabs for the individual runtime detail pages. */
    public static function quickTabs(string $key): array
    {
        $shims = self::SHIMS;
        $setup = "# Complete the Runtime Manager shell setup, then reload:\nsource ~/.bashrc\n\n# Or if you use Zsh:\nsource ~/.zshrc\n\n# Verify";
        $baseSetup = "export PATH=\"{$shims}:\$PATH\"\nsource ~/.bashrc\n\n# Verify\n";
        switch ($key) {
            case 'node':
                return [
                    ['Setup', $setup . "\nnode --version\nnpm --version"],
                    ['Express App', "mkdir my-app && cd my-app\nnpm init -y\nnpm install express\ncat > server.js <<'EOF'\nconst express = require('express');\nconst app = express();\napp.get('/', (req, res) => res.send('Hello from Node.js'));\napp.listen(3000, () => console.log('Listening on :3000'));\nEOF\nnode server.js"],
                    ['Package Managers', "npm install <package>\nnpm install --global pm2\nnpm exec -- <command>\nyarn add <package>"],
                ];
            case 'python':
                return [
                    ['Setup', $setup . "\npython3 --version\npip --version"],
                    ['WSGI App', "python3 -m venv venv\nsource venv/bin/activate\npip install flask gunicorn\ncat > app.py <<'EOF'\nfrom flask import Flask\napp = Flask(__name__)\n@app.route('/')\ndef hello():\n    return 'Hello from Python'\nEOF\ngunicorn -b 127.0.0.1:8000 app:app"],
                    ['Package Managers', "python3 -m venv venv\nsource venv/bin/activate\npip install <package>\npip freeze > requirements.txt\npip install -r requirements.txt"],
                ];
            case 'go':
                return [
                    ['Setup', $setup . "\ngo version"],
                    ['HTTP Server', "mkdir hello && cd hello\ngo mod init example.com/hello\ncat > main.go <<'EOF'\npackage main\nimport (\"fmt\"; \"net/http\")\nfunc main() {\n    http.HandleFunc(\"/\", func(w http.ResponseWriter, r *http.Request) {\n        fmt.Fprintln(w, \"Hello from Go\")\n    })\n    http.ListenAndServe(\":8080\", nil)\n}\nEOF\ngo run ."],
                    ['Modules', "go mod init <module>\ngo get <package>\ngo mod tidy\ngo build -o app .\ngo test ./..."],
                ];
            case 'ruby':
                return [
                    ['Setup', $setup . "\nruby --version\ngem --version\nbundle --version"],
                    ['Rails App', "gem install rails\nrails new myapp\ncd myapp\nbin/rails server -b 127.0.0.1 -p 3000"],
                    ['Gems', "gem install <gem>\nbundle init\nbundle add <gem>\nbundle install\nbundle exec <command>"],
                ];
            case 'rust':
                return [
                    ['Setup', $setup . "\nrustc --version\ncargo --version"],
                    ['Cargo Project', "cargo new hello\ncd hello\ncargo run\ncargo build --release\n# binary: target/release/hello"],
                    ['Cargo', "cargo add <crate>\ncargo build\ncargo test\ncargo fmt\ncargo clippy"],
                ];
            case 'bun':
                return [
                    ['Setup', $setup . "\nbun --version"],
                    ['HTTP Server', "cat > server.ts <<'EOF'\nBun.serve({\n  port: 3000,\n  fetch(req) {\n    return new Response('Hello from Bun');\n  },\n});\nEOF\nbun run server.ts"],
                    ['Package Manager', "bun init\nbun add <package>\nbun add -d <package>\nbun install\nbun run <script>"],
                ];
            case 'deno':
                return [
                    ['Setup', $setup . "\ndeno --version"],
                    ['HTTP Server', "cat > server.ts <<'EOF'\nDeno.serve({ port: 8000 }, () => new Response('Hello from Deno'));\nEOF\ndeno run --allow-net server.ts"],
                    ['Examples', "deno run https://deno.land/std/examples/welcome.ts\ndeno run --allow-net server.ts\ndeno fmt server.ts\ndeno lint server.ts\ndeno compile --allow-net server.ts"],
                ];
        }
        return [['Setup', $baseSetup]];
    }

    // ------------------------------------------------------------------ internal

    private static function cacheFile(): string
    {
        $root = defined('FPANEL_ROOT') ? (string)FPANEL_ROOT : dirname(__DIR__, 3);
        return $root . '/var/cache/runtime-manager-versions.json';
    }

    private static function saveCache(string $file, array $data): void
    {
        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $payload = json_encode([
            'fetched_at' => (int)($data['fetched_at'] ?? time()),
            'versions' => (array)($data['versions'] ?? []),
        ], JSON_UNESCAPED_SLASHES);
        if ($payload !== false) {
            @file_put_contents($file, $payload, LOCK_EX);
        }
    }

    /** Keep only known runtimes, valid versions, deduplicated and newest first. */
    private static function normalizeVersionMap(array $raw): array
    {
        $out = [];
        foreach (self::RUNTIMES as $key => $_meta) {
            $list = $raw[$key] ?? [];
            $clean = [];
            if (is_array($list)) {
                foreach ($list as $v) {
                    $v = (string)$v;
                    if (self::isValidVersion($v)) {
                        $clean[$v] = true;
                    }
                }
            }
            $clean = array_keys($clean);
            usort($clean, static fn ($a, $b): int => version_compare((string)$b, (string)$a));
            $out[$key] = array_map('strval', $clean);
        }
        return $out;
    }

    /** @return array{ok:bool,error:?string,out:string} */
    private static function helper(array $args): array
    {
        if (!is_executable(self::HELPER)) {
            return ['ok' => false, 'error' => 'The Runtime Manager helper is not installed on this server.', 'out' => ''];
        }
        $cmd = array_merge(['sudo', '-n', self::HELPER], $args);
        $pipes = [];
        $proc = @proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($proc)) {
            return ['ok' => false, 'error' => 'Failed to start the Runtime Manager helper.', 'out' => ''];
        }
        $out = (string)stream_get_contents($pipes[1]);
        $err = (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);
        $out = trim($out);
        $err = trim($err);
        if ($code !== 0) {
            $err = preg_replace('/^(ERR:\s*)+/m', '', $err) ?: '';
            if ($err === '') {
                $err = $out !== '' ? $out : 'The runtime operation failed.';
            }
            if (strlen($err) > 800) {
                $err = substr($err, -800);
            }
            return ['ok' => false, 'error' => $err, 'out' => $out];
        }
        return ['ok' => true, 'error' => null, 'out' => $out];
    }
}
