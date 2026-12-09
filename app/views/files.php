<?php
/**
 * File Manager — written from scratch to follow cPanel's File Manager:
 *
 *   File Manager        [Path .......... Go]        [Search ........]
 *   Home › folder › sub
 *
 *   [+ Folder][+ File][Upload] | [Copy][Move][Rename][Permissions]
 *   [Compress][Extract] | [Delete]
 *
 *   ┌ folders ┬ Name | Size | Last Modified | Type | Permissions ┐
 *   └─────────┴─────────────────────────────────────────────────┘
 *
 * @var string $csrf
 * @var array $me, array $s
 * @var array $list, array|null $edit, array $tree
 * @var string $used
 * @var string|null $error, string|null $ok
 */
use Fpanel\Service\FileManager;

$e   = fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$q   = fn (string $v): string => rawurlencode($v);
$sz  = fn (int $b): string => FileManager::humanSize($b);

$dirs  = (array)($list['dirs'] ?? []);
$files = (array)($list['files'] ?? []);
$cur   = (string)($list['path'] ?? '.');
$home  = (string)($list['home'] ?? FileManager::home((string)$me['username']));
$pathVal = $cur === '.' ? '' : $cur;
$okOk    = !empty($list['ok']);
$crumbs  = (array)($list['crumbs'] ?? []);

$TYPE = ['php'=>'PHP Script','phtml'=>'PHP Script','html'=>'HTML','htm'=>'HTML','css'=>'CSS','js'=>'JavaScript',
         'json'=>'JSON','txt'=>'Text','md'=>'Markdown','xml'=>'XML','zip'=>'Zip Archive','gz'=>'Gzip Archive',
         'tar'=>'Tar Archive','sql'=>'SQL','svg'=>'SVG Image','png'=>'PNG Image','jpg'=>'JPEG Image',
         'jpeg'=>'JPEG Image','gif'=>'GIF Image','webp'=>'WebP Image','ico'=>'Icon','woff'=>'Font',
         'woff2'=>'Font','ttf'=>'Font','log'=>'Log'];
$typeOf = static function (string $n, bool $isDir) use ($TYPE): string {
    if ($isDir) { return 'Folder'; }
    $ext = strtolower((string)pathinfo($n, PATHINFO_EXTENSION));
    return $TYPE[$ext] ?? ($ext !== '' ? strtoupper($ext) . ' File' : 'File');
};
$TEXT = ['txt','md','markdown','json','xml','yml','yaml','csv','log','ini','conf','cfg','htaccess',
         'html','htm','css','js','svg','map','sql','sh','env','gitignore'];
$isText = static function (string $n) use ($TEXT): bool {
    $ext = strtolower((string)pathinfo($n, PATHINFO_EXTENSION));
    if ($ext === '') { return in_array(strtolower($n), ['readme','license','htaccess'], true); }
    return in_array($ext, $TEXT, true);
};
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full">

    <!-- ============================ top strip ============================ -->
    <div class="fp-fm-top">
      <h1 class="fp-fm-title">File Manager</h1>

      <form method="get" action="/files" class="fp-fm-path">
        <label for="fp-path">Path</label>
        <input id="fp-path" name="path" value="<?= $e($pathVal) ?>" placeholder="/" autocomplete="off">
        <button type="submit" class="fp-fm-go">Go</button>
      </form>

      <div class="fp-fm-search">
        <i data-lucide="search" class="h-3.5 w-3.5"></i>
        <input id="fm-search" type="search" placeholder="Search" aria-label="Search this folder">
      </div>
    </div>

    <!-- ============================ breadcrumb =========================== -->
    <nav class="fp-fm-crumbs" aria-label="Breadcrumb">
      <a href="/files"><i data-lucide="house" class="h-3.5 w-3.5"></i><?= $e($me['username']) ?></a>
      <?php foreach ($crumbs as $i => $c): ?>
        <span class="sep">›</span>
        <?php if ($i === count($crumbs) - 1): ?>
          <span class="is-current"><?= $e((string)$c['label']) ?></span>
        <?php else: ?>
          <a href="/files?path=<?= $q((string)$c['path']) ?>"><?= $e((string)$c['label']) ?></a>
        <?php endif; ?>
      <?php endforeach; ?>
    </nav>

    <?php if (($error ?? '') !== ''): ?>
      <p class="fp-fm-alert is-error"><?= $e($error) ?></p>
    <?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?>
      <p class="fp-fm-alert is-ok"><?= $e($ok) ?></p>
    <?php endif; ?>

    <?php if (!$okOk): ?>
      <div class="card p-10 text-center">
        <i data-lucide="folder-x" class="mx-auto h-8 w-8 text-slate-300"></i>
        <p class="mt-3 text-sm text-slate-500"><?= $e((string)($list['error'] ?? 'Unable to open this folder.')) ?></p>
        <a href="/files" class="btn-primary mt-4 inline-flex">Back to Home</a>
      </div>
    <?php else: ?>

    <!-- ======================= tree + file pane ========================= -->
    <div class="fp-fm-grid">

      <aside class="fp-fm-tree">
        <div class="fp-fm-tree-head">
          <i data-lucide="folder-tree" class="h-4 w-4"></i>Folders
        </div>
        <div class="fp-fm-tree-body">
          <a class="fp-tree-link<?= $cur === '.' ? ' is-active' : '' ?>" href="/files">Home</a>
          <?php
          $draw = static function (array $nodes, string $cur, int $level = 0) use (&$draw, $e, $q): void {
              if ($nodes === []) { return; }
              echo '<ul class="fp-tree-list">';
              foreach ($nodes as $n) {
                  $on = $cur === $n['path'];
                  $hasKids = !empty($n['children']);
                  echo '<li>';
                  echo '<div class="fp-tree-row">';
                  echo $hasKids
                      ? '<button type="button" class="fp-tree-twisty" data-tree-toggle>▾</button>'
                      : '<span class="fp-tree-dot"></span>';
                  echo '<a class="fp-tree-link' . ($on ? ' is-active' : '') . '" href="/files?path=' . $q($n['path']) . '">' . $e($n['name']) . '</a>';
                  echo '</div>';
                  if ($hasKids) {
                      echo '<div class="fp-tree-kids">';
                      $draw($n['children'], $cur, $level + 1);
                      echo '</div>';
                  }
                  echo '</li>';
              }
              echo '</ul>';
          };
          $draw((array)($tree ?? []), $cur);
          ?>
        </div>
      </aside>

      <section class="fp-fm-pane">

        <!-- toolbar -->
        <div class="fp-fm-toolbar">
          <?php if ($cur !== '.'): ?>
            <a href="/files?path=<?= $q((string)($list['parent'] ?? '')) ?>" class="fp-fm-btn" title="Up one level">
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

          <button type="button" class="fp-fm-btn" data-fm="view"><i data-lucide="eye" class="h-4 w-4"></i><span>View</span></button>
          <button type="button" class="fp-fm-btn" data-fm="edit"><i data-lucide="pencil" class="h-4 w-4"></i><span>Edit</span></button>
          <button type="button" class="fp-fm-btn" data-fm="download"><i data-lucide="download" class="h-4 w-4"></i><span>Download</span></button>

          <span class="fp-fm-sep"></span>

          <button type="button" class="fp-fm-btn" data-fm="copy"><i data-lucide="copy" class="h-4 w-4"></i><span>Copy</span></button>
          <button type="button" class="fp-fm-btn" data-fm="move"><i data-lucide="folder-symlink" class="h-4 w-4"></i><span>Move</span></button>
          <button type="button" class="fp-fm-btn" data-fm="rename"><i data-lucide="file-pen" class="h-4 w-4"></i><span>Rename</span></button>
          <button type="button" class="fp-fm-btn" data-fm="chmod"><i data-lucide="lock-keyhole" class="h-4 w-4"></i><span>Permissions</span></button>
          <button type="button" class="fp-fm-btn" data-fm="compress"><i data-lucide="file-archive" class="h-4 w-4"></i><span>Compress</span></button>
          <button type="button" class="fp-fm-btn" data-fm="extract"><i data-lucide="folder-input" class="h-4 w-4"></i><span>Extract</span></button>

          <span class="fp-fm-sep"></span>

          <button type="button" class="fp-fm-btn is-danger" data-fm="delete"><i data-lucide="trash" class="h-4 w-4"></i><span>Delete</span></button>
        </div>

        <form id="fm-list" method="post" action="/files/delete">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="path" value="<?= $e($pathVal) ?>">

          <table class="fp-fm-table">
            <thead>
              <tr>
                <th class="c-check"><input type="checkbox" id="fm-all" class="h-3.5 w-3.5"></th>
                <th>Name</th>
                <th class="c-size">Size</th>
                <th class="c-date">Last Modified</th>
                <th class="c-type">Type</th>
                <th class="c-perm">Permissions</th>
                <th class="c-act"></th>
              </tr>
            </thead>
            <tbody>
              <?php if ($cur !== '.'): ?>
                <tr class="is-parent">
                  <td></td>
                  <td colspan="6">
                    <a href="/files?path=<?= $q((string)($list['parent'] ?? '')) ?>">
                      <i data-lucide="corner-left-up" class="h-4 w-4"></i> Parent Directory
                    </a>
                  </td>
                </tr>
              <?php endif; ?>

              <?php if ($dirs === [] && $files === []): ?>
                <tr><td colspan="7" class="is-empty">This folder is empty.</td></tr>
              <?php endif; ?>

              <?php
              $row = static function (array $item, bool $isDir) use ($e, $q, $cur, $pathVal, $sz, $isText, $typeOf): void {
                  $name = (string)$item['name'];
                  $href = $isDir
                      ? '/files?path=' . $q($cur === '.' ? $name : $cur . '/' . $name)
                      : '/files?path=' . $q($pathVal) . '&edit=' . $q($name);
                  ?>
                <tr class="fm-item">
                  <td class="c-check"><input type="checkbox" name="names[]" value="<?= $e($name) ?>" class="fm-row h-3.5 w-3.5"></td>
                  <td class="c-name">
                    <i data-lucide="<?= $isDir ? 'folder' : ($isText($name) ? 'file-text' : 'file') ?>"
                       class="fp-fm-icon<?= $isDir ? ' is-folder' : '' ?>"></i>
                    <a href="<?= $href ?>"><?= $e($name) ?></a>
                  </td>
                  <td class="c-size"><?= $isDir ? '—' : $e($sz((int)($item['size'] ?? 0))) ?></td>
                  <td class="c-date"><?= $e(!empty($item['mtime']) ? date('M j, Y H:i', (int)$item['mtime']) : '—') ?></td>
                  <td class="c-type"><?= $e($typeOf($name, $isDir)) ?></td>
                  <td class="c-perm"><?= $e((string)($item['mode'] ?? '----')) ?></td>
                  <td class="c-act">
                    <div class="fp-fm-rowmenu">
                      <button type="button" class="fp-fm-dots" data-menu aria-label="Actions">⋯</button>
                      <div class="fp-fm-menu" hidden>
                        <?php if (!$isDir): ?>
                          <a href="/files/view?path=<?= $q($pathVal) ?>&name=<?= $q($name) ?>" target="_blank" rel="noopener">View</a>
                        <?php endif; ?>
                        <?php if (!$isDir && $isText($name)): ?>
                          <a href="<?= $href ?>">Edit</a>
                        <?php endif; ?>
                        <?php if (!$isDir): ?>
                          <a href="/files/download?path=<?= $q($pathVal) ?>&name=<?= $q($name) ?>">Download</a>
                        <?php endif; ?>
                        <button type="button" data-fm="copy" data-row="<?= $e($name) ?>">Copy</button>
                        <button type="button" data-fm="move" data-row="<?= $e($name) ?>">Move</button>
                        <button type="button" data-fm="rename" data-row="<?= $e($name) ?>">Rename</button>
                        <button type="button" data-fm="chmod" data-row="<?= $e($name) ?>">Permissions</button>
                        <button type="button" data-fm="compress" data-row="<?= $e($name) ?>">Compress</button>
                        <?php if (!$isDir && str_ends_with(strtolower($name), '.zip')): ?>
                          <button type="button" data-fm="extract" data-row="<?= $e($name) ?>">Extract</button>
                        <?php endif; ?>
                        <button type="button" class="is-danger" data-fm="delete" data-row="<?= $e($name) ?>">Delete</button>
                      </div>
                    </div>
                  </td>
                </tr>
              <?php };
              foreach ($dirs as $d) { $row($d, true); }
              foreach ($files as $f) { $row($f, false); }
              ?>
            </tbody>
          </table>

          <div class="fp-fm-foot">
            <span><b id="fm-count">0</b> selected · <?= count($dirs) ?> folders, <?= count($files) ?> files · <?= $e($used) ?> used</span>
            <button type="submit" class="btn-primary h-8 px-3 text-xs"
                    onclick="return confirm('Delete the selected items?')">Delete Selected</button>
          </div>
        </form>
      </section>
    </div>

    <?php if (is_array($edit)): ?>
      <section class="fp-fm-editor">
        <div class="fp-fm-editor-head">
          <i data-lucide="file-code" class="h-4 w-4"></i>
          <span><?= $e((string)$edit['name']) ?></span>
          <a href="/files?path=<?= $q($pathVal) ?>" class="ml-auto" title="Close"><i data-lucide="x" class="h-4 w-4"></i></a>
        </div>
        <form method="post" action="/files/save">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="path" value="<?= $e($pathVal) ?>">
          <input type="hidden" name="name" value="<?= $e((string)$edit['name']) ?>">
          <textarea name="body" rows="20" spellcheck="false"><?= $e((string)$edit['body']) ?></textarea>
          <div class="fp-fm-editor-foot">
            <button class="btn-primary h-8 px-3 text-xs"><i data-lucide="save" class="h-3.5 w-3.5"></i>Save</button>
            <span class="text-xs text-slate-500"><?= $e($sz(strlen((string)$edit['body']))) ?></span>
          </div>
        </form>
      </section>
    <?php endif; ?>

    <?php endif; ?>

    <!-- modal -->
    <div id="fm-modal" hidden>
      <div class="fp-modal-box" role="dialog" aria-modal="true" aria-labelledby="fm-modal-title">
        <div class="fp-modal-head">
          <h2 id="fm-modal-title">Action</h2>
          <button type="button" class="fp-modal-x" data-cancel aria-label="Close">×</button>
        </div>
        <form id="fm-form" method="post">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="path" value="<?= $e($pathVal) ?>">
          <div id="fm-fields" class="fp-modal-body"></div>
          <div class="fp-modal-foot">
            <button type="button" class="fp-btn-plain" data-cancel>Cancel</button>
            <button type="submit" class="btn-primary" id="fm-submit">OK</button>
          </div>
        </form>
      </div>
    </div>

    <form method="post" action="/files/upload" enctype="multipart/form-data" id="fm-upload" hidden>
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <input type="hidden" name="path" value="<?= $e($pathVal) ?>">
      <input type="file" name="files[]" multiple id="fm-upload-input">
    </form>
  </div>
</main>

<script>
(function () {
  var rows    = [].slice.call(document.querySelectorAll('.fm-row'));
  var all     = document.getElementById('fm-all');
  var count   = document.getElementById('fm-count');
  var modal   = document.getElementById('fm-modal');
  var form    = document.getElementById('fm-form');
  var fields  = document.getElementById('fm-fields');
  var title   = document.getElementById('fm-modal-title');
  var submit  = document.getElementById('fm-submit');
  var upload  = document.getElementById('fm-upload-input');

  function picked() { return rows.filter(function (r) { return r.checked; }).map(function (r) { return r.value; }); }
  function refresh() { if (count) { count.textContent = picked().length; } }
  rows.forEach(function (r) { r.addEventListener('change', refresh); });
  if (all) { all.addEventListener('change', function () { rows.forEach(function (r) { r.checked = all.checked; }); refresh(); }); }

  // row menus
  document.addEventListener('click', function (ev) {
    var dots = ev.target.closest && ev.target.closest('[data-menu]');
    document.querySelectorAll('.fp-fm-menu').forEach(function (m) {
      if (!dots || m !== dots.parentElement.querySelector('.fp-fm-menu')) { m.hidden = true; }
    });
    if (dots) { var menu = dots.parentElement.querySelector('.fp-fm-menu'); menu.hidden = !menu.hidden; }
  });

  function field(f) {
    var html = '<label class="fp-modal-field"><span>' + f.label + '</span>';
    html += f.type === 'select'
      ? '<select name="' + f.name + '" class="input">' + f.options.map(function (o) {
          return '<option value="' + o + '">' + o + '</option>'; }).join('') + '</select>'
      : '<input name="' + f.name + '" class="input font-mono" value="' + String(f.value || '').replace(/"/g, '&quot;') +
        '" placeholder="' + (f.placeholder || '') + '">';
    html += '</label>';
    return html;
  }
  function open(o) {
    title.textContent = o.title;
    submit.textContent = o.submit || 'OK';
    form.setAttribute('action', o.action);
    var html = o.note ? '<p class="fp-modal-note">' + o.note + '</p>' : '';
    (o.fields || []).forEach(function (f) { html += field(f); });
    if (o.html) { html += o.html; }
    (o.hidden || []).forEach(function (h) { html += '<input type="hidden" name="' + h[0] + '" value="' + String(h[1]).replace(/"/g, '&quot;') + '">'; });
    fields.innerHTML = html;
    modal.hidden = false;
    var first = fields.querySelector('input,select');
    if (first) { first.focus(); }
  }
  function close() { modal.hidden = true; fields.innerHTML = ''; }
  document.querySelectorAll('[data-cancel]').forEach(function (b) { b.addEventListener('click', close); });
  modal.addEventListener('click', function (e) { if (e.target === modal) { close(); } });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { close(); } });

  function permGrid(mode) {
    var m = String(mode || '0644').replace(/^0+/, '');
    while (m.length < 3) { m = '0' + m; }
    var bits = [4, 2, 1], names = ['Read', 'Write', 'Execute'], cols = ['User', 'Group', 'World'];
    var h = '<table class="fp-perm-grid"><thead><tr><th></th>';
    cols.forEach(function (c) { h += '<th>' + c + '</th>'; });
    h += '</tr></thead><tbody>';
    names.forEach(function (n, ri) {
      h += '<tr><th>' + n + '</th>';
      cols.forEach(function (c, ci) {
        var v = parseInt(m[ci], 10) || 0;
        var on = (v & bits[ri]) ? ' checked' : '';
        h += '<td><input type="checkbox" data-perm data-bit="' + bits[ri] + '"' + on + '></td>';
      });
      h += '</tr>';
    });
    h += '</tbody></table>';
    h += '<label class="fp-modal-field"><span>Numeric value</span>' +
         '<input name="mode" class="input font-mono" value="0' + m + '" readonly></label>';
    return h;
  }
  function wirePermGrid() {
    var grid = fields.querySelector('.fp-perm-grid');
    if (!grid) { return; }
    var input = fields.querySelector('input[name=mode]');
    function calc() {
      var cells = grid.querySelectorAll('tbody tr');
      var out = '0';
      for (var c = 0; c < 3; c++) {
        var v = 0;
        cells.forEach(function (tr) {
          var box = tr.querySelectorAll('input[data-perm]')[c];
          if (box && box.checked) { v += parseInt(box.getAttribute('data-bit'), 10); }
        });
        out += v;
      }
      input.value = out;
    }
    grid.querySelectorAll('input[data-perm]').forEach(function (b) { b.addEventListener('change', calc); });
  }

  function one(name) {
    if (name) { return name; }
    var sel = picked();
    if (sel.length !== 1) {
      open({ title: 'Select one item', note: 'Tick exactly one file or folder first.', action: '#', fields: [] });
      return null;
    }
    return sel[0];
  }

  document.querySelectorAll('[data-fm]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var kind = btn.getAttribute('data-fm');
      var row  = btn.getAttribute('data-row') || '';
      if (kind === 'upload') { upload.click(); return; }

      if (kind === 'view' || kind === 'edit' || kind === 'download') {
        var target = one(row);
        if (!target) { return; }
        var base = '/files';
        if (kind === 'view') {
          window.open(base + '/view?path=' + encodeURIComponent(document.querySelector('#fm-form input[name=path]').value) +
                      '&name=' + encodeURIComponent(target), '_blank');
        } else if (kind === 'edit') {
          window.location = base + '?path=' + encodeURIComponent(document.querySelector('#fm-form input[name=path]').value) +
                            '&edit=' + encodeURIComponent(target);
        } else {
          window.location = base + '/download?path=' + encodeURIComponent(document.querySelector('#fm-form input[name=path]').value) +
                            '&name=' + encodeURIComponent(target);
        }
        return;
      }

      if (kind === 'mkdir') { open({ title: 'New Folder', action: '/files/mkdir', submit: 'Create Folder',
        fields: [{ name: 'name', label: 'Folder name', placeholder: 'assets' }] }); return; }
      if (kind === 'newfile') { open({ title: 'New File', action: '/files/newfile', submit: 'Create File',
        fields: [{ name: 'name', label: 'File name', placeholder: 'index.html' }] }); return; }

      if (kind === 'delete') {
        var list = row ? [row] : picked();
        if (!list.length) { open({ title: 'Delete', note: 'Tick at least one item.', action: '#', fields: [] }); return; }
        open({ title: 'Delete', action: '/files/delete', submit: 'Delete',
          note: 'These items will be removed:<br><b>' + list.join('<br>') + '</b>',
          hidden: list.map(function (n) { return ['names[]', n]; }) });
        return;
      }

      var name = one(row);
      if (!name) { return; }

      if (kind === 'copy' || kind === 'move') {
        open({ title: kind === 'copy' ? 'Copy' : 'Move', action: '/files/' + kind, submit: 'Go',
          note: '<b>' + name + '</b>',
          hidden: [['name', name]],
          fields: [{ name: 'to', label: 'Destination folder', value: '', placeholder: 'leave empty for here' },
                   { name: 'newname', label: 'New name (optional)', value: '' }] });
        return;
      }
      if (kind === 'rename') { open({ title: 'Rename', action: '/files/rename', submit: 'Rename',
        hidden: [['from', name]], fields: [{ name: 'to', label: 'New name', value: name }] }); return; }
      if (kind === 'chmod') {
        open({ title: 'Change Permissions', action: '/files/chmod', submit: 'Change Permissions',
          note: '<b>' + name + '</b>', hidden: [['name', name]], fields: [],
          html: permGrid('0644') });
        wirePermGrid();
        return;
      }
      if (kind === 'compress') { open({ title: 'Compress', action: '/files/zip', submit: 'Compress',
        note: '<b>' + name + '</b>', hidden: [['name', name]], fields: [] }); return; }
      if (kind === 'extract') { open({ title: 'Extract', action: '/files/unzip', submit: 'Extract',
        note: '<b>' + name + '</b>', hidden: [['name', name]],
        fields: [{ name: 'to', label: 'Extract into folder', value: '', placeholder: 'leave empty for here' }] }); return; }
    });
  });

  upload.addEventListener('change', function () { if (this.files.length) { document.getElementById('fm-upload').submit(); } });

  var search = document.getElementById('fm-search');
  if (search) {
    search.addEventListener('input', function () {
      var t = this.value.trim().toLowerCase();
      document.querySelectorAll('.fm-item').forEach(function (tr) {
        var a = tr.querySelector('.c-name a');
        tr.hidden = !!t && a && a.textContent.toLowerCase().indexOf(t) === -1;
      });
    });
  }

  document.querySelectorAll('[data-tree-toggle]').forEach(function (b) {
    b.addEventListener('click', function () {
      var kids = b.closest('li').querySelector('.fp-tree-kids');
      if (!kids) { return; }
      kids.hidden = !kids.hidden;
      b.textContent = kids.hidden ? '▸' : '▾';
    });
  });
})();
</script>
</body>
