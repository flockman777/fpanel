<?php /** Web Disk (WebDAV) — status page. */ $e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">
    <div class="fp-fm-top"><h1 class="fp-fm-title">Web Disk</h1><span class="fp-du-total">WebDAV</span></div>
    <nav class="fp-fm-crumbs"><a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a><span class="sep">›</span><a href="/files">Files</a><span class="sep">›</span><span class="is-current">Web Disk</span></nav>
    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Mount your files as a drive</b><span class="ml-auto fp-code is-warn">not configured</span></div>
      <div class="p-4 space-y-2 text-[12.5px] text-slate-700">
        <p>Web Disk lets you mount your home directory (<span class="font-mono">/var/www/<?= $e((string)$me['username']) ?></span>) as a drive over <b>WebDAV</b>. This nginx build includes the DAV module, so it can be enabled, but it needs its own authenticated endpoint (separate from the panel session) — not turned on by default.</p>
        <p>For now use <a href="/files" class="font-medium text-brand-600 hover:underline">File Manager</a>, <a href="/ftp-accounts" class="font-medium text-brand-600 hover:underline">FTP Accounts</a> (pure-ftpd, chrooted to the same folder) or <a href="/terminal" class="font-medium text-brand-600 hover:underline">Terminal</a>.</p>
      </div>
    </section>
  </div>
</main>
</body>
