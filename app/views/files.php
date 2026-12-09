<?php
/**
 * File Manager — cPanel layout: path bar, action toolbar, then one table with
 * Name / Size / Last Modified / Type / Permissions.
 *
 * All actions post to the existing endpoints; the toolbar works on the row
 * checkboxes (one item for copy/move/rename/permissions/compress/extract,
 * any number for delete).
 *
 * @var string $csrf
 * @var array $me, array $s
 * @var array $list, array|null $edit
 * @var string $used
 * @var string|null $error, string|null $ok
 */
use Fpanel\Service\FileManager;

$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$q = static fn (string $s): string => rawurlencode($s);
$dirs  = $list['dirs'] ?? [];
$files = $list['files'] ?? [];
$cur   = (string)($list['path'] ?? '.');
$okOk  = !empty($list['ok']);
$sz    = static fn (int $b): string => FileManager::humanSize($b);
$pathVal = $cur === '.' ? '' : $cur;

$TYPE = [
    'php' => 'PHP Script', 'phtml' => 'PHP Script', 'html' => 'HTML', 'htm' => 'HTML',
    'css' => 'CSS', 'js' => 'JavaScript', 'json' => 'JSON', 'txt' => 'Text',
    'md' => 'Markdown', 'xml' => 'XML', 'zip' => 'Zip Archive', 'gz' => 'Gzip Archive',
    'tar' => 'Tar Archive', 'sql' => 'SQL', 'svg' => 'SVG Image', 'png' => 'PNG Image',
    'jpg' => 'JPEG Image', 'jpeg' => 'JPEG Image', 'gif' => 'GIF Image', 'webp' => 'WebP Image',
    'ico' => 'Icon', 'woff' => 'Font', 'woff2' => 'Font', 'ttf' => 'Font', 'log' => 'Log',
];
$typeOf = static function (string $name, bool $isDir) use ($TYPE): string {
    if ($isDir) { return 'Folder'; }
    $ext = strtolower((string)pathinfo($name, PATHINFO_EXTENSION));
    return $TYPE[$ext] ?? ($ext !== '' ? strtoupper($ext) . ' File' : 'File');
};
$TEXT_EXT = ['txt','md','markdown','json','xml','yml','yaml','csv','log','ini','conf','cfg',
             'htaccess','html','htm','css','js','svg','map','sql','sh','env','gitignore'];
$isText = static function (string $name) use ($TEXT_EXT): bool {
    $ext = strtolower((string)pathinfo($name, PATHINFO_EXTENSION));
    if ($ext === '') { return in_array(strtolower($name), ['readme','license','htaccess'], true); }
    return in_array($ext, $TEXT_EXT, true);
};
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-5 sm:px-6 lg:pl-[264px]">
  <div class="mx-auto max-w-6xl space-y-3">

    <?php if (($error ?? '') !== ''): ?>
      <div class="rounded border border-rose-200 bg-rose-50 px-4 py-2.5 text-sm text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200"><?= $e($error) ?></div>
    <?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?>
      <div class="rounded border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200"><?= $e($ok) ?></div>
    <?php endif; ?>

    <?php if (!$okOk): ?>
      <section class="card p-10 text-center">
        <i data-lucide="folder-x" class="mx-auto h-8 w-8 text-slate-300"></i>
        <p class="mt-3 text-sm text-slate-500"><?= $e((string)($list['error'] ?? 'Unable to open the folder.')) ?></p>
        <a href="/files" class="btn-primary mt-4 inline-flex">Back to Home</a>
      </section>
    <?php else: ?>

    <div class="fp-fm-top">
      <div class="fp-fm-title">File Manager</div>
      <form method="get" action="/files" class="fp-fm-path">
        <span>Path</span>
        <input name="path" value="<?= $e($pathVal) ?>" placeholder="/" class="input">
        <button class="fp-fm-go">Go</button>
      </form>
      <div class="fp-fm-search">
        <i data-lucide="search" class="h-3.5 w-3.5"></i>
        <input id="fm-search" type="search" placeholder="Search in this folder" aria-label="Search">
      </div>
    </div>

    <nav class="fp-fm-crumbs" aria-label="Breadcrumb">
      <a href="/files"><i data-lucide="home" class="h-3.5 w-3.5"></i>Home</a>
      <?php foreach ((array)($list['crumbs'] ?? []) as $i => $c): ?>
        <span class="fp-fm-crumb-sep">›</span>
        <?php $last = $i === count((array)$list['crumbs']) - 1; ?>
        <?php if ($last): ?>
          <span class="is-current"><?= $e($c['label']) ?></span>
        <?php else: ?>
          <a href="/files?path=<?= $q((string)$c['path']) ?>"><?= $e($c['label']) ?></a>
        <?php endif; ?>
      <?php endforeach; ?>
    </nav>

    <!-- left: folder tree -->
    <div class="grid items-start gap-3 lg:grid-cols-[240px_minmax(0,1fr)]">
    <aside class="card fp-tree hidden lg:block">
      <div class="fp-tree-head"><i data-lucide="folder-tree" class="h-4 w-4"></i>Folders</div>
      <div class="fp-tree-body">
        <a href="/files" class="fp-tree-link<?= $cur === '.' ? ' is-active' : '' ?>"><?= $e($me['username']) ?></a>
        <?php
        $renderTree = static function (array $nodes, string $cur) use (&$renderTree, $e, $q): void {
            if ($nodes === []) { return; }
            echo '<ul class="fp-tree-list">';
            foreach ($nodes as $n) {
                $on = $cur === $n['path'];
                echo '<li><details' . (!empty($n['children']) ? ' open' : '') . '>';
                if (!empty($n['children'])) {
                    echo '<summary></summary>';
                } else {
                    echo '<span class="fp-tree-bullet"></span>';
                }
                echo '<a class="fp-tree-link' . ($on ? ' is-active' : '') . '" href="/files?path=' . $q($n['path']) . '">'
                    . $e($n['name']) . '</a>';
                if (!empty($n['children'])) {
                    $renderTree($n['children'], $cur);
                }
                echo '</details></li>';
            }
            echo '</ul>';
        };
        $renderTree((array)($tree ?? []), $cur);
        ?>
      </div>
    </aside>

    <div class="min-w-0 space-y-3">
    <!-- toolbar -->
    <section class="card">
      <div class="fp-fm-toolbar">
        <?php if ($cur !== '.'): ?>
          <a href="/files?path=<?= $q((string)($list['parent'] ?? '')) ?>" class="fp-fm-btn" title="Up One Level">
            <i data-lucide="corner-left-up" class="h-4 w-4"></i><span>Up</span>
          </a>
        <?php endif; ?>
        <a href="/files?path=<?= $q($pathVal) ?>" class="fp-fm-btn" title="Reload">
          <i data-lucide="refresh-cw" class="h-4 w-4"></i><span>Reload</span>
        </a>

        <span class="fp-fm-sep"></span>

        <button type="button" class="fp-fm-btn" data-fm="mkdir"><i data-lucide="folder-plus" class="h-4 w-4"></i><span>+ Folder</span></button>
        <button type="button" class="fp-fm-btn" data-fm="newfile"><i data-lucide="file-plus" class="h-4 w-4"></i><span>+ File</span></button>
        <button type="button" class="fp-fm-btn" data-fm="upload"><i data-lucide="upload" class="h-4 w-4"></i><span>Upload</span></button>

        <span class="fp-fm-sep"></span>

        <button type="button" class="fp-fm-btn" data-fm="copy"><i data-lucide="copy" class="h-4 w-4"></i><span>Copy</span></button>
        <button type="button" class="fp-fm-btn" data-fm="move"><i data-lucide="folder-symlink" class="h-4 w-4"></i><span>Move</span></button>
        <button type="button" class="fp-fm-btn" data-fm="rename"><i data-lucide="file-pen" class="h-4 w-4"></i><span>Rename</span></button>
        <button type="button" class="fp-fm-btn" data-fm="chmod"><i data-lucide="lock-keyhole" class="h-4 w-4"></i><span>Permissions</span></button>
        <button type="button" class="fp-fm-btn" data-fm="compress"><i data-lucide="file-archive" class="h-4 w-4"></i><span>Compress</span></button>
        <button type="button" class="fp-fm-btn" data-fm="extract"><i data-lucide="folder-input" class="h-4 w-4"></i><span>Extract</span></button>

        <span class="fp-fm-sep"></span>

        <button type="button" class="fp-fm-btn text-rose-600" data-fm="delete"><i data-lucide="trash" class="h-4 w-4"></i><span>Delete</span></button>

        <form method="post" action="/files/upload" enctype="multipart/form-data" id="fm-upload-form" class="ml-auto">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="path" value="<?= $e($pathVal) ?>">
          <input type="file" name="files[]" multiple id="fm-upload-input" class="hidden">
        </form>
      </div>

      <!-- table -->
      <form id="fm-list" method="post" action="/files/delete">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <input type="hidden" name="path" value="<?= $e($pathVal) ?>">

        <div class="overflow-x-auto">
          <table class="w-full text-sm">
            <thead>
              <tr>
                <th class="w-9 px-2"><input type="checkbox" class="h-3.5 w-3.5 rounded border-slate-300" onclick="fmAll(this)"></th>
                <th>Name</th>
                <th class="w-24">Size</th>
                <th class="w-44">Last Modified</th>
                <th class="w-36">Type</th>
                <th class="w-24">Permissions</th>
                <th class="w-8"></th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
              <?php if ($cur !== '.'): ?>
                <tr class="bg-slate-50/60 dark:bg-slate-800/30">
                  <td class="px-2 py-2"></td>
                  <td colspan="6" class="py-2">
                    <a href="/files?path=<?= $q((string)($list['parent'] ?? '')) ?>" class="inline-flex items-center gap-2 font-medium text-slate-600 dark:text-slate-300">
                      <i data-lucide="corner-left-up" class="h-4 w-4"></i> Parent Directory
                    </a>
                  </td>
                </tr>
              <?php endif; ?>

              <?php if ($dirs === [] && $files === []): ?>
                <tr><td colspan="7" class="px-4 py-10 text-center text-slate-500">This folder is empty.</td></tr>
              <?php endif; ?>

              <?php
              $render = static function (array $row, bool $isDir) use ($e, $q, $cur, $sz, $isText, $typeOf, $csrf, $pathVal): void {
                  $name = (string)$row['name'];
                  $href = $isDir
                      ? '/files?path=' . $q($cur === '.' || $cur === '' ? $name : $cur . '/' . $name)
                      : '/files?path=' . $q($pathVal) . '&edit=' . $q($name);
                  ?>
                <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
                  <td class="px-2 py-2"><input type="checkbox" name="names[]" value="<?= $e($name) ?>" class="fm-row h-3.5 w-3.5 rounded border-slate-300"></td>
                  <td class="py-2">
                    <div class="flex min-w-0 items-center gap-2">
                      <i data-lucide="<?= $isDir ? 'folder' : ($isText($name) ? 'file-text' : 'file') ?>"
                         class="h-4 w-4 shrink-0 <?= $isDir ? 'text-amber-500' : 'text-slate-400' ?>"></i>
                      <a href="<?= $href ?>" class="truncate font-medium text-slate-800 hover:underline dark:text-slate-100"><?= $e($name) ?></a>
                      <?php if (!$isDir && $isText($name)): ?>
                        <a href="<?= $href ?>" class="text-[11px] text-slate-400 hover:text-brand-600">edit</a>
                      <?php endif; ?>
                      <?php if (!$isDir): ?>
                        <a href="/files/download?path=<?= $q($pathVal) ?>&name=<?= $q($name) ?>" class="text-slate-400 hover:text-brand-600" title="Download">
                          <i data-lucide="download" class="h-3.5 w-3.5"></i>
                        </a>
                      <?php endif; ?>
                      <?php if (!empty($row['is_link'])): ?><i data-lucide="link" class="h-3.5 w-3.5 text-sky-500" title="Symlink"></i><?php endif; ?>
                    </div>
                  </td>
                  <td class="py-2 tabular-nums text-slate-600 dark:text-slate-300"><?= $isDir ? '4 KB' : $e($sz((int)$row['size'])) ?></td>
                  <td class="py-2 text-[12px] text-slate-500"><?= $e($row['mtime'] ? date('Y-m-d H:i', (int)$row['mtime']) : '-') ?></td>
                  <td class="py-2 text-[12px] text-slate-500"><?= $e($typeOf($name, $isDir)) ?></td>
                  <td class="py-2 font-mono text-[12px] text-slate-500"><?= $e((string)($row['mode'] ?? '----')) ?></td>
                  <td class="py-2 text-right">
                    <details class="fp-rowmenu">
                      <summary aria-label="Actions"><i data-lucide="ellipsis-vertical" class="h-4 w-4"></i></summary>
                      <div class="fp-rowmenu-list">
                        <?php if (!$isDir && $isText($name)): ?>
                          <a href="/files?path=<?= $q($pathVal) ?>&edit=<?= $q($name) ?>"><i data-lucide="pencil" class="h-3.5 w-3.5"></i>Edit</a>
                        <?php endif; ?>
                        <?php if (!$isDir): ?>
                          <a href="/files/download?path=<?= $q($pathVal) ?>&name=<?= $q($name) ?>"><i data-lucide="download" class="h-3.5 w-3.5"></i>Download</a>
                        <?php endif; ?>
                        <button type="button" data-fm="copy" data-row-name="<?= $e($name) ?>"><i data-lucide="copy" class="h-3.5 w-3.5"></i>Copy</button>
                        <button type="button" data-fm="move" data-row-name="<?= $e($name) ?>"><i data-lucide="folder-symlink" class="h-3.5 w-3.5"></i>Move</button>
                        <button type="button" data-fm="rename" data-row-name="<?= $e($name) ?>"><i data-lucide="file-pen" class="h-3.5 w-3.5"></i>Rename</button>
                        <button type="button" data-fm="chmod" data-row-name="<?= $e($name) ?>"><i data-lucide="lock-keyhole" class="h-3.5 w-3.5"></i>Permissions</button>
                        <button type="button" data-fm="compress" data-row-name="<?= $e($name) ?>"><i data-lucide="file-archive" class="h-3.5 w-3.5"></i>Compress</button>
                        <?php if (!$isDir && str_ends_with(strtolower($name), '.zip')): ?>
                          <button type="button" data-fm="extract" data-row-name="<?= $e($name) ?>"><i data-lucide="folder-input" class="h-3.5 w-3.5"></i>Extract</button>
                        <?php endif; ?>
                        <button type="button" class="is-danger" data-fm="delete" data-row-name="<?= $e($name) ?>"><i data-lucide="trash" class="h-3.5 w-3.5"></i>Delete</button>
                      </div>
                    </details>
                  </td>
                </tr>
              <?php };
              foreach ($dirs as $d) { $render($d, true); }
              foreach ($files as $f) { $render($f, false); }
              ?>
            </tbody>
          </table>
        </div>

        <div class="flex items-center justify-between gap-2 border-t border-slate-100 px-3 py-2 dark:border-slate-800">
          <p class="text-xs text-slate-500"><span id="fm-count">0</span> selected · <?= count($dirs) ?> folder, <?= count($files) ?> file</p>
          <button type="submit" class="btn-primary h-8 px-3 text-xs"
                  onclick="return confirm('Delete the selected items?')">
            <i data-lucide="trash" class="h-3.5 w-3.5"></i>Delete Selected
          </button>
        </div>
      </form>
    </section>

    <?php if (is_array($edit)): ?>
    <section class="card overflow-hidden">
      <header class="flex items-center gap-2 border-b border-slate-100 px-4 py-2.5 dark:border-slate-800">
        <i data-lucide="file-code" class="h-4 w-4 text-brand-600"></i>
        <h2 class="text-[13.5px] font-bold text-slate-800 dark:text-slate-100">Edit: <?= $e($edit['name']) ?></h2>
        <a href="/files?path=<?= $q($pathVal) ?>" class="btn-icon ml-auto" title="Close"><i data-lucide="x" class="h-4 w-4"></i></a>
      </header>
      <form method="post" action="/files/save" class="p-3">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <input type="hidden" name="path" value="<?= $e($pathVal) ?>">
        <input type="hidden" name="name" value="<?= $e($edit['name']) ?>">
        <textarea name="body" rows="18" spellcheck="false"
                  class="w-full rounded border border-slate-300 bg-slate-50 p-3 font-mono text-[12.5px] leading-relaxed text-slate-800 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"><?= $e($edit['body']) ?></textarea>
        <div class="mt-2 flex items-center gap-2">
          <button class="btn-primary"><i data-lucide="save" class="h-3.5 w-3.5"></i>Save</button>
          <span class="text-xs text-slate-500"><?= $e($sz(strlen((string)$edit['body']))) ?></span>
        </div>
      </form>
    </section>
    <?php endif; ?>

    <?php endif; ?>

    </div>
    </div>

    <!-- in-page modal (cPanel style, no browser prompt) -->
    <div id="fm-modal" class="fp-modal" hidden>
      <div class="fp-modal-box" role="dialog" aria-modal="true" aria-labelledby="fm-modal-title">
        <div class="fp-modal-head">
          <h2 id="fm-modal-title" class="fp-modal-title">Action</h2>
          <button type="button" class="btn-icon" data-fm-cancel aria-label="Close"><i data-lucide="x" class="h-4 w-4"></i></button>
        </div>
        <form id="fm-form" method="post">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="path" value="<?= $e($pathVal) ?>">
          <div id="fm-fields" class="fp-modal-body"></div>
          <p id="fm-error" class="fp-modal-error" hidden></p>
          <div class="fp-modal-foot">
            <button type="button" class="fp-btn-plain" data-fm-cancel>Cancel</button>
            <button type="submit" class="btn-primary" id="fm-submit">OK</button>
          </div>
        </form>
      </div>
    </div>

  </div>
</main>

<script>
(function () {
  var rows    = Array.prototype.slice.call(document.querySelectorAll('.fm-row'));
  var counter = document.getElementById('fm-count');
  var modal   = document.getElementById('fm-modal');
  var form    = document.getElementById('fm-form');
  var fields  = document.getElementById('fm-fields');
  var titleEl = document.getElementById('fm-modal-title');
  var submitEl= document.getElementById('fm-submit');

  function selected() {
    return rows.filter(function (r) { return r.checked; }).map(function (r) { return r.value; });
  }
  function updateCount() {
    if (counter) { counter.textContent = selected().length; }
  }
  rows.forEach(function (r) { r.addEventListener('change', updateCount); });
  window.fmAll = function (box) {
    rows.forEach(function (r) { r.checked = box.checked; });
    updateCount();
  };

  function fieldHtml(f) {
    var id = 'fmf-' + f.name.replace(/[^a-z0-9]/gi, '');
    var input = f.type === 'select'
      ? '<select id="' + id + '" name="' + f.name + '" class="input">' +
          f.options.map(function (o) { return '<option value="' + o + '">' + o + '</option>'; }).join('') +
        '</select>'
      : '<input id="' + id + '" name="' + f.name + '" class="input font-mono" value="' +
        String(f.value || '').replace(/"/g, '&quot;') + '" placeholder="' + (f.placeholder || '') + '">';
    return '<label class="fp-modal-field"><span>' + f.label + '</span>' + input +
      (f.hint ? '<small>' + f.hint + '</small>' : '') + '</label>';
  }

  function open(opts) {
    titleEl.textContent = opts.title;
    submitEl.textContent = opts.submit || 'OK';
    form.setAttribute('action', opts.action);
    var html = '';
    if (opts.note) { html += '<p class="fp-modal-note">' + opts.note + '</p>'; }
    (opts.fields || []).forEach(function (f) { html += fieldHtml(f); });
    (opts.hidden || []).forEach(function (h) {
      html += '<input type="hidden" name="' + h[0] + '" value="' + String(h[1]).replace(/"/g, '&quot;') + '">';
    });
    fields.innerHTML = html;
    modal.hidden = false;
    var first = fields.querySelector('input,select');
    if (first) { first.focus(); }
  }
  function close() { modal.hidden = true; fields.innerHTML = ''; }

  document.querySelectorAll('[data-fm-cancel]').forEach(function (b) { b.addEventListener('click', close); });
  modal.addEventListener('click', function (e) { if (e.target === modal) { close(); } });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !modal.hidden) { close(); } });

  function needOne(msg) {
    var sel = selected();
    if (sel.length === 0) { open({ title: 'Nothing selected', note: msg, action: '#', fields: [] }); return null; }
    if (sel.length > 1) { open({ title: 'Select one item', note: 'This action works on a single file or folder.', action: '#', fields: [] }); return null; }
    return sel[0];
  }

  document.querySelectorAll('[data-fm]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var kind = btn.getAttribute('data-fm');
      var forced = btn.getAttribute('data-row-name') || '';
      if (kind === 'upload') { document.getElementById('fm-upload-input').click(); return; }
      if (kind === 'mkdir') {
        open({ title: 'New Folder', action: '/files/mkdir', submit: 'Create Folder',
               fields: [{ name: 'name', label: 'Folder name', placeholder: 'assets' }] });
        return;
      }
      if (kind === 'newfile') {
        open({ title: 'New File', action: '/files/newfile', submit: 'Create File',
               fields: [{ name: 'name', label: 'File name', placeholder: 'index.html' }] });
        return;
      }
      if (kind === 'delete') {
        var sel = forced ? [forced] : selected();
        if (!sel.length) { open({ title: 'Delete', note: 'Select at least one item to delete.', action: '#', fields: [] }); return; }
        open({ title: 'Delete', action: '/files/delete', submit: 'Delete ' + sel.length + ' item(s)',
               note: 'Deleting cannot be undone:<br><strong>' + sel.join('<br>') + '</strong>',
               hidden: sel.map(function (n) { return ['names[]', n]; }) });
        return;
      }
      var name = forced || needOne('Select the file or folder in the list first.');
      if (!name) { return; }
      if (kind === 'copy' || kind === 'move') {
        open({ title: kind === 'copy' ? 'Copy' : 'Move', action: '/files/' + kind, submit: kind === 'copy' ? 'Copy' : 'Move',
               note: 'Selected: <strong>' + name + '</strong>',
               hidden: [['name', name]],
               fields: [{ name: 'to', label: 'Target folder', value: '', hint: 'Leave empty to keep it in this folder.' },
                        { name: 'newname', label: 'New name (optional)', value: '' }] });
        return;
      }
      if (kind === 'rename') {
        open({ title: 'Rename', action: '/files/rename', submit: 'Rename',
               hidden: [['from', name]],
               fields: [{ name: 'to', label: 'New name', value: name }] });
        return;
      }
      if (kind === 'chmod') {
        open({ title: 'Change Permissions', action: '/files/chmod', submit: 'Change',
               note: 'Selected: <strong>' + name + '</strong>',
               hidden: [['name', name]],
               fields: [{ name: 'mode', label: 'Permissions (octal)', value: '0644' }] });
        return;
      }
      if (kind === 'compress') {
        open({ title: 'Compress', action: '/files/zip', submit: 'Compress',
               hidden: [['name', name]],
               note: 'The archive keeps the original files.',
               fields: [{ name: 'unused', label: 'Output', value: name + '.zip' }] });
        return;
      }
      if (kind === 'extract') {
        open({ title: 'Extract', action: '/files/unzip', submit: 'Extract',
               hidden: [['name', name]],
               fields: [{ name: 'to', label: 'Extract into folder', value: '', hint: 'Leave empty to extract here.' }] });
        return;
      }
    });
  });

  var searchBox = document.getElementById('fm-search');
  if (searchBox) {
    searchBox.addEventListener('input', function () {
      var term = this.value.trim().toLowerCase();
      document.querySelectorAll('#fm-list tbody tr').forEach(function (tr) {
        var link = tr.querySelector('a');
        if (!link) { return; }
        var name = link.textContent.trim().toLowerCase();
        tr.style.display = (!term || name.indexOf(term) !== -1) ? '' : 'none';
      });
    });
  }

  document.getElementById('fm-upload-input').addEventListener('change', function () {
    if (this.files.length) { document.getElementById('fm-upload-form').submit(); }
  });
})();
</script>
</body>
