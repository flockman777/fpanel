<?php
/** Site Quality Monitoring — on-demand HTTP/TLS check per domain. */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$badge = static function (int $code): string {
    if ($code === 0) { return '<span class="fp-code is-bad">down</span>'; }
    if ($code >= 400) { return '<span class="fp-code is-bad">' . $code . '</span>'; }
    if ($code >= 300) { return '<span class="fp-code is-warn">' . $code . '</span>'; }
    return '<span class="fp-code">' . $code . '</span>';
};
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">
    <div class="fp-fm-top">
      <h1 class="fp-fm-title">Site Quality Monitoring</h1>
      <a href="/site-quality" class="fp-fm-btn ml-auto"><i data-lucide="refresh-cw" class="h-4 w-4"></i><span>Reload</span></a>
    </div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><a href="/metrics">Metrics</a>
      <span class="sep">›</span><span class="is-current">Site Quality Monitoring</span>
    </nav>
    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Checks</b>
        <span class="ml-auto text-[11.5px] text-slate-500">HTTPS response, latency, HTTP→HTTPS redirect, certificate expiry. Runs only when you open this page.</span></div>
      <table class="fp-fm-table">
        <thead><tr><th>Domain</th><th>HTTPS</th><th>HTTP</th><th class="c-size">Latency</th><th class="c-size">TLS left</th><th>Checked</th></tr></thead>
        <tbody>
          <?php if ($rows === []): ?><tr><td colspan="6" class="is-empty">No domain yet.</td></tr><?php endif; ?>
          <?php foreach ($rows as $r): ?>
            <tr class="fm-item">
              <td class="c-name"><i data-lucide="globe" class="fp-fm-icon"></i><?= $e($r['domain']) ?></td>
              <td><?= $badge((int)$r['https']) ?><?= $r['https'] === 0 && $r['error'] ? ' <span class="text-[11px] text-rose-600">' . $e($r['error']) . '</span>' : '' ?></td>
              <td><?= $badge((int)$r['http']) ?></td>
              <td class="c-size"><?= (int)$r['ms'] ?> ms</td>
              <td class="c-size"><?= $r['tls_days'] === null ? '—' : ((int)$r['tls_days'] . ' d') ?></td>
              <td style="font-size:11.5px;color:#5a6d7c"><?= $e($r['checked_at']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>
  </div>
</main>
</body>
