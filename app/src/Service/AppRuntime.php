<?php
declare(strict_types=1);
namespace Fpanel\Service;

use Fpanel\Database\Connection;

/**
 * App runtime per domain: Node.js and Python.
 *
 * Both runtimes run as their own process behind nginx, rather than
 * through a PHP pool: Node uses `node entry`, Python uses gunicorn. One
 * app = one systemd unit (fpanel-app-<name>.service), so start/stop/status
 * are unambiguous and the app comes back up automatically after a reboot.
 *
 * Apps do not grab arbitrary ports: ports are allocated from a single
 * range recorded in the table, so they never clash with nginx/panel/MariaDB
 * and two apps never get the same port.
 *
 * nginx for a node/python domain points at that app's port
 * (Vhost::render), with WebSocket support for Node.
 */
final class AppRuntime
{
    /** Port range for apps. Far from 80/443/8090/3306 and not used by any other process. */
    public const PORT_MIN = 30000;
    public const PORT_MAX = 30999;

    // ------------------------------------------------------------------ listing

    /** Human label for a runtime kind. */
    public static function label(string $kind): string
    {
        return (string)(Runtimes::APP_KINDS[$kind]['label'] ?? ucfirst($kind));
    }

    /** All apps owned by one user. */
    public static function listing(string $username): array
    {
        $uid = self::userId($username);
        if ($uid === 0) {
            return ['ok' => false, 'error' => 'User not found.'];
        }
        $apps = Connection::all(
            'SELECT a.*, COALESCE(d.name, "") AS domain_name
               FROM runtime_apps a LEFT JOIN domains d ON d.id = a.domain_id
              WHERE a.user_id = :u ORDER BY a.kind, a.name', ['u' => $uid]);

        foreach ($apps as $i => $a) {
            $apps[$i]['status'] = self::liveStatus($a);
            $apps[$i]['url']     = self::publicUrl($a);
        }
        return ['ok' => true, 'error' => null, 'apps' => $apps,
                'node' => self::nodeVersion(), 'python' => self::pythonVersion()];
    }

    // ------------------------------------------------------------------- create

    /**
     * Register a new app.
     *
     * Port and process name are allocated here so they never collide.
     */
    public static function create(string $username, string $kind, string $name,
                                 string $domainName, string $root, string $entry,
                                 bool $scaffold = false): array
    {
        if (!array_key_exists($kind, Runtimes::APP_KINDS)) {
            return ['ok' => false, 'error' => 'Runtime kind must be node, python, bun, deno, ruby, go or rust.'];
        }
        $kinds = Runtimes::forApp();
        if (empty($kinds[$kind]['installed'])) {
            return ['ok' => false, 'error' => $kinds[$kind]['label'] . ' runtime is not installed on this server.'];
        }
        $name = strtolower(trim($name));
        if (!preg_match('/^[a-z0-9][a-z0-9_-]{1,30}$/', $name)) {
            return ['ok' => false, 'error' => 'App name: lowercase letters, digits, _ or -, 2-31 characters.'];
        }

        $uid = self::userId($username);
        if ($uid === 0) {
            return ['ok' => false, 'error' => 'User not found.'];
        }

        // Root must be inside the user's home; it may not escape via the path.
        $root = '/' . trim($root, '/');
        $home = FileManager::home($username);
        if (!str_starts_with($root . '/', rtrim($home, '/') . '/')) {
            return ['ok' => false, 'error' => 'The app folder must live inside the user home directory.'];
        }
        if ($scaffold) {
            $sc = self::scaffold($kind, $root, $entry);
            if (!$sc['ok']) {
                return ['ok' => false, 'error' => $sc['error']];
            }
        }
        if (!is_dir($root)) {
            return ['ok' => false, 'error' => 'App folder not found: ' . $root];
        }
        $entryFile = $root . '/' . ltrim($entry, '/');
        if (!self::safeRelative($entry) || !is_file($entryFile)) {
            return ['ok' => false, 'error' => 'Entry file not found: ' . $entry
                . ' — tick "Create starter app" to generate one automatically.'];
        }

        $dup = Connection::value('SELECT COUNT(*) FROM runtime_apps WHERE user_id = :u AND name = :n',
            ['u' => $uid, 'n' => $name]);
        if ((int)$dup > 0) {
            return ['ok' => false, 'error' => 'App ' . $name . ' already exists.'];
        }

        // App quota from the user's package.
        // Only the quota MATCHING the app kind is checked. If both were
        // checked without filtering, one Node app would get Python apps
        // rejected with the message "Node app quota is full".
        $q = self::quota($username);
        if ($kind === 'node') {
            if ($q['max_node'] > 0 && $q['used_node'] >= $q['max_node']) {
                return ['ok' => false, 'error' => "Node app quota is full ({$q['used_node']}/{$q['max_node']})."];
            }
        } elseif ($q['max_python'] > 0 && $q['used_python'] >= $q['max_python']) {
            return ['ok' => false, 'error' => "App quota is full ({$q['used_python']}/{$q['max_python']})."];
        }

        $port = self::allocatePort();
        if ($port === null) {
            return ['ok' => false, 'error' => 'No free port available for the app.'];
        }

        $domainId = null;
        if ($domainName !== '') {
            $domainId = (int)Connection::value(
                'SELECT id FROM domains WHERE name = :d AND user_id = :u',
                ['d' => strtolower($domainName), 'u' => $uid]);
            if ($domainId === 0) {
                return ['ok' => false, 'error' => 'Domain not found in your account.'];
            }
        }

        $id = Connection::insert('runtime_apps', [
            'user_id'   => $uid,
            'username'  => $username,
            'domain_id' => $domainId,
            'name'      => $name,
            'kind'      => $kind,
            'root'      => $root,
            'entry'     => ltrim($entry, '/'),
            'node_version' => $kind === 'node' ? self::nodeVersion() : Runtimes::versionFor($kind),
            'port'      => $port,
            'status'    => 'stopped',
            'created_at' => gmdate('c'),
        ]);

        // Also register it with the process manager so the app starts right away.
        $started = self::start($username, $id);
        if (!$started['ok']) {
            // Drop the systemd unit the helper already created. Otherwise
            // that unit keeps running even though there is no app in the panel.
            self::helper(['remove', $name]);
            Connection::run('DELETE FROM runtime_apps WHERE id = :i', ['i' => $id]);
            return ['ok' => false, 'error' => 'The app failed to start: ' . $started['error']];
        }
        return ['ok' => true, 'error' => null, 'id' => $id, 'port' => $port,
                'name' => $name, 'kind' => $kind];
    }

    // ---------------------------------------------------------------- scaffold

    /**
     * Create a minimal working starter app in $root (only missing files are
     * written, existing files are never overwritten). The generated app
     * listens on $PORT and answers with a small HTML page so the domain is
     * reachable immediately after registration.
     */
    public static function scaffold(string $kind, string $root, string $entry): array
    {
        $files = self::starterFiles($kind, ltrim($entry, '/'));
        if ($files === null) {
            return ['ok' => false, 'error' => 'Unknown runtime kind: ' . $kind];
        }
        if (!is_dir($root) && !@mkdir($root, 0755, true) && !is_dir($root)) {
            return ['ok' => false, 'error' => 'Cannot create the app folder: ' . $root];
        }
        foreach ($files as $rel => $content) {
            $path = $root . '/' . $rel;
            $dir  = dirname($path);
            if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
                return ['ok' => false, 'error' => 'Cannot create folder: ' . $dir];
            }
            if (!is_file($path) && @file_put_contents($path, $content) === false) {
                return ['ok' => false, 'error' => 'Cannot write file: ' . $rel];
            }
        }
        return ['ok' => true, 'error' => null];
    }

    /** @return array<string,string>|null relative file => content */
    private static function starterFiles(string $kind, string $entry): ?array
    {
        $entry = $entry !== '' ? $entry : (string)(Runtimes::APP_KINDS[$kind]['entry'] ?? '');
        $label = self::label($kind);
        $css = "body{font-family:system-ui,-apple-system,sans-serif;margin:0;display:grid;place-items:center;"
             . "min-height:100vh;background:#0f172a;color:#e2e8f0}.b{text-align:center;padding:2rem}"
             . "h1{font-size:1.4rem;margin:0 0 .5rem;color:#5eead4}p{margin:0;color:#94a3b8;font-size:.9rem}"
             . "code{color:#fcd34d}";

        switch ($kind) {
            case 'node':
                return [$entry => <<<JS
// FPanel starter app — Node.js. Replace this file with your own application.
// The panel runs this file with Node.js and sets PORT for you.
const http = require('http');
const PORT = Number(process.env.PORT || 3000);
const server = http.createServer((req, res) => {
  res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' });
  res.end('<!doctype html><html><head><title>Node.js is running</title><style>{$css}</style></head>' +
    '<body><div class="b"><h1>Node.js is running</h1>' +
    '<p>FPanel starter app &middot; Node <code>' + process.version + '</code> &middot; port <code>' + PORT + '</code></p></div></body></html>');
});
server.listen(PORT, '127.0.0.1', () => console.log('FPanel app listening on 127.0.0.1:' + PORT));
JS];
            case 'python':
                return [$entry => <<<PY
# FPanel starter app — Python (gunicorn/WSGI). Replace this file with your own app.
def application(environ, start_response):
    body = (
        "<!doctype html><html><head><title>Python is running</title>"
        "<style>{$css}</style></head><body><div class=\\"b\\">"
        "<h1>Python is running</h1>"
        "<p>FPanel starter app &middot; WSGI / gunicorn</p></div></body></html>"
    ).encode("utf-8")
    start_response("200 OK", [
        ("Content-Type", "text/html; charset=utf-8"),
        ("Content-Length", str(len(body))),
    ])
    return [body]
PY];
            case 'bun':
                return [$entry => <<<JS
// FPanel starter app — Bun. Replace this file with your own application.
const port = Number(process.env.PORT || 3000);
Bun.serve({
  port,
  hostname: '127.0.0.1',
  fetch() {
    return new Response('<!doctype html><html><head><title>Bun is running</title><style>{$css}</style></head>' +
      '<body><div class="b"><h1>Bun is running</h1>' +
      '<p>FPanel starter app &middot; Bun <code>' + Bun.version + '</code> &middot; port <code>' + port + '</code></p></div></body></html>',
      { headers: { 'Content-Type': 'text/html; charset=utf-8' } });
  },
});
console.log('FPanel app listening on 127.0.0.1:' + port);
JS];
            case 'deno':
                return [$entry => <<<TS
// FPanel starter app — Deno. Replace this file with your own application.
const port = Number(Deno.env.get("PORT") || 3000);
Deno.serve({ port, hostname: "127.0.0.1" }, () =>
  new Response(
    '<!doctype html><html><head><title>Deno is running</title><style>{$css}</style></head>' +
    '<body><div class="b"><h1>Deno is running</h1>' +
    '<p>FPanel starter app &middot; Deno <code>' + Deno.version.deno + '</code> &middot; port <code>' + port + '</code></p></div></body></html>',
    { headers: { "Content-Type": "text/html; charset=utf-8" } }
  )
);
TS];
            case 'ruby':
                return [$entry => <<<RB
# FPanel starter app — Ruby (WEBrick). Replace this file with your own application.
require 'webrick'
port = (ENV['PORT'] || 3000).to_i
server = WEBrick::HTTPServer.new(
  BindAddress: '127.0.0.1', Port: port,
  Logger: WEBrick::Log.new(\$stderr, WEBrick::Log::WARN), AccessLog: []
)
server.mount_proc '/' do |_req, res|
  res['Content-Type'] = 'text/html; charset=utf-8'
  res.body = '<!doctype html><html><head><title>Ruby is running</title><style>{$css}</style></head>' \
    '<body><div class="b"><h1>Ruby is running</h1>' \
    "<p>FPanel starter app &middot; Ruby <code>#{RUBY_VERSION}</code> &middot; port <code>#{port}</code></p></div></body></html>"
end
trap('INT') { server.shutdown }
trap('TERM') { server.shutdown }
puts "FPanel app listening on 127.0.0.1:#{port}"
server.start
RB];
            case 'go':
                return [$entry => <<<GO
// FPanel starter app — Go. Replace this file with your own application.
package main

import (
	"fmt"
	"net/http"
	"os"
	"runtime"
)

func main() {
	port := os.Getenv("PORT")
	if port == "" {
		port = "3000"
	}
	http.HandleFunc("/", func(w http.ResponseWriter, r *http.Request) {
		w.Header().Set("Content-Type", "text/html; charset=utf-8")
		fmt.Fprintf(w, "<!doctype html><html><head><title>Go is running</title><style>{$css}</style></head>"+
			"<body><div class=\\"b\\"><h1>Go is running</h1>"+
			"<p>FPanel starter app &middot; <code>%s</code> &middot; port <code>%s</code></p></div></body></html>",
			runtime.Version(), port)
	})
	fmt.Println("FPanel app listening on 127.0.0.1:" + port)
	if err := http.ListenAndServe("127.0.0.1:"+port, nil); err != nil {
		fmt.Println(err)
	}
}
GO];
            case 'rust':
                return [
                    'Cargo.toml' => "[package]\nname = \"fpanel-app\"\nversion = \"0.1.0\"\nedition = \"2021\"\n\n[profile.release]\nopt-level = 1\n",
                    'src/main.rs' => <<<RS
// FPanel starter app — Rust. Replace this file with your own application.
use std::io::{Read, Write};
use std::net::TcpListener;

fn main() {
    let port: u16 = std::env::var("PORT").ok().and_then(|p| p.parse().ok()).unwrap_or(3000);
    let listener = TcpListener::bind(("127.0.0.1", port)).expect("bind");
    println!("FPanel app listening on 127.0.0.1:{}", port);
    for stream in listener.incoming() {
        if let Ok(mut s) = stream {
            let mut buf = [0u8; 1024];
            let _ = s.read(&mut buf);
            let css = "{$css}";
            let html = format!("<!doctype html><html><head><title>Rust is running</title><style>{}</style></head><body><div class=\"b\"><h1>Rust is running</h1><p>FPanel starter app &middot; port <code>{}</code></p></div></body></html>", css, port);
            let resp = format!("HTTP/1.1 200 OK\\r\\nContent-Type: text/html; charset=utf-8\\r\\nContent-Length: {}\\r\\nConnection: close\\r\\n\\r\\n{}", html.len(), html);
            let _ = s.write_all(resp.as_bytes());
        }
    }
}
RS,
                ];
        }
        return null;
    }

    // -------------------------------------------------------------- process mgmt

    /** Start the app (systemd unit). */
    public static function start(string $username, int $appId): array
    {
        $app = self::owned($username, $appId);
        if ($app === null) {
            return ['ok' => false, 'error' => 'App not found.'];
        }
        return self::startApp($app);
    }

    public static function stop(string $username, int $appId): array
    {
        $app = self::owned($username, $appId);
        if ($app === null) {
            return ['ok' => false, 'error' => 'App not found.'];
        }
        return self::actionApp($app, 'stop');
    }

    public static function restart(string $username, int $appId): array
    {
        $app = self::owned($username, $appId);
        if ($app === null) {
            return ['ok' => false, 'error' => 'App not found.'];
        }
        return self::actionApp($app, 'restart');
    }

    /** App log (last lines). */
    public static function logs(string $username, int $appId, int $lines = 60): array
    {
        $app = self::owned($username, $appId);
        if ($app === null) {
            return ['ok' => false, 'error' => 'App not found.'];
        }
        $lines = max(5, min(500, $lines));
        $r = self::helper(['logs', (string)$app['name'], (string)$lines]);
        return ['ok' => true, 'error' => null, 'log' => $r['out'] ?: '(no logs yet)'];
    }

    public static function delete(string $username, int $appId): array
    {
        $app = self::owned($username, $appId);
        if ($app === null) {
            return ['ok' => false, 'error' => 'App not found.'];
        }
        self::helper(['remove', (string)$app['name']]);
        Connection::run('DELETE FROM runtime_apps WHERE id = :i', ['i' => $appId]);
        return ['ok' => true, 'error' => null];
    }

    // -------------------------------------------------------------- diagnostics

    /** Installed runtime versions, for display in the UI. */
    public static function nodeVersion(): string
    {
        $v = trim((string)self::exec(['node', '--version'])['out']);
        return $v !== '' ? ltrim($v, 'v') : '';
    }

    public static function pythonVersion(): string
    {
        $v = trim((string)self::exec(['python3', '--version'])['out']);
        return $v !== '' ? preg_replace('/^Python\s*/', '', $v) : '';
    }

    public static function managersReady(): array
    {
        $h = self::helper(['ping']);
        return [
            'helper' => $h['ok'],
            'node'   => self::nodeVersion() !== '',
            'python' => self::pythonVersion() !== '',
            'kinds'  => Runtimes::forApp(),
        ];
    }

    // ------------------------------------------------------------------ internal

    private static function userId(string $username): int
    {
        return (int)Connection::value('SELECT id FROM users WHERE username = :u', ['u' => $username]);
    }


    /** The user's app quota, split per runtime kind. */
    public static function quota(string $username): array
    {
        $uid = self::userId($username);
        $row = Connection::one(
            'SELECT p.max_node_apps FROM users u LEFT JOIN packages p ON p.id = u.package_id
              WHERE u.id = :u', ['u' => $uid]);
        $maxNode = (int)($row['max_node_apps'] ?? 0);
        $used = Connection::all('SELECT kind FROM runtime_apps WHERE user_id = :u', ['u' => $uid]);
        // Node and Python have SEPARATE quotas. If both shared the same
        // max_node_apps, one Node app would eat into the Python quota
        // even though the package does not allow that.
        $row2 = Connection::one(
            'SELECT p.max_python_apps FROM users u LEFT JOIN packages p ON p.id = u.package_id
              WHERE u.id = :u', ['u' => $uid]);
        $maxPython = (int)($row2['max_python_apps'] ?? 0);
        if ($maxPython === 0) {
            // Older installs don't have this column yet: fall back to the Node
            // quota so Python apps are not locked out entirely for no reason.
            $maxPython = $maxNode;
        }
        return [
            'max_node'     => $maxNode,
            'used_node'    => count(array_filter($used, static fn (array $a): bool => $a['kind'] === 'node')),
            'max_python'   => $maxPython,
            'used_python'  => count(array_filter($used, static fn (array $a): bool => $a['kind'] === 'python')),
        ];
    }

    private static function owned(string $username, int $appId): ?array
    {
        $uid = self::userId($username);
        if ($uid === 0) {
            return null;
        }
        return Connection::one('SELECT * FROM runtime_apps WHERE id = :i AND user_id = :u',
            ['i' => $appId, 'u' => $uid]);
    }

    /** Safe relative path (no '..', no absolute path). */
    private static function safeRelative(string $p): bool
    {
        return $p !== ''
            && !str_starts_with($p, '/')
            && !str_contains($p, "\0")
            && !in_array('..', explode('/', $p), true);
    }

    private static function allocatePort(): ?int
    {
        $used = array_map('intval', array_column(
            Connection::all('SELECT port FROM runtime_apps'), 'port'));
        // Ports actually in use by other processes must be avoided as well.
        $busy = self::listeningPorts();
        for ($p = self::PORT_MIN; $p <= self::PORT_MAX; $p++) {
            if (!in_array($p, $used, true) && !in_array($p, $busy, true)) {
                return $p;
            }
        }
        return null;
    }

    /** TCP ports currently listening, read from /proc (without depending on a tool). */
    private static function listeningPorts(): array
    {
        $out = [];
        foreach (glob('/proc/net/tcp*') ?: [] as $file) {
            $fh = @fopen($file, 'r');
            if ($fh === false) {
                continue;
            }
            while (($line = fgets($fh)) !== false) {
                $parts = preg_split('/\s+/', trim($line)) ?: [];
                // Column 3 = state; 0A = LISTEN
                if (($parts[3] ?? '') !== '0A') {
                    continue;
                }
                $local = explode(':', $parts[1] ?? '');
                if (count($local) === 2) {
                    $out[] = hexdec($local[1]);
                }
            }
            fclose($fh);
        }
        return array_map('intval', $out);
    }

    // ------------------------------------------------------------ process runner

    private const HELPER = '/usr/local/sbin/fpanel-app';

    /**
     * Supervisor uses one systemd unit per app (fpanel-app-<name>.service).
     *
     * Every operation needs root, so it goes through the helper. Arguments are
     * already validated on the PHP side (name, root, entry) and again in the helper.
     */
    private static function helper(array $args): array
    {
        if (!is_executable(self::HELPER)) {
            return ['ok' => false, 'error' => 'The app runtime helper is not installed on the server.'];
        }
        $r = self::exec(array_merge(['sudo', '-n', self::HELPER], $args));
        $out = trim($r['out']);
        $err = trim($r['err']);
        if ($r['code'] !== 0) {
            $msg = preg_replace('/^ERR:\s*/', '', $err) ?: ($out ?: 'The app operation failed.');
            return ['ok' => false, 'error' => trim($msg)];
        }
        return ['ok' => true, 'error' => null, 'out' => $out];
    }

    private static function startApp(array $app): array
    {
        return self::helper(['start', (string)$app['name'], (string)$app['root'],
            (string)$app['entry'], (string)$app['port'], (string)$app['kind'],
            FileManager::home((string)$app['username'])]);
    }

    private static function actionApp(array $app, string $action): array
    {
        return self::helper([$action, (string)$app['name']]);
    }

    /** The app port for a domain, or null if the domain has no app. */
    public static function portForDomain(int $domainId): ?int
    {
        if ($domainId <= 0) {
            return null;
        }
        $port = (int)Connection::value(
            'SELECT port FROM runtime_apps WHERE domain_id = :d ORDER BY id LIMIT 1',
            ['d' => $domainId]);
        return $port > 0 ? $port : null;
    }

    /**
     * Run a command without a shell.
     *
     * proc_open with an argument array: there is no shell interpolation, so a
     * value coming from the user cannot be injected as another command.
     */
    private static function exec(array $cmd): array
    {
        $pipes = [];
        $proc  = @proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        if (!is_resource($proc)) {
            return ['code' => 127, 'out' => '', 'err' => 'failed to run the command'];
        }
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        return ['code' => proc_close($proc), 'out' => (string)$out, 'err' => (string)$err];
    }

    // ---------------------------------------------------------------- status/url

    /** Actual status from systemd, not the column in the DB. */
    private static function liveStatus(array $app): string
    {
        $r = self::helper(['status', (string)$app['name']]);
        return $r['ok'] && trim($r['out']) === 'running' ? 'running' : 'stopped';
    }

    private static function publicUrl(array $app): string
    {
        $domain = (string)($app['domain_name'] ?? '');
        return $domain !== '' ? 'https://' . $domain . '/' : '';
    }
}