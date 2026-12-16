<?php
/** Terminal — on-demand web terminal (ttyd), runs as www-data behind a token URL. */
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
    </div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><span class="is-current">Terminal</span>
    </nav>
    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Web Terminal (ttyd)</b>
        <span class="ml-auto text-[11.5px] text-slate-500">On demand only — nothing runs until you press Start. Shell runs as <b>www-data</b> (not root).</span></div>
      <div class="p-4 flex flex-wrap items-center gap-3">
        <?php if (!$running): ?>
          <form method="post" action="/terminal/start" class="inline">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <button class="btn-primary h-9"><i data-lucide="play" class="h-4 w-4"></i>Start Terminal</button>
          </form>
        <?php else: ?>
          <form method="post" action="/terminal/stop" class="inline">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <button class="fp-btn-plain" style="height:36px">Stop Terminal</button>
          </form>
          <a class="btn-primary h-9 inline-flex items-center" target="_blank" rel="noopener" href="<?= $e((string)$url) ?>">
            <i data-lucide="terminal" class="h-4 w-4"></i>Open Terminal
          </a>
          <span class="text-[11.5px] text-slate-500">One-time path <span class="font-mono"><?= $e((string)$url) ?></span></span>
        <?php endif; ?>
        <?php if (!$available): ?><span class="fp-fm-alert is-error" style="margin:0">ttyd is not installed on this server.</span><?php endif; ?>
      </div>
    </section>
  </div>
</main>
</body>
