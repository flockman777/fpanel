<?php
/**
 * File Manager — cPanel Jupiter-style layout.
 *
 *   dark header: logo + File Manager        Search [All Your Files v] for [ ] [Go] [Settings]
 *   flat toolbar: +File +Folder Copy Move Upload Download Delete Restore Rename Edit HTML Editor
 *                 Permissions View Extract Compress (disabled when not applicable)
 *   left: home + path + Go, Collapse All, folder tree
 *   right: Home Up Back Forward Reload Select All Unselect All View Trash Empty Trash
 *          Name | Size | Last Modified | Type | Permissions
 *
 * Rows select on click (double-click opens); delete moves items to Trash.
 *
 * @var string $csrf
 * @var array $me, array $s
 * @var array $list, array|null $edit, array $tree
 * @var string $mode ('browse'|'trash'|'search')
 * @var array $trashItems, int $trashCount
 * @var array|null $search, string $query, string $scope, string $searchPath
 * @var string|null $error, string|null $ok
 */
use Fpanel\Service\FileManager;

$e  = fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$q  = fn (string $v): string => rawurlencode($v);

$mode   = (string)($mode ?? 'browse');
$isTrash  = $mode === 'trash';
$isSearch = $mode === 'search';
$selectable = !$isSearch;

$dirs  = (array)($list['dirs'] ?? []);
$files = (array)($list['files'] ?? []);
$curRaw = (string)($list['path'] ?? '.');
$cur    = $curRaw === '.' ? '' : trim($curRaw, '/');
if ($isTrash || $isSearch) {
    $cur = '';
}
$treeCur = $isSearch ? trim((string)$searchPath, '/') : ($isTrash ? '' : $cur);

$home    = FileManager::home((string)$me['username']);
$pathVal = $isTrash ? '' : ($isSearch ? trim((string)$searchPath, '/') : $cur);
$okOk    = !empty($list['ok']) || $isTrash || $isSearch;
$alerts  = ['err' => $error ?? null, 'ok' => $ok ?? null];

$trashItems = (array)($trashItems ?? []);
$trashCount = (int)($trashCount ?? count($trashItems));
$searchRes  = is_array($search ?? null) ? $search : ['ok' => true, 'error' => null, 'items' => [], 'truncated' => false];
$searchQ    = (string)($query ?? '');
$searchScope= (string)($scope ?? 'all') === 'current' ? 'current' : 'all';
$searchBase = trim((string)($searchPath ?? ''), '/');

// ---------------------------------------------------------------- helpers
$fmtSize = static function (int $b): string {
    if ($b < 1024) {
        return $b . ' ' . ($b === 1 ? 'byte' : 'bytes');
    }
    $u = ['KB', 'MB', 'GB', 'TB'];
    $v = $b / 1024;
    $i = 0;
    while ($v >= 1024 && $i < count($u) - 1) {
        $v /= 1024;
        $i++;
    }
    return (abs($v - round($v)) < 0.05 ? (string)(int)round($v) : number_format($v, 1)) . ' ' . $u[$i];
};

$fmtDate = static function (int $ts): string {
    if ($ts <= 0) {
        return '—';
    }
    if (date('Y-m-d', $ts) === date('Y-m-d')) {
        return 'Today, ' . date('g:i A', $ts);
    }
    return date('M j, Y, g:i A', $ts);
};

$MIME = [
    'txt' => 'text/plain', 'md' => 'text/markdown', 'markdown' => 'text/markdown',
    'html' => 'text/html', 'htm' => 'text/html', 'css' => 'text/css',
    'js' => 'application/javascript', 'mjs' => 'application/javascript', 'json' => 'application/json',
    'xml' => 'application/xml', 'csv' => 'text/csv', 'log' => 'text/plain',
    'php' => 'application/x-httpd-php', 'phtml' => 'application/x-httpd-php',
    'sql' => 'application/sql', 'sh' => 'application/x-sh', 'yml' => 'text/yaml', 'yaml' => 'text/yaml',
    'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif',
    'webp' => 'image/webp', 'svg' => 'image/svg+xml', 'ico' => 'image/x-icon', 'bmp' => 'image/bmp',
    'pdf' => 'application/pdf', 'zip' => 'application/zip', 'gz' => 'application/gzip',
    'tar' => 'application/x-tar', 'tgz' => 'application/gzip', 'bz2' => 'application/x-bzip2',
    'rar' => 'application/vnd.rar', '7z' => 'application/x-7z-compressed',
    'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'otf' => 'font/otf',
    'mp3' => 'audio/mpeg', 'wav' => 'audio/wav', 'mp4' => 'video/mp4', 'webm' => 'video/webm',
    'doc' => 'application/msword', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    'xls' => 'application/vnd.ms-excel', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
];
$typeOf = static function (string $name, bool $isDir, bool $isSearchMode = false) use ($MIME): string {
    if ($isDir) {
        if (!$isSearchMode) {
            if ($name === 'mail') {
                return 'mail';
            }
            if ($name === 'public_ftp') {
                return 'publicftp';
            }
            if ($name === 'public_html') {
                return 'publichtml';
            }
        }
        return 'httpd/unix-directory';
    }
    $ext = strtolower((string)pathinfo($name, PATHINFO_EXTENSION));
    return $MIME[$ext] ?? ($ext !== '' ? 'application/' . $ext : 'application/octet-stream');
};
$iconFor = static function (string $name, bool $isDir, bool $isSearchMode = false): array {
    if ($isDir) {
        if (!$isSearchMode) {
            if ($name === 'public_html') {
                return ['globe', 'is-globe'];
            }
            if ($name === 'mail') {
                return ['mail', 'is-mail'];
            }
            if ($name === 'public_ftp') {
                return ['refresh-cw', 'is-ftp'];
            }
        }
        return ['folder', 'is-folder'];
    }
    $ext = strtolower((string)pathinfo($name, PATHINFO_EXTENSION));
    if (in_array($ext, ['zip', 'gz', 'tar', 'tgz', 'bz2', 'rar', '7z'], true)) {
        return ['file-archive', 'is-archive'];
    }
    if (in_array($ext, ['php', 'phtml', 'html', 'htm', 'css', 'js', 'mjs', 'ts', 'tsx', 'jsx', 'json', 'xml', 'svg', 'sql', 'sh', 'py', 'rb', 'go', 'rs', 'c', 'h', 'cpp', 'java', 'twig'], true)) {
        return ['file-code', 'is-code'];
    }
    return ['file-text', 'is-file'];
};
$isEditable = static function (string $name, bool $isDir): bool {
    if ($isDir) {
        return false;
    }
    $ext  = strtolower((string)pathinfo($name, PATHINFO_EXTENSION));
    $low  = strtolower($name);
    if (in_array($ext, ['txt', 'md', 'markdown', 'json', 'xml', 'yml', 'yaml', 'csv', 'log', 'ini', 'conf', 'cfg',
                         'html', 'htm', 'css', 'js', 'mjs', 'ts', 'tsx', 'jsx', 'svg', 'map', 'sql', 'sh', 'env',
                         'twig', 'tpl', 'vue', 'py', 'rb', 'go', 'rs', 'c', 'h', 'cpp', 'java', 'toml', 'lock', 'gitignore',
                         'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phps', 'phtml'], true)) {
        return true;
    }
    if ($ext === '') {
        return in_array($low, ['readme', 'license', 'changelog'], true);
    }
    return false;
};
$isHtmlFile = static function (string $name, bool $isDir): bool {
    if ($isDir) {
        return false;
    }
    return in_array(strtolower((string)pathinfo($name, PATHINFO_EXTENSION)), ['html', 'htm', 'css', 'js', 'mjs', 'ts', 'tsx', 'jsx', 'svg', 'xml', 'json'], true);
};

// Canonical URL used by Reload / Back / Forward / history replaceState.
$stateUrl = '/files';
if ($isTrash) {
    $stateUrl = '/files?view=trash';
} elseif ($isSearch) {
    $stateUrl = '/files/search?' . http_build_query(['path' => $searchBase, 'scope' => $searchScope, 'q' => $searchQ]);
} else {
    $sp = [];
    if ($cur !== '') {
        $sp['path'] = $cur;
    }
    if (is_array($edit) && !empty($edit['name'])) {
        $sp['edit'] = (string)$edit['name'];
    }
    if ($sp !== []) {
        $stateUrl .= '?' . http_build_query($sp);
    }
}
$searchFormPath = $isSearch ? $searchBase : ($isTrash ? '' : $cur);
$searchFormQ    = $isSearch ? $searchQ : '';
$searchFormScope= $isSearch ? $searchScope : 'all';

// Up One Level target (browse only).
$parent = $list['parent'] ?? null;
$canUp  = !$isTrash && !$isSearch && $parent !== null && $okOk;
$upHref = $canUp ? '/files' . ((string)$parent !== '' ? '?path=' . $q((string)$parent) : '') : '';

// Draw tree nodes (folder nodes only).
$drawTree = static function (array $nodes, int $level = 0) use (&$drawTree, $e, $q, $treeCur): void {
    if ($nodes === []) {
        return;
    }
    echo '<ul class="fmgr-tlist">';
    foreach ($nodes as $n) {
        $name = (string)($n['name'] ?? '');
        $path = (string)($n['path'] ?? '');
        $kids = (array)($n['children'] ?? []);
        $hasKids = $kids !== [];
        $open = $treeCur !== '' && ($treeCur === $path || str_starts_with($treeCur, $path . '/'));
        $active = $treeCur === $path;
        echo '<li class="fmgr-tnode' . ($hasKids ? ' has-kids' : '') . ($open ? ' is-open' : '') . '">';
        echo '<div class="fmgr-trow">';
        if ($hasKids && $level < 3) {
            echo '<button type="button" class="fmgr-ttoggle" data-tree-toggle aria-expanded="' . ($open ? 'true' : 'false') . '" aria-label="Toggle ' . $e($name) . '">' . ($open ? '−' : '+') . '</button>';
        } else {
            echo '<span class="fmgr-ttoggle is-empty" aria-hidden="true"></span>';
        }
        echo '<i data-lucide="folder" class="fmgr-tico"></i>';
        echo '<a class="fmgr-tlink' . ($active ? ' is-active' : '') . '" href="/files?path=' . $q($path) . '" title="' . $e($name) . '">' . $e($name) . '</a>';
        echo '</div>';
        if ($hasKids && $level < 3) {
            echo '<div class="fmgr-tkids"' . ($open ? '' : ' hidden') . '>';
            $drawTree($kids, $level + 1);
            echo '</div>';
        }
        echo '</li>';
    }
    echo '</ul>';
};
$editorAssets = is_array($edit);
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-3 py-3 sm:px-4 lg:pl-[264px]">
  <div class="w-full">
    <div class="fmgr" id="fmgr" data-mode="<?= $e($mode) ?>" data-path="<?= $e($pathVal) ?>" data-state-url="<?= $e($stateUrl) ?>" data-selectable="<?= $selectable ? '1' : '0' ?>">

      <!-- ============================ dark header ============================ -->
      <div class="fmgr-head">
        <a class="fmgr-brand" href="/files" aria-label="File Manager home">
          <svg class="fmgr-mark" viewBox="0 0 64 64" width="26" height="26" aria-hidden="true">
            <rect width="64" height="64" rx="14" fill="#0D9488"/>
            <path d="M27 50V27Q27 18 36 18H43M19 31H39" fill="none" stroke="#FFFFFF" stroke-width="7" stroke-linecap="round" stroke-linejoin="round"/>
            <circle cx="46" cy="46" r="5" fill="#FCD34D"/>
          </svg>
          <span class="fmgr-brand-name"><b>FPanel</b> File Manager</span>
        </a>

        <form class="fmgr-searchform" method="get" action="/files/search" role="search">
          <input type="hidden" name="path" value="<?= $e($searchFormPath) ?>">
          <label class="fmgr-searchlabel" for="fmgr-q">Search</label>
          <select name="scope" class="fmgr-select" aria-label="Search scope">
            <option value="all"<?= $searchFormScope === 'all' ? ' selected' : '' ?>>All Your Files</option>
            <option value="current"<?= $searchFormScope === 'current' ? ' selected' : '' ?>>Current Folder</option>
          </select>
          <span class="fmgr-searchfor">for</span>
          <input id="fmgr-q" type="search" name="q" value="<?= $e($searchFormQ) ?>" class="fmgr-searchinput" autocomplete="off" placeholder="">
          <button type="submit" class="fmgr-searchgo">Go</button>
        </form>
        <button type="button" class="fmgr-settingsbtn" data-fm-settings>
          <i data-lucide="settings" class="h-3.5 w-3.5"></i><span>Settings</span>
        </button>
      </div>

      <!-- ============================ toolbar ============================ -->
      <div class="fmgr-toolbar" role="toolbar" aria-label="File actions">
        <button type="button" class="fmgr-tool" data-fm="newfile" <?= ($isTrash || $isSearch) ? 'disabled' : '' ?>><i data-lucide="file-plus"></i><span>File</span></button>
        <button type="button" class="fmgr-tool" data-fm="mkdir" <?= ($isTrash || $isSearch) ? 'disabled' : '' ?>><i data-lucide="folder-plus"></i><span>Folder</span></button>
        <button type="button" class="fmgr-tool" data-fm="copy" disabled><i data-lucide="copy"></i><span>Copy</span></button>
        <button type="button" class="fmgr-tool" data-fm="move" disabled><i data-lucide="folder-symlink"></i><span>Move</span></button>
        <button type="button" class="fmgr-tool" data-fm="upload" <?= ($isTrash || $isSearch) ? 'disabled' : '' ?>><i data-lucide="upload"></i><span>Upload</span></button>
        <button type="button" class="fmgr-tool" data-fm="download" disabled><i data-lucide="download"></i><span>Download</span></button>
        <button type="button" class="fmgr-tool" data-fm="delete" disabled><i data-lucide="trash"></i><span><?= $isTrash ? 'Delete Permanently' : 'Delete' ?></span></button>
        <button type="button" class="fmgr-tool" data-fm="restore" disabled><i data-lucide="undo-2"></i><span>Restore</span></button>
        <button type="button" class="fmgr-tool" data-fm="rename" disabled><i data-lucide="pencil"></i><span>Rename</span></button>
        <button type="button" class="fmgr-tool" data-fm="edit" disabled><i data-lucide="pencil"></i><span>Edit</span></button>
        <button type="button" class="fmgr-tool" data-fm="html" disabled><i data-lucide="code-xml"></i><span>HTML Editor</span></button>
        <button type="button" class="fmgr-tool" data-fm="chmod" disabled><i data-lucide="lock-keyhole"></i><span>Permissions</span></button>
        <button type="button" class="fmgr-tool" data-fm="view" disabled><i data-lucide="eye"></i><span>View</span></button>
        <button type="button" class="fmgr-tool" data-fm="extract" disabled><i data-lucide="folder-input"></i><span>Extract</span></button>
        <button type="button" class="fmgr-tool" data-fm="compress" disabled><i data-lucide="file-archive"></i><span>Compress</span></button>
      </div>

      <?php if (($alerts['err'] ?? null) !== null && $alerts['err'] !== ''): ?>
        <p class="fp-fm-alert is-error fmgr-alert"><?= $e((string)$alerts['err']) ?></p>
      <?php endif; ?>
      <?php if (($alerts['ok'] ?? null) !== null && $alerts['ok'] !== ''): ?>
        <p class="fp-fm-alert is-ok fmgr-alert"><?= $e((string)$alerts['ok']) ?></p>
      <?php endif; ?>

      <!-- ============================ tree + pane ============================ -->
      <div class="fmgr-body">
        <aside class="fmgr-side" aria-label="Folder tree">
          <form class="fmgr-address" method="get" action="/files">
            <a class="fmgr-homebtn" href="/files" title="Home folder" aria-label="Home folder"><i data-lucide="house"></i></a>
            <input type="text" name="path" value="<?= $e($pathVal) ?>" aria-label="Current path" autocomplete="off" spellcheck="false">
            <button type="submit" class="fmgr-addrgo">Go</button>
          </form>

          <button type="button" class="fmgr-collapse" data-fm-collapse>Collapse All</button>

          <div class="fmgr-tree" id="fm-tree">
            <ul class="fmgr-tlist fmgr-troot">
              <li class="fmgr-tnode has-kids is-open">
                <div class="fmgr-trow">
                  <button type="button" class="fmgr-ttoggle" data-tree-toggle aria-expanded="true" aria-label="Toggle home">−</button>
                  <i data-lucide="house" class="fmgr-tico fmgr-tico-root"></i>
                  <a class="fmgr-tlink<?= (!$isTrash && !$isSearch && $cur === '') ? ' is-active' : '' ?>" href="/files" title="<?= $e($home) ?>">(<?= $e($home) ?>)</a>
                </div>
                <div class="fmgr-tkids">
                  <?php $drawTree((array)($tree ?? [])); ?>
                </div>
              </li>
            </ul>
          </div>
        </aside>

        <section class="fmgr-main" aria-label="Files">
          <!-- action bar -->
          <div class="fmgr-actions" role="toolbar" aria-label="Navigation">
            <a class="fmgr-act" href="/files"><i data-lucide="house"></i>Home</a>
            <?php if ($canUp): ?>
              <a class="fmgr-act" href="<?= $e($upHref) ?>"><i data-lucide="corner-left-up"></i>Up One Level</a>
            <?php else: ?>
              <button type="button" class="fmgr-act" disabled><i data-lucide="corner-left-up"></i>Up One Level</button>
            <?php endif; ?>
            <button type="button" class="fmgr-act" data-fm-nav="back" disabled><i data-lucide="arrow-left"></i>Back</button>
            <button type="button" class="fmgr-act" data-fm-nav="forward" disabled><i data-lucide="arrow-right"></i>Forward</button>
            <a class="fmgr-act" href="<?= $e($stateUrl) ?>"><i data-lucide="refresh-cw"></i>Reload</a>
            <button type="button" class="fmgr-act" data-fm-select="all"<?= $selectable ? '' : ' disabled' ?>><i data-lucide="check"></i>Select All</button>
            <button type="button" class="fmgr-act" data-fm-select="none"<?= $selectable ? '' : ' disabled' ?>><i data-lucide="x"></i>Unselect All</button>
            <a class="fmgr-act<?= $isTrash ? ' is-current' : '' ?>" href="/files?view=trash"><i data-lucide="archive-restore"></i>View Trash</a>
            <form method="post" action="/files/trash/empty?view=trash" class="fmgr-inlineform"
                  data-confirm="Empty the Trash? All items in Trash will be permanently deleted. This cannot be undone."
                  data-confirm-title="Empty Trash" data-confirm-ok="Empty Trash" data-confirm-danger="1">
              <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
              <button type="submit" class="fmgr-act"<?= $trashCount === 0 ? ' disabled' : '' ?>><i data-lucide="trash"></i>Empty Trash</button>
            </form>
          </div>

          <?php if ($isSearch): ?>
            <div class="fmgr-info">
              <?php if ($searchQ === ''): ?>
                Type a name in the Search box above to search All Your Files or the Current Folder.
              <?php else: ?>
                Search results for <b>"<?= $e($searchQ) ?>"</b> in <b><?= $searchScope === 'current' ? 'Current Folder' : 'All Your Files' ?></b>
                — <?= count((array)($searchRes['items'] ?? [])) ?> match(es)<?= !empty($searchRes['truncated']) ? ' (showing the first results, refine your search)' : '' ?>.
                <a href="/files<?= $searchBase !== '' ? '?path=' . $q($searchBase) : '' ?>">Back to folder</a>
              <?php endif; ?>
            </div>
          <?php elseif ($isTrash): ?>
            <div class="fmgr-info">
              Trash — items moved from File Manager stay here until you restore them or empty the Trash.
              <a href="/files">Back to Files</a>
            </div>
          <?php endif; ?>

          <div class="fmgr-tablewrap">
          <?php if ($isSearch && !empty($searchRes['error'])): ?>
            <p class="fp-fm-alert is-error fmgr-alert" style="margin:12px"><?= $e((string)$searchRes['error']) ?></p>
          <?php elseif (!$okOk): ?>
            <p class="fp-fm-alert is-error fmgr-alert" style="margin:12px"><?= $e((string)($list['error'] ?? 'Unable to open this folder.')) ?></p>
            <p style="padding:0 12px 14px"><a href="/files" class="btn-primary">Back to Home</a></p>
          <?php else: ?>

          <?php
          // Selected/trash/search checkboxes live inside the table, so hidden checkboxes
          // are the selection store (no checkbox column, matching cPanel).
          $drawRow = static function (array $item) use ($e, $q, $cur, $mode, $isTrash, $fmtSize, $fmtDate, $typeOf, $iconFor, $isEditable, $isHtmlFile): void {
              $name    = (string)$item['name'];
              $isDir   = !empty($item['is_dir']);
              $isLink  = !empty($item['is_link']);
              $hidden  = !empty($item['hidden']) || str_starts_with($name, '.');
              $size    = (int)($item['size'] ?? 0);
              $mtime   = (int)($item['mtime'] ?? 0);
              $modeStr = (string)($item['mode'] ?? '----');
              $editable = (!$isDir && !$isLink) ? $isEditable($name, $isDir) : false;
              $htmlEdit = (!$isDir && !$isLink) ? $isHtmlFile($name, $isDir) : false;
              $isZip   = !$isDir && strtolower((string)pathinfo($name, PATHINFO_EXTENSION)) === 'zip';
              $searchMode = $mode === 'search';
              $trashMode  = $mode === 'trash';
              [$ico, $icoClass] = $iconFor($name, $isDir, $searchMode);
              $type = $typeOf($name, $isDir, $searchMode);

              $origin = '';
              $href   = '';
              if ($trashMode) {
                  $origin = (string)($item['path'] ?? '');
                  $deleted = (int)($item['deleted_at'] ?? 0);
                  $mtime = $deleted > 0 ? $deleted : $mtime;
              } elseif ($searchMode) {
                  $origin = (string)($item['path'] ?? '');
                  $rel    = (string)($item['rel'] ?? $name);
                  if ($isDir) {
                      $href = '/files?path=' . $q($rel);
                  } elseif ($editable) {
                      $href = '/files?path=' . $q($origin) . '&edit=' . $q($name);
                  } else {
                      $href = '/files/download?path=' . $q($origin) . '&name=' . $q($name);
                  }
              } else {
                  if ($isDir) {
                      $rel  = $cur === '' ? $name : $cur . '/' . $name;
                      $href = '/files?path=' . $q($rel);
                  } elseif ($editable) {
                      $href = '/files?path=' . $q($cur) . '&edit=' . $q($name);
                  } else {
                      $href = '/files/download?path=' . $q($cur) . '&name=' . $q($name);
                  }
              }

              $checkboxName  = $trashMode ? 'ids[]' : 'names[]';
              $checkboxValue = $trashMode ? (string)($item['id'] ?? '') : $name;
              $dateTitle = $trashMode ? 'Deleted ' . $fmtDate($mtime) : '';
              ?>
              <tr class="fmgr-row<?= $trashMode ? ' fmgr-row-trash' : '' ?><?= $hidden ? ' is-hidden-file' : '' ?>"
                  data-name="<?= $e($name) ?>" data-dir="<?= $isDir ? '1' : '0' ?>" data-editable="<?= $editable ? '1' : '0' ?>"
                  data-html="<?= $htmlEdit ? '1' : '0' ?>" data-zip="<?= $isZip ? '1' : '0' ?>" data-mode="<?= $e($modeStr) ?>"
                  data-origin="<?= $e($searchMode ? $origin : $cur) ?>"
                  data-hidden="<?= $hidden ? '1' : '0' ?>"<?= $hidden ? ' hidden' : '' ?>>
                <?php if (!$searchMode): ?>
                <td class="col-check">
                  <input type="checkbox" class="fm-row fmgr-check" name="<?= $e($checkboxName) ?>" value="<?= $e($checkboxValue) ?>" aria-label="Select <?= $e($name) ?>">
                </td>
                <?php endif; ?>
                <td class="col-name">
                  <div class="fmgr-namewrap">
                    <i data-lucide="<?= $e($ico) ?>" class="fmgr-ico <?= $e($icoClass) ?>"></i>
                    <div class="fmgr-namemain">
                      <?php if ($trashMode): ?>
                        <span class="fmgr-name"><?= $e($name) ?></span>
                      <?php else: ?>
                        <a class="fmgr-name" href="<?= $e($href) ?>" title="<?= $e($name) ?>"<?= ($editable || $htmlEdit) ? ' target="_blank" rel="noopener"' : '' ?>><?= $e($name) ?></a>
                      <?php endif; ?>
                      <?php if (($trashMode || $searchMode) && $origin !== ''): ?>
                        <span class="fmgr-origin" title="<?= $e($origin) ?>"><?= $trashMode ? 'from' : 'in' ?> /<?= $e($origin) ?></span>
                      <?php endif; ?>
                    </div>
                  </div>
                </td>
                <td class="col-size"><?= $e($fmtSize($size)) ?></td>
                <td class="col-date"<?= $dateTitle !== '' ? ' title="' . $e($dateTitle) . '"' : '' ?>><?= $e($fmtDate($mtime)) ?></td>
                <td class="col-type" title="<?= $e($type) ?>"><?= $e($type) ?></td>
                <td class="col-perm"><?= $e($modeStr) ?></td>
              </tr>
              <?php
          };
          ?>

          <?php if ($isTrash): ?>
            <table class="fmgr-table">
              <thead><tr><th class="col-check"><input type="checkbox" class="fmgr-checkall" data-fm-check-all aria-label="Select all"></th><th class="col-name">Name</th><th class="col-size">Size</th><th class="col-date">Last Modified</th><th class="col-type">Type</th><th class="col-perm">Permissions</th></tr></thead>
              <tbody data-fm-rows>
                <?php if ($trashItems === []): ?>
                  <tr><td colspan="6" class="fmgr-empty">Trash is empty.</td></tr>
                <?php else: ?>
                  <?php foreach ($trashItems as $it) { $drawRow($it); } ?>
                <?php endif; ?>
              </tbody>
            </table>
          <?php elseif ($isSearch): ?>
            <table class="fmgr-table">
              <thead><tr><th class="col-name">Name</th><th class="col-size">Size</th><th class="col-date">Last Modified</th><th class="col-type">Type</th><th class="col-perm">Permissions</th></tr></thead>
              <tbody data-fm-rows>
                <?php $items = (array)($searchRes['items'] ?? []); ?>
                <?php if ($searchQ === '' || $items === []): ?>
                  <tr><td colspan="5" class="fmgr-empty"><?= $searchQ === '' ? 'Enter a search term above.' : 'No files or folders matched your search.' ?></td></tr>
                <?php else: ?>
                  <?php foreach ($items as $it) { $drawRow($it); } ?>
                <?php endif; ?>
              </tbody>
            </table>
          <?php else: ?>
            <table class="fmgr-table">
              <thead><tr><th class="col-check"><input type="checkbox" class="fmgr-checkall" data-fm-check-all aria-label="Select all"></th><th class="col-name">Name</th><th class="col-size">Size</th><th class="col-date">Last Modified</th><th class="col-type">Type</th><th class="col-perm">Permissions</th></tr></thead>
              <tbody data-fm-rows>
                <?php if ($dirs === [] && $files === []): ?>
                  <tr><td colspan="6" class="fmgr-empty">This folder is empty.</td></tr>
                <?php else: ?>
                  <?php foreach ($dirs as $d) { $drawRow($d); } ?>
                  <?php foreach ($files as $f) { $drawRow($f); } ?>
                <?php endif; ?>
              </tbody>
            </table>
          <?php endif; ?>
          <?php endif; ?>
          </div>
        </section>
      </div>
    </div>

    <!-- ============================ full-page code editor (when ?edit=) ============================ -->
    <?php if (is_array($edit)):
        $editName = (string)$edit['name'];
        $editBody = (string)$edit['body'];
        $editExt  = strtolower((string)pathinfo($editName, PATHINFO_EXTENSION));
        $editModeKeys = [
            'php' => 'php', 'phtml' => 'php', 'php3' => 'php', 'php4' => 'php', 'php5' => 'php',
            'php7' => 'php', 'php8' => 'php', 'phps' => 'php',
            'html' => 'html', 'htm' => 'html', 'xhtml' => 'html',
            'css' => 'css',
            'js' => 'javascript', 'mjs' => 'javascript', 'jsx' => 'javascript',
            'ts' => 'javascript', 'tsx' => 'javascript', 'json' => 'javascript',
            'sql' => 'sql',
            'xml' => 'xml', 'svg' => 'xml', 'xsd' => 'xml', 'rss' => 'xml',
        ];
        $editMode  = $editModeKeys[$editExt] ?? 'plain';
        $editPath  = '/' . ($cur !== '' ? $cur . '/' : '') . $editName;
        $editClose = '/files' . ($cur !== '' ? '?path=' . $q($cur) : '');
        $assetV    = (string)($__v ?? '1');
    ?>
      <div class="fp-fm-editor-overlay" id="fm-editor" data-mode="<?= $e($editMode) ?>">
        <section class="fp-fm-editor" role="dialog" aria-modal="true" aria-label="Editing <?= $e($editName) ?>">
          <form method="post" action="/files/save" id="fm-editor-form">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="path" value="<?= $e($cur) ?>">
            <input type="hidden" name="name" value="<?= $e($editName) ?>">
            <input type="hidden" name="encoding" id="fm-editor-encoding-input" value="utf-8">

            <!-- cPanel-style dark top bar -->
            <div class="fp-fm-editor-head fp-fm-ed-top">
              <span class="fp-fm-editor-name" hidden><?= $e($editName) ?></span>
              <label class="fp-fm-ed-editing" for="fp-fm-ed-path">Editing:</label>
              <input id="fp-fm-ed-path" class="fp-fm-ed-path" type="text" value="<?= $e($editPath) ?>" readonly title="<?= $e($editPath) ?>">
              <label class="fp-fm-ed-lbl" for="fm-ed-encoding">Encoding:</label>
              <select id="fm-ed-encoding" class="fp-fm-ed-select fp-fm-ed-encoding" aria-label="Encoding">
                <option value="utf-8">utf-8</option>
                <option value="iso-8859-1">iso-8859-1</option>
                <option value="windows-1252">windows-1252</option>
              </select>
              <button type="button" class="fp-fm-ed-btn" id="fm-ed-reopen">Re-open</button>
              <span class="fp-fm-ed-spacer"></span>
              <button type="button" class="fp-fm-ed-btn" id="fm-ed-legacy" aria-pressed="false">Use legacy editor</button>
              <button type="submit" class="fp-fm-ed-btn is-primary" id="fm-ed-save">Save Changes</button>
              <a class="fp-fm-ed-btn" href="<?= $e($editClose) ?>">Close</a>
            </div>

            <!-- white toolbar row -->
            <div class="fp-fm-ed-toolbar">
              <button type="button" class="fp-fm-ed-shortcutlink" id="fm-ed-shortcuts-btn"><i data-lucide="external-link"></i><span>Keyboard shortcuts</span></button>
              <span class="fp-fm-ed-spacer"></span>
              <div class="fp-fm-ed-tools" role="toolbar" aria-label="Editor tools">
                <button type="button" class="fp-fm-ed-tool" id="fm-ed-find-btn" title="Search (Ctrl/Cmd+F)" aria-label="Search"><i data-lucide="search"></i></button>
                <button type="button" class="fp-fm-ed-tool" id="fm-ed-goto-btn" title="Go to line (Ctrl/Cmd+G)" aria-label="Go to line"><i data-lucide="terminal"></i></button>
                <span class="fp-fm-ed-vsep"></span>
                <button type="button" class="fp-fm-ed-tool" id="fm-ed-undo-btn" title="Undo (Ctrl/Cmd+Z)" aria-label="Undo"><i data-lucide="undo-2"></i></button>
                <button type="button" class="fp-fm-ed-tool" id="fm-ed-redo-btn" title="Redo (Ctrl/Cmd+Y)" aria-label="Redo"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 14 5-5-5-5"/><path d="M20 9H9.5A5.5 5.5 0 0 0 4 14.5A5.5 5.5 0 0 0 9.5 20H13"/></svg></button>
                <button type="button" class="fp-fm-ed-tool is-on" id="fm-ed-wrap-btn" title="Toggle word wrap" aria-label="Toggle word wrap" aria-pressed="true"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="3" x2="21" y1="6" y2="6"/><path d="M3 12h15a3 3 0 1 1 0 6h-4"/><polyline points="16 16 14 18 16 20"/><line x1="3" x2="10" y1="18" y2="18"/></svg></button>
                <select id="fm-ed-fontsize" class="fp-fm-ed-smallselect" title="Font size" aria-label="Font size">
                  <option>11px</option><option>12px</option><option selected>13px</option><option>14px</option><option>16px</option><option>18px</option><option>20px</option>
                </select>
                <select id="fm-ed-mode" class="fp-fm-ed-smallselect fp-fm-ed-modeselect" title="Syntax highlighting mode" aria-label="Syntax highlighting mode">
                  <option value="php">PHP</option>
                  <option value="html">HTML</option>
                  <option value="css">CSS</option>
                  <option value="javascript">JavaScript</option>
                  <option value="sql">SQL</option>
                  <option value="xml">XML</option>
                  <option value="plain">Plain Text</option>
                </select>
              </div>
            </div>

            <div class="fp-fm-ed-body">
              <textarea id="fm-editor-source" name="body" spellcheck="false" autocomplete="off" autocapitalize="off" wrap="off"><?= $e($editBody) ?></textarea>
              <div class="fp-fm-ed-find" id="fm-ed-find" hidden>
                <input id="fm-ed-find-q" type="text" placeholder="Find in file" autocomplete="off" spellcheck="false" aria-label="Find in file">
                <span id="fm-ed-find-count" class="fp-fm-ed-find-count">0/0</span>
                <button type="button" class="fp-fm-ed-tool" id="fm-ed-find-prev" title="Previous match" aria-label="Previous match">↑</button>
                <button type="button" class="fp-fm-ed-tool" id="fm-ed-find-next" title="Next match" aria-label="Next match">↓</button>
                <button type="button" class="fp-fm-ed-tool" id="fm-ed-find-close" title="Close search" aria-label="Close search">×</button>
              </div>
            </div>
          </form>
        </section>
      </div>

      <div class="fp-fm-ed-shorts" id="fm-ed-shorts" hidden role="dialog" aria-modal="true" aria-labelledby="fm-ed-shorts-title">
        <div class="fp-fm-ed-shorts-box">
          <div class="fp-fm-ed-shorts-head">
            <h2 id="fm-ed-shorts-title">Keyboard shortcuts</h2>
            <button type="button" class="fp-fm-ed-tool" id="fm-ed-shorts-close" aria-label="Close">×</button>
          </div>
          <table class="fp-fm-ed-shorts-table">
            <tbody>
              <tr><td>Save changes</td><td><kbd>Ctrl</kbd> / <kbd>⌘</kbd> + <kbd>S</kbd></td></tr>
              <tr><td>Find in file</td><td><kbd>Ctrl</kbd> / <kbd>⌘</kbd> + <kbd>F</kbd></td></tr>
              <tr><td>Next / previous match</td><td><kbd>Enter</kbd> / <kbd>Shift</kbd> + <kbd>Enter</kbd></td></tr>
              <tr><td>Go to line</td><td><kbd>Ctrl</kbd> / <kbd>⌘</kbd> + <kbd>G</kbd></td></tr>
              <tr><td>Undo / redo</td><td><kbd>Ctrl</kbd>/<kbd>⌘</kbd> + <kbd>Z</kbd> / <kbd>Y</kbd></td></tr>
              <tr><td>Indent with spaces</td><td><kbd>Tab</kbd></td></tr>
              <tr><td>Close search / dialogs</td><td><kbd>Esc</kbd></td></tr>
            </tbody>
          </table>
        </div>
      </div>

      <!-- CodeMirror 5 (MIT, https://codemirror.net) - vendored locally, no CDN -->
      <script src="/assets/vendor/codemirror/codemirror.min.js?v=<?= $e($assetV) ?>"></script>
      <script src="/assets/vendor/codemirror/mode/xml/xml.min.js?v=<?= $e($assetV) ?>"></script>
      <script src="/assets/vendor/codemirror/mode/javascript/javascript.min.js?v=<?= $e($assetV) ?>"></script>
      <script src="/assets/vendor/codemirror/mode/css/css.min.js?v=<?= $e($assetV) ?>"></script>
      <script src="/assets/vendor/codemirror/mode/htmlmixed/htmlmixed.min.js?v=<?= $e($assetV) ?>"></script>
      <script src="/assets/vendor/codemirror/mode/clike/clike.min.js?v=<?= $e($assetV) ?>"></script>
      <script src="/assets/vendor/codemirror/mode/php/php.min.js?v=<?= $e($assetV) ?>"></script>
      <script src="/assets/vendor/codemirror/mode/sql/sql.min.js?v=<?= $e($assetV) ?>"></script>
      <script src="/assets/vendor/codemirror/addon/edit/matchbrackets.min.js?v=<?= $e($assetV) ?>"></script>
      <script src="/assets/vendor/codemirror/addon/edit/closebrackets.min.js?v=<?= $e($assetV) ?>"></script>
      <script src="/assets/js/file-editor.js?v=<?= $e($assetV) ?>"></script>
    <?php endif; ?>

    <!-- ============================ action modal ============================ -->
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

    <!-- ============================ settings modal ============================ -->
    <div id="fm-settings" class="fmgr-overlay" hidden>
      <div class="fp-modal-box" role="dialog" aria-modal="true" aria-labelledby="fm-settings-title">
        <div class="fp-modal-head">
          <h2 id="fm-settings-title">File Manager Settings</h2>
          <button type="button" class="fp-modal-x" data-settings-cancel aria-label="Close">×</button>
        </div>
        <div class="fp-modal-body">
          <label class="fmgr-check">
            <input type="checkbox" data-setting="showHidden">
            <span><b>Show hidden files</b><small>Show dotfiles such as .htaccess, .cache and .well-known in the list.</small></span>
          </label>
          <label class="fmgr-check">
            <input type="checkbox" data-setting="confirmDelete">
            <span><b>Confirm before delete</b><small>Ask for confirmation before moving the selected items to Trash.</small></span>
          </label>
        </div>
        <div class="fp-modal-foot">
          <button type="button" class="btn-primary" data-settings-cancel>Close</button>
        </div>
      </div>
    </div>

    <!-- ============================ hidden forms ============================ -->
    <form method="post" action="/files/upload" enctype="multipart/form-data" id="fm-upload" hidden>
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <input type="hidden" name="path" value="<?= $e($isSearch ? $searchBase : ($isTrash ? '' : $cur)) ?>">
      <input type="file" name="files[]" multiple id="fm-upload-input">
    </form>

    <form id="fm-direct" method="post" hidden>
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <input type="hidden" name="path" value="<?= $e($isSearch ? $searchBase : ($isTrash ? '' : $cur)) ?>">
      <div id="fm-direct-fields"></div>
    </form>

    <div id="fm-ctx" class="fmgr-ctx" hidden role="menu" aria-label="File actions"></div>
  </div>
</main>

<script>
(function () {
  var root     = document.getElementById('fmgr');
  if (!root) { return; }
  var mode      = root.getAttribute('data-mode') || 'browse';
  var isTrash   = mode === 'trash';
  var isSearch  = mode === 'search';
  var selectable= root.getAttribute('data-selectable') === '1';
  var curPath   = root.getAttribute('data-path') || '';
  var stateUrl  = root.getAttribute('data-state-url') || '/files';
  var csrf      = <?= json_encode((string)$csrf) ?>;

  // Canonical URL after POST actions so Reload/Back/Forward work.
  try {
    if (location.pathname + location.search !== stateUrl && /^\/files(\/|$)/.test(location.pathname)) {
      history.replaceState(null, '', stateUrl);
    }
  } catch (err) {}

  var rows = [].slice.call(document.querySelectorAll('tr.fmgr-row'));
  var boxes = rows.map(function (tr) { return tr.querySelector('.fm-row'); });
  var checkAll = root.querySelector('[data-fm-check-all]');
  var ctx = document.getElementById('fm-ctx');
  var lastIndex = -1;

  // ---------------------------------------------------------- settings
  var SETTINGS_KEY = 'fpanel.fm.settings';
  var settings = { showHidden: false, confirmDelete: true };
  try {
    var saved = JSON.parse(localStorage.getItem(SETTINGS_KEY) || '{}');
    if (saved && typeof saved === 'object') {
      if (typeof saved.showHidden === 'boolean') { settings.showHidden = saved.showHidden; }
      if (typeof saved.confirmDelete === 'boolean') { settings.confirmDelete = saved.confirmDelete; }
    }
  } catch (err) {}
  function saveSettings() {
    try { localStorage.setItem(SETTINGS_KEY, JSON.stringify(settings)); } catch (err) {}
  }
  function applyHidden() {
    rows.forEach(function (tr) {
      if (tr.getAttribute('data-hidden') !== '1') { return; }
      tr.hidden = !settings.showHidden;
      if (tr.hidden) {
        var cb = tr.querySelector('.fm-row');
        if (cb) { cb.checked = false; }
        tr.classList.remove('is-selected');
      }
    });
  }
  var settingsModal = document.getElementById('fm-settings');
  function openSettings() {
    if (!settingsModal) { return; }
    settingsModal.querySelectorAll('[data-setting]').forEach(function (inp) {
      var k = inp.getAttribute('data-setting');
      inp.checked = !!settings[k];
    });
    settingsModal.hidden = false;
  }
  function closeSettings() { if (settingsModal) { settingsModal.hidden = true; } }
  if (settingsModal) {
    settingsModal.addEventListener('click', function (ev) {
      if (ev.target === settingsModal) { closeSettings(); }
      if (ev.target.closest && ev.target.closest('[data-settings-cancel]')) { closeSettings(); }
    });
    settingsModal.querySelectorAll('[data-setting]').forEach(function (inp) {
      inp.addEventListener('change', function () {
        settings[inp.getAttribute('data-setting')] = inp.checked;
        saveSettings();
        applyHidden();
        update();
      });
    });
  }
  var settingsBtn = document.querySelector('[data-fm-settings]');
  if (settingsBtn) { settingsBtn.addEventListener('click', openSettings); }

  // ---------------------------------------------------------- selection
  function selectedRows() {
    return rows.filter(function (tr, i) {
      return boxes[i] && boxes[i].checked && !tr.hidden;
    });
  }
  function rowValue(tr) {
    var cb = tr.querySelector('.fm-row');
    return cb ? cb.value : (tr.getAttribute('data-name') || '');
  }
  function rowLabel(tr) {
    return tr.getAttribute('data-name') || rowValue(tr);
  }
  function syncRow(tr) {
    var cb = tr.querySelector('.fm-row');
    tr.classList.toggle('is-selected', !!(cb && cb.checked));
  }
  function toolBtn(kind) {
    return root.querySelector('.fmgr-tool[data-fm="' + kind + '"]');
  }
  function setTool(kind, enabled) {
    var b = toolBtn(kind);
    if (b) { b.disabled = !enabled; }
  }
  function update() {
    var sel = selectedRows();
    var n = sel.length;
    var one = n === 1 ? sel[0] : null;
    var isDir = one ? one.getAttribute('data-dir') === '1' : false;
    var editable = one ? one.getAttribute('data-editable') === '1' : false;
    var htmlEdit = one ? one.getAttribute('data-html') === '1' : false;
    var zip = one ? one.getAttribute('data-zip') === '1' : false;
    var browse = !isTrash && !isSearch;

    setTool('newfile', browse);
    setTool('mkdir', browse);
    setTool('upload', browse);
    setTool('copy', browse && n === 1);
    setTool('move', browse && n === 1);
    setTool('download', browse && n === 1 && !isDir);
    setTool('delete', !isSearch && n >= 1);
    setTool('restore', isTrash && n >= 1);
    setTool('rename', browse && n === 1);
    setTool('edit', browse && n === 1 && editable);
    setTool('html', browse && n === 1 && htmlEdit);
    setTool('chmod', browse && n === 1);
    setTool('view', browse && n === 1 && !isDir);
    setTool('extract', browse && n === 1 && zip);
    setTool('compress', browse && n === 1);

    if (checkAll) {
      var vis = 0, on = 0;
      rows.forEach(function (tr, i) {
        if (!boxes[i] || tr.hidden) { return; }
        vis++;
        if (boxes[i].checked) { on++; }
      });
      checkAll.checked = vis > 0 && on === vis;
      checkAll.indeterminate = on > 0 && on < vis;
      checkAll.disabled = vis === 0;
    }
  }

  function selectOnly(tr) {
    rows.forEach(function (r, i) {
      if (!boxes[i]) { return; }
      boxes[i].checked = (r === tr);
      syncRow(r);
    });
  }
  function selectRange(from, to, keep) {
    var lo = Math.min(from, to), hi = Math.max(from, to);
    rows.forEach(function (r, i) {
      if (!boxes[i]) { return; }
      if (!keep) { boxes[i].checked = false; }
      if (i >= lo && i <= hi && !r.hidden) { boxes[i].checked = true; }
      syncRow(r);
    });
  }

  if (selectable) {
    rows.forEach(function (tr, i) {
      var cb = boxes[i];
      if (cb) {
        cb.addEventListener('change', function () {
          syncRow(tr);
          lastIndex = i;
          update();
        });
      }
    });
    if (checkAll) {
      checkAll.addEventListener('change', function () {
        rows.forEach(function (tr, i) {
          if (!boxes[i] || tr.hidden) { return; }
          boxes[i].checked = checkAll.checked;
          syncRow(tr);
        });
        lastIndex = -1;
        update();
      });
    }

    var tbody = root.querySelector('[data-fm-rows]');
    if (tbody) {
      tbody.addEventListener('click', function (ev) {
        if (ev.target.closest('input')) { return; } // the checkbox handles its own toggle
        var tr = ev.target.closest('tr.fmgr-row');
        if (!tr) { return; }
        var i = rows.indexOf(tr);
        if (i < 0) { return; }
        var a = ev.target.closest('a');
        if (ev.detail === 0) { return; } // keyboard Enter opens the link
        if (ev.detail > 1) { return; }   // second click: handled by dblclick
        if (a) { ev.preventDefault(); }
        if (ev.shiftKey && lastIndex >= 0) {
          selectRange(lastIndex, i, ev.ctrlKey || ev.metaKey);
        } else if (ev.ctrlKey || ev.metaKey) {
          if (boxes[i]) { boxes[i].checked = !boxes[i].checked; }
          syncRow(tr);
        } else {
          // Plain click selects exactly this row. The old toggle-only handler
          // left earlier rows selected, so clicking around looked like select all.
          selectOnly(tr);
        }
        lastIndex = i;
        update();
      });
      tbody.addEventListener('dblclick', function (ev) {
        if (ev.target.closest('input, button')) { return; }
        var tr = ev.target.closest('tr.fmgr-row');
        if (!tr) { return; }
        var a = tr.querySelector('a.fmgr-name');
        if (a && a.href) {
          // Editable files open the code editor in a new tab (cPanel behaviour);
          // folders navigate in this tab.
          if (a.target === '_blank') { window.open(a.href, '_blank'); }
          else { window.location.href = a.href; }
        }
      });
    }

    root.querySelectorAll('[data-fm-select]').forEach(function (btn) {
      btn.addEventListener('click', function () {
        if (btn.disabled) { return; }
        var want = btn.getAttribute('data-fm-select') === 'all';
        rows.forEach(function (tr, i) {
          if (!boxes[i] || tr.hidden) { return; }
          boxes[i].checked = want;
          syncRow(tr);
        });
        lastIndex = -1;
        update();
      });
    });
  }

  // ---------------------------------------------------------- tree
  root.querySelectorAll('[data-tree-toggle]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var node = btn.closest('.fmgr-tnode');
      if (!node) { return; }
      var kids = null;
      for (var i = 0; i < node.children.length; i++) {
        if (node.children[i].classList.contains('fmgr-tkids')) { kids = node.children[i]; break; }
      }
      if (!kids) { return; }
      var collapse = !kids.hidden;
      kids.hidden = collapse;
      node.classList.toggle('is-open', !collapse);
      btn.textContent = collapse ? '+' : '−';
      btn.setAttribute('aria-expanded', collapse ? 'false' : 'true');
    });
  });
  var collapseAll = root.querySelector('[data-fm-collapse]');
  if (collapseAll) {
    collapseAll.addEventListener('click', function () {
      root.querySelectorAll('.fmgr-tnode').forEach(function (node) {
        var kids = null;
        for (var i = 0; i < node.children.length; i++) {
          if (node.children[i].classList.contains('fmgr-tkids')) { kids = node.children[i]; break; }
        }
        if (kids) { kids.hidden = true; }
        node.classList.remove('is-open');
        var b = node.querySelector(':scope > .fmgr-trow > .fmgr-ttoggle');
        if (b && !b.classList.contains('is-empty')) {
          b.textContent = '+';
          b.setAttribute('aria-expanded', 'false');
        }
      });
    });
  }

  // ---------------------------------------------------------- modal
  var modal  = document.getElementById('fm-modal');
  var form   = document.getElementById('fm-form');
  var fields = document.getElementById('fm-fields');
  var title  = document.getElementById('fm-modal-title');
  var submit = document.getElementById('fm-submit');
  var upload = document.getElementById('fm-upload-input');
  var direct = document.getElementById('fm-direct');
  var directFields = document.getElementById('fm-direct-fields');

  function esc(v) {
    return String(v == null ? '' : v)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }
  function field(f) {
    var html = '<label class="fp-modal-field"><span>' + esc(f.label) + '</span>';
    if (f.type === 'select') {
      html += '<select name="' + esc(f.name) + '" class="input">' + (f.options || []).map(function (o) {
        return '<option value="' + esc(o) + '">' + esc(o) + '</option>';
      }).join('') + '</select>';
    } else {
      html += '<input name="' + esc(f.name) + '" class="input font-mono" value="' + esc(f.value || '') + '" placeholder="' + esc(f.placeholder || '') + '">';
    }
    return html + '</label>';
  }
  function openModal(o) {
    if (!modal) { return; }
    title.textContent = o.title || 'Action';
    submit.textContent = o.submit || 'OK';
    submit.hidden = !!o.noSubmit;
    form.setAttribute('action', o.action || '/files');
    var html = o.note ? '<p class="fp-modal-note">' + o.note + '</p>' : '';
    (o.fields || []).forEach(function (f) { html += field(f); });
    if (o.html) { html += o.html; }
    (o.hidden || []).forEach(function (h) {
      html += '<input type="hidden" name="' + esc(h[0]) + '" value="' + esc(h[1]) + '">';
    });
    fields.innerHTML = html;
    modal.hidden = false;
    var first = fields.querySelector('input:not([type=hidden]):not([readonly]),select');
    if (first) { try { first.focus(); } catch (err) {} }
  }
  function closeModal() {
    if (!modal) { return; }
    modal.hidden = true;
    fields.innerHTML = '';
  }
  if (modal) {
    modal.querySelectorAll('[data-cancel]').forEach(function (b) { b.addEventListener('click', closeModal); });
    modal.addEventListener('click', function (ev) { if (ev.target === modal) { closeModal(); } });
  }
  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape') {
      closeModal();
      closeSettings();
    }
  });

  function permGrid(modeStr) {
    var m = String(modeStr || '0644').replace(/[^0-7]/g, '').replace(/^0+/, '');
    if (m === '') { m = '644'; }
    while (m.length < 3) { m = '0' + m; }
    m = m.slice(-3);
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
    h += '<label class="fp-modal-field"><span>Numeric value</span><input name="mode" class="input font-mono" value="0' + m + '" readonly></label>';
    return h;
  }
  function wirePermGrid() {
    var grid = fields.querySelector('.fp-perm-grid');
    if (!grid) { return; }
    var input = fields.querySelector('input[name=mode]');
    function calc() {
      var trs = grid.querySelectorAll('tbody tr');
      var out = '0';
      for (var c = 0; c < 3; c++) {
        var v = 0;
        trs.forEach(function (tr) {
          var box = tr.querySelectorAll('input[data-perm]')[c];
          if (box && box.checked) { v += parseInt(box.getAttribute('data-bit'), 10); }
        });
        out += v;
      }
      if (input) { input.value = out; }
    }
    grid.querySelectorAll('input[data-perm]').forEach(function (b) { b.addEventListener('change', calc); });
  }

  function submitDirect(action, fieldName, values) {
    if (!direct) { return; }
    direct.setAttribute('action', action);
    directFields.innerHTML = '';
    (values || []).forEach(function (v) {
      var inp = document.createElement('input');
      inp.type = 'hidden';
      inp.name = fieldName;
      inp.value = v;
      directFields.appendChild(inp);
    });
    direct.submit();
  }

  function one() {
    var sel = selectedRows();
    return sel.length === 1 ? sel[0] : null;
  }

  // ---------------------------------------------------------- toolbar actions
  function doAction(kind) {
      if (kind === 'upload') {
        if (upload) { upload.value = ''; upload.click(); }
        return;
      }
      if (kind === 'newfile') {
        openModal({ title: 'New File', action: '/files/newfile', submit: 'Create File',
          fields: [{ name: 'name', label: 'File name', placeholder: 'index.html' }] });
        return;
      }
      if (kind === 'mkdir') {
        openModal({ title: 'New Folder', action: '/files/mkdir', submit: 'Create Folder',
          fields: [{ name: 'name', label: 'Folder name', placeholder: 'assets' }] });
        return;
      }

      var sel = selectedRows();
      if (isTrash) {
        if (sel.length === 0) { return; }
        if (kind === 'restore') {
          var ids = sel.map(rowValue);
          var labels = sel.map(rowLabel);
          openModal({ title: 'Restore', action: '/files/trash/restore?view=trash', submit: 'Restore',
            note: 'Restore these item(s) to their original folder?<br><b>' + labels.map(esc).join('<br>') + '</b>',
            hidden: ids.map(function (id) { return ['ids[]', id]; }) });
          return;
        }
        if (kind === 'delete') {
          var ids2 = sel.map(rowValue);
          var labels2 = sel.map(rowLabel);
          if (!settings.confirmDelete) {
            submitDirect('/files/trash/delete?view=trash', 'ids[]', ids2);
            return;
          }
          openModal({ title: 'Delete Permanently', action: '/files/trash/delete?view=trash', submit: 'Delete Permanently',
            note: 'Permanently delete these Trash item(s)? This cannot be undone.<br><b>' + labels2.map(esc).join('<br>') + '</b>',
            hidden: ids2.map(function (id) { return ['ids[]', id]; }) });
          return;
        }
        return;
      }
      if (isSearch) { return; }

      if (kind === 'delete') {
        if (sel.length === 0) { return; }
        var names = sel.map(rowValue);
        var labels3 = sel.map(rowLabel);
        if (!settings.confirmDelete) {
          submitDirect('/files/delete', 'names[]', names);
          return;
        }
        openModal({ title: 'Delete', action: '/files/delete', submit: 'Move to Trash',
          note: 'Move these item(s) to Trash? You can restore them from View Trash.<br><b>' + labels3.map(esc).join('<br>') + '</b>',
          hidden: names.map(function (n) { return ['names[]', n]; }) });
        return;
      }

      var tr = one();
      if (!tr) { return; }
      var name = rowValue(tr);
      var isDir = tr.getAttribute('data-dir') === '1';
      var qp = '?path=' + encodeURIComponent(isSearch ? (root.getAttribute('data-path') || '') : curPath) + '&name=' + encodeURIComponent(name);

      if (kind === 'download') {
        window.location.href = '/files/download' + qp;
        return;
      }
      if (kind === 'view') {
        window.open('/files/view' + qp, '_blank');
        return;
      }
      if (kind === 'edit' || kind === 'html') {
        window.open('/files?path=' + encodeURIComponent(curPath) + '&edit=' + encodeURIComponent(name), '_blank');
        return;
      }
      if (kind === 'copy' || kind === 'move') {
        openModal({
          title: kind === 'copy' ? 'Copy' : 'Move',
          action: '/files/' + kind,
          submit: kind === 'copy' ? 'Copy' : 'Move',
          note: '<b>' + esc(name) + '</b>',
          hidden: [['name', name]],
          fields: [
            { name: 'to', label: 'Destination folder', value: '', placeholder: 'leave empty for this folder' },
            { name: 'newname', label: 'New name (optional)', value: '' }
          ]
        });
        return;
      }
      if (kind === 'rename') {
        openModal({ title: 'Rename', action: '/files/rename', submit: 'Rename',
          note: '<b>' + esc(name) + '</b>', hidden: [['from', name]],
          fields: [{ name: 'to', label: 'New name', value: name }] });
        return;
      }
      if (kind === 'chmod') {
        var initialMode = tr.getAttribute('data-mode') || '0644';
        openModal({ title: 'Change Permissions', action: '/files/chmod', submit: 'Change Permissions',
          note: '<b>' + esc(name) + '</b>', hidden: [['name', name]], fields: [],
          html: permGrid(initialMode) });
        wirePermGrid();
        return;
      }
      if (kind === 'compress') {
        openModal({ title: 'Compress', action: '/files/zip', submit: 'Compress',
          note: 'Create <b>' + esc(name) + '.zip</b> in this folder. The original is kept.',
          hidden: [['name', name]], fields: [] });
        return;
      }
      if (kind === 'extract') {
        openModal({ title: 'Extract', action: '/files/unzip', submit: 'Extract',
          note: '<b>' + esc(name) + '</b>', hidden: [['name', name]],
          fields: [{ name: 'to', label: 'Extract into new folder (optional)', value: '', placeholder: 'leave empty to extract here' }] });
        return;
      }
  }
  root.querySelectorAll('.fmgr-tool[data-fm]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (btn.disabled) { return; }
      doAction(btn.getAttribute('data-fm'));
    });
  });

  // ---------------------------------------------------------- right-click menu
  function closeCtx() { if (ctx) { ctx.hidden = true; } }
  function runCtxAction(act, tr) {
    var name = rowValue(tr);
    var folder = tr.getAttribute('data-origin') || curPath;
    var dir = tr.getAttribute('data-dir') === '1';
    if (act === 'open') {
      var a = tr.querySelector('a.fmgr-name');
      if (a && a.href) {
        if (a.target === '_blank') { window.open(a.href, '_blank'); }
        else { window.location.href = a.href; }
      }
      return;
    }
    if (act === 'download' && !dir) {
      window.location.href = '/files/download?path=' + encodeURIComponent(folder) + '&name=' + encodeURIComponent(name);
      return;
    }
    if (act === 'view' && !dir) {
      window.open('/files/view?path=' + encodeURIComponent(folder) + '&name=' + encodeURIComponent(name), '_blank');
      return;
    }
    if (act === 'edit' || act === 'html') {
      window.open('/files?path=' + encodeURIComponent(folder) + '&edit=' + encodeURIComponent(name), '_blank');
      return;
    }
    // Everything else reuses the toolbar handler so the same modal and
    // confirmation rules apply; the row is already selected by right-click.
    var map = { copy: 'copy', move: 'move', rename: 'rename', chmod: 'chmod',
                compress: 'compress', extract: 'extract', delete: 'delete',
                restore: 'restore', purge: 'delete' };
    var kind = map[act];
    if (!kind) { return; }
    var b = toolBtn(kind);
    if (b && !b.disabled) { b.click(); }
  }
  function openContext(tr, x, y) {
    if (!ctx) { return; }
    var i = rows.indexOf(tr);
    if (selectable && i >= 0 && boxes[i] && !boxes[i].checked) {
      selectOnly(tr);
      lastIndex = i;
      update();
    }
    var sel   = selectedRows();
    var one   = sel.length === 1 ? sel[0] : null;
    var name  = rowValue(tr);
    var isDir = tr.getAttribute('data-dir') === '1';
    var editable = tr.getAttribute('data-editable') === '1';
    var htmlEdit = tr.getAttribute('data-html') === '1';
    var zip   = tr.getAttribute('data-zip') === '1';
    var items = [];
    function add(act, label, icon) { items.push({ act: act, label: label, icon: icon }); }
    function sep() { items.push(null); }

    if (tr.querySelector('a.fmgr-name')) {
      add('open', isDir ? 'Open Folder' : 'Open', isDir ? 'folder-open' : 'file-text');
    }
    if (!isDir) {
      add('download', 'Download', 'download');
      add('view', 'View', 'eye');
    }
    if (editable) { add('edit', 'Edit', 'pencil'); }
    if (htmlEdit) { add('html', 'HTML Editor', 'code-xml'); }

    if (isTrash) {
      if (sel.length > 0) {
        sep();
        add('restore', sel.length > 1 ? 'Restore (' + sel.length + ')' : 'Restore', 'undo-2');
        add('purge', 'Delete Permanently', 'trash');
      }
    } else if (!isSearch) {
      if (one) {
        sep();
        add('copy', 'Copy', 'copy');
        add('move', 'Move', 'folder-symlink');
        add('rename', 'Rename', 'pencil');
        add('chmod', 'Permissions', 'lock-keyhole');
        add('compress', 'Compress', 'file-archive');
        if (zip) { add('extract', 'Extract', 'folder-input'); }
      }
      if (sel.length > 0) {
        sep();
        add('delete', sel.length > 1 ? 'Delete (' + sel.length + ')' : 'Delete', 'trash');
      }
    }
    if (items.length === 0) { return; }

    ctx.innerHTML = items.map(function (it) {
      if (!it) { return '<div class="fmgr-ctx-sep" role="separator"></div>'; }
      return '<button type="button" class="fmgr-ctx-item" role="menuitem" data-ctx-act="' + esc(it.act) + '">'
        + '<i data-lucide="' + esc(it.icon) + '"></i><span>' + esc(it.label) + '</span></button>';
    }).join('');
    ctx.setAttribute('data-row', String(i));
    ctx.style.left = '0px';
    ctx.style.top = '0px';
    ctx.hidden = false;
    var vw = document.documentElement.clientWidth || window.innerWidth || 0;
    var vh = document.documentElement.clientHeight || window.innerHeight || 0;
    var left = Math.max(4, Math.min(x, vw - ctx.offsetWidth - 4));
    var top  = Math.max(4, Math.min(y, vh - ctx.offsetHeight - 4));
    ctx.style.left = left + 'px';
    ctx.style.top  = top + 'px';
    if (window.fpanelIcons && window.fpanelIcons.createIcons) {
      try { window.fpanelIcons.createIcons(ctx); } catch (err) {}
    }
  }
  if (ctx) {
    ctx.addEventListener('contextmenu', function (ev) { ev.preventDefault(); });
    ctx.addEventListener('click', function (ev) {
      var item = ev.target.closest('[data-ctx-act]');
      if (!item) { return; }
      var act = item.getAttribute('data-ctx-act');
      var idxRow = parseInt(ctx.getAttribute('data-row') || '-1', 10);
      var tr = rows[idxRow] || null;
      closeCtx();
      if (tr) { runCtxAction(act, tr); }
    });
    document.addEventListener('mousedown', function (ev) {
      if (!ctx.hidden && !ctx.contains(ev.target)) { closeCtx(); }
    }, true);
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape') { closeCtx(); }
    });
    window.addEventListener('scroll', closeCtx, true);
    window.addEventListener('resize', closeCtx);
  }
  var ctxBody = root.querySelector('[data-fm-rows]');
  if (ctxBody) {
    ctxBody.addEventListener('contextmenu', function (ev) {
      var tr = ev.target.closest('tr.fmgr-row');
      if (!tr) { return; }
      ev.preventDefault();
      openContext(tr, ev.clientX, ev.clientY);
    });
  }

  if (upload) {
    upload.addEventListener('change', function () {
      if (this.files && this.files.length && this.form) { this.form.submit(); }
    });
  }

  // ---------------------------------------------------------- Back / Forward trail
  // Browser history is unreliable here because POST actions render their result
  // at the POST URL; a sessionStorage trail keyed by canonical state URLs gives
  // the in-page Back / Forward buttons deterministic behaviour.
  var TRAIL_KEY = 'fpanel.fm.trail';
  var IDX_KEY   = 'fpanel.fm.idx';
  var trail = [];
  var idx = 0;
  try {
    var storedTrail = JSON.parse(sessionStorage.getItem(TRAIL_KEY) || '[]');
    var storedIdx   = parseInt(sessionStorage.getItem(IDX_KEY) || '-1', 10);
    if (Array.isArray(storedTrail)) {
      trail = storedTrail.filter(function (u) {
        return typeof u === 'string' && u.indexOf('/files') === 0;
      });
      idx = isNaN(storedIdx) ? trail.length - 1 : storedIdx;
    }
  } catch (err) { trail = []; idx = 0; }
  if (trail.length === 0 || idx < 0 || idx >= trail.length) {
    trail = [stateUrl];
    idx = 0;
  }
  var pending = '';
  try {
    pending = sessionStorage.getItem('fpanel.fm.pending') || '';
    sessionStorage.removeItem('fpanel.fm.pending');
  } catch (err) {}
  if ((pending === 'back' || pending === 'forward') && trail[idx] === stateUrl) {
    // The Back/Forward button already moved idx to the target entry.
  } else if (trail[idx] === stateUrl) {
    // Reload, or a POST action whose URL was canonicalised: stay on this entry.
  } else if (pending === 'back' || pending === 'forward') {
    var found = trail.indexOf(stateUrl);
    if (found === -1) { trail = [stateUrl]; idx = 0; } else { idx = found; }
  } else {
    // A normal navigation (folder link, Home, search, ...) drops forward
    // entries and appends the new page.
    trail = trail.slice(0, idx + 1);
    if (trail[trail.length - 1] !== stateUrl) { trail.push(stateUrl); }
    idx = trail.length - 1;
  }
  if (trail.length > 80) {
    var drop = trail.length - 80;
    trail = trail.slice(drop);
    idx = Math.max(0, idx - drop);
  }
  try {
    sessionStorage.setItem(TRAIL_KEY, JSON.stringify(trail));
    sessionStorage.setItem(IDX_KEY, String(idx));
  } catch (err) {}
  var backBtn = root.querySelector('[data-fm-nav="back"]');
  var fwdBtn  = root.querySelector('[data-fm-nav="forward"]');
  if (backBtn) { backBtn.disabled = idx <= 0; }
  if (fwdBtn)  { fwdBtn.disabled = idx >= trail.length - 1; }
  function goTo(nextIdx) {
    if (nextIdx < 0 || nextIdx >= trail.length) { return; }
    try {
      sessionStorage.setItem(IDX_KEY, String(nextIdx));
      sessionStorage.setItem('fpanel.fm.pending', nextIdx < idx ? 'back' : 'forward');
    } catch (err) {}
    window.location.href = trail[nextIdx];
  }
  if (backBtn) { backBtn.addEventListener('click', function () { if (!backBtn.disabled) { goTo(idx - 1); } }); }
  if (fwdBtn)  { fwdBtn.addEventListener('click', function () { if (!fwdBtn.disabled) { goTo(idx + 1); } }); }

  // init
  applyHidden();
  rows.forEach(syncRow);
  update();
})();
</script>
</body>
</html>
