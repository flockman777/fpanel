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

    <div class="flex flex-wrap items-start gap-3">
      <span class="grid h-10 w-10 shrink-0 place-items-center rounded bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-300">
        <i data-lucide="folder-open" class="h-5 w-5"></i>
      </span>
      <div class="min-w-0 flex-1">
        <h1 class="text-xl font-bold tracking-tight text-slate-900 dark:text-slate-50 sm:text-2xl">File Manager</h1>
        <p class="mt-0.5 text-sm text-slate-500">
          <?= $e($me['username']) ?> · <span class="font-mono"><?= $e($list['home'] ?? '') ?></span> · <?= $e($used) ?> used
        </p>
      </div>
    </div>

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

    <!-- path bar -->
    <section class="card">
      <form method="get" action="/files" class="flex items-center gap-2 px-3 py-2">
        <span class="shrink-0 text-[11px] font-bold uppercase tracking-wider text-slate-500">Path</span>
        <input name="path" value="<?= $e($pathVal) ?>" placeholder="/" class="input h-8 min-w-0 flex-1 font-mono text-[12.5px]">
        <button class="btn-primary h-8 px-3 text-xs">Go</button>
      </form>
    </section>

    <!-- toolbar -->
    <section class="card">
      <div class="flex flex-wrap items-center gap-0.5 border-b border-slate-100 px-2 py-2 dark:border-slate-800">
        <?php if ($cur !== '.'): ?>
          <a href="/files?path=<?= $q((string)($list['parent'] ?? '')) ?>" class="fp-fm-btn" title="Up One Level">
            <i data-lucide="corner-left-up" class="h-4 w-4"></i><span>Up</span>
          </a>
        <?php endif; ?>
        <a href="/files?path=<?= $q($pathVal) ?>" class="fp-fm-btn" title="Reload"><i data-lucide="refresh-cw" class="h-4 w-4"></i><span>Reload</span></a>

        <span class="fp-fm-sep"></span>

        <form method="post" action="/files/mkdir" class="fp-fm-form">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="path" value="<?= $e($pathVal) ?>">
          <input type="hidden" name="name">
          <button class="fp-fm-btn" onclick="this.form.name.value=prompt('New folder name:');return !!this.form.name.value">
            <i data-lucide="folder-plus" class="h-4 w-4"></i><span>New Folder</span>
          </button>
        </form>

        <form method="post" action="/files/newfile" class="fp-fm-form">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="path" value="<?= $e($pathVal) ?>">
          <input type="hidden" name="name">
          <button class="fp-fm-btn" onclick="this.form.name.value=prompt('New file name (e.g. index.html):');return !!this.form.name.value">
            <i data-lucide="file-plus" class="h-4 w-4"></i><span>New File</span>
          </button>
        </form>

        <form method="post" action="/files/upload" enctype="multipart/form-data" class="fp-fm-form">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="path" value="<?= $e($pathVal) ?>">
          <label class="fp-fm-btn cursor-pointer" title="Upload files">
            <i data-lucide="upload" class="h-4 w-4"></i><span>Upload</span>
            <input type="file" name="files[]" multiple class="hidden" onchange="this.form.submit()">
          </label>
        </form>

        <span class="fp-fm-sep"></span>

        <form method="post" action="/files/copy" class="fp-fm-form">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="path" value="<?= $e($pathVal) ?>">
          <input type="hidden" name="name"><input type="hidden" name="to"><input type="hidden" name="newname">
          <button class="fp-fm-btn" onclick="fmOne(this.form);this.form.to.value=prompt('Copy to folder (leave empty for this folder):','');return true">
            <i data-lucide="copy" class="h-4 w-4"></i><span>Copy</span>
          </button>
        </form>

        <form method="post" action="/files/move" class="fp-fm-form">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="path" value="<?= $e($pathVal) ?>">
          <input type="hidden" name="name"><input type="hidden" name="to"><input type="hidden" name="newname">
          <button class="fp-fm-btn" onclick="fmOne(this.form);this.form.to.value=prompt('Move to folder (leave empty for this folder):','');return true">
            <i data-lucide="folder-symlink" class="h-4 w-4"></i><span>Move</span>
          </button>
        </form>

        <form method="post" action="/files/rename" class="fp-fm-form">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="path" value="<?= $e($pathVal) ?>">
          <input type="hidden" name="from"><input type="hidden" name="to">
          <button class="fp-fm-btn" onclick="fmOne(this.form,'from');this.form.to.value=prompt('New name:',this.form.from.value);return !!this.form.to.value">
            <i data-lucide="file-pen" class="h-4 w-4"></i><span>Rename</span>
          </button>
        </form>

        <form method="post" action="/files/chmod" class="fp-fm-form">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="path" value="<?= $e($pathVal) ?>">
          <input type="hidden" name="name"><input type="hidden" name="mode">
          <button class="fp-fm-btn" onclick="fmOne(this.form);this.form.mode.value=prompt('Permissions (e.g. 644):','644');return !!this.form.mode.value">
            <i data-lucide="lock-keyhole" class="h-4 w-4"></i><span>Permissions</span>
          </button>
        </form>

        <form method="post" action="/files/zip" class="fp-fm-form">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="path" value="<?= $e($pathVal) ?>">
          <input type="hidden" name="name">
          <button class="fp-fm-btn" onclick="fmOne(this.form)">
            <i data-lucide="file-archive" class="h-4 w-4"></i><span>Compress</span>
          </button>
        </form>

        <form method="post" action="/files/unzip" class="fp-fm-form">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="path" value="<?= $e($pathVal) ?>">
          <input type="hidden" name="name"><input type="hidden" name="to">
          <button class="fp-fm-btn" onclick="fmOne(this.form);this.form.to.value=prompt('Extract into folder (leave empty for here):','');return true">
            <i data-lucide="folder-input" class="h-4 w-4"></i><span>Extract</span>
          </button>
        </form>

        <span class="fp-fm-sep"></span>

        <button type="submit" form="fm-list" formaction="/files/delete" class="fp-fm-btn text-rose-600"
                onclick="fmOne(null,true)">
          <i data-lucide="trash" class="h-4 w-4"></i><span>Delete</span>
        </button>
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
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
              <?php if ($cur !== '.'): ?>
                <tr class="bg-slate-50/60 dark:bg-slate-800/30">
                  <td class="px-2 py-2"></td>
                  <td colspan="5" class="py-2">
                    <a href="/files?path=<?= $q((string)($list['parent'] ?? '')) ?>" class="inline-flex items-center gap-2 font-medium text-slate-600 dark:text-slate-300">
                      <i data-lucide="corner-left-up" class="h-4 w-4"></i> Parent Directory
                    </a>
                  </td>
                </tr>
              <?php endif; ?>

              <?php if ($dirs === [] && $files === []): ?>
                <tr><td colspan="6" class="px-4 py-10 text-center text-slate-500">This folder is empty.</td></tr>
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
</main>

<script>
(function () {
  var rows = Array.prototype.slice.call(document.querySelectorAll('.fm-row'));
  var counter = document.getElementById('fm-count');
  function update() {
    var n = rows.filter(function (r) { return r.checked; }).length;
    if (counter) { counter.textContent = n; }
  }
  rows.forEach(function (r) { r.addEventListener('change', update); });
  window.fmAll = function (box) { rows.forEach(function (r) { r.checked = box.checked; }); update(); };
  window.fmOne = function (form, allowFirstOnly) {
    var checked = rows.filter(function (r) { return r.checked; });
    if (checked.length === 0) { alert('Select a file or folder first.'); return false; }
    if (checked.length > 1) { alert('Select only one item for this action.'); return false; }
    if (form) {
      var v = checked[0].value;
      if (form.name) { form.name.value = v; }
      if (form.from) { form.from.value = v; }
    }
    return true;
  };
})();
</script>
</body>
