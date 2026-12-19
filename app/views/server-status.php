<?php
/** Server Status — uptime, load, memory, disk and service health. */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$pct = static fn (float $used, float $total): int => $total > 0 ? (int)round($used / $total * 100) : 0;
$usedMem = $s['mem_total_kb'] - $s['mem_avail_kb'];
$usedDisk = $s['disk_total'] - $s['disk_free'];
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">
    <div class="fp-fm-top">
      <h1 class="fp-fm-title">Server Status</h1>
      <span class="fp-du-total"><?= $e($s['hostname']) ?> · <?= $e($s['ip']) ?></span>
    </div>
    <nav class="fp-fm-crumbs"><a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a><span class="sep">›</span><span class="is-current">Server Status</span></nav>

    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
      <section class="fp-fm-pane p-4"><p class="text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Uptime</p><p class="mt-1 text-lg font-bold text-slate-800"><?= $e($s['uptime']) ?></p></section>
      <section class="fp-fm-pane p-4"><p class="text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Load average</p><p class="mt-1 text-lg font-bold text-slate-800"><?= $e($s['load']) ?></p><p class="text-[11.5px] text-slate-500"><?= (int)$s['cores'] ?> CPU cores</p></section>
      <section class="fp-fm-pane p-4"><p class="text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Memory</p><p class="mt-1 text-lg font-bold text-slate-800"><?= number_format($usedMem / 1048576, 1) ?> / <?= number_format($s['mem_total_kb'] / 1048576, 1) ?> GB</p><div class="fp-wp-progress mt-1"><span style="width:<?= $pct($usedMem, max(1, $s['mem_total_kb'])) ?>%"></span></div></section>
      <section class="fp-fm-pane p-4"><p class="text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Disk</p><p class="mt-1 text-lg font-bold text-slate-800"><?= number_format($usedDisk / 1073741824, 1) ?> / <?= number_format($s['disk_total'] / 1073741824, 0) ?> GB</p><div class="fp-wp-progress mt-1"><span style="width:<?= $pct($usedDisk, max(1, $s['disk_total'])) ?>%"></span></div></section>
    </div>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Services</b><span class="ml-auto text-[11.5px] text-slate-500">PHP <?= $e($s['php']) ?> · kernel <?= $e($s['kernel']) ?></span></div>
      <table class="fp-fm-table">
        <thead><tr><th>Service</th><th>Status</th></tr></thead>
        <tbody>
          <?php foreach ($s['services'] as $name => $state): ?>
            <tr class="fm-item"><td class="c-name"><i data-lucide="server" class="fp-fm-icon"></i><?= $e($name) ?></td>
              <td><span class="fp-code <?= $state === 'active' ? '' : 'is-bad' ?>"><?= $e($state) ?></span></td></tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>
    <p class="text-[11.5px] text-slate-500">Live snapshot taken when this page is loaded. For traffic detail see <a href="/metrics" class="font-medium text-brand-600 hover:underline">Metrics</a>.</p>
  </div>
</main>
</body>
