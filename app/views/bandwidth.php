<?php
/**
 * Metrics › Bandwidth (24h / week / year graphs + monthly breakdown).
 * @var array $me, array $report, string $csrf
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$report = (array)($report ?? []);
$hours = (array)($report['hours'] ?? []);
$days = (array)($report['days'] ?? []);
$months = (array)($report['months'] ?? []);
$sizes = ['B', 'KB', 'MB', 'GB', 'TB'];
$fmt = static function (int $b) use ($sizes): string {
    $v = (float)$b; $i = 0;
    while ($v >= 1024 && $i < count($sizes) - 1) { $v /= 1024; $i++; }
    return ($i === 0 ? (string)$b : number_format($v, 2)) . ' ' . $sizes[$i];
};
$svgGraph = static function (array $vals, array $labels, string $unit = 'MB/min.') use ($fmt): string {
    $max = max(1, max($vals ?: [0]));
    $w = 760; $h = 180; $padL = 64; $padB = 26; $padT = 8;
    $pts = [];
    $n = max(2, count($vals));
    foreach (array_values($vals) as $i => $v) {
        $x = $padL + ($w - $padL - 10) * $i / ($n - 1);
        $y = $h - $padB - ($h - $padB - $padT) * ($max > 0 ? $v / $max : 0);
        $pts[] = round($x, 1) . ',' . round($y, 1);
    }
    $poly = implode(' ', $pts);
    $axis = '';
    $step = max(1, (int)floor($n / 6));
    foreach (array_values($labels) as $i => $lab) {
        if ($i % $step !== 0 && $i !== $n - 1) { continue; }
        $x = $padL + ($w - $padL - 10) * $i / ($n - 1);
        $axis .= '<text x="' . round($x, 1) . '" y="' . ($h - 8) . '" font-size="9" text-anchor="middle" fill="#65727f">' . htmlspecialchars($lab, ENT_QUOTES) . '</text>';
    }
    $ticks = '';
    for ($t = 0; $t <= 3; $t++) {
        $val = $max * $t / 3;
        $y = $h - $padB - ($h - $padB - $padT) * $t / 3;
        $ticks .= '<text x="' . ($padL - 6) . '" y="' . round($y + 3, 1) . '" font-size="9" text-anchor="end" fill="#65727f">' . htmlspecialchars(($t === 0 ? '0' : $fmt((int)$val)), ENT_QUOTES) . '</text>';
        $ticks .= '<line x1="' . $padL . '" y1="' . round($y, 1) . '" x2="' . ($w - 10) . '" y2="' . round($y, 1) . '" stroke="#e8ecef" stroke-width="1"/>';
    }
    return '<svg viewBox="0 0 ' . $w . ' ' . $h . '" style="width:100%;max-width:860px;height:auto;display:block" role="img" aria-label="Bandwidth graph">' . $ticks
        . '<polyline fill="none" stroke="#2d78b8" stroke-width="1.4" points="' . $poly . '"/>' . $axis . '</svg>';
};
$hourLabels = [];
for ($i = 0; $i < 24; $i++) { $hourLabels[] = date('g:i A', time() - 24 * 3600 + $i * 3600); }
$dayLabels = [];
for ($i = 0; $i < 7; $i++) { $dayLabels[] = date('D (j)', time() - 7 * 86400 + $i * 86400); }
$monthLabels = array_keys($months);
$cur = (string)($report['cur_month'] ?? date('Y-m'));
$prev = (string)($report['prev_month'] ?? date('Y-m', strtotime('-1 month')));
$domains = (array)($report['domains'] ?? []);
$prevDomains = $domains;
usort($prevDomains, static fn (array $a, array $b): int => ($b['month'][$prev] ?? 0) <=> ($a['month'][$prev] ?? 0));
$colors = ['#e53935','#8bc34a','#2196f3','#3949ab','#ffeb3b','#d81b60','#00bcd4','#ff9800','#9c27b0','#607d8b','#cddc39','#795548'];
$curTotal = (int)($report['total'] ?? 0);
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/metrics-overview">Metrics</a>
      <span>›</span><span class="is-current">Bandwidth</span>
    </nav>
    <h1 class="fpcp-h1">Bandwidth</h1>
    <p class="fpcp-intro">
      This function allows you to see the bandwidth usage for your site. It shows the current month's bandwidth usage,
      as well as your total bandwidth usage. This includes all HTTP (web) traffic and other services. All times are in
      the “<?= $e((string)($report['timezone'] ?? 'UTC')) ?>” time zone.
    </p>

    <h2 class="fpcp-h2">Past 24 hours</h2>
    <?= $svgGraph(array_values($hours), $hourLabels) ?>
    <div class="fpcp-legend"><span><i style="background:#2d78b8"></i>HTTP</span><span><i style="background:#ff8f00"></i>FTP</span><span><i style="background:#2e7d32"></i>IMAP</span><span><i style="background:#c62828"></i>POP3</span><span><i style="background:#6a1b9a"></i>SMTP</span></div>

    <h2 class="fpcp-h2">Past week</h2>
    <?= $svgGraph(array_values($days), $dayLabels) ?>
    <div class="fpcp-legend"><span><i style="background:#2d78b8"></i>HTTP</span><span><i style="background:#ff8f00"></i>FTP</span></div>

    <h2 class="fpcp-h2">Past year</h2>
    <?= $svgGraph(array_values($months), $monthLabels) ?>
    <div class="fpcp-legend"><span><i style="background:#2d78b8"></i>HTTP</span><span><i style="background:#ff8f00"></i>FTP</span></div>

    <?php foreach ([[$prev, 'prev'], [$cur, 'cur']] as [$ym, $which]): if ($ym === '') continue; $rowsD = $which === 'prev' ? $prevDomains : $domains; usort($rowsD, static fn ($a, $b) => ($b['month'][$ym] ?? 0) <=> ($a['month'][$ym] ?? 0)); $sum = array_sum(array_map(static fn ($d) => (int)($d['month'][$ym] ?? 0), $rowsD)); ?>
      <h2 class="fpcp-h2"><?= $e(date('F Y', strtotime($ym . '-01'))) ?></h2>
      <div class="fpcp-bw-month">
        <div class="fpcp-bw-list">
          <?php foreach ($rowsD as $idx => $d): $bytes = (int)($d['month'][$ym] ?? 0); ?>
            <div><i style="background:<?= $colors[$idx % count($colors)] ?>"></i><span><?= $which === 'cur' ? 'HTTP' : 'HTTP' ?> - <?= $e((string)$d['domain']) ?></span><b><?= $e($fmt($bytes)) ?></b></div>
          <?php endforeach; ?>
          <div><i style="background:#ff8f00"></i><span>FTP</span><b>0 bytes</b></div>
          <div><i style="background:#2e7d32"></i><span>IMAP</span><b>0 bytes</b></div>
          <div><i style="background:#c62828"></i><span>POP3</span><b>0 bytes</b></div>
          <div><i style="background:#6a1b9a"></i><span>SMTP</span><b>0 bytes</b></div>
          <div style="font-weight:700"><i style="visibility:hidden"></i><span>Total - All Services</span><b><?= $e($fmt($which === 'cur' ? $curTotal : $sum)) ?></b></div>
        </div>
        <?php
        $grad = []; $acc = 0; $tot = max(1, $which === 'cur' ? $curTotal : $sum);
        foreach ($rowsD as $idx => $d) {
            $b = (int)($d['month'][$ym] ?? 0);
            if ($b <= 0) continue;
            $start = $acc / $tot * 100; $acc += $b; $end = $acc / $tot * 100;
            $grad[] = $colors[$idx % count($colors)] . ' ' . round($start, 2) . '% ' . round($end, 2) . '%';
        }
        if ($grad === []) { $grad[] = '#e7ebee 0% 100%'; }
        ?>
        <div class="fpcp-pie" style="background:conic-gradient(<?= implode(',', $grad) ?>)"></div>
      </div>
    <?php endforeach; ?>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
