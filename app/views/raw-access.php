<?php
/**
 * Metrics › Raw Access.
 *
 * @var array  $me, string $csrf
 * @var array  $rows      domains logs (domain, ssl, updated, size, linked)
 * @var array  $archives  rotated .gz logs
 * @var array  $settings  prefs
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$rows = (array)($rows ?? []);
$archives = (array)($archives ?? []);
$settings = (array)($settings ?? []);
$sz = static fn (int $b): string => $b >= 1048576 ? number_format($b / 1048576, 2) . ' MB' : ($b >= 1024 ? number_format($b / 1024, 2) . ' KB' : $b . ' B');
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/metrics-overview">Metrics</a>
      <span>›</span><span class="is-current">Raw Access</span>
    </nav>
    <h1 class="fpcp-h1">Raw Access</h1>
    <p class="fpcp-intro">
      Raw Access Logs allow you to see who has visited your website without displaying graphs, charts, or other
      graphics. You can use the Raw Access Logs menu to download a zipped version of the server's access log for your
      site. This can be very useful when you want to quickly see who has visited your site.
    </p>
    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="fpcp-alert is-ok" role="status"><?= $e($ok) ?></div><?php endif; ?>

    <h2 class="fpcp-h2">Configure Logs</h2>
    <form method="post" action="/raw-access/settings" class="fpcp-form" style="max-width:760px">
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <label class="fpcp-checkrow"><input type="checkbox" name="archive" value="1" <?= !empty($settings['archive']) ? 'checked' : '' ?>> Archive log files to your home directory after the system processes statistics. The system currently processes logs every 24 hours.</label>
      <label class="fpcp-checkrow"><input type="checkbox" name="remove_previous" value="1" <?= !empty($settings['remove_previous']) ? 'checked' : '' ?>> Remove the previous month's archived logs from your home directory at the end of each month.</label>
      <label class="fpcp-checkrow"><input type="checkbox" name="custom_retention" value="1" <?= !empty($settings['custom_retention']) ? 'checked' : '' ?>> Set a custom retention period for archived logs. <span class="fpcp-hint">Current retention: server default (indefinite - no automatic removal).</span></label>
      <p class="fpcp-hint">Raw log retention on this server is managed by logrotate (rotated files stay in <code>/var/log/nginx/fpanel</code>).</p>
      <button type="submit" class="fpcp-btn is-primary">Save</button>
    </form>

    <h2 class="fpcp-h2">Download Current Raw Access Logs</h2>
    <div class="fpcp-alert is-warn" style="background:#fcf6df;border-color:#ecdaa3;color:#5e4c11">
      <i data-lucide="info" class="h-3.5 w-3.5" style="vertical-align:-2px"></i>
      Raw logs may only contain a few hours' worth of data because they are discarded after the system processes them. If archiving is enabled, the system archives the raw log data before the system discards it.
    </div>
    <p class="fpcp-intro">Click the domain name that corresponds to the raw access log that you want to download.</p>
    <table class="fpcp-table">
      <thead><tr><th>Domain</th><th>Last Update</th><th>Disk Usage</th><th>Linked Domains</th></tr></thead>
      <tbody>
        <?php if ($rows === []): ?><tr class="fpcp-emptyrow"><td colspan="4">No raw access logs are available yet.</td></tr><?php endif; ?>
        <?php foreach ($rows as $r): ?>
        <tr>
          <td><a href="/raw-access/download?domain=<?= rawurlencode((string)$r['domain']) ?>&amp;ssl=<?= !empty($r['ssl']) ? '1' : '0' ?>"><?= $e((string)$r['domain']) ?></a><?= !empty($r['ssl']) ? ' (SSL)' : '' ?></td>
          <td><?= $e((string)($r['updated'] ?? '—')) ?></td>
          <td><?= !empty($r['size']) ? $e($sz((int)$r['size'])) : 'None' ?></td>
          <td><?= $e((string)($r['linked'] ?? '')) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <h2 class="fpcp-h2">Archived Raw Logs</h2>
    <p class="fpcp-intro">Click on a log archive to download it, or use the delete button to remove it.</p>
    <table class="fpcp-table">
      <thead><tr><th>Archive</th><th>Date Created</th><th>Actions</th></tr></thead>
      <tbody>
        <?php if ($archives === []): ?><tr class="fpcp-emptyrow"><td colspan="3">No archived raw logs are available.</td></tr><?php endif; ?>
        <?php foreach ($archives as $a): ?>
        <tr>
          <td><a href="/raw-access/download?file=<?= rawurlencode((string)$a['file']) ?>"><?= $e((string)$a['name']) ?></a></td>
          <td><?= $e((string)$a['date']) ?></td>
          <td>
            <form method="post" action="/raw-access/archive/delete" class="fpcp-inlineform"
                  data-confirm="Delete archived log <?= $e(addslashes((string)$a['file'])) ?>?" data-confirm-title="Delete archive" data-confirm-ok="Delete" data-confirm-danger="1">
              <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
              <input type="hidden" name="file" value="<?= $e((string)$a['file']) ?>">
              <button type="submit" class="fpcp-action is-danger"><i data-lucide="trash-2" class="h-3.5 w-3.5"></i>Delete</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
