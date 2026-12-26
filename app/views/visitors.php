<?php
/**
 * Metrics › Visitors (domain picker + detailed latest visitors).
 *
 * @var array  $me, string $csrf
 * @var array  $domains
 * @var array|null $current
 * @var array|null $report
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$domains = (array)($domains ?? []);
$current = $current ?? null;
$report = $report ?? null;
$fmtBytes = static function (int $b): string {
    if ($b >= 1048576) { return number_format($b / 1048576, 2) . ' MB'; }
    if ($b >= 1024) { return number_format($b / 1024, 1) . ' KB'; }
    return $b . ' bytes';
};
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/metrics-overview">Metrics</a>
      <span>›</span><span class="is-current">Visitors</span>
    </nav>
    <h1 class="fpcp-h1">Visitors</h1>
    <?php if ($current === null): ?>
      <p class="fpcp-intro">This function displays up to 1,000 of the most recent entries in the domain's web server log.</p>
      <h2 class="fpcp-h2">Select a Domain</h2>
      <div class="fpcp-searchrow">
        <input type="search" class="fpcp-input" placeholder="Search" data-table-filter="#vis-domain-table" aria-label="Search domains">
        <button type="button" class="fpcp-btn is-primary" data-table-filter-go="#vis-domain-table"><i data-lucide="search" class="h-3.5 w-3.5"></i></button>
      </div>
      <table class="fpcp-table" id="vis-domain-table">
        <thead><tr><th>Domain</th><th style="width:80px">View</th></tr></thead>
        <tbody>
          <?php if ($domains === []): ?><tr class="fpcp-emptyrow"><td colspan="2">No domains associated with your account.</td></tr><?php endif; ?>
          <?php foreach ($domains as $d): ?>
          <tr data-search="<?= $e(strtolower((string)$d['name'])) ?>">
            <td><?= $e((string)$d['name']) ?></td>
            <td><a href="/visitors?domain=<?= rawurlencode((string)$d['name']) ?>" class="fpcp-action" title="View visitors of <?= $e((string)$d['name']) ?>"><i data-lucide="search" class="h-3.5 w-3.5"></i>View</a></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php else: ?>
      <p class="fpcp-intro">Latest visitors to “<?= $e((string)$current['name']) ?>”.</p>
      <?php if (!is_array($report) || empty($report['ok'])): ?>
        <div class="fpcp-alert is-warn"><?= $e((string)($report['error'] ?? 'No access log for this domain yet.')) ?></div>
      <?php else:
        $rows = (array)($report['rows'] ?? []);
      ?>
        <p class="fpcp-tagline">
          <b>Reporting Period:</b> <?= $e((string)($report['first'] ?? '')) ?> – <?= $e((string)($report['last'] ?? '')) ?><br>
          <b>Total Data Sent:</b> <?= $e($fmtBytes((int)($report['bytes'] ?? 0))) ?> ·
          <b><?= (int)($report['total'] ?? 0) ?> records</b>
        </p>
        <div class="fpcp-searchrow">
          <input type="search" class="fpcp-input" placeholder="Search" data-table-filter="#visitors-table" aria-label="Search visitors">
          <button type="button" class="fpcp-btn is-soft" data-table-filter-go="#visitors-table"><i data-lucide="search" class="h-3.5 w-3.5"></i></button>
          <label class="fpcp-pagesize">Page Size
            <select class="fpcp-input is-tiny" data-table-pagesize="#visitors-table">
              <option value="25">25</option><option value="100">100</option><option value="150">150</option><option value="0">All</option>
            </select>
          </label>
        </div>
        <div style="overflow-x:auto">
        <table class="fpcp-table is-plain" id="visitors-table">
          <thead><tr><th>IP</th><th>URL</th><th>Time</th><th>Size (bytes)</th><th>Referring URL</th><th>User Agent</th></tr></thead>
          <tbody>
            <?php if ($rows === []): ?><tr class="fpcp-emptyrow"><td colspan="6">No visitor entries found.</td></tr><?php endif; ?>
            <?php foreach ($rows as $r): ?>
            <tr data-search="<?= $e(strtolower((string)$r['ip'] . ' ' . (string)$r['url'] . ' ' . (string)$r['agent'] . ' ' . (string)$r['referer'])) ?>">
              <td><code><?= $e((string)$r['ip']) ?></code></td>
              <td><code><?= $e((string)$r['url']) ?></code></td>
              <td><?= $e((string)$r['time']) ?></td>
              <td class="fpcp-num"><?= (int)$r['size'] ?></td>
              <td><code style="word-break:break-all"><?= $e((string)$r['referer']) ?></code></td>
              <td style="max-width:420px;word-break:break-word;font-size:11px"><?= $e((string)$r['agent']) ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        </div>
      <?php endif; ?>
      <p><a href="/visitors" class="fpcp-back"><i data-lucide="circle-arrow-left" class="h-3.5 w-3.5"></i>Select another domain</a></p>
    <?php endif; ?>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
