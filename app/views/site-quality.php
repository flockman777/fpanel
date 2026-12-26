<?php
/**
 * Metrics › Site Quality Monitoring.
 *
 * @var array  $me, string $csrf
 * @var array  $domains
 * @var array|null $project   selected project row
 * @var array  $rows          SiteQuality::check() results
 * @var bool   $created
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$domains = (array)($domains ?? []);
$project = $project ?? null;
$rows = (array)($rows ?? []);
$badge = static function (int $code): string {
    if ($code === 0) { return '<span class="fpcp-scanstatus is-bad">down</span>'; }
    if ($code >= 400) { return '<span class="fpcp-scanstatus is-bad">' . $code . '</span>'; }
    if ($code >= 300) { return '<span class="fpcp-scanstatus" style="background:#fcf1cf;color:#72570c">' . $code . '</span>'; }
    return '<span class="fpcp-scanstatus is-ok">' . $code . '</span>';
};
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/metrics-overview">Metrics</a>
      <span>›</span><span class="is-current">Site Quality Monitoring</span>
    </nav>
    <h1 class="fpcp-h1">Site Quality Monitoring</h1>
    <p class="fpcp-intro">
      Site Quality Monitoring ensures that your website is accessible and discoverable by scanning it for common issues.
      This helps you diagnose and fix items. Site Quality Monitoring gives you the following benefits:
    </p>
    <ul class="fpcp-list fpcp-check-list">
      <li>1 monitored domain</li>
      <li>Uptime scans every 1 hour</li>
      <li>Full health and performance scans every 1 week</li>
      <li>The ability to manually scan (crawl) 20 pages</li>
    </ul>
    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="fpcp-alert is-ok" role="status"><?= $e($ok) ?></div><?php endif; ?>

    <?php if ($project === null): ?>
      <h2 class="fpcp-h2">Ready to start?</h2>
      <p class="fpcp-intro">Fill out the form below to monitor one of your websites.</p>
      <div class="fpcp-scanpanel" style="max-width:760px">
        <div style="padding:10px 14px;border-bottom:1px solid #dfe4e8;font-weight:700;font-size:12px;letter-spacing:.02em">CREATE YOUR FIRST SITE QUALITY MONITORING PROJECT.</div>
        <form method="post" action="/site-quality" class="fpcp-form" style="padding:14px 16px;max-width:none;gap:11px">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <div class="fpcp-field">
            <label for="sq-domain">Monitored domain <span style="color:#b33">*</span></label>
            <span class="fpcp-hint" style="margin:0">Which domain would you like to monitor?</span>
            <select id="sq-domain" name="domain_id" class="fpcp-input" required>
              <?php foreach ($domains as $d): ?><option value="<?= (int)$d['id'] ?>"><?= $e((string)$d['name']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="fpcp-field">
            <label for="sq-email">Email Address <span style="color:#b33">*</span></label>
            <span class="fpcp-hint" style="margin:0">Send notification emails to this address.</span>
            <input id="sq-email" type="email" name="email" class="fpcp-input" required value="<?= $e((string)($me['email'] ?? '')) ?>">
          </div>
          <label class="fpcp-checkrow"><input type="checkbox" name="agree" value="1" required> I agree to receive notifications from Site Quality Monitoring at the above email address. <span style="color:#b33">*</span></label>
          <button type="submit" class="fpcp-btn is-primary" <?= $domains === [] ? 'disabled' : '' ?>><i data-lucide="plus" class="h-3.5 w-3.5"></i>Create Project</button>
        </form>
      </div>
    <?php else: ?>
      <div class="fpcp-info">
        <div><b>Monitoring project:</b> <?= $e((string)$project['domain_name']) ?> · notifications to <?= $e((string)$project['email']) ?></div>
        <a href="/site-quality?check=<?= (int)$project['id'] ?>" class="fpcp-btn is-primary">Run Check Now</a>
      </div>
      <table class="fpcp-table">
        <thead><tr><th>Domain</th><th>HTTPS</th><th>HTTP</th><th>Latency</th><th>TLS days left</th><th>Checked</th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
          <tr>
            <td><?= $e((string)$r['domain']) ?></td>
            <td><?= $badge((int)$r['https']) ?><?= (int)$r['https'] === 0 && !empty($r['error']) ? ' <span class="fpcp-muted">' . $e((string)$r['error']) . '</span>' : '' ?></td>
            <td><?= $badge((int)$r['http']) ?></td>
            <td><?= (int)$r['ms'] ?> ms</td>
            <td><?= $r['tls_days'] === null ? '—' : ((int)$r['tls_days'] . ' d') ?></td>
            <td class="fpcp-muted"><?= $e((string)$r['checked_at']) ?></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
