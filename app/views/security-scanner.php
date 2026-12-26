<?php
/**
 * Security › Open-source malware scanner (ClamAV).
 *
 * @var array  $me, string $csrf
 * @var bool   $available
 * @var array|null $result
 * @var array  $history
 * @var string $tab  malicious|scan|history
 * @var string|null $error
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$tab = in_array(($tab ?? 'malicious'), ['malicious', 'scan', 'history'], true) ? (string)$tab : 'malicious';
$history = (array)($history ?? []);
$result = $result ?? null;
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/security-overview">Security</a>
      <span>›</span><span class="is-current">Malware Scanner</span>
    </nav>
    <div class="fpcp-scanbrand">
      <div class="fpcp-scanlogo"><i data-lucide="shield-check" class="h-6 w-6"></i></div>
      <div class="fpcp-scanbrandtxt">
        <b>ClamAV <span>Scanner</span></b>
        <small>Open-source malware scanner</small>
      </div>
      <div class="fpcp-scanbrandtabs">
        <a href="/security-scanner" class="<?= $tab !== 'history' ? 'is-active' : '' ?>">Malware Scanner</a>
        <a href="/security-overview">Proactive Defense</a>
      </div>
      <span class="fpcp-right fpcp-muted"><?= $available ? 'ClamAV ready' : 'ClamAV missing' ?></span>
    </div>
    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error" role="alert"><?= $e($error) ?></div><?php endif; ?>

    <div class="fpcp-scantabs">
      <a href="/security-scanner?tab=malicious" class="<?= $tab === 'malicious' ? 'is-active' : '' ?>">MALICIOUS</a>
      <a href="/security-scanner?tab=scan" class="<?= $tab === 'scan' ? 'is-active' : '' ?>">SCAN</a>
      <a href="/security-scanner?tab=history" class="<?= $tab === 'history' ? 'is-active' : '' ?>">HISTORY</a>
    </div>

    <?php if ($tab === 'scan'): ?>
      <h2 class="fpcp-h2">Scan your files</h2>
      <p class="fpcp-intro">ClamAV scans <code>/var/www/<?= $e((string)$me['username']) ?></code> recursively on demand. Files larger than 20 MB are skipped; the scan stops after 4 minutes.</p>
      <form method="post" action="/security-scanner" class="fpcp-inlineform">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <input type="hidden" name="tab" value="scan">
        <button type="submit" class="fpcp-btn is-primary" <?= $available ? '' : 'disabled' ?>><i data-lucide="scan" class="h-3.5 w-3.5"></i>Start Scan</button>
      </form>
      <?php if (is_array($result)): ?>
        <h3 class="fpcp-h3">Last scan result</h3>
        <p class="fpcp-tagline">
          Scanned <?= (int)($result['scanned'] ?? 0) ?> file(s) ·
          Malicious: <b><?= (int)($result['infected'] ?? 0) ?></b> ·
          Output:
        </p>
        <pre class="fpcp-pre"><?= $e((string)($result['output'] ?? '(no output)')) ?></pre>
      <?php endif; ?>

    <?php elseif ($tab === 'history'): ?>
      <h2 class="fpcp-h2">Scan History</h2>
      <table class="fpcp-table">
        <thead><tr><th>Scan date</th><th>Type</th><th>Scanned</th><th>Malicious</th><th>Status</th></tr></thead>
        <tbody>
          <?php if ($history === []): ?>
            <tr class="fpcp-emptyrow"><td colspan="5">NO RESULT FOUND</td></tr>
          <?php endif; ?>
          <?php foreach ($history as $h): ?>
          <tr>
            <td><?= $e((string)($h['time'] ?? '')) ?></td>
            <td>Manual scan</td>
            <td><?= (int)($h['scanned'] ?? 0) ?></td>
            <td><?= (int)($h['infected'] ?? 0) ?></td>
            <td><span class="fpcp-scanstatus <?= ((int)($h['infected'] ?? 0) > 0) ? 'is-bad' : 'is-ok' ?>"><?= ((int)($h['infected'] ?? 0) > 0) ? 'Malicious found' : 'Clean' ?></span></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

    <?php else: ?>
      <h2 class="fpcp-h2" style="margin-top:8px">Malicious</h2>
      <p class="fpcp-hint" style="margin-top:-6px">Malware detected by ClamAV</p>
      <div class="fpcp-searchrow">
        <span class="fpcp-btn is-soft is-sm">Timeframe</span>
        <span class="fpcp-btn is-soft is-sm">Status</span>
        <input type="search" class="fpcp-input" placeholder="Search" data-table-filter="#malware-table" aria-label="Search detections">
      </div>
      <div class="fpcp-scanpanel">
        <table class="fpcp-table is-plain" id="malware-table" style="margin:0">
          <thead><tr><th style="width:32px"><input type="checkbox" aria-label="Select all"></th><th>Scan date</th><th>Type</th><th>Malicious</th><th>Reason</th><th>Status</th><th>Actions</th></tr></thead>
          <tbody>
            <?php if ($history === []): ?>
              <tr class="fpcp-emptyrow" style="background:#fff"><td colspan="7" style="text-align:center;padding:34px 10px;background:#fff !important;color:#6d7b89">NO RESULT FOUND</td></tr>
            <?php endif; ?>
            <?php foreach ($history as $h): if ((int)($h['infected'] ?? 0) <= 0) { continue; } ?>
            <tr>
              <td><input type="checkbox" aria-label="Select"></td>
              <td><?= $e((string)($h['time'] ?? '')) ?></td>
              <td>Manual scan</td>
              <td><b><?= (int)$h['infected'] ?></b></td>
              <td><?= $e((string)($h['reason'] ?? 'ClamAV detection')) ?></td>
              <td><span class="fpcp-scanstatus is-bad">Malicious</span></td>
              <td><a href="/security-scanner?tab=history">View details</a></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php if ($history !== []): ?>
        <p class="fpcp-hint">ClamAV is free and open source (GPLv2). Detections are stored locally on this server.</p>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
