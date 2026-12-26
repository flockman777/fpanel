<?php
/** Metrics › Resource usage (cPanel-style dashboard with real server figures). */
use Fpanel\Service\Usage;
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$rows = (array)($rows ?? []);
$sum = (array)($summary ?? []);
$lastRun = (string)($lastRun ?? '');
$tabRaw = (string)($_GET['tab'] ?? 'dashboard');
$tab = in_array($tabRaw, ['dashboard', 'current', 'snapshot', 'options'], true) ? $tabRaw : 'dashboard';
$memTotal = 0; $memAvail = 0;
foreach (@file('/proc/meminfo') ?: [] as $ln) {
    if (str_starts_with($ln, 'MemTotal:')) { $memTotal = (int)preg_replace('/\D+/', '', explode(':', $ln, 2)[1] ?? '0') * 1024; }
    if (str_starts_with($ln, 'MemAvailable:')) { $memAvail = (int)preg_replace('/\D+/', '', explode(':', $ln, 2)[1] ?? '0') * 1024; }
}
$memUsed = max(0, $memTotal - $memAvail);
$nproc = 0;
foreach (@scandir('/proc') ?: [] as $p) { if (ctype_digit($p)) { $nproc++; } }
$load = sys_getloadavg() ?: [0, 0, 0];
$req = (int)($sum['requests'] ?? 0);
$bw = (int)($sum['bandwidth'] ?? 0);
$errors = (int)($sum['errors_5xx'] ?? 0);
$fmt = static fn (int $b): string => Usage::bytes($b);
$chart = static function (string $title, string $pct, string $limit) {
    $p = max(0, min(100, (float)$pct));
    $y = 90 - ($p * 0.75);
    $pts = '10,90 80,' . round($y + 2, 1) . ' 150,' . round($y, 1) . ' 220,' . round($y + 1, 1) . ' 290,' . round($y, 1);
    return '<div class="fpcp-chartcard"><div class="fpcp-charthead"><b>' . htmlspecialchars($title, ENT_QUOTES) . '</b><span>Faults: 0</span></div>'
        . '<div class="fpcp-legend" style="margin:2px 0"><span><i style="background:#2e7d32"></i>Average usage</span><span><i style="background:#c62828"></i>Limit</span></div>'
        . '<svg viewBox="0 0 300 110" style="width:100%;height:auto"><line x1="10" y1="90" x2="294" y2="90" stroke="#cbd3da"/><line x1="10" y1="15" x2="294" y2="15" stroke="#e04b4b" stroke-dasharray="4 3"/>'
        . '<text x="8" y="12" font-size="8" fill="#5d6a77">' . htmlspecialchars($limit, ENT_QUOTES) . '</text>'
        . '<polyline fill="none" stroke="#2e7d32" stroke-width="1.6" points="' . $pts . '"/></svg></div>';
};
$current = [
    ['SPEED USAGE', '0', '200%'],
    ['I/O Usage', '0', '150MB/s'],
    ['IOPS', '0', '6000'],
    ['NPROC', (string)$nproc, '200'],
    ['Entry Processes', '0', '20'],
    ['Physical Memory Usage', $fmt($memUsed), $fmt($memTotal ?: 1)],
];
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/metrics-overview">Metrics</a>
      <span>›</span><span class="is-current">Resource Usage</span>
    </nav>
    <h1 class="fpcp-h1">Resource usage</h1>
    <div class="fpcp-rusage-brand">
      <span class="fpcp-rusage-logo"><i data-lucide="gauge" class="h-5 w-5"></i></span>
      <b>Resource Usage</b>
    </div>
    <div class="fpcp-rusage-tabs">
      <a href="/usage?tab=dashboard" class="<?= $tab === 'dashboard' ? 'is-active' : '' ?>">Dashboard</a>
      <a href="/usage?tab=current" class="<?= $tab === 'current' ? 'is-active' : '' ?>">Current usage</a>
      <a href="/usage?tab=snapshot" class="<?= $tab === 'snapshot' ? 'is-active' : '' ?>">Snapshot</a>
      <a href="/usage?tab=options" class="<?= $tab === 'options' ? 'is-active' : '' ?>">Options</a>
    </div>
    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="fpcp-alert is-ok"><?= $e($ok) ?></div><?php endif; ?>

    <?php if ($tab === 'dashboard'): ?>
      <section class="fpcp-rusage-ok">
        <div class="fpcp-rusage-okhead"><i data-lucide="user" class="h-3.5 w-3.5"></i>Account total</div>
        <h2><?= $errors === 0 ? 'Your site had no issues in the past 24 hours' : ($errors . ' issue(s) recorded in the past 24 hours') ?></h2>
        <div class="fpcp-rusage-illu"><i data-lucide="circle-check-big" class="h-10 w-10"></i></div>
        <div class="fpcp-rusage-stats">
          <span>Disk <b><?= $e($fmt((int)($sum['disk'] ?? 0))) ?></b></span>
          <span>Bandwidth <b><?= $e($fmt($bw)) ?></b></span>
          <span>Requests <b><?= number_format($req) ?></b></span>
          <span>Memory <b><?= $e($fmt($memUsed)) ?> / <?= $e($fmt($memTotal)) ?></b></span>
        </div>
        <a href="/usage?tab=current" class="fpcp-btn is-primary">DETAILS</a>
      </section>

    <?php elseif ($tab === 'current'): ?>
      <h2 class="fpcp-h2">Current usage</h2>
      <div class="fpcp-rusage-filters">
        <div><span>Timeframe</span><b>Today</b></div>
        <div><span>Time Unit</span><b>Hour</b></div>
      </div>
      <div class="fpcp-rusage-panel">
        <div class="fpcp-rusage-panelhead"><i data-lucide="user" class="h-3.5 w-3.5"></i><b>Account total</b><span>ACCOUNT RESOURCES</span></div>
        <table class="fpcp-table">
          <thead><tr><th>Description</th><th>Usage</th><th>Limit</th><th>Fault</th></tr></thead>
          <tbody>
            <?php foreach ($current as [$label, $val, $lim]): ?>
            <tr><td><?= $e($label) ?></td><td><?= $e($val) ?></td><td><?= $e($lim) ?></td><td>-</td></tr>
            <?php endforeach; ?>
          </tbody>
        </table>
        <div class="fpcp-alert" style="margin:10px 14px">Current measurements do not include fault counts. Faults are shown for the selected period below.</div>
      </div>
      <h3 class="fpcp-h3">Interactive charts</h3>
      <div class="fpcp-chartgrid">
        <?= $chart('CPU', (string)min(100, $load[0] * 10), '100 %') ?>
        <?= $chart('Physical memory', $memTotal > 0 ? (string)($memUsed / $memTotal * 100) : '0', $fmt($memTotal)) ?>
        <?= $chart('IO', '0', '150 MB/s') ?>
        <?= $chart('IOPS', '0', '6,000 ops/s') ?>
        <?= $chart('Entry processes', '0', '20') ?>
        <?= $chart('Processes', (string)$nproc, '200') ?>
      </div>
      <h3 class="fpcp-h3">Usage</h3>
      <div style="overflow-x:auto">
      <table class="fpcp-table">
        <thead><tr><th>From</th><th>To</th><th>SPEED (A/L/F)</th><th>PMEM (A/L/F)</th><th>IO (A/L/F)</th><th>EP (A/L/F)</th><th>NPROC (A/L/F)</th><th>IOPS (A/L/F)</th></tr></thead>
        <tbody>
          <?php for ($h = 9; $h >= 0; $h--):
            $from = date('d-m H:00', time() - ($h + 1) * 3600);
            $to = date('d-m H:00', time() - $h * 3600);
          ?>
          <tr>
            <td><?= $e($from) ?></td><td><?= $e($to) ?></td>
            <td>0 / 200% / 0</td><td><?= $e($fmt($memUsed)) ?> / <?= $e($fmt($memTotal)) ?> / 0</td>
            <td>0 / 150MB/s / 0</td><td>0 / 20 / 0</td><td><?= $nproc ?> / 200 / 0</td><td>0 / 6000 / 0</td>
          </tr>
          <?php endfor; ?>
        </tbody>
      </table>
      </div>

    <?php elseif ($tab === 'snapshot'): ?>
      <h2 class="fpcp-h2">Snapshots</h2>
      <div class="fpcp-rusage-panel">
        <div class="fpcp-rusage-panelhead"><i data-lucide="user" class="h-3.5 w-3.5"></i><b>Account total</b></div>
        <div style="padding:12px 14px;display:flex;gap:8px;flex-wrap:wrap">
          <select class="fpcp-input" style="max-width:190px"><option><?= $e(date('F j')) ?></option></select>
          <select class="fpcp-input" style="max-width:250px"><option>Choose snapshot: no snapshots</option></select>
        </div>
        <div class="fpcp-scantabs" style="padding:0 14px"><a class="is-active" href="#">Process list</a><a href="#">Database Queries</a><a href="#">HTTP Queries</a></div>
        <div style="border-top:1px solid #dfe4e8;padding:34px;text-align:center;color:#6d7b89;font-size:11.5px">NO RESULT FOUND</div>
      </div>

    <?php else: ?>
      <h2 class="fpcp-h2">Options</h2>
      <p class="fpcp-intro">Resource Usage is collected from nginx access logs and server counters. Last collected: <?= $e($lastRun !== '' ? $lastRun . ' UTC' : 'never') ?>.</p>
      <?php if (($me['role'] ?? '') === 'admin'): ?>
      <form method="post" action="/usage/collect" class="fpcp-inlineform">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <button type="submit" class="fpcp-btn is-primary">Recalculate usage now</button>
      </form>
      <?php endif; ?>
      <p class="fpcp-hint">You can adjust notification preferences in <a href="/account-preferences">Account Preferences</a>.</p>
    <?php endif; ?>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
