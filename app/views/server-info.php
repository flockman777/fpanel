<?php
/** Server Information page (right sidebar link). */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$rows = (array)($rows ?? []);
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><span class="is-current">Server Information</span>
    </nav>
    <h1 class="fpcp-h1">Server Information</h1>
    <h2 class="fpcp-h2">Server Information</h2>
    <table class="fpcp-table">
      <thead><tr><th style="width:32%">Item</th><th>Detail</th></tr></thead>
      <tbody>
        <?php foreach ($rows as $item => $detail): ?>
        <tr><td><?= $e((string)$item) ?></td><td><?= $e((string)$detail) ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <p class="fpcp-center"><a href="/dashboard" class="fpcp-back"><i data-lucide="circle-arrow-left" class="h-3.5 w-3.5"></i>Go Back</a></p>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
