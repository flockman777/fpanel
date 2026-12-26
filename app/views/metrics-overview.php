<?php
/** Metrics tab — contents of the Metrics category. */
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$tabTitle = 'Metrics';
$tabIcon = 'chart-no-axes-column';
$tabTools = [
    ['label' => 'Visitors',                'icon' => 'users',          'href' => '/visitors'],
    ['label' => 'Site Quality Monitoring', 'icon' => 'gauge',          'href' => '/site-quality'],
    ['label' => 'Errors',                  'icon' => 'circle-x',       'href' => '/errors'],
    ['label' => 'Bandwidth',               'icon' => 'activity',       'href' => '/bandwidth'],
    ['label' => 'Raw Access',              'icon' => 'file-text',      'href' => '/raw-access'],
    ['label' => 'Awstats',                 'icon' => 'chart-column',   'href' => '/awstats'],
    ['label' => 'Resource Usage',          'icon' => 'cpu',            'href' => '/usage'],
];
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><span class="is-current">Metrics</span>
    </nav>
    <h1 class="fpcp-h1">Metrics</h1>
    <p class="fpcp-intro">View visitors, bandwidth, raw access logs, errors, Awstats and resource usage for your websites.</p>
    <?php require __DIR__ . '/partials/tab-tools.php'; ?>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $assetV ?>"></script>
</body>
</html>
