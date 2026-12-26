<?php
/** Databases tab — contents of the Databases category. */
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$tabTitle = 'Databases';
$tabIcon = 'database';
$tabTools = [
    ['label' => 'phpMyAdmin',               'icon' => 'table-2',      'href' => '/phpmyadmin',       'target' => true],
    ['label' => 'Manage My Databases',      'icon' => 'database',     'href' => '/databases'],
    ['label' => 'Database Wizard',          'icon' => 'wand-sparkles','href' => '/databases/wizard'],
    ['label' => 'Remote Database Access',   'icon' => 'globe-lock',   'href' => '/remote-mysql'],
    ['label' => 'PostgreSQL Databases',     'icon' => 'database',     'href' => '/postgres'],
    ['label' => 'PostgreSQL Database Wizard','icon' => 'wand-sparkles','href' => '/postgres-wizard'],
    ['label' => 'phpPgAdmin',               'icon' => 'table',        'href' => '/phppgadmin/',      'target' => true],
];
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><span class="is-current">Databases</span>
    </nav>
    <h1 class="fpcp-h1">Databases</h1>
    <p class="fpcp-intro">Create and manage your MySQL / MariaDB and PostgreSQL databases and users.</p>
    <?php require __DIR__ . '/partials/tab-tools.php'; ?>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $assetV ?>"></script>
</body>
</html>
