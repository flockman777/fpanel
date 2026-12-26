<?php
/**
 * Files › FTP Accounts (pure-ftpd virtual users).
 *
 * @var array  $me, string $csrf
 * @var array  $rows, $domains
 * @var bool   $available, $tls
 * @var string $home, $publicIp
 * @var int    $quotaMb package disk quota
 * @var string|int|null $config  account id or 'primary'
 * @var string|null $error, string|null $ok
 */
use Fpanel\Service\DiskUsage;
use Fpanel\Service\FileManager;

$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$rows = (array)($rows ?? []);
$domains = (array)($domains ?? []);
$home = (string)($home ?? '');
$homeReal = realpath($home) ?: $home;
$username = (string)$me['username'];
$config = $config ?? null;
$primaryRow = null;
$customRows = [];
foreach ($rows as $r) {
    if ((string)$r['name'] === $username) {
        $primaryRow = $r;
    } else {
        $customRows[] = $r;
    }
}
$quotaMb = (int)($quotaMb ?? 0);
$primaryUsed = DiskUsage::folderBytes($username, '');
$primaryQuota = $primaryRow !== null ? (int)$primaryRow['quota_mb'] : $quotaMb;
$homeRelDocs = [];
foreach ($domains as $d) {
    $dr = realpath((string)$d['docroot']) ?: (string)$d['docroot'];
    $homeRelDocs[(int)$d['id']] = trim(substr($dr, strlen($homeReal)), '/');
}
// Selected account for the Configuration Files panel.
$cfg = null;
if ($config === 'primary' || $config === (string)$username) {
    $cfg = ['id' => 'primary', 'login' => $username, 'path' => $homeReal, 'domain' => '',
            'quota_mb' => $primaryQuota, 'used' => $primaryUsed];
} elseif ($config !== null) {
    foreach ($rows as $r) {
        if ((string)$r['id'] === (string)$config) {
            $rel = (string)($r['rel_dir'] ?? '');
            $abs = (string)$r['home'];
            $used = DiskUsage::folderBytes($username, $rel);
            $cfg = ['id' => (string)$r['id'], 'login' => (string)$r['name'], 'path' => $abs,
                    'domain' => (string)($r['domain'] ?? ''), 'quota_mb' => (int)$r['quota_mb'], 'used' => $used];
            break;
        }
    }
}
$fmtQuota = static function (int $used, int $quotaMb): array {
    $usedMb = $used / 1048576;
    if ($quotaMb > 0) {
        $pct = max(0, min(100, $usedMb / $quotaMb * 100));
        return [number_format($usedMb, 0) . ' / ' . number_format($quotaMb, 0) . ' MB', $pct];
    }
    return [number_format($usedMb, 2) . ' MB / Unlimited', 100];
};
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/files-overview">Files</a>
      <span>›</span><span class="is-current">FTP Accounts</span>
    </nav>

    <h1 class="fpcp-h1">FTP Accounts</h1>
    <p class="fpcp-intro">
      Add and configure FTP Accounts to get your website on the internet fast. You can use an FTP client to manage
      your website's files. For more information, read the <a href="/documentation">documentation</a>.
    </p>

    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="fpcp-alert is-ok" role="status"><?= $e($ok) ?></div><?php endif; ?>
    <?php if (!$available): ?>
      <div class="fpcp-alert is-error">FTP support is not installed on this server (pure-ftpd + /usr/local/sbin/fpanel-ftp).</div>
    <?php endif; ?>

    <h2 class="fpcp-h2">Add FTP Account</h2>
    <form method="post" action="/ftp-accounts" class="fpcp-form" data-pw data-ftp-form>
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <div class="fpcp-field">
        <label for="ftp-login">Log In</label>
        <input id="ftp-login" type="text" name="user" class="fpcp-input" required
               pattern="[a-z0-9][a-z0-9_.-]{1,24}" maxlength="25" autocomplete="off" data-ftp-user>
      </div>
      <div class="fpcp-field">
        <label for="ftp-domain">Domain</label>
        <select id="ftp-domain" name="domain_id" class="fpcp-input" required data-ftp-domain>
          <?php foreach ($domains as $d): ?>
            <option value="<?= (int)$d['id'] ?>" data-docroot="<?= $e((string)($homeRelDocs[(int)$d['id']] ?? '')) ?>"><?= $e((string)$d['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="fpcp-field">
        <label for="ftp-pass">Password</label>
        <input id="ftp-pass" type="password" name="pass" class="fpcp-input" required minlength="8" autocomplete="new-password" data-pw-input>
      </div>
      <div class="fpcp-field">
        <label for="ftp-pass2">Password (Again)</label>
        <input id="ftp-pass2" type="password" name="pass2" class="fpcp-input" required minlength="8" autocomplete="new-password" data-pw-again>
      </div>
      <div class="fpcp-strengthrow">
        <div class="fpcp-meter"><span data-pw-meter></span></div>
        <div class="fpcp-metertext" data-pw-text>Very Weak (0/100)</div>
        <button type="button" class="fpcp-btn is-soft" data-pw-btn>Password Generator</button>
      </div>
      <div class="fpcp-field">
        <label for="ftp-dir">Directory</label>
        <div class="fpcp-dirinput">
          <span><?= $e($homeReal) ?>/</span>
          <input id="ftp-dir" type="text" name="dir" class="fpcp-input" placeholder="folder" data-ftp-dir autocomplete="off">
        </div>
      </div>
      <div class="fpcp-field">
        <label>Quota</label>
        <div class="fpcp-quotarow">
          <label class="fpcp-radio"><input type="radio" name="quota_mode" value="limited" data-ftp-quota-limited> <input type="number" name="quota" class="fpcp-input is-tiny" min="1" max="1048576" value="2000"> MB</label>
          <label class="fpcp-radio"><input type="radio" name="quota_mode" value="unlimited" checked> Unlimited</label>
        </div>
      </div>
      <button type="submit" class="fpcp-btn is-primary" <?= ($domains === [] || !$available) ? 'disabled' : '' ?>>Create FTP Account</button>
      <?php if ($domains === []): ?><p class="fpcp-hint">Add a domain first to create FTP accounts.</p><?php endif; ?>
      <p class="fpcp-hint">
        Server <b><?= $e((string)$publicIp) ?></b> · port <b>21</b>
        <?= $tls ? '· FTPS (explicit TLS) available' : '· plain FTP' ?> ·
        home <b><?= $e($homeReal) ?></b>
      </p>
    </form>

    <h2 class="fpcp-h2">FTP Accounts</h2>
    <div class="fpcp-searchrow">
      <input type="search" class="fpcp-input" placeholder="Search" data-table-filter="#ftp-table" aria-label="Search FTP accounts">
      <button type="button" class="fpcp-btn is-primary" data-table-filter-go="#ftp-table">Go</button>
      <label class="fpcp-pagesize">Page Size
        <select class="fpcp-input is-tiny" data-table-pagesize="#ftp-table">
          <option value="10">10</option><option value="25">25</option><option value="50">50</option><option value="100">100</option>
        </select>
      </label>
    </div>
    <table class="fpcp-table" id="ftp-table">
      <thead><tr><th>Log In</th><th>Path</th><th>Usage / Quota</th><th>Actions</th></tr></thead>
      <tbody>
        <?php if ($customRows === []): ?>
          <tr class="fpcp-emptyrow"><td colspan="4">No accounts found.</td></tr>
        <?php endif; ?>
        <?php foreach ($customRows as $r):
          $rel = (string)($r['rel_dir'] ?? '');
          $abs = (string)$r['home'];
          $used = DiskUsage::folderBytes($username, $rel);
          [$qtxt, $qpct] = $fmtQuota($used, (int)$r['quota_mb']);
        ?>
        <tr data-search="<?= $e(strtolower((string)$r['name'] . ' ' . $abs)) ?>">
          <td><?= $e((string)$r['name']) ?></td>
          <td><code><?= $e($abs) ?></code></td>
          <td>
            <div class="fpcp-quota"><?= $e($qtxt) ?></div>
            <div class="fpcp-quota-bar"><span style="width:<?= number_format($qpct, 1) ?>%"></span></div>
          </td>
          <td class="fpcp-actions-cell">
            <a href="/ftp-accounts?config=<?= (int)$r['id'] ?>" class="fpcp-action"><i data-lucide="wrench" class="h-3.5 w-3.5"></i>Configure FTP Client</a>
            <details class="fpcp-inline-details">
              <summary class="fpcp-action"><i data-lucide="key-round" class="h-3.5 w-3.5"></i>Change Password</summary>
              <form method="post" action="/ftp-accounts/pass" class="fpcp-miniform" data-pw>
                <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <input type="password" name="pass" class="fpcp-input" required minlength="8" placeholder="New password" autocomplete="new-password" data-pw-input>
                <input type="password" name="pass2" class="fpcp-input" required minlength="8" placeholder="Repeat password" autocomplete="new-password" data-pw-again>
                <button type="submit" class="fpcp-btn is-primary is-sm">Save</button>
              </form>
            </details>
            <details class="fpcp-inline-details">
              <summary class="fpcp-action"><i data-lucide="hard-drive" class="h-3.5 w-3.5"></i>Change Quota</summary>
              <form method="post" action="/ftp-accounts/quota" class="fpcp-miniform">
                <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                <input type="number" name="quota" class="fpcp-input is-tiny" min="0" max="1048576" value="<?= (int)$r['quota_mb'] ?>" title="0 = unlimited">
                <span class="fpcp-muted">MB (0 = unlimited)</span>
                <button type="submit" class="fpcp-btn is-primary is-sm">Save</button>
              </form>
            </details>
            <form method="post" action="/ftp-accounts/delete" class="fpcp-inlineform"
                  data-confirm="Delete FTP account <?= $e(addslashes((string)$r['name'])) ?>? Files are kept."
                  data-confirm-title="Delete FTP account" data-confirm-ok="Delete" data-confirm-danger="1">
              <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
              <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
              <button type="submit" class="fpcp-action is-danger"><i data-lucide="trash-2" class="h-3.5 w-3.5"></i>Delete</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <h2 class="fpcp-h2">Special FTP Accounts</h2>
    <p class="fpcp-intro">
      Special FTP Accounts are linked to administrative aspects of your hosting account and cannot be deleted.
      For more information, read the <a href="/documentation">documentation</a>.
    </p>
    <?php [$pqtxt, $pqpct] = $fmtQuota($primaryUsed, $primaryQuota); ?>
    <table class="fpcp-table">
      <thead><tr><th>Type</th><th>Log In</th><th>Path</th><th>Usage / Quota</th><th>Actions</th></tr></thead>
      <tbody>
        <tr>
          <td><i data-lucide="user" class="fpcp-inline-icon"></i></td>
          <td><?= $e($username) ?></td>
          <td><code><?= $e($homeReal) ?></code></td>
          <td>
            <div class="fpcp-quota"><?= $e($pqtxt) ?></div>
            <div class="fpcp-quota-bar"><span style="width:<?= number_format($pqpct, 1) ?>%"></span></div>
          </td>
          <td class="fpcp-actions-cell">
            <a href="/ftp-accounts?config=primary" class="fpcp-action"><i data-lucide="wrench" class="h-3.5 w-3.5"></i>Configure FTP Client</a>
          </td>
        </tr>
      </tbody>
    </table>

    <?php if ($cfg !== null): ?>
      <section class="fpcp-panel" id="ftp-config">
        <div class="fpcp-panel-head">
          <b>Configure FTP Client — <?= $e($cfg['login']) ?></b>
          <a href="/ftp-accounts" class="fpcp-panel-x" aria-label="Close">×</a>
        </div>
        <div class="fpcp-panel-body">
          <div class="fpcp-config-box">
            <b>Manual Settings</b>
            <dl class="fpcp-kv">
              <dt>FTP Username:</dt><dd><?= $e($cfg['login']) ?></dd>
              <dt>FTP server:</dt><dd><?= $e((string)$publicIp) ?></dd>
              <dt>FTP &amp; explicit FTPS port:</dt><dd>21</dd>
              <dt>Directory:</dt><dd><code><?= $e($cfg['path']) ?></code></dd>
              <dt>Protocol:</dt><dd><?= $tls ? 'FTP / explicit FTPS (TLS)' : 'FTP' ?></dd>
            </dl>
          </div>
          <div class="fpcp-config-box">
            <b>Configuration Files</b>
            <div class="fpcp-configcols">
              <div>
                <div class="fpcp-oslogo coreftp">CoreFTP</div>
                <div class="fpcp-oslabel">CoreFTP (for Windows)</div>
                <a class="fpcp-btn is-primary is-block" href="/ftp-accounts/config?login=<?= $e($cfg['id']) ?>&amp;format=coreftp">
                  <i data-lucide="download" class="h-3.5 w-3.5"></i>FTP Configuration File
                </a>
                <a class="fpcp-hint" href="/documentation" target="_blank" rel="noopener">Instructions (new window)</a>
              </div>
              <div>
                <div class="fpcp-oslogo cyberduck">Cyberduck</div>
                <div class="fpcp-oslabel">Cyberduck (for Mac)</div>
                <a class="fpcp-btn is-primary is-block" href="/ftp-accounts/config?login=<?= $e($cfg['id']) ?>&amp;format=cyberduck">
                  <i data-lucide="download" class="h-3.5 w-3.5"></i>FTP Configuration File
                </a>
                <a class="fpcp-hint" href="/documentation" target="_blank" rel="noopener">Instructions (new window)</a>
              </div>
            </div>
          </div>
          <a href="/ftp-accounts" class="fpcp-action">Cancel</a>
        </div>
      </section>
    <?php endif; ?>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
