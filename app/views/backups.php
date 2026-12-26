<?php
/**
 * Files › Backup (full account backups + partial home/database backups).
 *
 * @var array  $me, string $csrf
 * @var array  $data    Backup::listing()
 * @var bool   $ready
 * @var array  $dbs     user's MariaDB databases
 * @var bool   $fullForm
 * @var string|null $error, string|null $ok, string|null $report
 */
use Fpanel\Service\MariaDb;

$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$data  = (array)($data ?? []);
$bkItems = (array)($data['items'] ?? []);
$dOk   = !empty($data['ok']);
$last  = (string)($data['last_log'] ?? '');
$dbs   = (array)($dbs ?? []);
$username = (string)$me['username'];
$fullForm = !empty($fullForm);
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/files-overview">Files</a>
      <span>›</span><span class="is-current">Backup</span>
    </nav>

    <h1 class="fpcp-h1">Backup</h1>
    <p class="fpcp-intro">
      Download a zipped copy of your entire site or a part of your site that you can save to your computer. When you
      backup your website, you have an extra copy of your information in case something happens to your host. For more
      information, read the <a href="/documentation">documentation</a>.
    </p>

    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="fpcp-alert is-ok" role="status"><?= $e($ok) ?></div><?php endif; ?>
    <?php if (!$ready): ?>
      <div class="fpcp-alert is-warn">The backup helper is not installed on this server.</div>
    <?php endif; ?>

    <?php if (($report ?? '') !== ''): ?>
      <section class="fpcp-panel">
        <div class="fpcp-panel-head"><b>Verification report</b><a href="/backups" class="fpcp-panel-x" aria-label="Close">×</a></div>
        <pre class="fpcp-pre"><?= $e((string)$report) ?></pre>
      </section>
    <?php endif; ?>

    <h2 class="fpcp-h2">Full Backup</h2>
    <p class="fpcp-intro">
      A full backup creates an archive of all of your website's files and configuration. Daily automatic backups run
      at <strong>03:17 UTC</strong> and keep the newest 7 archives. You can use this file to move your account to
      another server or to keep a local copy of your files.
    </p>
    <?php if (!$fullForm): ?>
      <a href="/backups?full=1" class="fpcp-btn is-primary">Download a Full Account Backup</a>
    <?php else: ?>
      <section class="fpcp-panel">
        <div class="fpcp-panel-head"><b>Generate a Full Backup</b><a href="/backups" class="fpcp-panel-x" aria-label="Close">×</a></div>
        <form method="post" action="/backups/create" class="fpcp-form fpcp-panel-body">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="keep" value="7">
          <div class="fpcp-field">
            <label for="bk-dest">Backup Destination</label>
            <select id="bk-dest" class="fpcp-input" disabled>
              <option>Home Directory (/var/backups/fpanel)</option>
            </select>
            <p class="fpcp-hint">The archive is stored securely on the server and appears under Backups Available for Download below.</p>
          </div>
          <div class="fpcp-formactions">
            <button type="submit" class="fpcp-btn is-primary" <?= $ready ? '' : 'disabled' ?>>Generate Backup</button>
            <a href="/backups" class="fpcp-back">Cancel</a>
          </div>
        </form>
      </section>
    <?php endif; ?>

    <h2 class="fpcp-h2">Account Backups</h2>
    <p class="fpcp-intro">
      Automatic daily backups are scheduled at 03:17 UTC. The newest archives are listed below. Click a filename to
      download it, or verify/delete it using the actions.
    </p>
    <?php if (!$dOk): ?>
      <div class="fpcp-alert is-error">Failed to load the backup list.</div>
    <?php elseif ($bkItems === []): ?>
      <div class="fpcp-alert is-warn">You do not have any backups available for download yet. Click “Download a Full Account Backup” above.</div>
    <?php else: ?>
      <table class="fpcp-table">
        <thead><tr><th>Archive</th><th>Created (UTC)</th><th>Size</th><th>Actions</th></tr></thead>
        <tbody>
          <?php foreach ($bkItems as $b): ?>
          <tr>
            <td><a href="/backups/download?name=<?= rawurlencode((string)$b['name']) ?>"><?= $e((string)$b['name']) ?></a></td>
            <td><?= $e((string)$b['created_utc']) ?></td>
            <td><?= $e((string)$b['size_human']) ?></td>
            <td class="fpcp-actions-cell">
              <a href="/backups/download?name=<?= rawurlencode((string)$b['name']) ?>" class="fpcp-action"><i data-lucide="download" class="h-3.5 w-3.5"></i>Download</a>
              <form method="post" action="/backups/verify" class="fpcp-inlineform">
                <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                <input type="hidden" name="name" value="<?= $e((string)$b['name']) ?>">
                <button type="submit" class="fpcp-action as-link"><i data-lucide="shield-check" class="h-3.5 w-3.5"></i>Verify</button>
              </form>
              <form method="post" action="/backups/delete" class="fpcp-inlineform"
                    data-confirm="Delete archive <?= $e(addslashes((string)$b['name'])) ?>?" data-confirm-ok="Delete" data-confirm-danger="1">
                <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                <input type="hidden" name="name" value="<?= $e((string)$b['name']) ?>">
                <button type="submit" class="fpcp-action is-danger"><i data-lucide="trash-2" class="h-3.5 w-3.5"></i>Delete</button>
              </form>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
    <details class="fpcp-details">
      <summary>Last run log</summary>
      <pre class="fpcp-pre"><?= $e($last) ?></pre>
    </details>

    <h2 class="fpcp-h2">Partial Backups</h2>
    <div class="fpcp-partial-grid">
      <div>
        <h3 class="fpcp-h3">Download a Home Directory Backup</h3>
        <form method="post" action="/backups/partial/home" class="fpcp-inlineform">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <button type="submit" class="fpcp-btn is-primary">Home Directory</button>
        </form>
        <p class="fpcp-hint">Archives all files in <code>/var/www/<?= $e($username) ?></code> as a compressed <code>.tar.gz</code>.</p>

        <h3 class="fpcp-h3">Download a Database Backup</h3>
        <?php if ($dbs === []): ?>
          <p class="fpcp-hint">You do not have any databases yet. <a href="/databases">Create one</a>.</p>
        <?php else: ?>
          <table class="fpcp-table is-plain">
            <thead><tr><th>Databases</th></tr></thead>
            <tbody>
              <?php foreach ($dbs as $d): ?>
              <tr>
                <td>
                  <form method="post" action="/backups/partial/db" class="fpcp-inlineform">
                    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                    <input type="hidden" name="db" value="<?= (int)$d['id'] ?>">
                    <button type="submit" class="fpcp-linkbtn"><?= $e(MariaDb::physDb($username, (string)$d['name'])) ?></button>
                  </form>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>

        <h3 class="fpcp-h3">Download Email Forwarders</h3>
        <p class="fpcp-hint">Email hosting is not active on this server, so there are no forwarders to back up.</p>
        <h3 class="fpcp-h3">Download Email Filters</h3>
        <table class="fpcp-table is-plain">
          <thead><tr><th>System Filter Info</th></tr></thead>
          <tbody><tr><td class="fpcp-muted">Email hosting is not active on this server.</td></tr></tbody>
        </table>
      </div>

      <div>
        <h3 class="fpcp-h3">Restore a Home Directory Backup</h3>
        <form method="post" action="/backups/partial/home/restore" enctype="multipart/form-data" class="fpcp-restoreform">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="file" name="archive" required accept=".tar.gz,.tgz,.tar,application/gzip,application/x-tar">
          <button type="submit" class="fpcp-btn is-primary">Upload</button>
        </form>
        <p class="fpcp-hint">Extracts an existing home directory backup into <code>/var/www/<?= $e($username) ?></code>, overwriting matching files.</p>

        <h3 class="fpcp-h3">Restore a Database Backup</h3>
        <form method="post" action="/backups/partial/db/restore" enctype="multipart/form-data" class="fpcp-restoreform">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <select name="db" class="fpcp-input" <?= $dbs === [] ? 'disabled' : '' ?>>
            <?php foreach ($dbs as $d): ?>
              <option value="<?= (int)$d['id'] ?>"><?= $e(MariaDb::physDb($username, (string)$d['name'])) ?></option>
            <?php endforeach; ?>
          </select>
          <input type="file" name="sqlfile" required accept=".sql,.gz" <?= $dbs === [] ? 'disabled' : '' ?>>
          <button type="submit" class="fpcp-btn is-primary" <?= $dbs === [] ? 'disabled' : '' ?>>Upload</button>
        </form>
        <p class="fpcp-hint">Imports a <code>.sql</code> or <code>.sql.gz</code> dump into the selected database.</p>

        <h3 class="fpcp-h3">Restore Email Forwarders</h3>
        <p class="fpcp-hint">Email hosting is not active on this server.</p>
        <h3 class="fpcp-h3">Restore Email Filters</h3>
        <p class="fpcp-hint">Email hosting is not active on this server.</p>
      </div>
    </div>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
