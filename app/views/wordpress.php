<?php
/**
 * WordPress Management (Softaculous-style) with plugins/themes/users/security/
 * template/clone/sets modals.
 *
 * @var array $items, $catalog, $extraSets, $modalData, $activeSite, $me
 * @var string $modal, $modalTab, $modalQ, $csrf
 * @var int $modalId
 * @var string|null $error, $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$wpItems = (array)($items ?? []);
$modal = (string)($modal ?? '');
$modalTab = (string)($modalTab ?? '');
$modalQ = (string)($modalQ ?? '');
$modalId = (int)($modalId ?? 0);
$modalData = (array)($modalData ?? []);
$activeSite = $activeSite ?? null;
$username = (string)($me['username'] ?? '');
$bodyClass = $modal !== '' ? 'modal-open' : '';
$firstSiteId = 0;
foreach ($wpItems as $it) { if (!empty($it['m']['id'])) { $firstSiteId = (int)$it['m']['id']; break; } }
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="wps-embed wps-wrap is-mgmt">
    <div class="wps-welcome">Welcome <?= $e($username) ?></div>
    <div class="wps-mgmt-head">
      <img src="/assets/img/wordpress-wmark.png" alt="WordPress" width="44" height="44">
      <h1>WordPress Management</h1>
    </div>

    <div class="wps-pills">
      <a class="wps-pill is-active" href="/wordpress/install">Install</a>
      <a class="wps-pill" href="/wordpress/scan">Scan</a>
      <a class="wps-pill" href="/wordpress/remote-import">Remote Import</a>
      <a class="wps-pill" href="/wordpress?modal=sets&amp;next=<?= rawurlencode('/wordpress/install') ?>">Manage Sets</a>
      <a class="wps-pill" href="<?= $modal === 'security' && $activeSite !== null ? '/wordpress' : ($firstSiteId > 0 ? '/wordpress?modal=security&amp;id=' . $firstSiteId : '/security') ?>">Security Measures</a>
      <a class="wps-pill" href="<?= $firstSiteId > 0 ? '/wordpress?modal=plugins&amp;id=' . $firstSiteId . '&amp;tab=featured' : '/wordpress/install' ?>">Featured Plugins</a>
    </div>

    <?php if (($error ?? '') !== ''): ?><div class="wps-alert is-error"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="wps-alert is-ok"><?= $e($ok) ?></div><?php endif; ?>

    <div class="wps-inst-head">
      <span>Installations</span>
      <input type="checkbox" data-wps-check-all aria-label="Select all installations">
    </div>
    <div class="wps-inst-list">
      <?php if ($wpItems === []): ?>
        <div class="wps-empty">No WordPress installation yet. Click <b>Install</b> to create one, or <b>Scan</b> to find existing installations in your domains.</div>
      <?php endif; ?>
      <?php foreach ($wpItems as $it):
        $m = $it['m'] ?? null;
        if (!is_array($m)) {
          $row = (array)($it['row'] ?? []);
          echo '<div class="wps-site"><div class="wps-site-top"><span class="wps-site-title">' . $e((string)($row['domain_name'] ?? 'WordPress')) . '</span><span class="wps-badge wps-badge-red">' . $e((string)($it['error'] ?? 'Unavailable')) . '</span></div></div>';
          continue;
        }
        $sid = (int)$m['id'];
        $url = (string)$m['siteurl'];
        $title = (string)$m['blogname'] !== '' ? (string)$m['blogname'] : (string)$m['domain'];
        $rel = str_starts_with((string)$m['docroot'], '/var/www/' . $username . '/')
             ? substr((string)$m['docroot'], strlen('/var/www/' . $username . '/')) : '';
        $upToDate = !empty($m['up_to_date']);
      ?>
      <section class="wps-site" id="wp-site-<?= $sid ?>">
        <div class="wps-site-top">
          <input type="checkbox" name="ids[]" value="<?= $sid ?>" form="wp-bulk-form" aria-label="Select <?= $e($title) ?>">
          <div style="min-width:0">
            <div class="wps-site-title"><?= $e($title) ?></div>
            <a class="wps-site-url" href="<?= $e($url) ?>" target="_blank" rel="noopener"><?= $e($url) ?></a>
          </div>
          <div class="wps-site-badges">
            <span class="wps-badge wps-badge-gray">Version <?= $e((string)$m['core']) ?></span>
            <?php if ($upToDate): ?>
              <span class="wps-badge wps-badge-green">Up to date</span>
            <?php else: ?>
              <span class="wps-badge wps-badge-amber">Update to <?= $e((string)$m['latest']) ?></span>
            <?php endif; ?>
            <?php if (!empty($m['is_staging'])): ?><span class="wps-badge wps-badge-blue">Staging</span><?php endif; ?>
            <form method="post" action="/wordpress/login" target="_blank" rel="noopener" style="display:inline">
              <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
              <input type="hidden" name="id" value="<?= $sid ?>">
              <button class="wps-btn wps-btn-primary wps-btn-sm">Login</button>
            </form>
            <a class="wps-btn wps-btn-outline wps-btn-sm" href="/wordpress?modal=users&amp;id=<?= $sid ?>&amp;tab=password">Manage Users</a>
            <button type="button" class="wps-chev" data-wps-collapse aria-label="Collapse installation" aria-expanded="true"><i data-lucide="chevron-down"></i></button>
          </div>
        </div>

        <div class="wps-site-body">
          <div>
            <h3 class="wps-site-col-title">Site Info</h3>
            <div class="wps-shot">
              <iframe src="/wordpress/<?= $sid ?>/preview" title="Preview of <?= $e($m['domain']) ?>" loading="lazy" tabindex="-1" sandbox="" referrerpolicy="no-referrer"></iframe>
            </div>
            <div class="wps-field">
              <label class="wps-label" for="wps-url-<?= $sid ?>">Website URL</label>
              <input id="wps-url-<?= $sid ?>" class="wps-input" readonly value="<?= $e($url) ?>">
            </div>
            <div class="wps-field">
              <label class="wps-label" for="wps-path-<?= $sid ?>">Website Path</label>
              <div class="wps-path-row">
                <input id="wps-path-<?= $sid ?>" class="wps-input is-mono" readonly value="<?= $e((string)$m['docroot']) ?>">
                <a class="wps-path-btn" href="/files?path=<?= rawurlencode($rel) ?>" target="_blank" rel="noopener" title="Open in File Manager"><i data-lucide="folder"></i></a>
              </div>
            </div>
            <div class="wps-field">
              <label class="wps-label" for="wps-name-<?= $sid ?>">Site Name</label>
              <form method="post" action="/wordpress/<?= $sid ?>/site-info" class="wps-site-name-form">
                <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                <input id="wps-name-<?= $sid ?>" name="blogname" class="wps-input" maxlength="120" value="<?= $e((string)$m['blogname']) ?>">
                <noscript><button class="wps-btn wps-btn-plain wps-btn-xs" style="margin-top:4px">Save name</button></noscript>
              </form>
            </div>
            <details class="wps-db-details">
              <summary>Database Details</summary>
              <dl class="wps-db-grid">
                <dt>Database</dt><dd><?= $e((string)$m['db_name']) ?></dd>
                <dt>DB User</dt><dd><?= $e((string)$m['db_user']) ?></dd>
                <dt>DB Host</dt><dd><?= $e((string)$m['db_host']) ?></dd>
                <dt>Table Prefix</dt><dd><?= $e((string)$m['table_prefix']) ?></dd>
              </dl>
            </details>
            <a class="wps-btn wps-btn-primary wps-btn-sm" href="/databases">View Database</a>
          </div>

          <div>
            <h3 class="wps-site-col-title">Configuration</h3>
            <div class="wps-cfg-buttons">
              <a class="wps-btn wps-btn-green wps-btn-sm" href="/wordpress?modal=plugins&amp;id=<?= $sid ?>&amp;tab=installed">Manage Plugins</a>
              <a class="wps-btn wps-btn-green wps-btn-sm" href="/wordpress?modal=themes&amp;id=<?= $sid ?>&amp;tab=installed">Manage Themes</a>
            </div>
            <form method="post" action="/wordpress/<?= $sid ?>/settings" data-wps-autosave>
              <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
              <div class="wps-ver-row">
                <b>Version</b>
                <span class="wps-badge wps-badge-gray"><?= $e((string)$m['core']) ?></span>
                <?php if ($upToDate): ?><span class="wps-badge wps-badge-green">Up to date</span><?php else: ?><span class="wps-badge wps-badge-amber">Update available</span><?php endif; ?>
              </div>
              <div class="wps-cfg-row">
                <span class="wps-cfg-label">Auto Upgrade WordPress Core <span class="wps-info" title="Defines WP_AUTO_UPDATE_CORE in wp-config.php">i</span></span>
                <span class="wps-cfg-ctl">
                  <select name="auto_core" class="wps-select" aria-label="Auto Upgrade WordPress Core">
                    <option value="minor" <?= $m['auto_core'] === 'minor' ? 'selected' : '' ?>>Upgrade to Minor versions only</option>
                    <option value="major" <?= $m['auto_core'] === 'major' ? 'selected' : '' ?>>Upgrade to Major versions</option>
                    <option value="disabled" <?= $m['auto_core'] === 'disabled' ? 'selected' : '' ?>>Disabled</option>
                  </select>
                </span>
              </div>
              <div class="wps-cfg-row">
                <span class="wps-cfg-label">Auto Upgrade WordPress Plugins <span class="wps-info" title="All installed plugins auto-update setting">i</span></span>
                <span class="wps-cfg-ctl">
                  <label class="wps-radio"><input type="radio" name="auto_plugins" value="1" <?= !empty($m['auto_plugins']) ? 'checked' : '' ?>> Enabled</label>
                  <label class="wps-radio"><input type="radio" name="auto_plugins" value="0" <?= empty($m['auto_plugins']) ? 'checked' : '' ?>> Disabled</label>
                </span>
              </div>
              <div class="wps-cfg-row">
                <span class="wps-cfg-label">Auto Upgrade WordPress Themes <span class="wps-info" title="All installed themes auto-update setting">i</span></span>
                <span class="wps-cfg-ctl">
                  <label class="wps-radio"><input type="radio" name="auto_themes" value="1" <?= !empty($m['auto_themes']) ? 'checked' : '' ?>> Enabled</label>
                  <label class="wps-radio"><input type="radio" name="auto_themes" value="0" <?= empty($m['auto_themes']) ? 'checked' : '' ?>> Disabled</label>
                </span>
              </div>
              <div class="wps-cfg-row">
                <span class="wps-cfg-label">Search Engine Visibility <span class="wps-info" title="WordPress option blog_public (discourage search engines when Disabled)">i</span></span>
                <span class="wps-cfg-ctl">
                  <label class="wps-radio"><input type="radio" name="search_visible" value="1" <?= (int)$m['blog_public'] === 1 ? 'checked' : '' ?>> Enabled</label>
                  <label class="wps-radio"><input type="radio" name="search_visible" value="0" <?= (int)$m['blog_public'] !== 1 ? 'checked' : '' ?>> Disabled</label>
                </span>
              </div>
              <div class="wps-cfg-row">
                <span class="wps-cfg-label">WordPress Cron (wp-cron.php) <span class="wps-info" title="DISABLE_WP_CRON in wp-config.php">i</span></span>
                <span class="wps-cfg-ctl">
                  <label class="wps-radio"><input type="radio" name="cron_enabled" value="1" <?= !empty($m['cron_enabled']) ? 'checked' : '' ?>> Enabled</label>
                  <label class="wps-radio"><input type="radio" name="cron_enabled" value="0" <?= empty($m['cron_enabled']) ? 'checked' : '' ?>> Disabled</label>
                </span>
              </div>
              <div class="wps-cfg-row">
                <span class="wps-cfg-label">Debug Mode <span class="wps-info" title="WP_DEBUG in wp-config.php">i</span></span>
                <span class="wps-cfg-ctl">
                  <label class="wps-radio"><input type="radio" name="debug_mode" value="1" <?= !empty($m['debug_mode']) ? 'checked' : '' ?>> Enabled</label>
                  <label class="wps-radio"><input type="radio" name="debug_mode" value="0" <?= empty($m['debug_mode']) ? 'checked' : '' ?>> Disabled</label>
                </span>
              </div>
              <noscript><button class="wps-btn wps-btn-primary wps-btn-sm" style="margin-top:8px">Save configuration</button></noscript>
            </form>
          </div>
        </div>

        <div class="wps-site-actions">
          <a class="wps-btn wps-btn-outline" href="/wordpress?modal=security&amp;id=<?= $sid ?>">Security Measures</a>
          <a class="wps-btn wps-btn-outline" href="/wordpress?modal=template&amp;id=<?= $sid ?>">Create Template</a>
          <a class="wps-btn wps-btn-outline" href="/wordpress?modal=clone&amp;id=<?= $sid ?>">Clone</a>
          <form method="post" action="/wordpress/staging" style="display:inline">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="id" value="<?= $sid ?>">
            <button class="wps-btn wps-btn-outline"><?= !empty($m['is_staging']) ? 'Staging ✓' : 'Staging' ?></button>
          </form>
          <form method="post" action="/wordpress/<?= $sid ?>/backup" style="display:inline">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <button class="wps-btn wps-btn-outline">Backup</button>
          </form>
          <form method="post" action="/wordpress/<?= $sid ?>/restore" style="display:inline" data-confirm="Restore the latest backup? Files and database will be replaced." data-confirm-title="Restore backup" data-confirm-ok="Restore" data-confirm-danger="1">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <button class="wps-btn wps-btn-outline">Restore</button>
          </form>
          <form method="post" action="/wordpress/forget" style="display:inline" data-confirm="Remove <?= $e($m['domain']) ?> from the list? Files and database are kept." data-confirm-title="Remove installation" data-confirm-ok="Remove" data-confirm-danger="1">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="id" value="<?= $sid ?>">
            <button class="wps-btn wps-btn-danger">Remove</button>
          </form>
          <form method="post" action="/wordpress/uninstall" style="display:inline" data-confirm="Uninstall WordPress? All files in the document root and its database will be deleted. This cannot be undone." data-confirm-title="Uninstall WordPress" data-confirm-ok="Uninstall" data-confirm-danger="1">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="id" value="<?= $sid ?>">
            <button class="wps-btn wps-btn-danger">Uninstall</button>
          </form>
        </div>
      </section>
      <?php endforeach; ?>
    </div>

    <form id="wp-bulk-form" method="post" action="/wordpress/bulk" class="wps-bulk">
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <span>With Selected</span>
      <select name="action" aria-label="Bulk action">
        <option value="">----------</option>
        <option value="remove">Remove from list</option>
        <option value="uninstall">Uninstall (delete files + DB)</option>
        <option value="staging">Mark as Staging</option>
        <option value="production">Mark as Production</option>
      </select>
      <button class="wps-btn wps-btn-dark">Go</button>
    </form>
    <?php require __DIR__ . '/partials/wp-footer.php'; ?>
  </div>
</main>

<?php if ($modal !== ''): ?>
<div class="wps-modal-backdrop">
  <?php
  $modalFile = __DIR__ . '/partials/wp-modal-' . $modal . '.php';
  if (is_file($modalFile)) {
      require $modalFile;
  }
  ?>
</div>
<?php endif; ?>
<script src="/assets/js/wp-suite.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
