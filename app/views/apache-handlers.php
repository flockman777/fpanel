<?php
/** Apache Handlers — nginx equivalents of cPanel's handler mapping. */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$handlers = [
    ['application/x-httpd-php', '.php .phtml', 'PHP-FPM (php8.3-fpm socket per domain)', 'Built in — set per domain in MultiPHP Manager'],
    ['server-side includes', '.shtml', 'nginx SSI (ssi on) — not enabled by default', 'Not available in FPanel (disabled)'],
    ['CGI script', '.cgi .pl', 'Not supported: nginx does not execute CGIs', 'Not available'],
    ['static', '.html .htm .css .js .png .jpg .webp .svg', 'Static files from the docroot', 'Built in'],
    ['proxy (Node/Python app)', 'any', 'proxy_pass to 127.0.0.1:<port> (runtime_apps)', 'Use Node.js / Python App'],
];
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">
    <div class="fp-fm-top">
      <h1 class="fp-fm-title">Apache Handlers</h1>
    </div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><span class="is-current">Apache Handlers</span>
    </nav>
    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Handler mapping (nginx)</b>
        <span class="ml-auto text-[11.5px] text-slate-500">FPanel runs nginx, not Apache; this shows how each Apache handler is fulfilled.</span></div>
      <table class="fp-fm-table">
        <thead><tr><th>Apache handler</th><th>Extensions</th><th>nginx equivalent</th><th>Status</th></tr></thead>
        <tbody>
          <?php foreach ($handlers as [$h, $ext, $eq, $st]): ?>
            <tr class="fm-item">
              <td class="c-name"><i data-lucide="file-cog" class="fp-fm-icon"></i><?= $e($h) ?></td>
              <td style="font-family:ui-monospace,Menlo,monospace;font-size:12px"><?= $e($ext) ?></td>
              <td style="font-size:12px"><?= $e($eq) ?></td>
              <td><span class="fp-code <?= str_starts_with($st, 'Not') ? 'is-warn' : '' ?>"><?= $e($st) ?></span></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>
    <p class="text-[11.5px] text-slate-500">Custom Apache handlers (AddHandler) have no direct equivalent; MIME types live in <a href="/mime-types" class="font-medium text-brand-600 hover:underline">MIME Types</a>.</p>
  </div>
</main>
</body>
