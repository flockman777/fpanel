<?php
/**
 * Runtime Manager — install and manage multiple versions of language runtimes.
 *
 * @var string $csrf
 * @var array $me, array $s
 * @var array $versions   RuntimeManager::versions()
 * @var array $managed    RuntimeManager::managed()
 * @var array $system     detected system runtimes per key
 * @var string $miseVersion
 * @var array|null $verify RuntimeManager::verify() when ?verify=1
 * @var string $ok, string $err
 */
use Fpanel\Service\RuntimeManager;

$e  = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$versionMap = (array)($versions['versions'] ?? []);
$managedOk  = !empty($managed['ok']);
$managedItems = (array)($managed['items'] ?? []);
$totalManaged = 0;
foreach ($managedItems as $rows) {
    $totalManaged += count((array)$rows);
}
$system = (array)($system ?? []);
$verify = $verify ?? null;
$ok  = (string)($ok ?? '');
$err = (string)($err ?? '');
$isAdmin = (($me['role'] ?? '') === 'admin');
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="rtm-page">

    <nav class="fp-fm-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><span class="is-current">Runtime Manager</span>
    </nav>

    <?php if ($err !== ''): ?>
      <div class="rtm-alert rtm-alert-err" role="alert">
        <i data-lucide="circle-alert" class="h-4 w-4 shrink-0"></i>
        <span><?= $e($err) ?></span>
      </div>
    <?php endif; ?>
    <?php if ($ok !== ''): ?>
      <div class="rtm-alert rtm-alert-ok" role="status">
        <i data-lucide="circle-check-big" class="h-4 w-4 shrink-0"></i>
        <span><?= $e($ok) ?></span>
      </div>
    <?php endif; ?>
    <?php if (!$managedOk && (string)($managed['error'] ?? '') !== ''): ?>
      <div class="rtm-alert rtm-alert-warn" role="alert">
        <i data-lucide="triangle-alert" class="h-4 w-4 shrink-0"></i>
        <span><?= $e((string)$managed['error']) ?></span>
      </div>
    <?php elseif (!empty($versions['error'])): ?>
      <div class="rtm-alert rtm-alert-warn" role="status">
        <i data-lucide="triangle-alert" class="h-4 w-4 shrink-0"></i>
        <span><?= $e((string)$versions['error']) ?></span>
      </div>
    <?php endif; ?>

    <?php if (!$isAdmin): ?>
      <div class="rtm-info">
        <i data-lucide="lock" class="h-4 w-4 shrink-0"></i>
        <span>Runtime Manager changes are restricted to administrators. You can browse installed runtimes and setup instructions in read-only mode.</span>
      </div>
    <?php endif; ?>

    <section class="rtm-hero">
      <img src="/assets/img/langs/runtime-manager.svg" class="rtm-hero-icon" alt="">
      <div class="min-w-0">
        <h1>Runtime Manager</h1>
        <p>Install and manage multiple runtime versions from a single tool.</p>
      </div>
    </section>

    <div class="rtm-status">
      <span class="rtm-status-dot" aria-hidden="true"></span>
      <span>Runtime Manager is active</span>
      <?php if ($miseVersion !== ''): ?>
        <span class="rtm-badge">mise <?= $e($miseVersion) ?></span>
      <?php endif; ?>
      <span class="rtm-status-meta"><?= $totalManaged ?> managed runtime<?= $totalManaged === 1 ? '' : 's' ?></span>
      <a class="rtm-refresh" href="/runtime-manager?refresh=1#install" title="Reload version lists from upstream">
        <i data-lucide="refresh-cw" class="h-3.5 w-3.5"></i><span>Refresh</span>
      </a>
    </div>

    <!-- Install Runtime / Tool -->
    <section class="rtm-card" id="install">
      <div class="rtm-card-head">Install Runtime / Tool</div>
      <div class="overflow-x-auto">
        <table class="rtm-table rtm-install-table">
          <thead>
            <tr>
              <th scope="col" class="rtm-col-rt">Runtime</th>
              <th scope="col">Version</th>
              <th scope="col" class="rtm-col-act">Action</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach (RuntimeManager::RUNTIMES as $key => $meta):
              $list = array_slice((array)($versionMap[$key] ?? []), 0, RuntimeManager::DISPLAY_LIMIT);
              $isInstalled = ($managedItems[$key] ?? []) !== [];
              $formId = 'rtm-install-' . $key;
            ?>
            <tr>
              <td data-label="Runtime">
                <div class="rtm-rt">
                  <img src="<?= $e($meta['icon']) ?>" class="rtm-rt-icon" alt="" width="34" height="34">
                  <div class="min-w-0">
                    <a class="rtm-rt-name" href="/runtime-manager/<?= $e($meta['slug']) ?>"><?= $e($meta['label']) ?></a>
                    <div class="rtm-rt-desc"><?= $e($meta['tagline']) ?><?= $isInstalled ? ' · managed' : '' ?></div>
                  </div>
                </div>
              </td>
              <td data-label="Version">
                <?php if ($list === []): ?>
                  <span class="rtm-muted">No stable versions available right now.</span>
                <?php else: ?>
                  <select name="version" form="<?= $e($formId) ?>" class="rtm-select" aria-label="<?= $e($meta['label']) ?> version"<?= $isAdmin ? '' : ' disabled' ?>>
                    <?php foreach ($list as $i => $v): ?>
                      <option value="<?= $e($v) ?>"><?= $e($v) ?><?= $i === 0 ? ' (latest release)' : '' ?></option>
                    <?php endforeach; ?>
                  </select>
                <?php endif; ?>
              </td>
              <td data-label="Action" class="rtm-col-act">
                <?php if ($list !== []): ?>
                  <form id="<?= $e($formId) ?>" method="post" action="/runtime-manager/install" class="rtm-inline-form">
                    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                    <input type="hidden" name="runtime" value="<?= $e($key) ?>">
                    <input type="hidden" name="back" value="">
                    <button type="submit" class="rtm-btn rtm-btn-install"<?= $isAdmin ? '' : ' disabled' ?>>
                      <i data-lucide="plus" class="h-4 w-4"></i><span>Install</span>
                    </button>
                  </form>
                <?php else: ?>
                  <button type="button" class="rtm-btn rtm-btn-install" disabled>
                    <i data-lucide="plus" class="h-4 w-4"></i><span>Install</span>
                  </button>
                <?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="rtm-card-foot">Version options are loaded automatically from stable upstream releases.</div>
    </section>

    <!-- Installed Tools -->
    <section class="rtm-card" id="installed-tools">
      <div class="rtm-card-head">Installed Tools</div>
      <div class="overflow-x-auto">
        <table class="rtm-table rtm-installed-table">
          <thead>
            <tr>
              <th scope="col">Tool</th>
              <th scope="col">Status</th>
              <th scope="col" class="rtm-col-act">Action</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($totalManaged === 0): ?>
            <tr>
              <td colspan="3" class="rtm-empty">
                No runtimes installed via Runtime Manager yet. Pick a version above and click <strong>Install</strong>.
              </td>
            </tr>
            <?php else: ?>
            <?php foreach (RuntimeManager::RUNTIMES as $key => $meta):
              foreach ((array)($managedItems[$key] ?? []) as $it):
                $ver = (string)$it['version'];
                $isActive = !empty($it['active']);
            ?>
            <tr>
              <td data-label="Tool">
                <div class="rtm-rt rtm-rt-sm">
                  <img src="<?= $e($meta['icon']) ?>" class="rtm-rt-icon" alt="" width="30" height="30">
                  <div class="min-w-0">
                    <a class="rtm-rt-name" href="/runtime-manager/<?= $e($meta['slug']) ?>"><?= $e($meta['label']) ?></a>
                    <span class="rtm-version"><?= $e($ver) ?></span>
                    <?php if ($isActive): ?><span class="rtm-badge-active">active</span><?php endif; ?>
                  </div>
                </div>
              </td>
              <td data-label="Status">
                <span class="rtm-badge-installed"><i data-lucide="check" class="h-3 w-3"></i>installed</span>
              </td>
              <td data-label="Action" class="rtm-col-act">
                <form method="post" action="/runtime-manager/remove" class="rtm-inline-form"
                      data-confirm="Remove <?= $e($meta['label'] . ' ' . $ver) ?> from Runtime Manager? Your project files will not be affected."
                      data-confirm-title="Remove runtime" data-confirm-ok="Remove" data-confirm-danger="1">
                  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                  <input type="hidden" name="runtime" value="<?= $e($key) ?>">
                  <input type="hidden" name="version" value="<?= $e($ver) ?>">
                  <input type="hidden" name="back" value="">
                  <button type="submit" class="rtm-btn rtm-btn-danger rtm-btn-sm"<?= $isAdmin ? '' : ' disabled' ?>>
                    <i data-lucide="trash" class="h-3.5 w-3.5"></i><span>Remove</span>
                  </button>
                </form>
              </td>
            </tr>
            <?php endforeach; endforeach; ?>
            <?php endif; ?>
          </tbody>
        </table>
      </div>
    </section>

    <!-- Manage Individual Runtimes -->
    <section class="rtm-card" id="manage-runtimes">
      <div class="rtm-card-head">Manage Individual Runtimes</div>
      <div class="rtm-card-body">
        <div class="rtm-grid">
          <?php foreach (RuntimeManager::MANAGE_ORDER as $key):
            $meta = RuntimeManager::RUNTIMES[$key];
            $mrows = (array)($managedItems[$key] ?? []);
            $sys = (array)($system[$key] ?? []);
            if ($mrows !== []) {
                $ms = array_map(static fn (array $r): string => (string)$r['version'], $mrows);
                $metaLine = 'Managed ' . implode(', ', $ms);
            } elseif (!empty($sys['installed'])) {
                $metaLine = 'System ' . (string)($sys['version'] !== '' ? $sys['version'] : 'installed');
            } else {
                $metaLine = 'Not installed';
            }
          ?>
          <a class="rtm-mini" href="/runtime-manager/<?= $e($meta['slug']) ?>">
            <img src="<?= $e($meta['icon']) ?>" class="rtm-mini-icon" alt="" width="36" height="36">
            <div class="min-w-0">
              <div class="rtm-mini-name"><?= $e($meta['label']) ?></div>
              <div class="rtm-mini-meta"><?= $e($metaLine) ?></div>
            </div>
            <i data-lucide="chevron-right" class="rtm-mini-arrow h-4 w-4"></i>
          </a>
          <?php endforeach; ?>
        </div>
      </div>
    </section>

    <!-- Shell Setup -->
    <section class="rtm-card" id="shell-setup">
      <div class="rtm-card-head">
        <i data-lucide="terminal" class="h-4 w-4"></i><span>Shell Setup</span>
      </div>
      <div class="rtm-card-body" data-rtm-tabs>
        <div class="rtm-tabs" role="tablist" aria-label="Shell setup">
          <button type="button" class="rtm-tab is-active" role="tab" aria-selected="true" data-rtm-tab="bash">Bash</button>
          <button type="button" class="rtm-tab" role="tab" aria-selected="false" data-rtm-tab="zsh">Zsh</button>
          <button type="button" class="rtm-tab" role="tab" aria-selected="false" data-rtm-tab="verify">Verify</button>
        </div>

        <div class="rtm-tab-panel" data-rtm-panel="bash" role="tabpanel">
          <div class="rtm-code-wrap">
            <button type="button" class="rtm-copy" data-rtm-copy="rtm-code-bash" aria-label="Copy Bash setup">
              <i data-lucide="copy" class="h-3.5 w-3.5"></i><span>Copy</span>
            </button>
            <pre class="rtm-code" id="rtm-code-bash"><?= $e(RuntimeManager::shellSnippet('bash')) ?></pre>
          </div>
          <p class="rtm-hint">New SSH sessions will find every runtime installed with Runtime Manager on their <code>PATH</code>.</p>
        </div>

        <div class="rtm-tab-panel" data-rtm-panel="zsh" role="tabpanel" hidden>
          <div class="rtm-code-wrap">
            <button type="button" class="rtm-copy" data-rtm-copy="rtm-code-zsh" aria-label="Copy Zsh setup">
              <i data-lucide="copy" class="h-3.5 w-3.5"></i><span>Copy</span>
            </button>
            <pre class="rtm-code" id="rtm-code-zsh"><?= $e(RuntimeManager::shellSnippet('zsh')) ?></pre>
          </div>
          <p class="rtm-hint">Run <code>source ~/.zshrc</code> once in an open Zsh session to pick up the shims.</p>
        </div>

        <div class="rtm-tab-panel" data-rtm-panel="verify" role="tabpanel" hidden>
          <p class="rtm-hint rtm-hint-top">Check the managed runtimes that the shims currently resolve to. System-wide runtimes stay untouched.</p>
          <form method="get" action="/runtime-manager" class="rtm-verify-form">
            <input type="hidden" name="verify" value="1">
            <input type="hidden" name="tab" value="verify">
            <button type="submit" class="rtm-btn rtm-btn-outline-blue">
              <i data-lucide="play" class="h-3.5 w-3.5"></i><span>Run verification</span>
            </button>
            <a href="/runtime-manager?verify=1&tab=verify#shell-setup" class="rtm-text-link">Reload results</a>
          </form>
          <?php if (is_array($verify)): ?>
            <?php if ((string)($verify['error'] ?? '') !== ''): ?>
              <div class="rtm-alert rtm-alert-err" role="alert">
                <i data-lucide="circle-alert" class="h-4 w-4 shrink-0"></i>
                <span><?= $e((string)$verify['error']) ?></span>
              </div>
            <?php elseif (($verify['rows'] ?? []) === []): ?>
              <p class="rtm-muted rtm-verify-empty">No managed runtime shims matched yet. Install a runtime above, then run verification again.</p>
            <?php else: ?>
              <div class="rtm-code-wrap rtm-verify-table-wrap">
                <table class="rtm-table rtm-verify-table">
                  <thead><tr><th scope="col">Runtime</th><th scope="col">Command</th><th scope="col">Output</th></tr></thead>
                  <tbody>
                    <?php foreach ((array)$verify['rows'] as $row): ?>
                    <tr>
                      <td><strong><?= $e($row['label']) ?></strong></td>
                      <td><code><?= $e($row['command']) ?></code></td>
                      <td><code><?= $e($row['output']) ?></code></td>
                    </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
            <?php endif; ?>
          <?php else: ?>
            <p class="rtm-muted rtm-verify-empty">Run verification to see the managed versions currently exposed through the shims.</p>
          <?php endif; ?>
        </div>
      </div>
    </section>

    <!-- Danger Zone -->
    <section class="rtm-danger" id="danger-zone">
      <div class="rtm-danger-head">
        <i data-lucide="triangle-alert" class="h-4 w-4"></i><span>Danger Zone</span>
      </div>
      <div class="rtm-danger-body">
        <p class="rtm-danger-title">Uninstalling the Runtime Manager</p>
        <p>Uninstalling the Runtime Manager removes all managed runtimes from your account. Your project files will not be affected.</p>
        <form method="post" action="/runtime-manager/uninstall"
              data-confirm="Uninstall Runtime Manager? All managed runtime versions under /var/lib/fpanel/runtimes will be removed. Your project files will not be affected."
              data-confirm-title="Uninstall Runtime Manager" data-confirm-ok="Uninstall" data-confirm-danger="1">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <button type="submit" class="rtm-btn rtm-btn-danger"<?= $isAdmin ? '' : ' disabled' ?>>
            <i data-lucide="trash" class="h-4 w-4"></i><span>Uninstall Runtime Manager</span>
          </button>
        </form>
      </div>
    </section>

  </div>
</main>
<script src="/assets/js/runtime-manager.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
