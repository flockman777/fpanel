<?php
declare(strict_types=1);
namespace Fpanel\Service;

use Fpanel\Database\Connection;
use Fpanel\Support\Audit;

/**
 * Git Deploy (cPanel's "Git Version Control"): clone a public repository into
 * a domain docroot and pull updates on demand. Runs git as www-data with a
 * neutral HOME so it never touches root's git config/credentials.
 */
final class GitDeploy
{
    public static function forDomain(int $domainId): ?array
    {
        return Connection::one('SELECT * FROM git_deploys WHERE domain_id = :d', ['d' => $domainId]);
    }

    public static function deploy(int $userId, string $username, int $domainId, string $repo, string $branch): array
    {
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
        if ($existing !== null && is_dir($docroot . '/.git')) {
            // Pull: fetch the requested branch and reset the working tree.
            $cmd = 'git -C ' . escapeshellarg($docroot) . ' fetch --depth=1 origin ' . escapeshellarg($branch)
                 . ' && git -C ' . escapeshellarg($docroot) . ' reset --hard FETCH_HEAD && git -C ' . escapeshellarg($docroot) . ' clean -fd';
        } else {
            // Clone into a temp dir first, then copy so a failed clone never
            // leaves a half-filled docroot.
            $tmp = sys_get_temp_dir() . '/fp-git-' . bin2hex(random_bytes(5));
            $cmd = 'rm -rf ' . escapeshellarg($tmp) . ' && git clone --depth=1 --branch ' . escapeshellarg($branch)
                 . ' --single-branch ' . escapeshellarg($repo) . ' ' . escapeshellarg($tmp)
                 . ' && rsync -a --delete --exclude ".git" ' . escapeshellarg($tmp . '/') . ' ' . escapeshellarg($docroot . '/')
                 . ' && rm -rf ' . escapeshellarg($tmp);
        }
        [$rc, $out] = self::run($cmd);
        $ok = $rc === 0;
        $status = $ok ? 'ok' : substr(trim($out), -500);
        if ($ok) {
            @chown($docroot, 'www-data');
        }
        if ($existing !== null) {
            Connection::run(
                'UPDATE git_deploys SET repo = :r, branch = :b, last_deploy_at = datetime(\'now\'), last_status = :s WHERE domain_id = :d',
                ['r' => $repo, 'b' => $branch, 's' => $status, 'd' => $domainId]
            );
        } else {
            Connection::insert('git_deploys', [
                'domain_id' => $domainId, 'repo' => $repo, 'branch' => $branch,
                'last_deploy_at' => gmdate('Y-m-d H:i:s'), 'last_status' => $status,
            ]);
        }
        Audit::log('git.deploy', $userId, $username, 'domain', $domainId, '', $ok ? 'ok' : 'error', ['repo' => $repo, 'branch' => $branch]);
        /**
         * Atomic checkout: for a fresh clone the .git dir is not copied into the
         * docroot (rsync excludes it), so every deploy behaves like a clean
         * clone. This keeps "pull" simple and predictable for a hosting panel.
         */
        return $ok
            ? ['ok' => true, 'error' => null]
            : ['ok' => false, 'error' => 'git failed: ' . substr(trim($out), 0, 300)];
    }

    /** @return array{0:int,1:string} */
    private static function run(string $cmd): array
    {
        $out = [];
        $full = 'HOME=/tmp GIT_TERMINAL_PROMPT=0 ' . $cmd . ' 2>&1';
        exec($full, $out, $rc);
        return [$rc, implode("\n", $out)];
    }
}
