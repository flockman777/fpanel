<?php
/** Web Disk — WebDAV (port 2078) on demand, auth per panel user. */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">
    <div class="fp-fm-top">
      <h1 class="fp-fm-title">Web Disk</h1>
      <span class="fp-du-total"><?= $running ? 'WebDAV running · port 2078' : 'WebDAV stopped' ?></span>
      <a href="/webdisk" class="fp-fm-btn ml-auto"><i data-lucide="refresh-cw" class="h-4 w-4"></i><span>Reload</span></a>
    </div>
    <nav class="fp-fm-crumbs"><a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a><span class="sep">›</span><a href="/files">Files</a><span class="sep">›</span><span class="is-current">Web Disk</span></nav>
    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><p class="fp-fm-alert is-ok"><?= $e($ok) ?></p><?php endif; ?>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">WebDAV endpoint</b>
        <span class="ml-auto fp-code <?= $running ? '' : 'is-warn' ?>"><?= $running ? 'enabled' : 'disabled' ?></span></div>
      <div class="p-4 space-y-3">
        <p class="text-[12.5px] text-slate-700">Mount your files as a network drive with WebDAV: <span class="font-mono">http://<?= $e(\Fpanel\Service\Stats::publicIp()) ?>:2078/</span>. Each account logs in with its own username/password and sees its own home folder.</p>
        <div class="flex flex-wrap items-center gap-2">
          <?php if (!$running): ?>
            <form method="post" action="/webdisk/toggle" class="inline">
              <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="on" value="1">
              <button class="btn-primary h-9"><i data-lucide="play" class="h-4 w-4"></i>Enable Web Disk</button>
            </form>
          <?php else: ?>
            <form method="post" action="/webdisk/toggle" class="inline">
              <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="on" value="0">
              <button class="fp-btn-plain" style="height:36px">Disable Web Disk</button>
            </form>
          <?php endif; ?>
        </div>
      </div>
    </section>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Web Disk account for <?= $e((string)$me['username']) ?></b></div>
      <form method="post" action="/webdisk/password" class="flex flex-wrap items-end gap-2 p-4">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <label class="min-w-0 flex-1">
          <span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Password (min 8) for WebDAV login as <b class="font-mono"><?= $e((string)$me['username']) ?></b></span>
          <input name="pass" type="password" required minlength="8" autocomplete="new-password" class="input w-full">
        </label>
        <button class="btn-primary h-9"><i data-lucide="key-round" class="h-4 w-4"></i>Save Web Disk Password</button>
      </form>
    </section>
  </div>
</main>
</body>
