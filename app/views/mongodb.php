<?php /** MongoDB (FerretDB) — status page. */ $e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">
    <div class="fp-fm-top"><h1 class="fp-fm-title">MongoDB (FerretDB)</h1><span class="fp-du-total">open-source alternative</span></div>
    <nav class="fp-fm-crumbs"><a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a><span class="sep">›</span><span class="is-current">MongoDB</span></nav>
    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">MongoDB-compatible database</b><span class="ml-auto fp-code is-warn">not installed</span></div>
      <div class="p-4 space-y-2 text-[12.5px] text-slate-700">
        <p>MongoDB Server uses the <b>SSPL</b> licence, which is not open source by OSI. The open-source replacement is <b>FerretDB</b> (Apache-2.0), a MongoDB wire-protocol proxy that stores data in PostgreSQL.</p>
        <p>FerretDB is not installed on this server yet. To enable it later: start <a href="/postgres" class="font-medium text-brand-600 hover:underline">PostgreSQL</a> from the panel, install the FerretDB binary (single Go binary, ~30 MB) as a systemd unit on <span class="font-mono">127.0.0.1:27017</span>, and create one database per user. Until then this tile is a status page, not a working database.</p>
      </div>
    </section>
  </div>
</main>
</body>
