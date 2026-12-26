<?php
/**
 * Security › Leech Protection (folder browser + setup form).
 *
 * @var array  $me, string $csrf
 * @var string $path       current home-relative folder
 * @var array  $entries    folders with rel, name, protected
 * @var array|null $edit   ['rel','abs','scope','rule','enabled','protected','parent','usersFile']
 * @var array  $domains    for settings dialog (name, docroot_rel)
 * @var string $home
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$path = (string)($path ?? '');
$entries = (array)($entries ?? []);
$edit = $edit ?? null;
$home = (string)($home ?? '');
$domains = (array)($domains ?? []);
$webRootRel = '';
if ($domains !== []) { $webRootRel = (string)($domains[0]['docroot_rel'] ?? ''); }
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/security-overview">Security</a>
      <span>›</span><span class="is-current">Leech Protection</span>
    </nav>
    <h1 class="fpcp-h1">Leech Protection</h1>
    <p class="fpcp-intro">
      Leech Protect allows you to prevent your users from giving out or publicly posting their passwords to a restricted
      area of your site. This feature will redirect accounts which have been compromised to a URL of your choice (and
      suspend them, if you choose).
    </p>
    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="fpcp-alert is-ok" role="status"><?= $e($ok) ?></div><?php endif; ?>

    <?php if ($edit !== null):
      $abs = (string)$edit['abs'];
      $enabled = !empty($edit['enabled']);
      $rule = $edit['rule'] ?? [];
      $maxLogins = (int)($rule['max_logins'] ?? 4);
      $redirect = (string)($rule['redirect_url'] ?? '');
      $alertEmail = (string)($rule['alert_email'] ?? '');
      $disableComp = !empty($rule['disable_compromised']);
      $usersFile = (string)($edit['usersFile'] ?? '');
    ?>
      <p class="fpcp-tagline"><b>Leech protection is currently <?= $enabled ? 'enabled' : 'disabled' ?> on “<?= $e($abs) ?>”.</b></p>
      <h2 class="fpcp-h2"><?= $enabled ? 'Modify Leech Protection' : 'Set up Leech Protection' ?></h2>
      <form method="post" action="/leech-protection/save" class="fpcp-form" style="max-width:620px">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <input type="hidden" name="rel" value="<?= $e((string)$edit['rel']) ?>">
        <div class="fpcp-field">
          <label for="leech-max">Number of Logins Per Username Allowed in a 2-Hour Period</label>
          <input id="leech-max" type="number" name="max_logins" class="fpcp-input" min="1" max="100" value="<?= $maxLogins ?>" style="max-width:300px" required>
          <span class="fpcp-hint">Four is recommended, as setting the number lower than four can cause suspension of legitimate users who have disconnected from, then reconnected to, their ISPs. If users are reconnecting from the same network subnet, their accounts will not be disabled.</span>
        </div>
        <div class="fpcp-field">
          <label for="leech-redirect">URL to Redirect Leech Users to</label>
          <input id="leech-redirect" type="url" name="redirect_url" class="fpcp-input" value="<?= $e($redirect) ?>" placeholder="https://example.com/leech-warning">
          <span class="fpcp-hint">You must choose a URL outside of the leech-protected area, or the leech users will get an internal server error message.</span>
        </div>
        <label class="fpcp-checkrow"><input type="checkbox" name="alert_enabled" value="1" <?= $alertEmail !== '' ? 'checked' : '' ?> data-leech-alert-toggle> Send Email Alert To</label>
        <div class="fpcp-field" data-leech-alert-field <?= $alertEmail !== '' ? '' : 'hidden' ?>>
          <input type="email" name="alert_email" class="fpcp-input" value="<?= $e($alertEmail) ?>" placeholder="admin@example.com">
          <span class="fpcp-hint">The system will send an email to this address when leech protection redirects users from the site. <i>NOTE: If you do not disable leech accounts, you may receive a large number of these emails.</i></span>
        </div>
        <label class="fpcp-checkrow"><input type="checkbox" name="disable_compromised" value="1" <?= $disableComp ? 'checked' : '' ?>> Disable Compromised Accounts</label>
        <p class="fpcp-hint" style="margin-left:20px">FPanel will block the password file entry for users that trigger leech protection, suspending them. To reactivate their accounts, reset their passwords.</p>
        <button type="submit" class="fpcp-btn is-primary"><?= $enabled ? 'Save Changes' : 'Enable' ?></button>
      </form>

      <?php if ($enabled): ?>
        <h2 class="fpcp-h2">Disable Protection</h2>
        <form method="post" action="/leech-protection/disable" class="fpcp-inlineform"
              data-confirm="Disable Leech Protection for <?= $e(addslashes($abs)) ?>?"
              data-confirm-title="Disable Leech Protection" data-confirm-ok="Disable" data-confirm-danger="1">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="rel" value="<?= $e((string)$edit['rel']) ?>">
          <button type="submit" class="fpcp-btn is-primary">Disable</button>
        </form>
      <?php endif; ?>

      <h2 class="fpcp-h2">Manage Users</h2>
      <p class="fpcp-intro">
        If you are using third-party software to add or remove users, you should have it use the password file:
        <code><?= $e($usersFile !== '' ? $usersFile : '(none — open Manage Users to create it)') ?></code>
      </p>
      <a href="/directory-privacy?path=<?= rawurlencode((string)$edit['parent']) ?>&amp;edit=<?= rawurlencode((string)$edit['rel']) ?>" class="fpcp-btn is-primary">Manage Users</a>
      <p class="fpcp-hint">Manage Users opens Directory Privacy for this folder where you can set the username and password used for the login prompt.</p>
      <p><a href="/leech-protection?path=<?= rawurlencode((string)$edit['parent']) ?>" class="fpcp-back"><i data-lucide="circle-arrow-left" class="h-3.5 w-3.5"></i>Go Back</a></p>

    <?php else: ?>
      <p class="fpcp-intro">Click a folder's icon or name to navigate the file system. To select a folder, click “Edit”.</p>
      <div class="fpcp-toolbar">
        <a href="/leech-protection" class="fpcp-btn is-soft"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
        <button type="button" class="fpcp-btn is-soft fpcp-right" data-dialog-open="leech-settings"><i data-lucide="settings" class="h-3.5 w-3.5"></i>Settings</button>
      </div>
      <table class="fpcp-table">
        <thead><tr><th>Current Directory</th><th class="fpcp-col-privacy">Protected</th><th class="fpcp-col-actions">Actions</th></tr></thead>
        <tbody>
          <tr class="fpcp-row-home">
            <td>
              <?php if ($path !== ''): $parent = dirname($path); if ($parent === '.') { $parent = ''; } ?>
                <a href="/leech-protection?path=<?= rawurlencode($parent) ?>" class="fpcp-foldername"><i data-lucide="rotate-ccw" class="h-3.5 w-3.5"></i>Parent folder</a>
              <?php else: ?>
                <span class="fpcp-foldername"><i data-lucide="house" class="h-4 w-4"></i></span>
              <?php endif; ?>
            </td>
            <td class="fpcp-col-privacy">No</td>
            <td class="fpcp-col-actions"></td>
          </tr>
          <?php if ($entries === []): ?><tr><td colspan="3" class="fpcp-empty">This folder has no subfolders.</td></tr><?php endif; ?>
          <?php foreach ($entries as $en): ?>
          <tr>
            <td>
              <a href="/leech-protection?path=<?= rawurlencode((string)$en['rel']) ?>" class="fpcp-foldername">
                <i data-lucide="folder" class="h-4 w-4 fpcp-folder-ic"></i><?= $e((string)$en['name']) ?>
              </a>
            </td>
            <td class="fpcp-col-privacy"><?= !empty($en['protected']) ? '<span class="fpcp-yes">Yes</span>' : 'No' ?></td>
            <td class="fpcp-col-actions">
              <a href="/leech-protection?path=<?= rawurlencode($path) ?>&amp;edit=<?= rawurlencode((string)$en['rel']) ?>" class="fpcp-editbtn"><i data-lucide="pencil" class="h-3.5 w-3.5"></i>EDIT</a>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <dialog id="leech-settings" class="fpcp-dialog">
        <form method="get" action="/leech-protection">
          <div class="fpcp-panel-head" style="background:#fff;border-bottom:1px solid #d6dde3">
            <b>Leech Protection</b>
            <button type="button" class="fpcp-panel-x" data-dialog-close aria-label="Close">×</button>
          </div>
          <div class="fpcp-panel-body">
            <label class="fpcp-radio" style="display:flex;margin-bottom:6px"><input type="radio" name="path" value="" <?= $path === '' ? 'checked' : '' ?>> Home</label>
            <label class="fpcp-radio" style="display:flex;margin-bottom:6px"><input type="radio" name="path" value="<?= $e($webRootRel) ?>" <?= $webRootRel !== '' && $path === $webRootRel ? 'checked' : '' ?> <?= $webRootRel === '' ? 'disabled' : '' ?>> Web Root (public_html or www)</label>
            <label class="fpcp-radio" style="display:flex;margin-bottom:4px"><input type="radio" name="path" value=""> Document Root for:</label>
            <select name="path" class="fpcp-input" style="margin-left:22px;max-width:360px">
              <?php foreach ($domains as $d): ?>
                <option value="<?= $e((string)$d['docroot_rel']) ?>" <?= $path === (string)$d['docroot_rel'] ? 'selected' : '' ?>><?= $e((string)$d['name']) ?></option>
              <?php endforeach; ?>
            </select>
            <label class="fpcp-checkrow" style="margin-top:10px"><input type="checkbox" data-always-open> Always open this directory in the future</label>
          </div>
          <div class="fpcp-dialog-foot">
            <button type="button" class="fpcp-btn is-soft" data-dialog-close>Close</button>
            <button type="submit" class="fpcp-btn is-primary">Save Changes</button>
          </div>
        </form>
      </dialog>
    <?php endif; ?>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
