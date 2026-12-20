<?php
/**
 * Speed Booster / Nginx Cache / WordPress Accelerator — one page controlling
 * the nginx FastCGI page cache per domain, plus a purge button.
 *
 * @var string $csrf
 * @var array $domains   id, name, type, page_cache, ssl_live
 * @var array $stats     files, bytes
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
      <h1 class="fp-fm-title">Speed Booster &amp; Nginx Cache</h1>
      <a href="/speed" class="fp-fm-btn ml-auto"><i data-lucide="refresh-cw" class="h-4 w-4"></i><span>Reload</span></a>
    </div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><span class="is-current">Speed Booster / Nginx Cache</span>
    </nav>
    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><p class="fp-fm-alert is-ok"><?= $e($ok) ?></p><?php endif; ?>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b class="fp-tb">What this does</b></div>
      <div class="p-4 text-[12.5px] text-slate-600 space-y-1">
        <p>Nginx stores the HTML of anonymous visitors on disk for up to 30 minutes. The next visitor gets the
          cached page straight from nginx without running PHP/WordPress — that is the "Speed Booster" /
          "WordPress Accelerator" effect. Logged-in WordPress users always bypass the cache.</p>
        <p>Cache size: <b><?= (int)($stats['files'] ?? 0) ?></b> files, <b><?= $e(\Fpanel\Service\Stats::bytes((int)($stats['bytes'] ?? 0))) ?></b> on disk.</p>
      </div>
    </section>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b class="fp-tb">Page cache per domain</b>
        <span class="ml-auto text-[11.5px] text-slate-500">Toggle on the domains you want cached.</span></div>
      <table class="fp-fm-table">
        <thead><tr><th>Domain</th><th>Page cache</th><th>HTTPS</th><th class="c-act">Action</th></tr></thead>
        <tbody>
          <?php if (($domains ?? []) === []): ?><tr><td colspan="4" class="is-empty">No domain yet.</td></tr><?php endif; ?>
          <?php foreach (($domains ?? []) as $d): $on = (int)$d['page_cache'] === 1; ?>
            <tr class="fm-item">
              <td class="c-name"><i data-lucide="globe" class="fp-fm-icon"></i><?= $e((string)$d['name']) ?></td>
              <td><span class="fp-code <?= $on ? '' : 'is-warn' ?>"><?= $on ? 'enabled' : 'disabled' ?></span></td>
              <td><span class="fp-code <?= !empty($d['ssl_live']) ? '' : 'is-warn' ?>"><?= !empty($d['ssl_live']) ? 'on' : 'off' ?></span></td>
              <td class="c-act">
                <form method="post" action="/speed/toggle" class="inline">
                  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                  <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                  <input type="hidden" name="on" value="<?= $on ? '0' : '1' ?>">
                  <button class="fp-fm-btn <?= $on ? 'is-danger' : '' ?>"><?= $on ? 'Disable' : 'Enable' ?></button>
                </form>
                <form method="post" action="/speed/purge" class="inline">
                  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                  <input type="hidden" name="domain" value="<?= $e((string)$d['name']) ?>">
                  <button class="fp-fm-btn" title="Delete cached pages for this domain">Purge</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b class="fp-tb">Purge everything</b></div>
      <div class="p-4">
        <form method="post" action="/speed/purge"
              data-confirm="Delete every cached page for all domains?" data-confirm-ok="Purge" data-confirm-danger="1">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="domain" value="">
          <button class="btn-primary h-9"><i data-lucide="trash" class="h-4 w-4"></i><span>Purge all cached pages</span></button>
        </form>
      </div>
    </section>
  </div>
</main>
</body>
</html>
