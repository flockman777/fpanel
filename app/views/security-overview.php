<?php
/** Security tab — contents of the Security category. */
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$tabTitle = 'Security';
$tabIcon = 'shield-check';
$tabTools = [
    ['label' => 'SSH Access',              'icon' => 'terminal',     'href' => '/ssh-access'],
    ['label' => 'IP Blocker',              'icon' => 'ban',          'href' => '/ip-blocker'],
    ['label' => 'SSL/TLS Certificates',    'icon' => 'lock-keyhole', 'href' => '/ssl'],
    ['label' => 'Manage API Tokens',       'icon' => 'key-round',    'href' => '/api-tokens'],
    ['label' => 'Hotlink Protection',      'icon' => 'link',         'href' => '/hotlink'],
    ['label' => 'Leech Protection',        'icon' => 'shield-off',   'href' => '/leech-protection'],
    ['label' => 'ModSecurity',             'icon' => 'shield-half',  'href' => '/modsecurity'],
    ['label' => 'Two-Factor Authentication','icon' => 'smartphone',  'href' => '/two-factor'],
    ['label' => 'ClamAV Malware Scanner',  'icon' => 'scan',         'href' => '/security-scanner'],
];
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><span class="is-current">Security</span>
    </nav>
    <h1 class="fpcp-h1">Security</h1>
    <p class="fpcp-intro">Protect your websites, files and account access. ClamAV replaces proprietary malware scanners as the open-source scanner.</p>
    <?php require __DIR__ . '/partials/tab-tools.php'; ?>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $assetV ?>"></script>
</body>
</html>
