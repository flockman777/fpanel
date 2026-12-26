<?php
/** Preferences tab. */
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$tabTitle = 'Preferences';
$tabIcon = 'sliders-horizontal';
$tabTools = [
    ['label' => 'Account Preferences',  'icon' => 'sliders-vertical', 'href' => '/account-preferences'],
    ['label' => 'Password & Security',  'icon' => 'key-round',        'href' => '/password-security'],
    ['label' => 'Change Language',      'icon' => 'languages',        'href' => '/change-language'],
    ['label' => 'Contact Information',  'icon' => 'square-user',      'href' => '/contact-information'],
    ['label' => 'User Manager',         'icon' => 'user-cog',         'href' => '/user-manager'],
];
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><span class="is-current">Preferences</span>
    </nav>
    <h1 class="fpcp-h1">Preferences</h1>
    <p class="fpcp-intro">Manage your contact details, password, language, notifications and panel users.</p>
    <?php require __DIR__ . '/partials/tab-tools.php'; ?>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $assetV ?>"></script>
</body>
</html>
