<?php
/**
 * Files › Directory Privacy (cPanel-style folder browser + protect form).
 *
 * @var array $me, string $csrf
 * @var string $path        current home-relative directory
 * @var array  $entries     list of child folders with rel, name, private, scope
 * @var array|null $edit    ['rel','abs','name','scope','protected','label','users','parent']
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$path = (string)($path ?? '');
$entries = (array)($entries ?? []);
$edit = $edit ?? null;
$home = (string)($home ?? '');
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/files-overview">Files</a>
      <span>›</span><span class="is-current">Directory Privacy</span>
    </nav>

    <h1 class="fpcp-h1">Directory Privacy</h1>
    <p class="fpcp-intro">
      Set a password to protect certain directories of your account. When you enable this feature, a user that
      tries to open a protected folder will be prompted to enter a username and password before they can access
      your content. For more information, read our <a href="/documentation">documentation</a>.
    </p>

    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="fpcp-alert is-ok" role="status"><?= $e($ok) ?></div><?php endif; ?>

    <?php if ($edit !== null):
      $ep = (string)$edit['rel'];
      $scope = $edit['scope'];
      $protected = !empty($edit['protected']);
      $canProtect = $scope !== null;
    ?>
      <h2 class="fpcp-h2">Set permissions for all directories.</h2>
      <h3 class="fpcp-h3">Security Settings</h3>
      <p class="fpcp-intro">
        When a user attempts to access the protected directory through a browser, the site will prompt them to
        enter a username and password. The name that you choose for the protected directory will also display.
      </p>
      <div class="fpcp-tagline">Folder: <code><?= $e($edit['abs']) ?></code></div>
      <?php if (!$canProtect): ?>
        <div class="fpcp-alert is-warn">
          This folder is not inside a domain document root. Choose a folder inside your website's document root
          (for example <code>public</code> below a domain folder) to protect it.
        </div>
      <?php else: ?>
      <form method="post" action="/directory-privacy" class="fpcp-form" data-dir-form>
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <input type="hidden" name="rel" value="<?= $e($ep) ?>">
        <div class="fpcp-checkrow">
          <input type="checkbox" id="dir-protect" name="protect" value="1" <?= $protected ? 'checked' : '' ?> data-dir-protect-toggle>
          <label for="dir-protect">Password protect this directory.</label>
        </div>
        <div class="fpcp-field" data-dir-protect-fields <?= $protected ? '' : 'hidden' ?>>
          <label for="dir-label">Enter a name for the protected directory:</label>
          <input id="dir-label" type="text" name="label" class="fpcp-input" maxlength="80"
                 value="<?= $e((string)($edit['label'] ?? '')) ?>" placeholder="Password Protected Area">
        </div>
        <?php if ($protected && ($edit['users'] ?? []) !== []): ?>
          <div class="fpcp-field" data-dir-protect-fields <?= $protected ? '' : 'hidden' ?>>
            <label>Current users</label>
            <div class="fpcp-usertags">
              <?php foreach ((array)$edit['users'] as $u): ?>
                <span class="fpcp-tag"><i data-lucide="user" class="h-3 w-3"></i><?= $e((string)$u['user']) ?></span>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>
        <div class="fpcp-grid2" data-dir-protect-fields <?= $protected ? '' : 'hidden' ?>>
          <div class="fpcp-field">
            <label for="dir-user">Username <span class="fpcp-muted">(leave blank to keep existing users)</span></label>
            <input id="dir-user" type="text" name="user" class="fpcp-input" maxlength="32"
                   pattern="[A-Za-z0-9._-]{1,32}" autocomplete="off" placeholder="visitor">
          </div>
          <div class="fpcp-field" data-pw>
            <label for="dir-pass">Password <span class="fpcp-muted">(min 6 characters)</span></label>
            <div class="fpcp-pwrow">
              <input id="dir-pass" type="password" name="pass" class="fpcp-input" minlength="6" autocomplete="new-password" data-pw-input>
              <button type="button" class="fpcp-btn is-soft" data-pw-btn>Generate</button>
            </div>
          </div>
        </div>
        <div class="fpcp-formactions">
          <button type="submit" class="fpcp-btn is-primary">Save</button>
          <a href="/directory-privacy?path=<?= rawurlencode((string)($edit['parent'] ?? '')) ?>" class="fpcp-back"><i data-lucide="circle-arrow-left" class="h-3.5 w-3.5"></i>Back</a>
        </div>
        <?php if ($protected): ?>
          <p class="fpcp-hint">Uncheck “Password protect this directory” and click Save to remove protection from this folder.</p>
        <?php endif; ?>
      </form>
      <?php endif; ?>
      <div class="fpcp-center"><a href="/directory-privacy?path=<?= rawurlencode((string)($edit['parent'] ?? '')) ?>" class="fpcp-back"><i data-lucide="circle-arrow-left" class="h-3.5 w-3.5"></i>Back</a></div>

    <?php else: ?>
      <p class="fpcp-intro">
        Click a folder's icon or name to navigate the file system. To select a folder, click “Edit”.
      </p>
      <div class="fpcp-toolbar">
        <a href="/directory-privacy" class="fpcp-btn is-soft"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
        <button type="button" class="fpcp-btn is-soft fpcp-right" data-dir-settings title="Show or hide hidden folders">
          <i data-lucide="settings" class="h-3.5 w-3.5"></i>Settings
        </button>
      </div>
      <div class="fpcp-pathline">
        <i data-lucide="folder-open" class="h-4 w-4"></i>
        <span><?= $e($home) ?><?= $path !== '' ? '/' . $e($path) : '' ?></span>
      </div>
      <table class="fpcp-table fpcp-dir-table">
        <thead>
          <tr><th>Current Directory</th><th class="fpcp-col-privacy">Private</th><th class="fpcp-col-actions">Actions</th></tr>
        </thead>
        <tbody>
          <tr class="fpcp-row-home">
            <td>
              <?php if ($path !== ''): ?>
                <?php $parent = dirname($path); if ($parent === '.') { $parent = ''; } ?>
                <a href="/directory-privacy?path=<?= rawurlencode($parent) ?>" class="fpcp-foldername"><i data-lucide="rotate-ccw" class="h-3.5 w-3.5"></i>Parent folder</a>
              <?php else: ?>
                <span class="fpcp-foldername"><i data-lucide="house" class="h-4 w-4"></i></span>
              <?php endif; ?>
            </td>
            <td class="fpcp-col-privacy">No</td>
            <td class="fpcp-col-actions"></td>
          </tr>
          <?php if ($entries === []): ?>
            <tr><td colspan="3" class="fpcp-empty">This folder has no subfolders.</td></tr>
          <?php endif; ?>
          <?php foreach ($entries as $en):
            $isDot = str_starts_with((string)$en['name'], '.');
          ?>
          <tr class="<?= $isDot ? 'fpcp-dotrow' : '' ?>">
            <td>
              <a href="/directory-privacy?path=<?= rawurlencode((string)$en['rel']) ?>" class="fpcp-foldername">
                <i data-lucide="folder" class="h-4 w-4 fpcp-folder-ic"></i><?= $e((string)$en['name']) ?>
              </a>
              <?php if (!empty($en['scope']['name'])): ?>
                <span class="fpcp-muted">(<?= $e((string)$en['scope']['name']) ?>)</span>
              <?php endif; ?>
            </td>
            <td class="fpcp-col-privacy"><?= !empty($en['private']) ? '<span class="fpcp-yes">Yes</span>' : 'No' ?></td>
            <td class="fpcp-col-actions">
              <a href="/directory-privacy?path=<?= rawurlencode($path) ?>&amp;edit=<?= rawurlencode((string)$en['rel']) ?>" class="fpcp-editbtn">
                <i data-lucide="pencil" class="h-3.5 w-3.5"></i>EDIT
              </a>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <?php if (!empty($editCurrent)): ?>
        <p class="fpcp-hint">Tip: open the <a href="/files-overview">Files</a> area to manage files or use the File Manager.</p>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
