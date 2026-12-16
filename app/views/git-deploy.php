<?php
/** Git Deploy — clone/pull a public repository into a domain docroot. */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">
    <div class="fp-fm-top">
      <h1 class="fp-fm-title">Git Deploy</h1>
      <a href="/git-deploy" class="fp-fm-btn ml-auto"><i data-lucide="refresh-cw" class="h-4 w-4"></i><span>Reload</span></a>
    </div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><a href="/domains">Domains</a>
      <span class="sep">›</span><span class="is-current">Git Deploy</span>
    </nav>
    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><p class="fp-fm-alert is-ok"><?= $e($ok) ?></p><?php endif; ?>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Deploy a public repository</b>
        <span class="ml-auto text-[11.5px] text-slate-500">The docroot is synced from the branch; existing files not in the repo are removed.</span></div>
      <form method="post" action="/git-deploy" class="grid gap-3 p-4 sm:grid-cols-[1fr_1fr_1fr_auto] sm:items-end">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <label class="block"><span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Domain</span>
          <select name="domain_id" class="input w-full font-mono">
            <?php foreach ($domains as $d): ?><option value="<?= (int)$d['id'] ?>"><?= $e((string)$d['name']) ?></option><?php endforeach; ?>
          </select></label>
        <label class="block"><span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Repository (https)</span>
          <input name="repo" required class="input w-full font-mono" placeholder="https://github.com/user/repo.git"></label>
        <label class="block"><span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Branch</span>
          <input name="branch" class="input w-full font-mono" placeholder="main" value="main"></label>
        <button class="btn-primary h-9"><i data-lucide="git-branch" class="h-4 w-4"></i>Deploy</button>
      </form>
    </section>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Deployed repositories</b></div>
      <table class="fp-fm-table">
        <thead><tr><th>Domain</th><th>Repository</th><th>Branch</th><th>Last deploy</th><th>Status</th></tr></thead>
        <tbody>
          <?php if ($rows === []): ?><tr><td colspan="5" class="is-empty">No repository deployed yet.</td></tr><?php endif; ?>
          <?php foreach ($rows as $r): ?>
            <tr class="fm-item">
              <td class="c-name"><i data-lucide="globe" class="fp-fm-icon"></i><?= $e((string)$r['domain']) ?></td>
              <td style="font-family:ui-monospace,Menlo,monospace;font-size:12px;word-break:break-all"><?= $e((string)$r['repo']) ?></td>
              <td><span class="fp-code"><?= $e((string)$r['branch']) ?></span></td>
              <td class="c-date"><?= $e((string)($r['last_deploy_at'] ?? '—')) ?></td>
              <td style="font-size:11.5px;max-width:320px;word-break:break-word"><?= $e((string)($r['last_status'] ?? '')) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>
  </div>
</main>
</body>
