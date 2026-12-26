<?php
/**
 * Security › ModSecurity (WAF) — global + per-domain toggles.
 *
 * @var array  $me, string $csrf
 * @var array  $domains   id, name, modsec
 * @var bool   $available
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$domains = (array)($domains ?? []);
$onCount = 0;
foreach ($domains as $d) { if ((int)$d['modsec'] === 1) { $onCount++; } }
$allOn = $domains !== [] && $onCount === count($domains);
$anyOn = $onCount > 0;
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/security-overview">Security</a>
      <span>›</span><span class="is-current">ModSecurity</span>
    </nav>
    <h1 class="fpcp-h1">ModSecurity</h1>
    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="fpcp-alert is-ok" role="status"><?= $e($ok) ?></div><?php endif; ?>

    <h2 class="fpcp-h2">Configure All Domains</h2>
    <div class="fpcp-info" style="align-items:center">
      <div>
        <?php if ($allOn): ?>
          ModSecurity is enabled for all of your domains. You can
          <form method="post" action="/modsecurity/toggle-all" class="fpcp-inlineform" style="display:inline-flex">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="state" value="0">
            <button type="submit" class="fpcp-btn is-soft is-sm">Disable</button>
          </form>
          ModSecurity for your domains.
        <?php elseif (!$anyOn): ?>
          ModSecurity is disabled for all of your domains. You can
          <form method="post" action="/modsecurity/toggle-all" class="fpcp-inlineform" style="display:inline-flex">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="state" value="1">
            <button type="submit" class="fpcp-btn is-primary is-sm">Enable</button>
          </form>
          ModSecurity for your domains.
        <?php else: ?>
          ModSecurity is enabled for <?= $onCount ?> of <?= count($domains) ?> domains. You can
          <form method="post" action="/modsecurity/toggle-all" class="fpcp-inlineform" style="display:inline-flex">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="state" value="1">
            <button type="submit" class="fpcp-btn is-primary is-sm">Enable</button>
          </form>
          or
          <form method="post" action="/modsecurity/toggle-all" class="fpcp-inlineform" style="display:inline-flex">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="state" value="0">
            <button type="submit" class="fpcp-btn is-soft is-sm">Disable</button>
          </form>
          ModSecurity for all your domains.
        <?php endif; ?>
        <?php if (!$available): ?><br><b>ModSecurity module is not installed/available on this server.</b><?php endif; ?>
      </div>
    </div>

    <h2 class="fpcp-h2">Configure Individual Domains</h2>
    <div class="fpcp-searchrow">
      <input type="search" class="fpcp-input" style="max-width:360px" placeholder="Search" data-table-filter="#modsec-table" aria-label="Search domains">
      <button type="button" class="fpcp-btn is-primary" data-table-filter-go="#modsec-table"><i data-lucide="search" class="h-3.5 w-3.5"></i></button>
      <span class="fpcp-pagesize" style="margin-left:auto">Showing: <b><?= count($domains) ?></b></span>
    </div>
    <table class="fpcp-table" id="modsec-table">
      <thead><tr><th>Domains</th><th style="width:120px">Status</th></tr></thead>
      <tbody>
        <?php if ($domains === []): ?>
          <tr class="fpcp-emptyrow"><td colspan="2">No domains associated with your account.</td></tr>
        <?php endif; ?>
        <?php foreach ($domains as $d): $on = (int)$d['modsec'] === 1; ?>
        <tr data-search="<?= $e(strtolower((string)$d['name'])) ?>">
          <td><?= $e((string)$d['name']) ?></td>
          <td>
            <span class="fpcp-togglepair">
              <form method="post" action="/modsecurity/toggle" class="fpcp-inlineform">
                <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                <input type="hidden" name="state" value="1">
                <button type="submit" class="fpcp-togbtn <?= $on ? 'is-on' : '' ?>" <?= $on ? 'aria-pressed="true"' : '' ?>>On</button>
              </form>
              <form method="post" action="/modsecurity/toggle" class="fpcp-inlineform">
                <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                <input type="hidden" name="state" value="0">
                <button type="submit" class="fpcp-togbtn <?= !$on ? 'is-on' : '' ?>" <?= !$on ? 'aria-pressed="true"' : '' ?>>Off</button>
              </form>
            </span>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <p class="fpcp-hint">ModSecurity uses nginx + OWASP Core Rule Set. Enabled domains block common SQL injection and XSS attacks; logs are in <code>/var/log/nginx/</code>.</p>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
