<?php
/** Metrics › Awstats (GoAccess report on demand). */
use Fpanel\Service\GoAccess;
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$domains = (array)($domains ?? []);
$domain = $domain ?? null;
$report = $report ?? null;
$available = (bool)($available ?? false);
$linked = static function (string $name): string {
    $rows = \Fpanel\Database\Connection::all('SELECT name FROM domain_aliases WHERE domain_id = (SELECT id FROM domains WHERE name = :n)', ['n' => $name]);
    return implode(', ', array_map(static fn (array $r): string => (string)$r['name'], $rows));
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
      <span>›</span><span class="is-current">Awstats</span>
    </nav>
    <h1 class="fpcp-h1">Awstats</h1>
    <p class="fpcp-intro">Awstats produces visual statistics about visitors of your site.</p>
    <?php if (!$available): ?>
      <div class="fpcp-alert is-error">GoAccess is not installed on this server.</div>
    <?php elseif (is_array($report) && !empty($report['ok'])): ?>
      <div class="fpcp-toolbar">
        <b>Statistics for: <?= $e((string)$domain['name']) ?></b>
        <a href="/awstats" class="fpcp-btn is-soft fpcp-right"><i data-lucide="rotate-ccw" class="h-3.5 w-3.5"></i>Select another domain</a>
        <a href="/awstats?domain=<?= rawurlencode((string)$domain['name']) ?>&amp;run=1" class="fpcp-btn is-soft"><i data-lucide="refresh-cw" class="h-3.5 w-3.5"></i>Refresh report</a>
      </div>
      <iframe sandbox="allow-same-origin" class="fp-frame" style="width:100%;height:82vh;border:1px solid #cfd7de;background:#fff" title="Awstats report" srcdoc="<?= $e((string)$report['html']) ?>"></iframe>
    <?php else: ?>
      <h2 class="fpcp-h2">Select a Domain</h2>
      <table class="fpcp-table">
        <thead><tr><th>Domain</th><th>Linked Domains</th><th>Actions</th></tr></thead>
        <tbody>
          <?php if ($domains === []): ?><tr class="fpcp-emptyrow"><td colspan="3">No domains associated with your account.</td></tr><?php endif; ?>
          <?php foreach ($domains as $d): ?>
          <tr>
            <td><?= $e((string)$d['name']) ?></td>
            <td><?= $e($linked((string)$d['name'])) ?></td>
            <td><a href="/awstats?domain=<?= rawurlencode((string)$d['name']) ?>&amp;run=1" class="fpcp-action"><i data-lucide="search" class="h-3.5 w-3.5"></i>View</a></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
      <?php if (is_array($report) && empty($report['ok']) && !empty($report['error'])): ?><div class="fpcp-alert is-error"><?= $e((string)$report['error']) ?></div><?php endif; ?>
    <?php endif; ?>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
