<?php
/** Advanced tab. */
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$tabTitle = 'Advanced';
$tabIcon = 'settings-2';
$tabTools = [
    ['label' => 'Terminal',          'icon' => 'square-terminal', 'href' => '/terminal'],
    ['label' => 'Cron Jobs',         'icon' => 'calendar-clock',  'href' => '/cron'],
    ['label' => 'Track DNS',         'icon' => 'map-pin',         'href' => '/track-dns'],
    ['label' => 'Indexes',           'icon' => 'file-search',     'href' => '/indexes'],
    ['label' => 'Error Pages',       'icon' => 'file-warning',    'href' => '/error-pages'],
    ['label' => 'Apache Handlers',   'icon' => 'file-cog',        'href' => '/apache-handlers'],
    ['label' => 'MIME Types',        'icon' => 'file-type',       'href' => '/mime-types'],
];
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><span class="is-current">Advanced</span>
    </nav>
    <h1 class="fpcp-h1">Advanced</h1>
    <p class="fpcp-intro">Terminal, cron jobs, DNS lookup, directory indexes, error pages, handlers and MIME types.</p>
    <?php require __DIR__ . '/partials/tab-tools.php'; ?>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $assetV ?>"></script>
</body>
</html>
