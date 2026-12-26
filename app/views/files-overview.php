<?php
/** Files tab — contents of the Files category. */
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$tabTitle = 'Files';
$tabIcon = 'folder-open';
$tabTools = [
    ['label' => 'File Manager',      'icon' => 'folder-cog',      'href' => '/files',              'target' => true],
    ['label' => 'Directory Privacy', 'icon' => 'lock-keyhole',    'href' => '/directory-privacy'],
    ['label' => 'Disk Usage',        'icon' => 'hard-drive',      'href' => '/disk-usage'],
    ['label' => 'Web Disk',          'icon' => 'hard-drive-upload','href' => '/webdisk'],
    ['label' => 'FTP Accounts',      'icon' => 'network',         'href' => '/ftp-accounts'],
    ['label' => 'Backup',            'icon' => 'archive',         'href' => '/backups'],
    ['label' => 'Backup Wizard',     'icon' => 'archive-restore', 'href' => '/backup-wizard'],
    ['label' => 'JetBackup 5',       'icon' => 'database-backup', 'href' => '#', 'disabled' => true,
     'note' => 'JetBackup 5 is not installed on this server. Use Backup / Backup Wizard.'],
];
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><span class="is-current">Files</span>
    </nav>
    <h1 class="fpcp-h1">Files</h1>
    <p class="fpcp-intro">Manage your website files, folders, backups, FTP and Web Disk accounts.</p>
    <?php require __DIR__ . '/partials/tab-tools.php'; ?>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $assetV ?>"></script>
</body>
</html>
