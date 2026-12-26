<?php
/**
 * Preferences › User Manager (cPanel-style accounts list).
 * @var array $me, string $csrf
 * @var array $rows
 * @var string|null $error, string|null $ok, string|null $newPass
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$rows = (array)($rows ?? []);
$addOpen = ($_GET['add'] ?? '') === '1';
$editId = (int)($_GET['edit'] ?? 0);
$editRow = null;
foreach ($rows as $r) { if ((int)$r['id'] === $editId) { $editRow = $r; break; } }
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/preferences-overview">Preferences</a>
      <span>›</span><span class="is-current">User Manager</span>
    </nav>
    <h1 class="fpcp-h1">User Manager</h1>
    <p class="fpcp-intro">
      This interface allows you to manage subaccounts. Subaccounts use the same login and password information for
      email, FTP, and Web Disk services. The system synchronizes the password of each of the subaccount's allowed
      services. Want to learn more? Read our <a href="/documentation">documentation</a>.
    </p>
    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="fpcp-alert is-ok" role="status"><?= $e($ok) ?></div><?php endif; ?>
    <?php if (!empty($newPass)): ?>
      <div class="fpcp-alert is-ok"><b>One-time password — copy it now:</b> <code style="user-select:all"><?= $e((string)$newPass) ?></code></div>
    <?php endif; ?>

    <div class="fpcp-toolbar" style="justify-content:space-between">
      <div class="fpcp-searchrow" style="margin:0;flex:1">
        <input type="search" class="fpcp-input" placeholder="Search" data-table-filter="#um-list" aria-label="Search users">
        <button type="button" class="fpcp-btn is-soft" data-table-filter-go="#um-list"><i data-lucide="search" class="h-3.5 w-3.5"></i></button>
        <a href="/user-manager" class="fpcp-btn is-soft" title="Reload"><i data-lucide="settings" class="h-3.5 w-3.5"></i></a>
      </div>
      <a href="/user-manager?add=1" class="fpcp-btn is-primary"><i data-lucide="user-plus" class="h-3.5 w-3.5"></i>Add User</a>
    </div>
    <p class="fpcp-tagline">View: <span class="fpcp-scanstatus" style="background:#2f78b7;color:#fff">List View</span></p>

    <?php if ($addOpen): ?>
      <section class="fpcp-panel">
        <div class="fpcp-panel-head"><b>Add User</b><a href="/user-manager" class="fpcp-panel-x" aria-label="Close">×</a></div>
        <form method="post" action="/user-manager/create" class="fpcp-form fpcp-panel-body" style="max-width:none">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <div class="fpcp-grid2" style="max-width:none">
            <div class="fpcp-field"><label for="um-user">Username</label><input id="um-user" name="username" required class="fpcp-input" autocomplete="off"></div>
            <div class="fpcp-field"><label for="um-email">Email</label><input id="um-email" name="email" type="email" required class="fpcp-input"></div>
            <div class="fpcp-field"><label for="um-role">Role</label><select id="um-role" name="role" class="fpcp-input"><option value="user">user</option><option value="admin">admin</option></select></div>
            <div class="fpcp-field"><label for="um-pass">Password (min 10, upper+lower+digit)</label><input id="um-pass" name="password" type="password" required minlength="10" class="fpcp-input" autocomplete="new-password"></div>
          </div>
          <div class="fpcp-formactions"><button type="submit" class="fpcp-btn is-primary">Create User</button><a href="/user-manager" class="fpcp-back">Cancel</a></div>
        </form>
      </section>
    <?php endif; ?>

    <?php if ($editRow !== null): ?>
      <section class="fpcp-panel">
        <div class="fpcp-panel-head"><b>Edit User — <?= $e((string)$editRow['username']) ?></b><a href="/user-manager" class="fpcp-panel-x" aria-label="Close">×</a></div>
        <form method="post" action="/user-manager/update" class="fpcp-form fpcp-panel-body" style="max-width:none">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="id" value="<?= (int)$editRow['id'] ?>">
          <div class="fpcp-grid2" style="max-width:none">
            <div class="fpcp-field"><label>Username</label><input class="fpcp-input" value="<?= $e((string)$editRow['username']) ?>" disabled></div>
            <div class="fpcp-field"><label for="ume-email">Email</label><input id="ume-email" name="email" type="email" required class="fpcp-input" value="<?= $e((string)$editRow['email']) ?>"></div>
            <div class="fpcp-field"><label for="ume-role">Role</label><select id="ume-role" name="role" class="fpcp-input">
              <option value="user" <?= $editRow['role'] === 'user' ? 'selected' : '' ?>>user</option>
              <option value="admin" <?= $editRow['role'] === 'admin' ? 'selected' : '' ?>>admin</option>
            </select></div>
            <div class="fpcp-field"><label for="ume-status">Status</label><select id="ume-status" name="status" class="fpcp-input">
              <option value="active" <?= $editRow['status'] === 'active' ? 'selected' : '' ?>>active</option>
              <option value="suspended" <?= $editRow['status'] === 'suspended' ? 'selected' : '' ?>>suspended</option>
            </select></div>
          </div>
          <div class="fpcp-formactions"><button type="submit" class="fpcp-btn is-primary">Save Changes</button><a href="/user-manager" class="fpcp-back">Cancel</a></div>
        </form>
      </section>
    <?php endif; ?>

    <div id="um-list">
      <?php if ($rows === []): ?><div class="fpcp-alert is-warn">No users found.</div><?php endif; ?>
      <?php foreach ($rows as $r):
        $isSelf = (int)$r['id'] === (int)$me['id'];
      ?>
      <div class="fpcp-umcard" data-search="<?= $e(strtolower((string)$r['username'] . ' ' . (string)$r['email'])) ?>">
        <div class="fpcp-umavatar"><i data-lucide="user" class="h-8 w-8"></i></div>
        <div class="fpcp-umbody">
          <b><?= $e((string)$r['username']) ?></b>
          <div class="fpcp-muted"><?= $e((string)$r['email']) ?> · <?= $e((string)$r['role']) ?> · <?= $e((string)$r['status']) ?></div>
          <?php if (!$isSelf && ($me['role'] ?? '') === 'admin'): ?>
          <div class="fpcp-umactions">
            <a href="/user-manager?edit=<?= (int)$r['id'] ?>" class="fpcp-action"><i data-lucide="pencil" class="h-3 w-3"></i>Edit</a>
            <details class="fpcp-inline-details">
              <summary class="fpcp-action"><i data-lucide="lock" class="h-3 w-3"></i>Change Password</summary>
              <form method="post" action="/user-manager/password" class="fpcp-miniform">
                <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <input type="password" name="password" class="fpcp-input" required minlength="10" placeholder="New password (min 10)" autocomplete="new-password">
                <button type="submit" class="fpcp-btn is-primary is-sm">Save</button>
              </form>
            </details>
            <form method="post" action="/user-manager/delete" class="fpcp-inlineform"
                  data-confirm="Delete user <?= $e(addslashes((string)$r['username'])) ?>?" data-confirm-title="Delete user" data-confirm-ok="Delete" data-confirm-danger="1">
              <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <button type="submit" class="fpcp-action is-danger"><i data-lucide="trash-2" class="h-3 w-3"></i>Delete</button>
            </form>
          </div>
          <?php endif; ?>
        </div>
        <div class="fpcp-umicons" aria-hidden="true">
          <i data-lucide="mail" class="h-7 w-7 <?= (string)$r['status'] === 'active' ? 'is-on' : '' ?>"></i>
          <i data-lucide="truck" class="h-7 w-7 <?= (string)$r['status'] === 'active' ? 'is-on' : '' ?>"></i>
          <i data-lucide="hard-drive-upload" class="h-7 w-7 <?= (string)$r['status'] === 'active' ? 'is-on' : '' ?>"></i>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
