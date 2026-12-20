<?php
/** Terminal — on-demand web terminal (ttyd), embedded in the page (no new tab). */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">
    <div class="fp-fm-top">
      <h1 class="fp-fm-title">Terminal</h1>
      <span class="fp-du-total"><?= $running ? 'Terminal running' : 'Terminal stopped' ?></span>
      <?php if ($running): ?>
        <form method="post" action="/terminal/reload" class="ml-auto inline">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <button class="fp-fm-btn" title="Reconnect the terminal"><i data-lucide="refresh-cw" class="h-4 w-4"></i><span>Reconnect</span></button>
        </form>
        <form method="post" action="/terminal/stop" class="inline">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <button class="fp-fm-btn is-danger" title="Stop the terminal"><i data-lucide="square" class="h-4 w-4"></i><span>Stop</span></button>
        </form>
      <?php endif; ?>
    </div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><span class="is-current">Terminal</span>
    </nav>
    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>

    <?php if (!$available): ?>
      <section class="fp-fm-pane p-6 text-center">
        <p class="fp-fm-alert is-error" style="margin:0;display:inline-block">ttyd is not installed on this server.</p>
      </section>
    <?php elseif (!$running): ?>
      <section class="fp-fm-pane">
        <div class="fp-fm-toolbar"><b class="fp-tb">Web Terminal</b>
          <span class="ml-auto text-[11.5px] text-slate-500">On demand only — nothing runs until you press Start. Shell runs as <b>www-data</b> (not root).</span></div>
        <div class="p-4 flex flex-wrap items-center gap-3">
          <form method="post" action="/terminal/start" class="inline">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <button class="btn-primary h-9"><i data-lucide="play" class="h-4 w-4"></i>Start Terminal</button>
          </form>
          <span class="text-[11.5px] text-slate-500">The terminal opens right here on this page, inside the panel.</span>
        </div>
      </section>
    <?php else: ?>
      <section class="fp-fm-pane overflow-hidden">
        <div class="fp-fm-toolbar">
          <b class="fp-tb">Web Terminal</b>
          <span class="ml-auto text-[11.5px] text-slate-500">Shell as <b>www-data</b>. Close the panel tab to disconnect.</span>
        </div>
        <iframe id="fp-terminal-frame" title="Terminal"
                src="<?= $e((string)$url) ?>"
                style="display:block;width:100%;height:72vh;min-height:420px;border:0;background:#0f172a"></iframe>
      </section>
    <?php endif; ?>
  </div>
</main>
</body>
</html>
