<?php
/** Security › SSH Access › Manage SSH Keys. */
use Fpanel\Service\SshKeys;
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$keys = (array)($keys ?? []);
$isAdmin = ($me['role'] ?? '') === 'admin';
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/security-overview">Security</a>
      <span>›</span><a href="/ssh-access">SSH Access</a>
      <span>›</span><span class="is-current">Manage SSH Keys</span>
    </nav>
    <h1 class="fpcp-h1">Manage SSH Keys</h1>
    <p class="fpcp-intro">Public keys authorized to log in to this server as <code>root</code> (<code>/root/.ssh/authorized_keys</code>). Never paste a private key here.</p>
    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="fpcp-alert is-ok" role="status"><?= $e($ok) ?></div><?php endif; ?>
    <?php if (!$isAdmin): ?><div class="fpcp-alert is-warn">Only an administrator can change server SSH keys.</div><?php endif; ?>

    <h2 class="fpcp-h2">Authorized Public Keys</h2>
    <table class="fpcp-table">
      <thead><tr><th>#</th><th>Type</th><th>Public Key</th><th>Comment</th><th>Actions</th></tr></thead>
      <tbody>
        <?php if ($keys === []): ?>
          <tr class="fpcp-emptyrow"><td colspan="5">No SSH public keys are authorized.</td></tr>
        <?php endif; ?>
        <?php foreach ($keys as $k): ?>
        <tr>
          <td><?= (int)$k['line'] ?></td>
          <td><code><?= $e((string)$k['type']) ?></code></td>
          <td><code title="<?= $e((string)$k['raw']) ?>"><?= $e(substr((string)$k['blob'], 0, 32)) ?>…</code></td>
          <td><?= $e((string)$k['comment']) ?></td>
          <td>
            <?php if ($isAdmin): ?>
            <form method="post" action="/ssh-keys/remove" class="fpcp-inlineform"
                  data-confirm="Remove SSH key #<?= (int)$k['line'] ?>?" data-confirm-title="Remove SSH key" data-confirm-ok="Remove" data-confirm-danger="1">
              <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
              <input type="hidden" name="line" value="<?= (int)$k['line'] ?>">
              <button type="submit" class="fpcp-action is-danger"><i data-lucide="trash-2" class="h-3.5 w-3.5"></i>Delete</button>
            </form>
            <?php else: ?>—<?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <?php if ($isAdmin): ?>
    <h2 class="fpcp-h2">Add SSH Public Key</h2>
    <form method="post" action="/ssh-keys" class="fpcp-form" style="max-width:760px">
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <div class="fpcp-field">
        <label for="ssh-key">Public key (one line)</label>
        <textarea id="ssh-key" name="key" class="fpcp-input" rows="4" required placeholder="ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAA... laptop"></textarea>
      </div>
      <button type="submit" class="fpcp-btn is-primary">Add SSH Key</button>
    </form>
    <?php endif; ?>
    <p><a href="/ssh-access" class="fpcp-back"><i data-lucide="circle-arrow-left" class="h-3.5 w-3.5"></i>Go Back</a></p>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $assetV ?>"></script>
</body>
</html>
