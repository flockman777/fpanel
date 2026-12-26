<?php
/**
 * Runtime detail page — install, update and remove one runtime version family.
 *
 * @var string $csrf
 * @var array $me, array $s
 * @var string $rtmKey, string $slug
 * @var array $versions, array $managed, array $system
 * @var string $ok, string $err
 */
use Fpanel\Service\RuntimeManager;

$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$key  = (string)$rtmKey;
$meta = RuntimeManager::RUNTIMES[$key];
$list = array_slice((array)($versions['versions'][$key] ?? []), 0, RuntimeManager::DISPLAY_LIMIT);
$latest = (string)($list[0] ?? '');
$installedRows = (array)($managed['items'][$key] ?? []);
$isManaged = $installedRows !== [];
$activeVer = '';
foreach ($installedRows as $r) {
    if (!empty($r['active'])) {
        $activeVer = (string)$r['version'];
        break;
    }
}
if ($activeVer === '' && $isManaged) {
    $activeVer = (string)$installedRows[0]['version'];
}
$sys = (array)($system[$key] ?? []);
$systemInstalled = !empty($sys['installed']);
$managedOk = !empty($managed['ok']);
$managedError = (string)($managed['error'] ?? '');
$ok  = (string)($ok ?? '');
$err = (string)($err ?? '');
$isAdmin = (($me['role'] ?? '') === 'admin');
$backSlug = (string)$meta['slug'];
$quickTabs = RuntimeManager::quickTabs($key);
$isUpToDate = $isManaged && $latest !== '' && $activeVer === $latest;

$installForm = static function () use ($e, $meta, $list, $latest, $csrf, $key, $backSlug, $isAdmin): string {
    ob_start(); ?>
    <ul class="rtm-features">
      <?php foreach ($meta['features'] as [$term, $desc]): ?>
      <li>
        <span class="rtm-feature-check" aria-hidden="true"><i data-lucide="check" class="h-3 w-3"></i></span>
        <span><strong><?= $e($term) ?></strong><?= $desc !== '' ? ' — ' . $e($desc) : '' ?></span>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php if ($list === []): ?>
      <p class="rtm-muted">No stable versions are available right now. Try refreshing the Runtime Manager page.</p>
    <?php else: ?>
      <form method="post" action="/runtime-manager/install" class="rtm-install-form-detail">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <input type="hidden" name="runtime" value="<?= $e($key) ?>">
        <input type="hidden" name="back" value="<?= $e($backSlug) ?>">
        <div class="rtm-install-row">
          <label class="rtm-field-label" for="rtm-version-<?= $e($key) ?>"><?= $e($meta['version_label']) ?></label>
          <select name="version" id="rtm-version-<?= $e($key) ?>" class="rtm-select">
            <?php foreach ($list as $i => $v): ?>
              <option value="<?= $e($v) ?>"><?= $e($v) ?><?= $i === 0 ? ' (' . $e($meta['latest_label']) . ')' : '' ?></option>
            <?php endforeach; ?>
          </select>
          <button type="submit" class="rtm-btn rtm-btn-install"<?= $isAdmin ? '' : ' disabled' ?>>
            <i data-lucide="plus" class="h-4 w-4"></i><span>Install</span>
          </button>
        </div>
      </form>
    <?php endif; ?>
    <?php return (string)ob_get_clean();
};
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="rtm-page">

    <nav class="fp-fm-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span>
      <a href="/runtime-manager">Runtime Manager</a>
      <span class="sep">›</span><span class="is-current"><?= $e($meta['label']) ?></span>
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
    <?php if (!$managedOk && $managedError !== ''): ?>
      <div class="rtm-alert rtm-alert-warn" role="alert">
        <i data-lucide="triangle-alert" class="h-4 w-4 shrink-0"></i>
        <span><?= $e($managedError) ?></span>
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
        <span>Runtime Manager changes are restricted to administrators. You can browse this runtime and its setup instructions in read-only mode.</span>
      </div>
    <?php endif; ?>

    <section class="rtm-hero">
      <img src="<?= $e($meta['icon']) ?>" class="rtm-hero-icon rtm-hero-icon-lg" alt="">
      <div class="min-w-0">
        <h1><?= $e($meta['title']) ?></h1>
        <p><?= $e($meta['description']) ?></p>
      </div>
    </section>

    <?php if ($isManaged): ?>
      <div class="rtm-status rtm-installed-bar">
        <span class="rtm-status-dot" aria-hidden="true"></span>
        <span>
          <strong><?= $e($meta['label']) ?> Installed</strong>
          &middot; managed <code>v<?= $e($activeVer) ?></code>
          &middot; Run <code><?= $e($meta['check']) ?></code> in SSH to check version
        </span>
      </div>
      <div class="rtm-action-bar">
        <form method="post" action="/runtime-manager/update" class="rtm-inline-form">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="runtime" value="<?= $e($key) ?>">
          <input type="hidden" name="back" value="<?= $e($backSlug) ?>">
          <button type="submit" class="rtm-btn rtm-btn-outline-blue" <?= (!$isAdmin || $isUpToDate) ? 'disabled' : '' ?><?= $isUpToDate ? ' title="Already on the latest release"' : '' ?>>
            <i data-lucide="refresh-cw" class="h-3.5 w-3.5"></i><span>Update to Latest</span>
          </button>
        </form>
        <div class="rtm-action-right">
          <?php if ($latest !== ''): ?>
            <span class="rtm-latest-note">Latest stable: <strong><?= $e($latest) ?></strong></span>
          <?php endif; ?>
          <form method="post" action="/runtime-manager/remove" class="rtm-inline-form"
                data-confirm="Remove <?= $e($meta['label'] . ' ' . $activeVer) ?> from Runtime Manager? Your project files will not be affected."
                data-confirm-title="Uninstall runtime" data-confirm-ok="Uninstall" data-confirm-danger="1">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="runtime" value="<?= $e($key) ?>">
            <input type="hidden" name="version" value="<?= $e($activeVer) ?>">
            <input type="hidden" name="back" value="<?= $e($backSlug) ?>">
            <button type="submit" class="rtm-btn rtm-btn-outline-danger"<?= $isAdmin ? '' : ' disabled' ?>>
              <i data-lucide="trash" class="h-3.5 w-3.5"></i><span>Uninstall</span>
            </button>
          </form>
        </div>
      </div>
      <?php if (count($installedRows) > 1): ?>
      <p class="rtm-managed-versions">
        Managed versions:
        <?php foreach ($installedRows as $r): ?>
          <span class="rtm-ver-chip<?= !empty($r['active']) ? ' is-active' : '' ?>">v<?= $e($r['version']) ?><?= !empty($r['active']) ? ' (active)' : '' ?></span>
        <?php endforeach; ?>
        <span class="rtm-muted">— remove individual versions from the Runtime Manager overview.</span>
      </p>
      <?php endif; ?>
    <?php elseif ($systemInstalled): ?>
      <div class="rtm-info">
        <i data-lucide="server" class="h-4 w-4 shrink-0"></i>
        <span>
          A system-wide <?= $e($meta['label']) ?> is already available on this server
          (<?= $e(trim((string)$sys['version']) !== '' ? 'v' . $sys['version'] : 'installed') ?>).
          That copy is managed by the operating system and is not shown as a managed install;
          install a version below to use a Runtime Manager–managed copy through the shims.
        </span>
      </div>
    <?php endif; ?>

    <?php if (!$isManaged): ?>
    <section class="rtm-card rtm-install-card">
      <div class="rtm-card-head">Install <?= $e($meta['label']) ?></div>
      <div class="rtm-card-body"><?= $installForm() ?></div>
    </section>
    <?php else: ?>
    <details class="rtm-card rtm-more">
      <summary>Install another <?= $e($meta['label']) ?> version</summary>
      <div class="rtm-card-body"><?= $installForm() ?></div>
    </details>
    <?php endif; ?>

    <!-- Quick Start -->
    <section class="rtm-card" id="quick-start">
      <div class="rtm-card-head">
        <i data-lucide="book-open" class="h-4 w-4"></i><span>Quick Start</span>
      </div>
      <div class="rtm-card-body" data-rtm-tabs data-rtm-default-tab="qs-0">
        <div class="rtm-tabs" role="tablist" aria-label="Quick Start">
          <?php foreach ($quickTabs as $i => [$tabLabel, $_code]): ?>
            <button type="button" class="rtm-tab<?= $i === 0 ? ' is-active' : '' ?>" role="tab"
                    aria-selected="<?= $i === 0 ? 'true' : 'false' ?>" data-rtm-tab="qs-<?= $i ?>"><?= $e($tabLabel) ?></button>
          <?php endforeach; ?>
        </div>
        <?php foreach ($quickTabs as $i => [$tabLabel, $code]): $codeId = 'rtm-qs-' . $key . '-' . $i; ?>
        <div class="rtm-tab-panel" data-rtm-panel="qs-<?= $i ?>" role="tabpanel"<?= $i > 0 ? ' hidden' : '' ?>>
          <div class="rtm-code-wrap">
            <button type="button" class="rtm-copy" data-rtm-copy="<?= $e($codeId) ?>" aria-label="Copy <?= $e($tabLabel) ?> snippet">
              <i data-lucide="copy" class="h-3.5 w-3.5"></i><span>Copy</span>
            </button>
            <pre class="rtm-code" id="<?= $e($codeId) ?>"><?= $e($code) ?></pre>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </section>

    <div class="rtm-detail-footer">
      <a href="/runtime-manager" class="rtm-back"><i data-lucide="arrow-left" class="h-4 w-4"></i><span>Back to Runtime Manager</span></a>
      <a href="/apps?kind=<?= $e($key) ?>" class="rtm-text-link">Create an application with <?= $e($meta['label']) ?></a>
    </div>

  </div>
</main>
<script src="/assets/js/runtime-manager.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
