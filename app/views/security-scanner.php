<?php
/** Security Scanner — ClamAV on-demand scan of the account home. */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">
    <div class="fp-fm-top">
      <h1 class="fp-fm-title">Security Scanner</h1>
      <span class="fp-du-total"><?= $available ? 'ClamAV ready' : 'ClamAV missing' ?></span>
    </div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><a href="/security">Security</a>
      <span class="sep">›</span><span class="is-current">Security Scanner</span>
    </nav>
    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>
    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Scan your files</b>
        <span class="ml-auto text-[11.5px] text-slate-500">On-demand only — no scanner daemon runs in the background.</span></div>
      <div class="p-4 flex flex-wrap items-center gap-3">
        <form method="post" action="/security-scanner" class="inline">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <button class="btn-primary h-9" <?= $available ? '' : 'disabled' ?>><i data-lucide="scan" class="h-4 w-4"></i>Start Scan</button>
        </form>
        <span class="text-[11.5px] text-slate-500">Scans <span class="font-mono">/var/www/<?= $e($me['username']) ?></span>, max 20 MB per file, stops after 4 minutes.</span>
      </div>
    </section>
    <?php if (is_array($result)): ?>
      <section class="fp-fm-pane">
        <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Scan result</b>
          <span class="ml-auto fp-code <?= ((int)($result['infected'] ?? 0) > 0) ? 'is-bad' : '' ?>"><?= (int)($result['infected'] ?? 0) ?> infected</span></div>
        <pre class="fp-log"><?= $e((string)($result['output'] ?? '(no output)')) ?></pre>
      </section>
    <?php endif; ?>
  </div>
</main>
</body>
