<?php
/** Metrics › Errors (latest web server error log messages). */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$errorLog = (string)($errorLog ?? '');
$suexecLog = (string)($suexecLog ?? 'No suEXEC event log messages are available. This server uses nginx + PHP-FPM, not Apache suEXEC.');
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/metrics-overview">Metrics</a>
      <span>›</span><span class="is-current">Errors</span>
    </nav>
    <h1 class="fpcp-h1">Errors</h1>
    <p class="fpcp-intro">
      The function displays the most recent entries in your website's error logs in reverse chronological order.
      You can use this information to find broken links or problems with missing files. For more information, read our
      <a href="/documentation">documentation</a>.
    </p>
    <h2 class="fpcp-h2">Latest web server error log messages:</h2>
    <textarea class="fpcp-input" readonly style="max-width:100%;height:250px;font-family:ui-monospace,Menlo,monospace;font-size:11px"><?= $e($errorLog !== '' ? $errorLog : 'No web server error log entries for your domains.') ?></textarea>
    <h2 class="fpcp-h2">Latest suEXEC event log messages:</h2>
    <textarea class="fpcp-input" readonly style="max-width:100%;height:210px;font-family:ui-monospace,Menlo,monospace;font-size:11px"><?= $e($suexecLog) ?></textarea>
    <p class="fpcp-center" style="margin-top:18px"><a href="/metrics-overview" class="fpcp-back"><i data-lucide="circle-arrow-left" class="h-3.5 w-3.5"></i>Go Back</a></p>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
