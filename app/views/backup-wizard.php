<?php
/**
 * Files › Backup Wizard (Back Up / Restore, 3 steps).
 *
 * @var array  $me, string $csrf
 * @var int    $step     1|2|3
 * @var string $action   backup|restore
 * @var string $kind     full|home|db
 * @var array  $dbs      user's MariaDB databases
 * @var array|null $result  ['ok'=>bool,'message'=>string,'download'=>?string]
 * @var string|null $error, string|null $ok
 */
use Fpanel\Service\MariaDb;

$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$step = max(1, min(3, (int)($step ?? 1)));
$action = ($action ?? '') === 'restore' ? 'restore' : 'backup';
$kind = in_array(($kind ?? ''), ['full', 'home', 'db'], true) ? (string)$kind : '';
$dbs = (array)($dbs ?? []);
$username = (string)$me['username'];
$result = $result ?? null;
$stepLabels = ['Back Up or Restore', 'Full or Partial Backup', 'Download'];
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/files-overview">Files</a>
      <span>›</span><span class="is-current">Backup Wizard</span>
    </nav>

    <h1 class="fpcp-h1">Backup Wizard</h1>

    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="fpcp-alert is-ok" role="status"><?= $e($ok) ?></div><?php endif; ?>

    <h2 class="fpcp-h2">Steps:</h2>
    <?php if ($step === 3 && $action === 'restore') { $stepLabels[2] = 'Restore'; } ?>
    <ol class="fpcp-steps">
      <?php for ($i = 1; $i <= 3; $i++): ?>
        <li class="<?= $i === $step ? 'is-active' : ($i < $step ? 'is-done' : '') ?>">
          <span class="fpcp-stepnum"><?= $i ?></span>
          <span class="fpcp-steplabel"><?= $e($stepLabels[$i - 1]) ?></span>
        </li>
      <?php endfor; ?>
    </ol>

    <?php if ($step === 1): ?>
      <div class="fpcp-two-col">
        <div>
          <h3 class="fpcp-h3">Back Up</h3>
          <p class="fpcp-intro">This feature allows you to download a compressed copy of all or part of your website.</p>
          <p class="fpcp-intro">The system will include the following items in the backup file:</p>
          <ul class="fpcp-list">
            <li>The home directory.</li>
            <li>Databases.</li>
            <li>Email forwarder configurations.</li>
            <li>Email filter configurations.</li>
          </ul>
          <a href="/backup-wizard?step=2&amp;action=backup" class="fpcp-btn is-primary">Back Up</a>
        </div>
        <div>
          <h3 class="fpcp-h3">Restore</h3>
          <p class="fpcp-intro">This feature allows you to upload an existing partial backup file in order to restore parts of your website.</p>
          <p class="fpcp-intro">The system will restore the following items if they exist in the backup file:</p>
          <ul class="fpcp-list">
            <li>The home directory.</li>
            <li>Databases.</li>
            <li>Email forwarder configurations.</li>
            <li>Email filter configurations.</li>
          </ul>
          <a href="/backup-wizard?step=2&amp;action=restore" class="fpcp-btn is-primary">Restore</a>
        </div>
      </div>

    <?php elseif ($step === 2 && $action === 'backup'): ?>
      <h2 class="fpcp-h2">Step 2: Full or Partial Backup</h2>
      <div class="fpcp-two-col">
        <div>
          <h3 class="fpcp-h3">Full Backup</h3>
          <p class="fpcp-intro">Create a full account archive (panel database, website files, MariaDB dumps, nginx configuration and certificates).</p>
          <form method="post" action="/backup-wizard" class="fpcp-inlineform">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="step" value="3">
            <input type="hidden" name="action" value="backup">
            <input type="hidden" name="kind" value="full">
            <button type="submit" class="fpcp-btn is-primary">Generate Full Backup</button>
          </form>
        </div>
        <div>
          <h3 class="fpcp-h3">Partial Backup</h3>
          <p class="fpcp-intro">Choose the part of your account you want to download.</p>
          <form method="post" action="/backup-wizard" class="fpcp-inlineform" style="margin-bottom:10px">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="step" value="3">
            <input type="hidden" name="action" value="backup">
            <input type="hidden" name="kind" value="home">
            <button type="submit" class="fpcp-btn is-primary">Home Directory</button>
          </form>
          <form method="post" action="/backup-wizard" class="fpcp-form" style="max-width:420px">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="step" value="3">
            <input type="hidden" name="action" value="backup">
            <input type="hidden" name="kind" value="db">
            <label for="bw-db">Database</label>
            <select id="bw-db" name="db" class="fpcp-input" <?= $dbs === [] ? 'disabled' : '' ?>>
              <?php foreach ($dbs as $d): ?>
                <option value="<?= (int)$d['id'] ?>"><?= $e(MariaDb::physDb($username, (string)$d['name'])) ?></option>
              <?php endforeach; ?>
            </select>
            <button type="submit" class="fpcp-btn is-primary" <?= $dbs === [] ? 'disabled' : '' ?>>Database</button>
          </form>
          <?php if ($dbs === []): ?><p class="fpcp-hint">You do not have any databases yet.</p><?php endif; ?>
        </div>
      </div>
      <p><a href="/backup-wizard" class="fpcp-back"><i data-lucide="circle-arrow-left" class="h-3.5 w-3.5"></i>Back</a></p>

    <?php elseif ($step === 2 && $action === 'restore'): ?>
      <h2 class="fpcp-h2">Step 2: Select Restore Type</h2>
      <div class="fpcp-two-col">
        <div>
          <h3 class="fpcp-h3">Restore a Home Directory Backup</h3>
          <form method="post" action="/backup-wizard" enctype="multipart/form-data" class="fpcp-restoreform">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="step" value="3">
            <input type="hidden" name="action" value="restore">
            <input type="hidden" name="kind" value="home">
            <input type="file" name="archive" required accept=".tar.gz,.tgz,.tar,application/gzip,application/x-tar">
            <button type="submit" class="fpcp-btn is-primary">Upload</button>
          </form>
          <p class="fpcp-hint">Restores a <code>.tar.gz</code> home directory backup into <code>/var/www/<?= $e($username) ?></code>.</p>
        </div>
        <div>
          <h3 class="fpcp-h3">Restore a Database Backup</h3>
          <form method="post" action="/backup-wizard" enctype="multipart/form-data" class="fpcp-restoreform">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="step" value="3">
            <input type="hidden" name="action" value="restore">
            <input type="hidden" name="kind" value="db">
            <select name="db" class="fpcp-input" <?= $dbs === [] ? 'disabled' : '' ?>>
              <?php foreach ($dbs as $d): ?>
                <option value="<?= (int)$d['id'] ?>"><?= $e(MariaDb::physDb($username, (string)$d['name'])) ?></option>
              <?php endforeach; ?>
            </select>
            <input type="file" name="sqlfile" required accept=".sql,.gz" <?= $dbs === [] ? 'disabled' : '' ?>>
            <button type="submit" class="fpcp-btn is-primary" <?= $dbs === [] ? 'disabled' : '' ?>>Upload</button>
          </form>
          <p class="fpcp-hint">Imports a <code>.sql</code> or <code>.sql.gz</code> dump into the selected database.</p>
        </div>
      </div>
      <p><a href="/backup-wizard" class="fpcp-back"><i data-lucide="circle-arrow-left" class="h-3.5 w-3.5"></i>Back</a></p>

    <?php else: ?>
      <h2 class="fpcp-h2">Step 3: <?= $action === 'restore' ? 'Restore' : 'Download' ?></h2>
      <?php if ($result === null): ?>
        <p class="fpcp-intro">Nothing to show yet.</p>
      <?php elseif (!empty($result['ok'])): ?>
        <div class="fpcp-alert is-ok"><?= $e((string)($result['message'] ?? 'Done.')) ?></div>
        <?php if (!empty($result['download'])): ?>
          <p><a href="<?= $e((string)$result['download']) ?>" class="fpcp-btn is-primary"><i data-lucide="download" class="h-3.5 w-3.5"></i>Download Backup</a></p>
          <p class="fpcp-hint">If the download does not start automatically, click the button above.</p>
        <?php endif; ?>
      <?php else: ?>
        <div class="fpcp-alert is-error"><?= $e((string)($result['message'] ?? 'Operation failed.')) ?></div>
      <?php endif; ?>
      <p><a href="/backup-wizard" class="fpcp-btn is-soft"><i data-lucide="rotate-ccw" class="h-3.5 w-3.5"></i>Start Over</a></p>
    <?php endif; ?>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $assetV ?>"></script>
</body>
</html>
