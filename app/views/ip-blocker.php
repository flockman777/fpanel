<?php
/** IP Blocker — block IP addresses at the firewall (ufw deny, server-wide). */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">
    <div class="fp-fm-top">
      <h1 class="fp-fm-title">IP Blocker</h1>
      <span class="fp-du-total"><?= count($ips) ?> blocked</span>
      <a href="/ip-blocker" class="fp-fm-btn ml-auto"><i data-lucide="refresh-cw" class="h-4 w-4"></i><span>Reload</span></a>
    </div>
    <nav class="fp-fm-crumbs"><a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a><span class="sep">›</span><a href="/security">Security</a><span class="sep">›</span><span class="is-current">IP Blocker</span></nav>
    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><p class="fp-fm-alert is-ok"><?= $e($ok) ?></p><?php endif; ?>
    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Block an IP address</b>
        <span class="ml-auto text-[11.5px] text-slate-500">Server-wide via ufw deny — affects all sites on this VPS.</span></div>
      <form method="post" action="/ip-blocker" class="flex flex-wrap items-end gap-2 p-4">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <label class="min-w-0 flex-1"><span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">IP address or CIDR</span>
          <input name="ip" required class="input w-full font-mono" placeholder="203.0.113.7"></label>
        <button class="btn-primary h-9" <?= $available ? '' : 'disabled' ?>><i data-lucide="ban" class="h-4 w-4"></i>Block IP</button>
      </form>
    </section>
    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Blocked addresses</b></div>
      <table class="fp-fm-table">
        <thead><tr><th>IP address</th><th class="c-act"></th></tr></thead>
        <tbody>
          <?php if ($ips === []): ?><tr><td colspan="2" class="is-empty">No blocked IP yet.</td></tr><?php endif; ?>
          <?php foreach ($ips as $ip): ?>
            <tr class="fm-item">
              <td style="font-family:ui-monospace,Menlo,monospace;font-size:12px"><?= $e($ip) ?></td>
              <td class="c-act">
                <form method="post" action="/ip-blocker/remove" data-confirm="Unblock <?= $e(addslashes($ip)) ?>?" data-confirm-ok="Delete" data-confirm-danger="1">
                  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="ip" value="<?= $e($ip) ?>">
                  <button class="fp-fm-dots" title="Unblock">×</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>
  </div>
</main>
</body>
