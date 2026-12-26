<?php
/**
 * Files › Disk Usage (cPanel-style summary + expandable directory tree).
 *
 * @var array  $me, string $csrf
 * @var array  $usage   DiskUsage::breakdown()
 * @var array  $domains
 * @var string $sort    name|usage
 * @var int    $quotaMb package disk quota in MB (0 = unlimited)
 * @var string|null $error, string|null $ok
 */
use Fpanel\Service\DiskUsage;

$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$sz = static fn (int $b): string => \Fpanel\Service\FileManager::humanSize($b);
$mb = static fn (int $b): string => number_format($b / 1048576, 2);
$sort = ($sort ?? 'name') === 'usage' ? 'usage' : 'name';
$dirs = (array)($usage['dirs'] ?? []);
$total = (int)($usage['total'] ?? 0);
$loose = (int)($usage['loose_bytes'] ?? 0);
$hidden = (int)($usage['hidden_bytes'] ?? 0);
if ($sort === 'usage') {
    usort($dirs, static fn (array $a, array $b): int => [(int)$b['bytes'], strtolower((string)$a['name'])] <=> [(int)$a['bytes'], strtolower((string)$b['name'])]);
} else {
    usort($dirs, static fn (array $a, array $b): int => strcasecmp((string)$a['name'], (string)$b['name']));
}
$max = max([$loose, $hidden] + array_map(static fn (array $d): int => (int)$d['bytes'], $dirs));
if ($max < 1) {
    $max = 1;
}
$quotaMb = (int)($quotaMb ?? 0);
$pct = static fn (int $b): string => number_format(max(0, min(100, $b / $max * 100)), 2);
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/files-overview">Files</a>
      <span>›</span><span class="is-current">Disk Usage</span>
    </nav>

    <h1 class="fpcp-h1">Disk Usage</h1>
    <p class="fpcp-intro">
      Monitor your account's available space with the Disk Usage feature. All presented figures are relative to the
      largest directory. Use the <a href="/files" target="_blank" rel="noopener">File Manager</a> to see usage data for
      individual files and the <a href="/databases">Manage My Databases</a> and
      <a href="/postgres">PostgreSQL</a> features to see data for individual databases. For more information, read our
      <a href="/documentation">documentation</a>.
    </p>

    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="fpcp-alert is-ok" role="status"><?= $e($ok) ?></div><?php endif; ?>

    <?php if (!empty($usage['capped'])): ?>
      <div class="fpcp-alert is-warn">The scan stopped after <?= (int)DiskUsage::MAX_ENTRIES ?> entries to keep the panel fast; sizes may be partial.</div>
    <?php endif; ?>

    <table class="fpcp-table fpcp-du-summary">
      <thead>
        <tr>
          <th>Location</th>
          <th class="fpcp-num">Size<br>(MB)</th>
          <th class="fpcp-du-barcol">Disk Usage</th>
        </tr>
      </thead>
      <tbody>
        <tr>
          <td>Files in home directory.</td>
          <td class="fpcp-num"><?= $e($mb($loose)) ?> MB</td>
          <td><div class="fpcp-bar"><span style="width:<?= $pct($loose) ?>%"></span></div></td>
        </tr>
        <tr>
          <td>Files in hidden subdirectories.</td>
          <td class="fpcp-num"><?= $e($mb($hidden)) ?> MB</td>
          <td><div class="fpcp-bar"><span style="width:<?= $pct($hidden) ?>%"></span></div></td>
        </tr>
        <?php foreach ($dirs as $d):
          $bytes = (int)$d['bytes']; ?>
        <tr>
          <td>
            <a href="/files?path=<?= rawurlencode((string)$d['path']) ?>" target="_blank" rel="noopener"><?= $e((string)$d['name']) ?>/</a>
          </td>
          <td class="fpcp-num"><?= $e($mb($bytes)) ?> MB</td>
          <td><div class="fpcp-bar"><span style="width:<?= $pct($bytes) ?>%"></span></div></td>
        </tr>
        <?php endforeach; ?>
        <tr class="fpcp-du-totalrow">
          <td colspan="2" class="fpcp-right"><b><?= $e(number_format($total / 1048576, 2)) ?> MB total disk space used.</b></td>
          <td></td>
        </tr>
        <tr>
          <td colspan="3" class="fpcp-right fpcp-muted">
            <?php if ($quotaMb > 0): ?>
              <b><?= $e(number_format($quotaMb, 2)) ?> MB quota limit (<?= $e(number_format($total / 1048576, 2)) ?> MB used).</b>
            <?php else: ?>
              <b>Unlimited disk quota.</b>
            <?php endif; ?>
          </td>
        </tr>
      </tbody>
    </table>

    <p class="fpcp-note"><b>These figures may not reflect recent changes to your account's disk usage.</b></p>
    <p class="fpcp-intro">
      The Disk Usage table below indicates how much space the directories' contents use, not how much space the
      directory itself uses. Files typically occupy more disk space than their actual size. This may cause discrepancies
      between the data you see in the <a href="/files" target="_blank" rel="noopener">File Manager</a> versus the
      information you find here.
    </p>

    <form method="get" action="/disk-usage" class="fpcp-sortrow">
      <b>Sort directories by:</b>
      <label><input type="radio" name="sort" value="name" <?= $sort === 'name' ? 'checked' : '' ?> onchange="this.form.submit()"> Name</label>
      <label><input type="radio" name="sort" value="usage" <?= $sort === 'usage' ? 'checked' : '' ?> onchange="this.form.submit()"> Disk Usage</label>
      <noscript><button class="fpcp-btn is-soft" type="submit">Apply</button></noscript>
    </form>

    <table class="fpcp-table fpcp-du-tree" data-du-tree data-sort="<?= $e($sort) ?>">
      <thead>
        <tr>
          <th>Directory</th>
          <th colspan="2" class="fpcp-center">Contained Disk Usage</th>
        </tr>
        <tr class="fpcp-subhead">
          <th></th>
          <th class="fpcp-num">MB</th>
          <th class="fpcp-num">Bytes</th>
        </tr>
      </thead>
      <tbody>
        <tr class="fpcp-du-root">
          <td><span class="fpcp-du-indent"><i data-lucide="house" class="h-4 w-4"></i></span><a href="/files" target="_blank" rel="noopener">/</a></td>
          <td class="fpcp-num"><?= $e($mb($total)) ?></td>
          <td class="fpcp-num"><?= $total ?></td>
        </tr>
        <?php foreach ($dirs as $d):
          $bytes = (int)$d['bytes'];
          $path = (string)$d['path'];
          $name = (string)$d['name'];
        ?>
        <tr class="fpcp-du-row" data-path="<?= $e($path) ?>" data-bytes="<?= $bytes ?>">
          <td>
            <span class="fpcp-du-indent">
              <button type="button" class="fpcp-tree-toggle" data-du-toggle="<?= $e($path) ?>" aria-expanded="false" aria-label="Expand <?= $e($name) ?>">›</button>
              <a href="/files?path=<?= rawurlencode($path) ?>" target="_blank" rel="noopener"><?= $e($name) ?></a>
            </span>
          </td>
          <td class="fpcp-num"><?= $e($mb($bytes)) ?></td>
          <td class="fpcp-num"><?= $bytes ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <p class="fpcp-hint">Click the arrow next to a directory to load its subdirectories and files. Click a directory name to open it in the File Manager.</p>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
