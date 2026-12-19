<?php
/**
 * MongoDB (FerretDB) — MongoDB-compatible open-source database (SQLite backend).
 * @var bool $running
 * @var string $version
 * @var string $uri
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">
    <div class="fp-fm-top">
      <h1 class="fp-fm-title">MongoDB (FerretDB)</h1>
      <span class="fp-du-total"><?= $running ? 'Running' : 'Stopped' ?></span>
      <a href="/mongodb" class="fp-fm-btn ml-auto"><i data-lucide="refresh-cw" class="h-4 w-4"></i><span>Reload</span></a>
    </div>
    <nav class="fp-fm-crumbs"><a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a><span class="sep">›</span><a href="/databases">Databases</a><span class="sep">›</span><span class="is-current">MongoDB</span></nav>
    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">FerretDB</b>
        <span class="ml-auto fp-code <?= $running ? '' : 'is-warn' ?>"><?= $running ? 'running · ' . $e($version) : 'stopped' ?></span></div>
      <div class="p-4 space-y-2 text-[12.5px] text-slate-700">
        <p>MongoDB Server uses the SSPL licence (not OSI open source). This server runs <b>FerretDB</b> (Apache-2.0) — a MongoDB wire-protocol server with a SQLite backend, listening on <span class="font-mono">127.0.0.1:27017</span> only.</p>
        <p>Connect string: <span class="font-mono">mongodb://127.0.0.1:27017/</span> · data stored in <span class="font-mono">/var/lib/fpanel/ferretdb/</span> (owned by www-data).</p>
        <p>Apps on this server can use it as a drop-in MongoDB replacement (e.g. <span class="font-mono">mongodb://127.0.0.1:27017/appdb</span>); no authentication is set, so it is reachable only from inside the VPS.</p>
      </div>
    </section>
  </div>
</main>
</body>
