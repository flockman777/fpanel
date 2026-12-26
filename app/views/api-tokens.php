<?php
/**
 * Security › Manage API Tokens (cPanel-style list).
 *
 * @var array  $me, string $csrf
 * @var array  $rows
 * @var string|null $newToken
 * @var string|null $error, string|null $ok
 * @var bool   $createOpen
 * @var array|null $manage
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$tokRows = (array)($rows ?? []);
$createOpen = !empty($createOpen);
$manage = $manage ?? null;
$fmtDate = static function (?string $utc): string {
    if ($utc === null || trim($utc) === '') { return '—'; }
    $ts = strtotime($utc . ' UTC');
    return $ts ? date('M j, Y g:i:s A', $ts) : $utc;
};
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/security-overview">Security</a>
      <span>›</span><span class="is-current">API Tokens</span>
    </nav>

    <h1 class="fpcp-h1">Manage API Tokens</h1>
    <p class="fpcp-tagline">List API Tokens</p>
    <p class="fpcp-intro">This feature lets you create and manage API tokens for FPanel API 2 and UAPI. For more information, read our <a href="/documentation">documentation</a>.</p>

    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="fpcp-alert is-ok" role="status"><?= $e($ok) ?></div><?php endif; ?>
    <?php if (!empty($newToken)): ?>
      <div class="fpcp-alert is-ok">
        <b>New token — copy it now, it is not shown again:</b><br>
        <code style="user-select:all;font-size:12px"><?= $e((string)$newToken) ?></code>
      </div>
    <?php endif; ?>

    <?php if ($manage !== null): ?>
      <section class="fpcp-panel">
        <div class="fpcp-panel-head"><b>Manage API Token — <?= $e((string)$manage['name']) ?></b><a href="/api-tokens" class="fpcp-panel-x" aria-label="Close">×</a></div>
        <div class="fpcp-panel-body">
          <table class="fpcp-kv">
            <tr><th>Token Name</th><td><?= $e((string)$manage['name']) ?></td></tr>
            <tr><th>Created</th><td><?= $e($fmtDate((string)$manage['created_at'])) ?></td></tr>
            <tr><th>Expires</th><td><?= $e(!empty($manage['expires_at']) ? $fmtDate((string)$manage['expires_at']) : 'Never') ?></td></tr>
            <tr><th>Last Used</th><td><?= $e($fmtDate($manage['last_used_at'] ?? null)) ?></td></tr>
          </table>
          <p class="fpcp-hint">The token secret is stored as a one-way hash and cannot be displayed again. Create a new token if you lost it.</p>
          <form method="post" action="/api-tokens/delete" class="fpcp-inlineform"
                data-confirm="Revoke API token <?= $e(addslashes((string)$manage['name'])) ?>?" data-confirm-title="Revoke token" data-confirm-ok="Revoke" data-confirm-danger="1">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="id" value="<?= (int)$manage['id'] ?>">
            <button type="submit" class="fpcp-btn is-danger">Revoke Token</button>
          </form>
        </div>
      </section>
    <?php endif; ?>

    <?php if ($createOpen): ?>
      <section class="fpcp-panel">
        <div class="fpcp-panel-head"><b>Create API Token</b><a href="/api-tokens" class="fpcp-panel-x" aria-label="Close">×</a></div>
        <form method="post" action="/api-tokens/create" class="fpcp-form fpcp-panel-body">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <div class="fpcp-field">
            <label for="tok-name">Token Name</label>
            <input id="tok-name" type="text" name="name" class="fpcp-input" maxlength="64" required placeholder="my-app" autofocus>
          </div>
          <div class="fpcp-field">
            <label for="tok-exp">Expires</label>
            <select id="tok-exp" name="expires_days" class="fpcp-input" style="max-width:260px">
              <option value="0">Never</option>
              <option value="30">30 days</option>
              <option value="90">90 days</option>
              <option value="365">1 year</option>
            </select>
          </div>
          <button type="submit" class="fpcp-btn is-primary">Create</button>
        </form>
      </section>
    <?php endif; ?>

    <div class="fpcp-searchrow">
      <input type="search" class="fpcp-input" placeholder="Search" data-table-filter="#tok-table" aria-label="Search API tokens">
      <button type="button" class="fpcp-btn is-primary" data-table-filter-go="#tok-table"><i data-lucide="search" class="h-3.5 w-3.5"></i></button>
      <span class="fpcp-muted" style="margin-left:auto">Page 1 of 1 · Showing all <?= count($tokRows) ?> token(s)</span>
    </div>

    <form method="post" action="/api-tokens/revoke" id="tok-bulk">
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <div class="fpcp-toolbar" style="margin-top:4px">
        <input type="checkbox" data-check-all="#tok-table" aria-label="Select all tokens">
        <button type="submit" class="fpcp-btn is-soft"><i data-lucide="trash-2" class="h-3.5 w-3.5"></i>Revoke</button>
        <span style="margin-left:auto"></span>
        <a href="/api-tokens?create=1" class="fpcp-btn is-primary"><i data-lucide="plus" class="h-3.5 w-3.5"></i>Create</a>
        <a href="/api-tokens" class="fpcp-btn is-soft" title="Reload"><i data-lucide="settings" class="h-3.5 w-3.5"></i></a>
      </div>
      <table class="fpcp-table" id="tok-table">
        <thead><tr><th style="width:34px"></th><th>Token Name</th><th>Created</th><th>Expires</th><th>Actions</th></tr></thead>
        <tbody>
          <?php if ($tokRows === []): ?>
            <tr class="fpcp-emptyrow"><td colspan="5">There are no API tokens configured for your account.</td></tr>
          <?php endif; ?>
          <?php foreach ($tokRows as $t): ?>
          <tr data-search="<?= $e(strtolower((string)$t['name'])) ?>">
            <td><input type="checkbox" name="ids[]" value="<?= (int)$t['id'] ?>" class="tok-check" aria-label="Select <?= $e((string)$t['name']) ?>"></td>
            <td><b><?= $e((string)$t['name']) ?></b></td>
            <td><?= $e($fmtDate((string)$t['created_at'])) ?></td>
            <td><?= $e(!empty($t['expires_at']) ? $fmtDate((string)$t['expires_at']) : 'Never') ?></td>
            <td><a href="/api-tokens?manage=<?= (int)$t['id'] ?>" class="fpcp-editbtn"><i data-lucide="pencil" class="h-3.5 w-3.5"></i>Manage</a></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </form>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
