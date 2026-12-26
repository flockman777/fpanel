<?php
/** Manage Themes modal. @var string $modalTab, $modalQ; @var array $modalData; @var int $modalId; @var string $csrf */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$tab = in_array($modalTab, ['installed', 'add', 'upload'], true) ? $modalTab : 'installed';
$base = '/wordpress?modal=themes&id=' . (int)$modalId . '&tab=';
$installed = (array)($modalData['installed'] ?? []);
$palette = ['#0aa0e6', '#e08a2f', '#7c5cd6', '#2f9e62', '#d9534f', '#3a9fb5', '#c0559a', '#37739e'];
?>
<div class="wps-modal" role="dialog" aria-modal="true" aria-label="Manage Themes">
  <div class="wps-modal-head"><span>Manage Themes</span><a class="wps-modal-x" href="/wordpress" aria-label="Close">×</a></div>
  <div class="wps-modal-body">
    <?php if (($error ?? '') !== ''): ?><div class="wps-alert is-error" style="margin:8px 0"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="wps-alert is-ok" style="margin:8px 0"><?= $e($ok) ?></div><?php endif; ?>
    <div class="wps-modal-tabs">
      <a class="wps-modal-tab<?= $tab === 'installed' ? ' is-active' : '' ?>" href="<?= $e($base) ?>installed">Installed</a>
      <a class="wps-modal-tab<?= $tab === 'add' ? ' is-active' : '' ?>" href="<?= $e($base) ?>add">Add Themes</a>
      <a class="wps-modal-tab<?= $tab === 'upload' ? ' is-active' : '' ?>" href="<?= $e($base) ?>upload">Upload Theme</a>
    </div>

    <?php if ($tab === 'installed'): ?>
      <div data-wps-table>
        <div class="wps-table-ctrl">
          <label>Show <select data-wps-size><option value="10">10</option><option value="25">25</option><option value="50">50</option></select> entries</label>
          <label>Search: <input type="search" data-wps-search aria-label="Search installed themes"></label>
        </div>
        <div class="wps-table-wrap">
          <table class="wps-pl-table">
            <thead><tr><th>Name ▴</th><th>Version</th><th style="width:58px">Status</th><th style="width:40px"></th></tr></thead>
            <tbody>
              <?php if ($installed === []): ?>
                <tr><td colspan="4" style="text-align:center;color:#7a8896;padding:18px">No themes installed.</td></tr>
              <?php endif; ?>
              <?php foreach ($installed as $i => $t):
                $slug = (string)$t['name'];
                $active = (string)($t['status'] ?? '') === 'active';
                $title = (string)($t['title'] ?? $slug);
                $ver = (string)($t['version'] ?? '');
              ?>
              <tr>
                <td class="wps-col-name">
                  <span class="wps-pl-icon" style="background:<?= $e($palette[$i % count($palette)]) ?>"><i data-lucide="layout-dashboard"></i></span>
                  <?= $e($title) ?> <span class="wps-pl-meta"><?= $e($slug) ?></span>
                </td>
                <td class="wps-col-ver"><?= $e($ver) ?></td>
                <td class="wps-col-status">
                  <form method="post" action="/wordpress/<?= (int)$modalId ?>/themes/toggle" style="display:inline">
                    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                    <input type="hidden" name="slug" value="<?= $e($slug) ?>">
                    <input type="hidden" name="activate" value="<?= $active ? '0' : '1' ?>">
                    <button class="wps-switch<?= $active ? ' is-on' : '' ?>" title="<?= $active ? 'Deactivate' : 'Activate' ?> <?= $e($title) ?>" aria-label="<?= $active ? 'Deactivate' : 'Activate' ?> <?= $e($title) ?>"></button>
                  </form>
                </td>
                <td class="wps-col-del">
                  <form method="post" action="/wordpress/<?= (int)$modalId ?>/themes/delete" data-confirm="Delete theme <?= $e($title) ?>? Its files will be removed." data-confirm-title="Delete theme" data-confirm-ok="Delete" data-confirm-danger="1" style="display:inline">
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
        <input type="hidden" name="modal" value="themes">
        <input type="hidden" name="id" value="<?= (int)$modalId ?>">
        <input type="hidden" name="tab" value="add">
        <input type="search" name="q" value="<?= $e($modalQ) ?>" placeholder="Search themes from wordpress.org" aria-label="Search themes">
        <button class="wps-btn wps-btn-primary wps-btn-sm">Search</button>
      </form>
      <?php $results = (array)($modalData['search'] ?? []); ?>
      <?php if ($modalQ === ''): ?>
        <p style="font-size:11.5px;color:#8a97a3;margin:8px 0 0">Type a theme name or keyword and press Enter to search wordpress.org.</p>
      <?php elseif ($results === []): ?>
        <p style="font-size:12px;color:#7b8995;margin:8px 0 0">No themes found for “<?= $e($modalQ) ?>”.</p>
      <?php else: ?>
        <?php foreach ($results as $r): ?>
          <div class="wps-search-result">
            <span class="wps-pl-icon" style="background:#37739e;width:30px;height:30px"><i data-lucide="layout-dashboard"></i></span>
            <div class="wps-search-result-info">
              <div class="wps-search-result-name"><?= $e((string)$r['name']) ?> <small style="color:#8a97a3;font-weight:400">v<?= $e((string)$r['version']) ?> · <?= (int)$r['rating'] ?>/100 · <?= number_format((int)$r['active_installs']) ?> installs</small></div>
              <div class="wps-search-result-desc">Downloaded from wordpress.org<?php if ((string)$r['preview_url'] !== ''): ?> · <a href="<?= $e((string)$r['preview_url']) ?>" target="_blank" rel="noopener" style="color:#0a86c8">Preview</a><?php endif; ?></div>
            </div>
            <form method="post" action="/wordpress/<?= (int)$modalId ?>/themes/install">
              <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
              <input type="hidden" name="slug" value="<?= $e((string)$r['slug']) ?>">
              <input type="hidden" name="return_tab" value="add">
              <button class="wps-btn wps-btn-outline wps-btn-xs"><i data-lucide="plus"></i>Install</button>
            </form>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>

    <?php else: ?>
      <form method="post" action="/wordpress/<?= (int)$modalId ?>/themes/upload" enctype="multipart/form-data">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <label class="wps-dropzone">
          <input type="file" name="zip" accept=".zip,application/zip" required>
          <span class="wps-dropzone-ico"><i data-lucide="cloud-upload"></i></span>
          <span class="wps-dropzone-text" style="display:block">Drag and Drop file here or click to pick manually</span>
          <span class="wps-dropzone-file" data-wps-file style="display:block"></span>
        </label>
        <label class="wps-check-line" style="margin:8px 0 12px"><input type="checkbox" name="activate" value="1"> Activate the theme after upload</label>
        <button class="wps-btn wps-btn-primary" style="height:34px">Upload</button>
      </form>
    <?php endif; ?>
  </div>
  <div class="wps-modal-foot"><a class="wps-btn wps-modal-close-btn" href="/wordpress">Close</a></div>
</div>
