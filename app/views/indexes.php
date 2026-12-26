<?php
/**
 * Advanced › Indexes (per-folder directory index mode).
 * @var array $me, string $csrf
 * @var string $path
 * @var array $entries, $domains
 * @var array|null $edit
 * @var string $home
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$path = (string)($path ?? '');
$entries = (array)($entries ?? []);
$edit = $edit ?? null;
$home = (string)($home ?? '');
$labels = ['inherit' => 'Inherit', 'none' => 'No Indexing', 'name' => 'Show Filename Only', 'name_desc' => 'Show Filename and Description'];
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/advanced-overview">Advanced</a>
      <span>›</span><span class="is-current">Indexes</span>
    </nav>
    <h1 class="fpcp-h1">Indexes</h1>
    <p class="fpcp-intro">
      The “Index Manager” allows you to customize the way a directory appears when no index files reside in a directory.
      Click a directory's icon or name to navigate the file system. To select a folder, click “Edit”.
      <a href="/documentation">Show example index files.</a>
    </p>
    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="fpcp-alert is-ok" role="status"><?= $e($ok) ?></div><?php endif; ?>

    <?php if ($edit !== null): ?>
      <p class="fpcp-tagline"><b>Set Indexing Settings for all directories.</b></p>
      <form method="post" action="/indexes/save" class="fpcp-form" style="max-width:none">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <input type="hidden" name="rel" value="<?= $e((string)$edit['rel']) ?>">
        <?php $curType = (string)($edit['type'] ?? 'inherit'); ?>
        <?php foreach ([
          'inherit' => ['Inherit', "Select this mode to use the parent directory's setting. If the index settings are not defined in the parent directory, the system will use its default settings."],
          'none' => ['No Indexing', 'No files will appear for this directory if a default file is missing.'],
          'name' => ['Show Filename Only', 'This mode shows a simple list of the files present if the default file is missing.'],
          'name_desc' => ['Show Filename and Description', 'This mode shows a list of files and their attributes: file size and file type.'],
        ] as $k => [$lab, $desc]): ?>
          <label class="fpcp-checkrow" style="align-items:flex-start;gap:8px">
            <input type="radio" name="index_type" value="<?= $e($k) ?>" <?= $curType === $k ? 'checked' : '' ?> style="margin-top:3px">
            <span><b><?= $e($lab) ?></b><br><span class="fpcp-muted"><?= $e($desc) ?></span></span>
          </label>
        <?php endforeach; ?>
        <div class="fpcp-formactions">
          <button type="submit" class="fpcp-btn is-primary">Save</button>
          <a href="/indexes?path=<?= rawurlencode((string)($edit['parent'] ?? '')) ?>" class="fpcp-back">Go Back</a>
        </div>
      </form>

    <?php else: ?>
      <div class="fpcp-toolbar">
        <a href="/indexes" class="fpcp-btn is-soft"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
        <button type="button" class="fpcp-btn is-soft fpcp-right" data-dialog-open="index-settings"><i data-lucide="settings" class="h-3.5 w-3.5"></i>Settings</button>
      </div>
      <table class="fpcp-table">
        <thead><tr><th>Current Directory</th><th>Index Type</th><th class="fpcp-col-actions">Actions</th></tr></thead>
        <tbody>
          <tr class="fpcp-row-home">
            <td>
              <?php if ($path !== ''): $parent = dirname($path); if ($parent === '.') { $parent = ''; } ?>
                <a href="/indexes?path=<?= rawurlencode($parent) ?>" class="fpcp-foldername"><i data-lucide="rotate-ccw" class="h-3.5 w-3.5"></i>Parent folder</a>
              <?php else: ?><span class="fpcp-foldername"><i data-lucide="house" class="h-4 w-4"></i></span><?php endif; ?>
            </td>
            <td>Inherit</td>
            <td class="fpcp-col-actions"></td>
          </tr>
          <?php if ($entries === []): ?><tr><td colspan="3" class="fpcp-empty">This folder has no subfolders.</td></tr><?php endif; ?>
          <?php foreach ($entries as $en): ?>
          <tr>
            <td>
              <a href="/indexes?path=<?= rawurlencode((string)$en['rel']) ?>" class="fpcp-foldername"><i data-lucide="folder" class="h-4 w-4 fpcp-folder-ic"></i><?= $e((string)$en['name']) ?></a>
            </td>
            <td><?= $e($labels[(string)$en['type']] ?? 'Inherit') ?></td>
            <td class="fpcp-col-actions">
              <a href="/indexes?path=<?= rawurlencode($path) ?>&amp;edit=<?= rawurlencode((string)$en['rel']) ?>" class="fpcp-editbtn"><i data-lucide="pencil" class="h-3.5 w-3.5"></i>EDIT</a>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <dialog id="index-settings" class="fpcp-dialog">
        <form method="get" action="/indexes">
          <div class="fpcp-panel-head" style="background:#fff"><b>Indexes</b><button type="button" class="fpcp-panel-x" data-dialog-close>×</button></div>
          <div class="fpcp-panel-body">
            <?php $firstDoc = $domains[0]['docroot_rel'] ?? ''; ?>
            <label class="fpcp-radio" style="display:flex;margin-bottom:6px"><input type="radio" name="path" value="" checked> Home</label>
            <label class="fpcp-radio" style="display:flex;margin-bottom:6px"><input type="radio" name="path" value="<?= $e($firstDoc) ?>" <?= $firstDoc === '' ? 'disabled' : '' ?>> Web Root (public_html or www)</label>
            <label class="fpcp-radio" style="display:flex;margin-bottom:4px"><input type="radio" name="path" value=""> Document Root for:</label>
            <select name="path" class="fpcp-input" style="margin-left:22px;max-width:360px">
              <?php foreach ($domains as $d): ?><option value="<?= $e((string)$d['docroot_rel']) ?>"><?= $e((string)$d['name']) ?></option><?php endforeach; ?>
            </select>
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
