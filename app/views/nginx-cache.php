<?php
/**
 * Exclusive — Nginx Cache (FastCGI page cache per domain).
 *
 * @var array $domains rows from AccountDomains::forUser() + cache_files
 * @var array $totals  files, bytes
 * @var array $me, string $csrf
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$files = (int)($totals['files'] ?? 0);
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="ex-page">
    <?php $heroTitle = 'Nginx Cache'; $heroDesc = 'Manage the nginx reverse-proxy cache for your domains. Purge stale or outdated cached content so visitors always get the latest version of your site.'; $heroIcon = 'zap'; require __DIR__ . '/partials/ex-hero.php'; ?>

    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><p class="fp-fm-alert is-ok"><?= $e($ok) ?></p><?php endif; ?>

    <div class="ex-strip">
      <span><i data-lucide="globe" style="width:13px;height:13px;vertical-align:-2px"></i> <?= count($domains ?? []) ?> domains</span>
      <span class="ex-sep">·</span>
      <span><i data-lucide="server" style="width:13px;height:13px;vertical-align:-2px"></i> <?= $files ?> cached files</span>
      <span class="ex-sep">·</span>
      <span class="ex-chip <?= $files > 0 ? 'is-red' : 'is-gray' ?>"><i data-lucide="database"></i><?= $files ?> cached files</span>
    </div>

    <section class="ex-card">
      <div class="ex-toolbar">
        <input class="ex-filter" type="search" placeholder="Filter domains..." data-ex-filter="#ngcache-table" aria-label="Filter domains">
        <div class="ex-toolbar-right">
          <form method="post" action="/nginx-cache/purge" class="ex-inline-form">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="action" value="all">
            <button class="ex-btn is-red"<?= $files === 0 ? ' disabled' : '' ?>><i data-lucide="trash"></i>Purge All</button>
          </form>
          <a href="/nginx-cache" class="ex-btn is-plain"><i data-lucide="refresh-cw"></i>Refresh</a>
        </div>
      </div>
      <div class="ex-table-wrap">
        <table class="ex-table" id="ngcache-table">
          <thead><tr><th>Domain</th><th>Type</th><th>Cached Files</th><th>Action</th></tr></thead>
          <tbody>
            <?php if (($domains ?? []) === []): ?>
              <tr><td colspan="4" class="ex-empty">No domain yet. <a href="/domains">Add a domain</a> to get started.</td></tr>
            <?php endif; ?>
            <?php foreach (($domains ?? []) as $d):
              $n = (int)($d['cache_files'] ?? 0);
              $kind = strtolower((string)$d['kind']);
            ?>
            <tr data-ex-row="<?= $e((string)$d['name']) ?>">
              <td><span class="ex-dom"><?= $e((string)$d['name']) ?></span></td>
              <td><span class="ex-type is-<?= $e($kind) ?>"><?= $e((string)$d['kind']) ?></span></td>
              <td>
                <?php if ($n === 0): ?>
                  <span class="ex-chip is-green"><i data-lucide="circle-check-big"></i>Clean</span>
                <?php elseif ($n < 50): ?>
                  <span class="ex-chip is-blue"><?= $n ?> <?= $n === 1 ? 'file' : 'files' ?></span>
                <?php else: ?>
                  <span class="ex-chip is-red"><?= $n ?> files</span>
                <?php endif; ?>
              </td>
              <td class="ex-act">
                <form method="post" action="/nginx-cache/purge" class="ex-inline-form">
                  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                  <input type="hidden" name="domain" value="<?= $e((string)$d['name']) ?>">
                  <button class="ex-btn is-red is-sm"<?= $n === 0 ? ' disabled' : '' ?>><i data-lucide="trash"></i>Purge</button>
                </form>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
    <p class="ex-help">Cached files live under /var/cache/nginx/fpanel and expire after 30 minutes. Purge is only allowed for domains in your account.</p>
  </div>
</main>
<script src="/assets/js/exclusive.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
