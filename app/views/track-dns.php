<?php
/**
 * Track DNS — resolve a hostname (cPanel: Advanced > Track DNS).
 *
 * @var array $me, array $s, string $csrf
 * @var string $host
 * @var array|null $result  Advanced::lookup()
 */
use Fpanel\Service\Advanced;
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$r = $result;
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">
    <div class="fp-fm-top">
      <h1 class="fp-fm-title">Track DNS</h1>
      <form method="get" action="/track-dns" class="fp-fm-path">
        <label for="h">Hostname</label>
        <input id="h" name="host" value="<?= $e($host) ?>" placeholder="fpanel.my.id" class="input font-mono" required>
        <button class="fp-fm-go">Lookup</button>
      </form>
    </div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><span class="is-current">Track DNS</span>
    </nav>

    <?php if (is_array($r)): ?>
      <?php if (!$r['ok']): ?>
        <p class="fp-fm-alert is-error"><?= $e((string)$r['error']) ?></p>
      <?php else: ?>
        <section class="fp-fm-pane">
          <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Results for <?= $e((string)$r['host']) ?></b></div>
          <table class="fp-fm-table">
            <thead><tr><th class="w-28">Record</th><th>Value</th></tr></thead>
            <tbody>
              <?php foreach (['A', 'AAAA', 'CNAME', 'MX', 'NS', 'TXT'] as $t): ?>
                <?php if (($r[$t] ?? []) !== []): ?>
                  <?php foreach ($r[$t] as $val): ?>
                    <tr><td><b><?= $e($t) ?></b></td><td style="font-family:ui-monospace,Menlo,monospace;font-size:12px"><?= $e((string)$val) ?></td></tr>
                  <?php endforeach; ?>
                <?php endif; ?>
              <?php endforeach; ?>
              <?php if (($r['A'] ?? []) === [] && ($r['AAAA'] ?? []) === []): ?>
                <tr><td colspan="2" class="is-empty">No A/AAAA record found.</td></tr>
              <?php endif; ?>
              <?php if (($r['ptr'] ?? '') !== ''): ?>
                <tr><td><b>Reverse</b></td><td style="font-family:ui-monospace,Menlo,monospace;font-size:12px"><?= $e((string)$r['ptr']) ?></td></tr>
              <?php endif; ?>
            </tbody>
          </table>
        </section>
      <?php endif; ?>
    <?php else: ?>
      <section class="fp-fm-pane p-6 text-sm text-slate-500">
        Enter a hostname above to see its A, AAAA, CNAME, MX, NS and TXT records.
      </section>
    <?php endif; ?>
  </div>
</main>
</body>
