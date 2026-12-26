<?php
/**
 * Disk Usage — how much space each folder/document root uses.
 *
 * @var array $me, array $s, string $csrf
 * @var array $usage  DiskUsage::breakdown()
 * @var array $domains  domains belonging to the user
 */
use Fpanel\Service\FileManager;

$e  = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$sz = static fn (int $b): string => FileManager::humanSize($b);
$total = (int)($usage['total'] ?? 0);
$dirs  = (array)($usage['dirs'] ?? []);
$max   = 0;
foreach ($dirs as $d) { $max = max($max, (int)$d['bytes']); }
$pct = static function (int $bytes) use ($max): int {
    return $max > 0 ? (int)round($bytes / $max * 100) : 0;
};
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">

    <div class="fp-fm-top">
      <h1 class="fp-fm-title">Disk Usage</h1>
      <span class="fp-du-total"><?= $e($sz($total)) ?> used</span>
      <a href="/disk-usage" class="fp-fm-btn ml-auto"><i data-lucide="refresh-cw" class="h-4 w-4"></i><span>Reload</span></a>
      <a href="/files" target="_blank" rel="noopener" class="fp-fm-btn"><i data-lucide="folder-open" class="h-4 w-4"></i><span>File Manager</span></a>
    </div>
    <nav class="fp-fm-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><span class="is-current">Disk Usage</span>
    </nav>

    <?php if (!empty($usage['capped'])): ?>
      <p class="fp-fm-alert">The scan stopped after <?= (int)\Fpanel\Service\DiskUsage::MAX_ENTRIES ?> entries to keep the panel fast; sizes may be partial.</p>
    <?php endif; ?>

    <section class="fp-fm-pane">
      <table class="fp-fm-table">
        <thead>
          <tr>
            <th>Folder</th>
            <th class="c-size">Size</th>
            <th>Share</th>
            <th class="c-size">Files</th>
            <th class="c-act"></th>
          </tr>
        </thead>
        <tbody>
          <?php if ($dirs === []): ?>
            <tr><td colspan="5" class="is-empty">No folders yet.</td></tr>
          <?php endif; ?>
          <?php foreach ($dirs as $d):
            $bytes = (int)$d['bytes']; $p = $pct($bytes); ?>
            <tr class="fm-item">
              <td class="c-name">
                <i data-lucide="folder" class="fp-fm-icon is-folder"></i>
                <a href="/files?path=<?= rawurlencode((string)$d['path']) ?>" target="_blank" rel="noopener"><?= $e((string)$d['name']) ?></a>
              </td>
              <td class="c-size"><?= $e($sz($bytes)) ?></td>
              <td>
                <div class="fp-du-bar"><span style="width: <?= $p ?>%"></span></div>
              </td>
              <td class="c-size"><?= (int)$d['files'] ?></td>
              <td class="c-act">
                <a href="/files?path=<?= rawurlencode((string)$d['path']) ?>" target="_blank" rel="noopener" class="fp-fm-dots" title="Open">›</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>

    <?php if ($domains !== []): ?>
      <section class="fp-fm-pane">
        <div class="fp-fm-toolbar"><b class="fp-tb">Document roots</b></div>
        <table class="fp-fm-table">
          <thead>
            <tr><th>Domain</th><th>Document root</th><th class="c-size">Files</th></tr>
          </thead>
          <tbody>
            <?php foreach ($domains as $d): ?>
              <tr class="fm-item">
                <td class="c-name"><i data-lucide="globe" class="fp-fm-icon"></i><?= $e((string)$d['name']) ?></td>
                <td class="fp-dim fp-mono"><?= $e((string)$d['docroot']) ?></td>
                <td class="c-size">—</td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </section>
    <?php endif; ?>

  </div>
</main>
</body>
