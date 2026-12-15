<?php
/** Awstats — GoAccess report generated on demand from the access log. */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">
    <div class="fp-fm-top">
      <h1 class="fp-fm-title">Awstats</h1>
      <form method="get" action="/awstats" class="fp-fm-path">
        <input type="hidden" name="run" value="1">
        <label for="ad">Domain</label>
        <select id="ad" name="domain" class="input">
          <?php foreach ($domains as $d): ?>
            <option value="<?= $e((string)$d['name']) ?>" <?= $domain && $domain['name'] === $d['name'] ? 'selected' : '' ?>><?= $e((string)$d['name']) ?></option>
          <?php endforeach; ?>
        </select>
        <button class="fp-fm-go">Generate Report</button>
      </form>
    </div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><a href="/metrics">Metrics</a>
      <span class="sep">›</span><span class="is-current">Awstats</span>
    </nav>
    <?php if (!$available): ?>
      <p class="fp-fm-alert is-error">GoAccess is not installed on this server.</p>
    <?php elseif ($domains === []): ?>
      <section class="fp-fm-pane p-6 text-sm text-slate-500">No domain yet. <a href="/domains" class="font-medium text-brand-600 hover:underline">Add a domain</a>.</section>
    <?php elseif (!is_array($report)): ?>
      <section class="fp-fm-pane p-6 text-sm text-slate-500">Pick a domain and press <b>Generate Report</b>. The report is built from the last 50,000 lines of that domain's access log (GoAccess, no daemon).</section>
    <?php elseif (!$report['ok']): ?>
      <p class="fp-fm-alert is-error"><?= $e((string)$report['error']) ?></p>
    <?php else: ?>
      <section class="fp-fm-pane">
        <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Report — <?= $e((string)$domain['name']) ?></b>
          <a class="fp-fm-btn ml-auto" target="_blank" rel="noopener" href="data:text/html;charset=utf-8,<?= rawurlencode((string)$report['html']) ?>"><i data-lucide="external-link" class="h-4 w-4"></i><span>Open full screen</span></a></div>
        <iframe sandbox="allow-same-origin" style="width:100%;height:70vh;border:0;background:#fff" srcdoc="<?= $e((string)$report['html']) ?>"></iframe>
      </section>
    <?php endif; ?>
  </div>
</main>
</body>
