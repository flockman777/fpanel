<?php
/**
 * Exclusive — Git Deploy Manager.
 *
 * @var array  $domains  id, name
 * @var array  $rows     GitDeploy::forUser()
 * @var bool   $addOpen  show the Add Deployment form
 * @var string $oldRepo, string $oldBranch, int $oldDomain
 * @var array  $me, string $csrf
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$baseUrl = rtrim((string)\Fpanel\Support\Config::get('app.base_url', ''), '/');
$ago = static function (?string $ts): string {
    if ($ts === null || $ts === '') {
        return 'never';
    }
    $t = strtotime($ts . ' UTC');
    if ($t === false) {
        return (string)$ts;
    }
    $d = time() - $t;
    if ($d < 60) {
        return 'just now';
    }
    if ($d < 3600) {
        return (int)floor($d / 60) . 'm ago';
    }
    if ($d < 86400) {
        return (int)floor($d / 3600) . 'h ago';
    }
    return (int)floor($d / 86400) . 'd ago';
};
$addOpen = !empty($addOpen);
$oldRepo = (string)($oldRepo ?? '');
$oldBranch = (string)($oldBranch ?? 'main');
$oldDomain = (int)($oldDomain ?? 0);
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="ex-page">
    <?php $heroTitle = 'Git Deploy Manager'; $heroDesc = 'Deploy your website directly from a public Git repository. Supports GitHub, GitLab, Bitbucket, and any HTTPS Git remote.'; $heroIcon = 'git-branch'; $heroCompact = true; require __DIR__ . '/partials/ex-hero.php'; ?>

    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><p class="fp-fm-alert is-ok"><?= $e($ok) ?></p><?php endif; ?>

    <details class="ex-card ex-guide" open>
      <summary><i data-lucide="circle-alert"></i>How to use Git Deploy<span class="ex-chev"><i data-lucide="chevron-down"></i></span></summary>
      <div class="ex-guide-body">
        <div class="ex-guide-steps">
          <div class="ex-guide-step">
            <span class="ex-guide-num">1</span>
            <div><b>Prepare your repository</b><p>Push your website files to a Git repository on GitHub, GitLab, Bitbucket, or any HTTPS Git host. Make sure the branch you want to deploy (e.g. main) is up to date.</p></div>
          </div>
          <div class="ex-guide-step">
            <span class="ex-guide-num">2</span>
            <div><b>Add a deployment</b><p>Click “Add Deployment”, select your domain, paste the repository URL, and set the branch. The domain's docroot is filled from the repository root.</p></div>
          </div>
          <div class="ex-guide-step">
            <span class="ex-guide-num">3</span>
            <div><b>Deploy</b><p>Click the Deploy button. The latest commit from your branch is fetched and copied to your domain's document root. Re-deploy any time you push new changes.</p></div>
          </div>
        </div>
        <div class="ex-guide-cols">
          <div class="ex-guide-col">
            <h4 class="is-ok"><i data-lucide="circle-check-big"></i>Requirements</h4>
            <ul>
              <li>A public Git repository (https://…)</li>
              <li>A domain whose docroot does not contain WordPress</li>
              <li>The branch must exist in the repository</li>
              <li>The domain must be served by this panel (nginx)</li>
            </ul>
          </div>
          <div class="ex-guide-col">
            <h4 class="is-bad"><i data-lucide="zap"></i>What happens on deploy</h4>
            <ul>
              <li>Fetches the latest commit (shallow clone)</li>
              <li>Copies tracked files into the domain's document root</li>
              <li>Untracked files already in the docroot are not deleted</li>
              <li>A deployment log is saved for troubleshooting</li>
              <li>If the docroot contains WordPress the deploy is refused</li>
            </ul>
          </div>
          <div class="ex-guide-col">
            <h4 class="is-tip"><i data-lucide="circle-alert"></i>Tips</h4>
            <ul>
              <li>Keep wp-config.php and .env out of the repository — the deploy will not remove them</li>
              <li>One deployment per domain — use another domain for a separate site</li>
              <li>Use the Log button to inspect errors if a deploy fails</li>
              <li>Removing a deployment only removes the config — your files remain</li>
            </ul>
          </div>
        </div>
        <div class="ex-ci">
          <h4><i data-lucide="zap"></i>CI/CD — Push to deploy</h4>
          <ol>
            <li>Enable CI/CD on a deployment below. The panel generates a secret webhook URL for that deployment.</li>
            <li>Add the webhook URL to your repository (GitHub: Settings → Webhooks → Add webhook; GitLab: Settings → Webhooks; Bitbucket: Repository settings → Webhooks), content type application/json.</li>
            <li>Push a commit to the deployed branch. The webhook calls the panel, which runs the same fetch + copy deploy and records the log.</li>
          </ol>
          <div class="ex-ci-warn"><i data-lucide="triangle-alert"></i><span>Keep the webhook URL secret — anyone who knows it can trigger a deployment of the stored repository and branch. Deployments without CI/CD enabled ignore webhook calls.</span></div>
        </div>
      </div>
    </details>

    <div class="ex-toolbar" style="border:0;padding:0 0 12px;background:transparent">
      <a class="ex-btn is-primary" href="/git-deploy?add=1#add-form"><i data-lucide="plus"></i>Add Deployment</a>
      <a class="ex-btn is-plain" href="/git-deploy" title="Refresh"><i data-lucide="refresh-cw"></i></a>
    </div>

    <?php if ($addOpen): ?>
      <section class="ex-card" id="add-form">
        <div class="ex-card-head">Add Deployment</div>
        <form method="post" action="/git-deploy" class="ex-card-body">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="action" value="add">
          <div class="ex-form-row">
            <div>
              <label for="git-domain">Domain</label>
              <select id="git-domain" name="domain_id" class="ex-select is-mono" required>
                <?php foreach (($domains ?? []) as $d): ?>
                  <option value="<?= (int)$d['id'] ?>" <?= (int)$d['id'] === $oldDomain ? 'selected' : '' ?>><?= $e((string)$d['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div style="flex:1 1 320px">
              <label for="git-repo">Repository URL (https)</label>
              <input id="git-repo" name="repo" class="ex-input is-mono" style="width:100%" required placeholder="https://github.com/user/repo.git" value="<?= $e($oldRepo) ?>">
            </div>
            <div>
              <label for="git-branch">Branch</label>
              <input id="git-branch" name="branch" class="ex-input is-mono" placeholder="main" value="<?= $e($oldBranch !== '' ? $oldBranch : 'main') ?>">
            </div>
            <button class="ex-btn is-primary"><i data-lucide="git-branch"></i>Add &amp; Deploy</button>
            <a class="ex-btn is-plain" href="/git-deploy">Cancel</a>
          </div>
        </form>
      </section>
    <?php endif; ?>

    <?php if (($rows ?? []) === []): ?>
      <section class="ex-card">
        <div class="ex-card-body" style="text-align:center;color:#7a8896;padding:30px 16px">
          No deployment yet. Click <b>Add Deployment</b> to connect a Git repository to a domain.
        </div>
      </section>
    <?php endif; ?>

    <?php foreach (($rows ?? []) as $r):
      $di = (int)$r['domain_id'];
      $ci = (int)($r['ci_enabled'] ?? 0) === 1;
      $token = (string)($r['webhook_token'] ?? '');
      $okStatus = (string)($r['last_status'] ?? '') === 'ok';
      $hookUrl = $ci && $token !== '' ? $baseUrl . '/git-deploy/hook/' . $token : '';
    ?>
    <div class="ex-git-card">
      <div class="ex-git-head">
        <span class="ex-git-title"><i data-lucide="git-branch"></i> <?= $e((string)$r['domain']) ?></span>
        <?php if (!empty($r['php_version'])): ?><span class="ex-chip is-gray">PHP <?= $e((string)$r['php_version']) ?></span><?php endif; ?>
      </div>
      <div class="ex-git-body">
        <div class="ex-git-repo"><?= $e((string)$r['repo']) ?> <span class="ex-muted">(<?= $e((string)$r['branch']) ?>)</span></div>
        <?php if ($ci && $hookUrl !== ''): ?>
          <div class="ex-git-note">
            CI/CD enabled — push to <b><?= $e((string)$r['branch']) ?></b> triggers this webhook:
            <div class="ex-copy-row" style="margin-top:6px">
              <input id="hook-<?= $di ?>" class="ex-input is-mono" readonly value="<?= $e($hookUrl) ?>">
              <button type="button" class="ex-icon-btn" data-ex-copy="#hook-<?= $di ?>" title="Copy webhook URL"><i data-lucide="copy"></i></button>
            </div>
          </div>
        <?php else: ?>
          <div class="ex-git-note">Manual deployment only. Enable CI/CD to deploy automatically on every push.</div>
        <?php endif; ?>
        <div class="ex-git-actions">
          <form method="post" action="/git-deploy" class="ex-inline-form">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="action" value="deploy">
            <input type="hidden" name="domain_id" value="<?= $di ?>">
            <button class="ex-btn is-primary is-sm"><i data-lucide="rocket"></i>Deploy</button>
          </form>
          <details class="ex-inline-form">
            <summary class="ex-btn is-plain is-sm" style="list-style:none"><i data-lucide="terminal"></i>Log</summary>
            <div class="ex-git-log">
              <pre class="ex-code is-dark"><?= $e((string)($r['last_log'] ?? '') !== '' ? (string)$r['last_log'] : 'No deployment log yet.') ?></pre>
            </div>
          </details>
          <form method="post" action="/git-deploy" class="ex-inline-form">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="action" value="<?= $ci ? 'disable_ci' : 'enable_ci' ?>">
            <input type="hidden" name="domain_id" value="<?= $di ?>">
            <button class="ex-btn is-plain is-sm"><i data-lucide="<?= $ci ? 'x' : 'zap' ?>"></i><?= $ci ? 'Disable CI/CD' : 'Enable CI/CD' ?></button>
          </form>
          <form method="post" action="/git-deploy" class="ex-inline-form">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="action" value="remove">
            <input type="hidden" name="domain_id" value="<?= $di ?>">
            <button class="ex-btn is-red is-sm" title="Remove deployment (files remain)"><i data-lucide="trash"></i></button>
          </form>
          <span class="ex-git-status">
            <?php if ($okStatus): ?>
              <span class="ex-chip is-green"><i data-lucide="circle-check-big"></i>Success · <?= $e($ago($r['last_deploy_at'] ?? null)) ?></span>
            <?php elseif (!empty($r['last_status'])): ?>
              <span class="ex-chip is-red" title="<?= $e((string)$r['last_status']) ?>"><i data-lucide="triangle-alert"></i>Failed · <?= $e($ago($r['last_deploy_at'] ?? null)) ?></span>
            <?php else: ?>
              <span class="ex-chip is-gray">Not deployed yet</span>
            <?php endif; ?>
          </span>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
</main>
<script src="/assets/js/exclusive.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
