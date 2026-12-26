<?php
/**
 * Databases › Remote Database Access.
 *
 * @var array  $me, string $csrf
 * @var array  $hosts
 * @var bool   $enabled, $available
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$hosts = (array)($hosts ?? []);
$enabled = !empty($enabled);
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/databases-overview">Databases</a>
      <span>›</span><span class="is-current">Remote Database Access</span>
    </nav>

    <h1 class="fpcp-h1">Remote Database Access</h1>
    <p class="fpcp-intro">
      Add a specific domain name to allow visitors to connect to your databases. Applications like bulletin boards,
      online shopping carts, and content management systems require databases to operate. For more information, read
      the <a href="/documentation">documentation</a>.
    </p>
    <div class="fpcp-alert <?= $enabled ? 'is-ok' : 'is-warn' ?>">
      Remote MySQL is <b><?= $enabled ? 'enabled' : 'disabled' ?></b>.
      Adding an access host enables remote connections on port <b>3306</b> automatically and replicates your database
      users at that host with the same passwords.
    </div>

    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="fpcp-alert is-ok" role="status"><?= $e($ok) ?></div><?php endif; ?>
    <?php if (!$available): ?><div class="fpcp-alert is-warn">The remote database helper is not installed on this server.</div><?php endif; ?>

    <h2 class="fpcp-h2">Add Access Host</h2>
    <form method="post" action="/remote-mysql/add" class="fpcp-form" style="max-width:520px">
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <div class="fpcp-field">
        <label for="rd-host">Host (% wildcard is allowed)</label>
        <input id="rd-host" type="text" name="host" class="fpcp-input" maxlength="64" required
               placeholder="203.0.113.10 or %" autocomplete="off" <?= $available ? '' : 'disabled' ?>>
      </div>
      <div class="fpcp-field">
        <label for="rd-comment">Comment (optional)</label>
        <input id="rd-comment" type="text" name="comment" class="fpcp-input" maxlength="255" autocomplete="off" placeholder="Office IP">
      </div>
      <button type="submit" class="fpcp-btn is-primary" <?= $available ? '' : 'disabled' ?>>Add Host</button>
    </form>

    <h2 class="fpcp-h2">Manage Access Hosts</h2>
    <table class="fpcp-table">
      <thead><tr><th>Access Hosts</th><th>Comment</th><th>Remove</th></tr></thead>
      <tbody>
        <?php if ($hosts === []): ?>
          <tr class="fpcp-emptyrow"><td colspan="3">No remote access hosts are configured.</td></tr>
        <?php endif; ?>
        <?php foreach ($hosts as $h): ?>
        <tr>
          <td><code><?= $e((string)$h['host']) ?></code></td>
          <td>
            <form method="post" action="/remote-mysql/comment" class="fpcp-commentform">
              <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
              <input type="hidden" name="id" value="<?= (int)$h['id'] ?>">
              <input type="text" name="comment" class="fpcp-input" maxlength="255" value="<?= $e((string)$h['comment']) ?>"
                     aria-label="Comment for <?= $e((string)$h['host']) ?>">
              <button type="submit" class="fpcp-btn is-soft is-sm"><i data-lucide="pencil" class="h-3 w-3"></i>Update</button>
            </form>
          </td>
          <td>
            <form method="post" action="/remote-mysql/delete" class="fpcp-inlineform"
                  data-confirm="Remove remote access host <?= $e(addslashes((string)$h['host'])) ?>?"
                  data-confirm-title="Remove access host" data-confirm-ok="Remove" data-confirm-danger="1">
              <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
              <input type="hidden" name="id" value="<?= (int)$h['id'] ?>">
              <button type="submit" class="fpcp-action is-danger"><i data-lucide="trash-2" class="h-3.5 w-3.5"></i>Delete</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <p class="fpcp-hint">The MariaDB server listens on <code>0.0.0.0:3306</code> while access hosts exist; firewall port 3306 is opened for the listed hosts. When the last host is removed remote access is disabled again.</p>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
