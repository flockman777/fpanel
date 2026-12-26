<?php
declare(strict_types=1);
namespace Fpanel\Service;

use Fpanel\Database\Connection;
use Fpanel\Support\Audit;

/**
 * Git Deploy Manager: deploy a public Git repository into a domain docroot,
 * re-deploy on demand, keep the last deployment log, and optionally enable
 * push-to-deploy through a per-deployment webhook URL (CI/CD).
 *
 * Runs git as www-data with a neutral HOME so it never touches root's git
 * config/credentials.
 */
final class GitDeploy
{
    private static bool $schemaReady = false;

    /** Upgrade older git_deploys tables in place (idempotent). */
    public static function ensureSchema(): void
    {
        if (self::$schemaReady) {
            return;
        }
        $cols = array_column(Connection::all('PRAGMA table_info(git_deploys)'), 'name');
        if ($cols !== []) {
            $add = [
                'last_log'      => 'TEXT',
                'ci_enabled'    => 'INTEGER NOT NULL DEFAULT 0',
                'webhook_token' => 'TEXT',
            ];
            foreach ($add as $col => $def) {
                if (!in_array($col, $cols, true)) {
                    Connection::run("ALTER TABLE git_deploys ADD COLUMN {$col} {$def}");
                }
            }
        } else {
            Connection::run(
                'CREATE TABLE IF NOT EXISTS git_deploys (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    domain_id INTEGER NOT NULL UNIQUE REFERENCES domains(id) ON DELETE CASCADE,
                    repo TEXT NOT NULL,
                    branch TEXT NOT NULL DEFAULT \'main\',
                    last_deploy_at TEXT,
                    last_status TEXT,
                    last_log TEXT,
                    ci_enabled INTEGER NOT NULL DEFAULT 0,
                    webhook_token TEXT,
                    created_at TEXT NOT NULL DEFAULT (datetime(\'now\'))
                )'
            );
        }
        self::$schemaReady = true;
    }

    public static function forDomain(int $domainId): ?array
    {
        self::ensureSchema();
        return Connection::one('SELECT * FROM git_deploys WHERE domain_id = :d', ['d' => $domainId]);
    }

    /** @return array<int,array<string,mixed>> */
    public static function forUser(int $userId): array
    {
        self::ensureSchema();
        return Connection::all(
            'SELECT g.*, d.name AS domain, d.docroot, d.type, d.php_version
               FROM git_deploys g JOIN domains d ON d.id = g.domain_id
              WHERE d.user_id = :u ORDER BY d.name',
            ['u' => $userId]
        );
    }

    public static function deploy(int $userId, string $username, int $domainId, string $repo, string $branch): array
    {
        self::ensureSchema();
        $d = Connection::one('SELECT * FROM domains WHERE id = :i AND user_id = :u', ['i' => $domainId, 'u' => $userId]);
        if ($d === null) {
            return ['ok' => false, 'error' => 'Domain not found.'];
        }
        $repo   = trim($repo);
        $branch = trim($branch) !== '' ? trim($branch) : 'main';
        if (!preg_match('#^https://[A-Za-z0-9.-]+(:[0-9]+)?/[A-Za-z0-9._/-]+(\.git)?$#', $repo)) {
            return ['ok' => false, 'error' => 'Only a public https:// repository URL is supported.'];
        }
        if (!preg_match('/^[A-Za-z0-9._\/-]{1,64}$/', $branch)) {
            return ['ok' => false, 'error' => 'Invalid branch name.'];
        }
        $docroot = rtrim((string)$d['docroot'], '/');
        if (!is_dir($docroot)) {
            return ['ok' => false, 'error' => 'The domain docroot does not exist.'];
        }
        if (is_file($docroot . '/wp-config.php')) {
            return ['ok' => false, 'error' => 'This docroot contains WordPress; deploy Git to an empty domain instead.'];
        }
        $existing = self::forDomain($domainId);
        $tmp = sys_get_temp_dir() . '/fp-git-' . bin2hex(random_bytes(5));
        if ($existing !== null && is_dir($docroot . '/.git')) {
            // Pull: fetch the requested branch and reset the working tree.
            $cmd = 'git -C ' . escapeshellarg($docroot) . ' fetch --depth=1 origin ' . escapeshellarg($branch)
                 . ' && git -C ' . escapeshellarg($docroot) . ' reset --hard FETCH_HEAD && git -C ' . escapeshellarg($docroot) . ' clean -fd';
        } else {
            // Clone into a temp dir first, then copy so a failed clone never
            // leaves a half-filled docroot. Untracked files not in the repo are
            // NOT removed (rsync without --delete) — same as cPanel's deploy.
            $cmd = 'rm -rf ' . escapeshellarg($tmp) . ' && git clone --depth=1 --branch ' . escapeshellarg($branch)
                 . ' --single-branch ' . escapeshellarg($repo) . ' ' . escapeshellarg($tmp)
                 . ' && rsync -a --exclude ".git" ' . escapeshellarg($tmp . '/') . ' ' . escapeshellarg($docroot . '/')
                 . ' && rm -rf ' . escapeshellarg($tmp);
        }
        [$rc, $out] = self::run($cmd);
        $ok = $rc === 0;
        $status = $ok ? 'ok' : substr(trim($out), -500);
        $log = substr(trim($out), -8000);
        if ($ok) {
            @chown($docroot, 'www-data');
        }
        if ($existing !== null) {
            Connection::run(
                'UPDATE git_deploys SET repo = :r, branch = :b, last_deploy_at = datetime(\'now\'), last_status = :s, last_log = :l WHERE domain_id = :d',
                ['r' => $repo, 'b' => $branch, 's' => $status, 'l' => $log, 'd' => $domainId]
            );
        } else {
            Connection::insert('git_deploys', [
                'domain_id' => $domainId, 'repo' => $repo, 'branch' => $branch,
                'last_deploy_at' => gmdate('Y-m-d H:i:s'), 'last_status' => $status, 'last_log' => $log,
            ]);
        }
        Audit::log('git.deploy', $userId, $username, 'domain', $domainId, '', $ok ? 'ok' : 'error', ['repo' => $repo, 'branch' => $branch]);
        return $ok
            ? ['ok' => true, 'error' => null]
            : ['ok' => false, 'error' => 'git failed: ' . substr(trim($out), 0, 300)];
    }

    /** Re-run the stored deployment for a domain. */
    public static function redeploy(int $userId, string $username, int $domainId): array
    {
        $row = self::forDomain($domainId);
        if ($row === null) {
            return ['ok' => false, 'error' => 'Deployment not found.'];
        }
        return self::deploy($userId, $username, $domainId, (string)$row['repo'], (string)$row['branch']);
    }

    /** Remove only the deployment configuration; files in the docroot remain. */
    public static function remove(int $userId, string $username, int $domainId): array
    {
        self::ensureSchema();
        $d = Connection::one('SELECT id FROM domains WHERE id = :i AND user_id = :u', ['i' => $domainId, 'u' => $userId]);
        if ($d === null) {
            return ['ok' => false, 'error' => 'Domain not found.'];
        }
        Connection::run('DELETE FROM git_deploys WHERE domain_id = :d', ['d' => $domainId]);
        Audit::log('git.remove', $userId, $username, 'domain', $domainId, '', 'ok', []);
        return ['ok' => true, 'error' => null];
    }

    /** Enable webhook-driven CI/CD for a deployment; returns the webhook token. */
    public static function enableCi(int $userId, string $username, int $domainId): array
    {
        self::ensureSchema();
        $d = Connection::one('SELECT id FROM domains WHERE id = :i AND user_id = :u', ['i' => $domainId, 'u' => $userId]);
        $row = $d === null ? null : self::forDomain($domainId);
        if ($row === null) {
            return ['ok' => false, 'error' => 'Deployment not found.'];
        }
        $token = (string)($row['webhook_token'] ?? '');
        if ($token === '') {
            $token = bin2hex(random_bytes(16));
        }
        Connection::run('UPDATE git_deploys SET ci_enabled = 1, webhook_token = :t WHERE domain_id = :d', ['t' => $token, 'd' => $domainId]);
        Audit::log('git.ci.enable', $userId, $username, 'domain', $domainId, '', 'ok', []);
        return ['ok' => true, 'error' => null, 'token' => $token];
    }

    public static function disableCi(int $userId, string $username, int $domainId): array
    {
        self::ensureSchema();
        $row = self::forDomain($domainId);
        if ($row === null || (int)($row['ci_enabled'] ?? 0) !== 1) {
            return ['ok' => true, 'error' => null];
        }
        Connection::run('UPDATE git_deploys SET ci_enabled = 0 WHERE domain_id = :d', ['d' => $domainId]);
        Audit::log('git.ci.disable', $userId, $username, 'domain', $domainId, '', 'ok', []);
        return ['ok' => true, 'error' => null];
    }

    /**
     * Webhook entry point (no session): a POST to /git-deploy/hook/<token>
     * redeploys the stored branch. Returns [httpCode, array payload].
     * @return array{0:int,1:array<string,mixed>}
     */
    public static function webhook(string $token, array $payload = []): array
    {
        self::ensureSchema();
        if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
            return [404, ['ok' => false, 'error' => 'unknown token']];
        }
        $row = Connection::one(
            'SELECT g.*, d.user_id, d.name AS domain, u.username
               FROM git_deploys g
               JOIN domains d ON d.id = g.domain_id
               JOIN users u ON u.id = d.user_id
              WHERE g.webhook_token = :t AND g.ci_enabled = 1 LIMIT 1',
            ['t' => $token]
        );
        if ($row === null) {
            return [404, ['ok' => false, 'error' => 'unknown token']];
        }
        // GitHub/GitLab pings carry "zen" (and no ref): acknowledge without deploying.
        if (isset($payload['zen']) && !isset($payload['ref'])) {
            return [200, ['ok' => true, 'pong' => true]];
        }
        // Only deploy pushes to the stored branch; pushes to other branches are ignored.
        $ref = (string)($payload['ref'] ?? '');
        if ($ref !== '' && str_starts_with($ref, 'refs/heads/')) {
            $pushed = substr($ref, strlen('refs/heads/'));
            if ($pushed !== (string)$row['branch']) {
                return [200, ['ok' => true, 'skipped' => true, 'reason' => 'branch ' . $pushed . ' is not the deployed branch ' . $row['branch']]];
            }
        }
        $r = self::deploy((int)$row['user_id'], (string)$row['username'], (int)$row['domain_id'], (string)$row['repo'], (string)$row['branch']);
        return $r['ok']
            ? [200, ['ok' => true, 'domain' => $row['domain'], 'branch' => $row['branch']]]
            : [500, ['ok' => false, 'error' => $r['error']]];
    }

    /** @return array{0:int,1:string} */
    private static function run(string $cmd): array
    {
        $out = [];
        // Wrap the whole chain so stderr from every step (not just the last
        // command) is captured into the deployment log.
        $full = '(export HOME=/tmp GIT_TERMINAL_PROMPT=0; ' . $cmd . ') 2>&1';
        exec($full, $out, $rc);
        return [$rc, implode("\n", $out)];
    }
}
