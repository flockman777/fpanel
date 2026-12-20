<?php
/**
 * SSL/TLS Certificates — Let's Encrypt certificates for all domains.
 * Issue / renew / revoke per domain (cPanel "SSL/TLS Status").
 *
 * @var string $csrf
 * @var array $domains  id, name, ssl_live, ssl_days, ssl_status, ssl_error
 * @var string|null $error, $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">
    <div class="fp-fm-top">
      <span class="grid h-8 w-8 place-items-center rounded-md bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-300">
        <i data-lucide="lock" class="h-4 w-4"></i>
      </span>
      <h1 class="fp-fm-title">SSL/TLS Certificates</h1>
      <a href="/ssl" class="fp-fm-btn ml-auto"><i data-lucide="refresh-cw" class="h-4 w-4"></i><span>Reload</span></a>
    </div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><a href="/domains">Domains</a>
      <span class="sep">›</span><span class="is-current">SSL/TLS Certificates</span>
    </nav>
    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><p class="fp-fm-alert is-ok"><?= $e($ok) ?></p><?php endif; ?>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b class="fp-tb">Let's Encrypt certificates</b>
        <span class="ml-auto text-[11.5px] text-slate-500">Free, auto-renewed twice a day by certbot.</span></div>
      <table class="fp-fm-table">
        <thead><tr><th>Domain</th><th>Status</th><th>Expires</th><th class="c-act">Actions</th></tr></thead>
        <tbody>
          <?php if (($domains ?? []) === []): ?><tr><td colspan="4" class="is-empty">No domain yet. <a href="/domains">Add a domain</a>.</td></tr><?php endif; ?>
          <?php foreach (($domains ?? []) as $d):
            $live = !empty($d['ssl_live']); $days = $d['ssl_days'] ?? null; ?>
            <tr class="fm-item">
              <td class="c-name"><i data-lucide="globe" class="fp-fm-icon"></i><?= $e((string)$d['name']) ?></td>
              <td>
                <?php if ($live): ?>
                  <span class="fp-code">active<?= ($d['ssl_status'] ?? '') === 'error' ? ' (last renew error)' : '' ?></span>
                <?php elseif (($d['ssl_status'] ?? '') === 'error'): ?>
                  <span class="fp-code is-bad" title="<?= $e((string)($d['ssl_error'] ?? '')) ?>">failed</span>
                <?php else: ?>
                  <span class="fp-code is-warn">no certificate</span>
                <?php endif; ?>
              </td>
              <td class="fp-xs"><?= $live && $days !== null ? (int)$days . ' days' : '—' ?></td>
              <td class="c-act">
                <?php if ($live): ?>
                  <form method="post" action="/domains/ssl" class="inline">
                    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                    <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                    <input type="hidden" name="action" value="renew">
                    <button class="fp-fm-btn">Renew</button>
                  </form>
                  <form method="post" action="/domains/ssl" class="inline"
                        data-confirm="Revoke the certificate for <?= $e((string)$d['name']) ?>?" data-confirm-ok="Revoke" data-confirm-danger="1">
                    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                    <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                    <input type="hidden" name="action" value="revoke">
                    <button class="fp-fm-btn is-danger">Revoke</button>
                  </form>
                <?php else: ?>
                  <form method="post" action="/domains/ssl" class="inline">
                    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                    <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                    <input type="hidden" name="action" value="issue">
                    <button class="fp-fm-btn">Issue SSL</button>
                  </form>
                <?php endif; ?>
                <a class="fp-fm-btn" href="/domains/manage?id=<?= (int)$d['id'] ?>">Manage</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>
  </div>
</main>
</body>
</html>
