<?php
/** Manage Plugins modal. @var string $modalTab, $modalQ; @var array $modalData, $catalog; @var array $activeSite; @var string $csrf; @var int $modalId */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$tab = in_array($modalTab, ['featured', 'installed', 'add', 'upload'], true) ? $modalTab : 'featured';
$base = '/wordpress?modal=plugins&id=' . (int)$modalId . '&tab=';
$installed = (array)($modalData['installed'] ?? []);
$map = (array)($modalData['map'] ?? []);
$palette = ['#2f8bd0', '#e08a2f', '#7c5cd6', '#2f9e62', '#d9534f', '#3a9fb5', '#c0559a', '#37739e'];
?>
<div class="wps-modal is-wide" role="dialog" aria-modal="true" aria-label="Manage Plugins">
  <div class="wps-modal-head"><span>Manage Plugins</span><a class="wps-modal-x" href="/wordpress" aria-label="Close">×</a></div>
  <div class="wps-modal-body">
    <?php if (($error ?? '') !== ''): ?><div class="wps-alert is-error" style="margin:8px 0"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="wps-alert is-ok" style="margin:8px 0"><?= $e($ok) ?></div><?php endif; ?>
    <div class="wps-modal-tabs">
      <a class="wps-modal-tab<?= $tab === 'featured' ? ' is-active' : '' ?>" href="<?= $e($base) ?>featured">Featured</a>
      <a class="wps-modal-tab<?= $tab === 'installed' ? ' is-active' : '' ?>" href="<?= $e($base) ?>installed">Installed</a>
      <a class="wps-modal-tab<?= $tab === 'add' ? ' is-active' : '' ?>" href="<?= $e($base) ?>add">Add Plugins</a>
      <a class="wps-modal-tab<?= $tab === 'upload' ? ' is-active' : '' ?>" href="<?= $e($base) ?>upload">Upload Plugin</a>
    </div>

    <?php if ($tab === 'featured'): ?>
      <div style="text-align:right;font-size:11.5px;margin:2px 0 8px"><a href="<?= $e($base) ?>installed" style="color:#2f3f4d;text-decoration:none">Show Installed Plugins →</a></div>
      <div class="wps-table-wrap">
        <table class="wps-pl-table">
          <thead><tr><th style="width:52%">Name</th><th style="width:18%">Link</th><th style="width:30%">Options</th></tr></thead>
          <tbody>
            <?php foreach ($catalog as $key => $p):
              $slug = (string)$p['slug'];
              $isInstalled = isset($map[$slug]);
            ?>
            <tr>
              <td>
                <span class="wps-pl-icon" style="background:<?= $e((string)$p['color']) ?>"><i data-lucide="<?= $e((string)$p['icon']) ?>"></i></span>
                <?= $e((string)$p['name']) ?> <span class="wps-pl-meta"><?= $e((string)$p['vendor']) ?></span>
              </td>
              <td><a class="wps-pl-link" href="https://wordpress.org/plugins/<?= $e($slug) ?>/" target="_blank" rel="noopener" title="Open on wordpress.org"><i data-lucide="external-link"></i></a></td>
              <td>
                <?php if ($isInstalled): ?>
                  <span class="wps-pl-check" title="Installed"><i data-lucide="check"></i></span>
                <?php else: ?>
                  <form method="post" action="/wordpress/<?= (int)$modalId ?>/plugins/install" style="display:inline">
                    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                    <input type="hidden" name="slug" value="<?= $e($slug) ?>">
                    <input type="hidden" name="return_tab" value="featured">
                    <button class="wps-btn wps-btn-outline wps-btn-xs"><i data-lucide="plus"></i>Install</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="wps-modal-note">Selected plugins from wordpress.org will be installed and activated on your site.</div>

    <?php elseif ($tab === 'installed'): ?>
      <div data-wps-table>
        <div class="wps-table-ctrl">
          <label>Show <select data-wps-size><option value="10">10</option><option value="25">25</option><option value="50">50</option></select> entries</label>
          <label>Search: <input type="search" data-wps-search aria-label="Search installed plugins"></label>
        </div>
        <div class="wps-table-wrap">
          <table class="wps-pl-table">
            <thead><tr><th>Name ▴</th><th>Version</th><th style="width:58px">Status</th><th style="width:40px"></th></tr></thead>
            <tbody>
              <?php if ($installed === []): ?>
                <tr><td colspan="4" style="text-align:center;color:#7a8896;padding:18px">No plugins installed.</td></tr>
              <?php endif; ?>
              <?php foreach ($installed as $i => $p):
                $slug = (string)$p['name'];
                $active = (string)($p['status'] ?? '') === 'active';
                $title = (string)($p['title'] ?? $slug);
                $ver = (string)($p['version'] ?? '');
              ?>
              <tr>
                <td class="wps-col-name">
                  <span class="wps-pl-icon" style="background:<?= $e($palette[$i % count($palette)]) ?>"><i data-lucide="boxes"></i></span>
                  <?= $e($title) ?> <span class="wps-pl-meta"><?= $e($slug) ?></span>
                </td>
                <td class="wps-col-ver"><?= $e($ver) ?></td>
                <td class="wps-col-status">
                  <form method="post" action="/wordpress/<?= (int)$modalId ?>/plugins/toggle" style="display:inline">
                    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                    <input type="hidden" name="slug" value="<?= $e($slug) ?>">
                    <input type="hidden" name="activate" value="<?= $active ? '0' : '1' ?>">
                    <button class="wps-switch<?= $active ? ' is-on' : '' ?>" title="<?= $active ? 'Deactivate' : 'Activate' ?> <?= $e($title) ?>" aria-label="<?= $active ? 'Deactivate' : 'Activate' ?> <?= $e($title) ?>"></button>
                  </form>
                </td>
                <td class="wps-col-del">
                  <form method="post" action="/wordpress/<?= (int)$modalId ?>/plugins/delete" data-confirm="Delete plugin <?= $e($title) ?>? Its files will be removed." data-confirm-title="Delete plugin" data-confirm-ok="Delete" data-confirm-danger="1" style="display:inline">
                    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                    <input type="hidden" name="slug" value="<?= $e($slug) ?>">
                    <button title="Delete <?= $e($title) ?>"><i data-lucide="trash"></i></button>
                  </form>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="wps-pager">
          <span data-wps-info>Showing 0 to 0 of 0 entries</span>
          <div class="wps-pager-btns" data-wps-pages></div>
        </div>
      </div>

    <?php elseif ($tab === 'add'): ?>
      <form method="get" action="/wordpress" class="wps-search-row">
        <input type="hidden" name="modal" value="plugins">
        <input type="hidden" name="id" value="<?= (int)$modalId ?>">
        <input type="hidden" name="tab" value="add">
        <input type="search" name="q" value="<?= $e($modalQ) ?>" placeholder="Search from wordpress.org" aria-label="Search from wordpress.org">
        <button class="wps-btn wps-btn-primary wps-btn-sm">Search</button>
      </form>
      <?php $results = (array)($modalData['search'] ?? []); ?>
      <?php if ($modalQ === ''): ?>
        <p style="font-size:11.5px;color:#8a97a3;margin:8px 0 0">Type a plugin name or keyword and press Enter to search wordpress.org.</p>
      <?php elseif ($results === []): ?>
        <p style="font-size:12px;color:#7b8995;margin:8px 0 0">No plugins found for “<?= $e($modalQ) ?>”.</p>
      <?php else: ?>
        <?php foreach ($results as $r): $isInstalled = isset($map[(string)$r['slug']]); ?>
          <div class="wps-search-result">
            <span class="wps-pl-icon" style="background:#37739e;width:30px;height:30px"><i data-lucide="boxes"></i></span>
            <div class="wps-search-result-info">
              <div class="wps-search-result-name"><?= $e((string)$r['name']) ?> <small style="color:#8a97a3;font-weight:400">v<?= $e((string)$r['version']) ?> · <?= (int)$r['rating'] ?>/100 · <?= number_format((int)$r['active_installs']) ?> installs</small></div>
              <div class="wps-search-result-desc"><?= $e(mb_strimwidth((string)$r['description'], 0, 160, '…')) ?></div>
            </div>
            <?php if ($isInstalled): ?>
              <span class="wps-badge wps-badge-green">Installed</span>
            <?php else: ?>
              <form method="post" action="/wordpress/<?= (int)$modalId ?>/plugins/install">
                <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                <input type="hidden" name="slug" value="<?= $e((string)$r['slug']) ?>">
                <input type="hidden" name="return_tab" value="add">
                <button class="wps-btn wps-btn-outline wps-btn-xs"><i data-lucide="plus"></i>Install</button>
              </form>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>

    <?php else: ?>
      <form method="post" action="/wordpress/<?= (int)$modalId ?>/plugins/upload" enctype="multipart/form-data">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <label class="wps-dropzone">
          <input type="file" name="zip" accept=".zip,application/zip" required>
          <span class="wps-dropzone-ico"><i data-lucide="cloud-upload"></i></span>
          <span class="wps-dropzone-text" style="display:block">Drag and Drop file here or click to pick manually</span>
          <span class="wps-dropzone-file" data-wps-file style="display:block"></span>
        </label>
        <label class="wps-check-line" style="margin:8px 0 12px"><input type="checkbox" name="activate" value="1"> Activate the plugin after upload</label>
        <button class="wps-btn wps-btn-primary" style="height:34px">Upload</button>
      </form>
    <?php endif; ?>
  </div>
  <div class="wps-modal-foot"><a class="wps-btn wps-modal-close-btn" href="/wordpress">Close</a></div>
</div>
