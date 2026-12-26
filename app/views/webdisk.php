<?php
/**
 * Files › Web Disk (WebDAV accounts).
 *
 * @var array  $me, string $csrf
 * @var bool   $running, $available
 * @var array  $accounts  WebDisk::listing()
 * @var array  $domains   user's domains with docroot
 * @var string $home
 * @var string $publicIp
 * @var string|int|null $configure
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$accounts = (array)($accounts ?? []);
$domains = (array)($domains ?? []);
$running = !empty($running);
$configure = $configure ?? null;
$home = (string)($home ?? '');
$homeReal = realpath($home) ?: $home;
$homeRelDocroots = [];
foreach ($domains as $d) {
    $dr = realpath((string)$d['docroot']) ?: (string)$d['docroot'];
    $rel = trim(substr($dr, strlen($homeReal)), '/');
    $homeRelDocroots[(int)$d['id']] = $rel;
}
$selAcc = null;
$selMain = $configure === 'main' || $configure === '0';
if ($configure !== null && !$selMain) {
    foreach ($accounts as $a) {
        if ((string)$a['id'] === (string)$configure) { $selAcc = $a; break; }
    }
}
$selId = $selAcc !== null ? (int)$selAcc['id'] : 0;
$selLogin = $selAcc !== null ? (string)$selAcc['name'] : (string)$me['username'];
$selDir = $selAcc !== null ? (string)$selAcc['rel_dir'] : '';
$selAbs = $selAcc !== null ? (WebDisk::homeFor((string)$me['username'], $selDir) ?: $homeReal) : $homeReal;
$selPerm = $selAcc !== null ? (string)$selAcc['permissions'] : 'rw';
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/files-overview">Files</a>
      <span>›</span><span class="is-current">Web Disk</span>
    </nav>

    <h1 class="fpcp-h1">Web Disk</h1>
    <p class="fpcp-intro">
      Create a Web Disk account to manage, navigate, upload, and download the files on your web server. Web Disk account
      directories exist relative to your account's home directory. The home icon signifies your home directory
      (<code><?= $e($homeReal) ?></code>). For more information, read our <a href="/documentation">documentation</a>.
    </p>

    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="fpcp-alert is-ok" role="status"><?= $e($ok) ?></div><?php endif; ?>

    <div class="fpcp-info">
      <div>
        Web Disk uses the WebDAV protocol on port <b>2078</b> with per-account authentication.
        Use an HTTPS-capable WebDAV client when possible, and keep your account password private.
        <?= $running ? 'The WebDAV endpoint is currently <b>enabled</b>.' : 'The WebDAV endpoint is currently <b>disabled</b>.' ?>
      </div>
      <?php if (($me['role'] ?? '') === 'admin'): ?>
        <form method="post" action="/webdisk/toggle" class="fpcp-inlineform">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="on" value="<?= $running ? '0' : '1' ?>">
          <button type="submit" class="fpcp-btn <?= $running ? 'is-soft' : 'is-primary' ?>" <?= $available ? '' : 'disabled' ?>>
            <?= $running ? 'Disable Web Disk' : 'Enable Web Disk' ?>
          </button>
        </form>
      <?php endif; ?>
    </div>
    <?php if (!$available): ?>
      <div class="fpcp-alert is-warn">Web Disk helper is not installed on this server.</div>
    <?php endif; ?>

    <?php if ($selMain || $selAcc !== null): ?>
      <section class="fpcp-panel" id="wd-config">
        <div class="fpcp-panel-head">
          <b>Configure Client Access — <?= $e($selLogin) ?></b>
          <a href="/webdisk" class="fpcp-panel-x" aria-label="Close">×</a>
        </div>
        <div class="fpcp-panel-body">
          <div class="fpcp-grid2">
            <div>
              <h3 class="fpcp-h3">Manual Settings</h3>
              <table class="fpcp-kv">
                <tr><th>Web Disk URL</th><td><code>http://<?= $e((string)$publicIp) ?>:2078/</code></td></tr>
                <tr><th>Username</th><td><code><?= $e($selLogin) ?></code></td></tr>
                <tr><th>Directory</th><td><code><?= $e($selAbs) ?></code></td></tr>
                <tr><th>Permissions</th><td><?= $selPerm === 'ro' ? 'Read-Only' : 'Read-Write' ?></td></tr>
              </table>
              <p class="fpcp-hint">
                Mount <code>http://<?= $e((string)$publicIp) ?>:2078/</code> as a network drive or connect with a WebDAV client
                using the username above and this account's password.
                <a href="/webdisk/config?login=<?= $selAcc !== null ? (int)$selAcc['id'] : 'main' ?>">Download configuration file</a>.
              </p>
            </div>
            <div>
              <h3 class="fpcp-h3">Change Password</h3>
              <form method="post" action="/webdisk/accounts/pass" class="fpcp-form" data-pw>
                <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                <input type="hidden" name="id" value="<?= $selId ?>">
                <div class="fpcp-field">
                  <label for="wd-pass">New password (min 8 characters)</label>
                  <div class="fpcp-pwrow">
                    <input id="wd-pass" type="password" name="pass" class="fpcp-input" minlength="8" required autocomplete="new-password" data-pw-input>
                    <button type="button" class="fpcp-btn is-soft" data-pw-btn>Generate</button>
                  </div>
                  <div class="fpcp-meter"><span data-pw-meter></span></div>
                  <div class="fpcp-metertext" data-pw-text>Very Weak (0/100)</div>
                </div>
                <div class="fpcp-field">
                  <label for="wd-pass2">Password (Again)</label>
                  <input id="wd-pass2" type="password" name="pass2" class="fpcp-input" minlength="8" required autocomplete="new-password" data-pw-again>
                </div>
                <button type="submit" class="fpcp-btn is-primary">Save Password</button>
              </form>
              <?php if ($selAcc !== null): ?>
              <h3 class="fpcp-h3" style="margin-top:18px">Change Directory</h3>
              <form method="post" action="/webdisk/accounts/directory" class="fpcp-form">
                <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                <input type="hidden" name="id" value="<?= $selId ?>">
                <div class="fpcp-dirinput">
                  <span><i data-lucide="house" class="h-4 w-4"></i>/</span>
                  <input type="text" name="dir" class="fpcp-input" value="<?= $e($selDir) ?>" placeholder="folder">
                </div>
                <button type="submit" class="fpcp-btn is-primary">Save Directory</button>
              </form>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </section>
    <?php endif; ?>

    <h2 class="fpcp-h2">Main Web Disk Account</h2>
    <table class="fpcp-table">
      <thead><tr><th>Account</th><th>Directory</th><th>Actions</th></tr></thead>
      <tbody>
        <tr>
          <td><?= $e((string)$me['username']) ?></td>
          <td><a href="/files" target="_blank" rel="noopener" title="<?= $e($homeReal) ?>"><i data-lucide="house" class="fpcp-inline-icon"></i>/</a></td>
          <td class="fpcp-actions-cell">
            <a href="/webdisk?configure=main" class="fpcp-action"><i data-lucide="wrench" class="h-3.5 w-3.5"></i>Configure Client Access</a>
            <a href="/webdisk?configure=main" class="fpcp-action"><i data-lucide="key-round" class="h-3.5 w-3.5"></i>Change Password</a>
          </td>
        </tr>
      </tbody>
    </table>

    <h2 class="fpcp-h2">Create an Additional Web Disk Account</h2>
    <form method="post" action="/webdisk/accounts/create" class="fpcp-form" data-pw data-wd-form>
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <div class="fpcp-field">
        <label for="wd-user">Username</label>
        <input id="wd-user" type="text" name="user" class="fpcp-input" required pattern="[a-z0-9][a-z0-9_.-]{1,24}"
               maxlength="25" autocomplete="off" data-wd-user>
      </div>
      <div class="fpcp-field">
        <label for="wd-domain">Domain</label>
        <select id="wd-domain" name="domain_id" class="fpcp-input" required data-wd-domain>
          <?php foreach ($domains as $d): ?>
            <option value="<?= (int)$d['id'] ?>" data-docroot="<?= $e((string)($homeRelDocroots[(int)$d['id']] ?? '')) ?>"><?= $e((string)$d['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="fpcp-field" data-pw>
        <label for="wd-new-pass">Password</label>
        <input id="wd-new-pass" type="password" name="pass" class="fpcp-input" required minlength="8" autocomplete="new-password" data-pw-input>
      </div>
      <div class="fpcp-field">
        <label for="wd-new-pass2">Password (Again)</label>
        <input id="wd-new-pass2" type="password" name="pass2" class="fpcp-input" required minlength="8" autocomplete="new-password" data-pw-again>
      </div>
      <div class="fpcp-strengthrow">
        <div class="fpcp-meter"><span data-pw-meter></span></div>
        <div class="fpcp-metertext" data-pw-text>Very Weak (0/100)</div>
        <button type="button" class="fpcp-btn is-soft" data-pw-btn>Password Generator</button>
      </div>
      <div class="fpcp-field">
        <label for="wd-dir">Directory <i data-lucide="house" class="fpcp-inline-icon"></i>/</label>
        <input id="wd-dir" type="text" name="dir" class="fpcp-input" placeholder="folder inside your home" data-wd-dir>
      </div>
      <div class="fpcp-field">
        <label>Permissions</label>
        <label class="fpcp-radio"><input type="radio" name="permissions" value="rw" checked> Read-Write</label>
        <label class="fpcp-radio"><input type="radio" name="permissions" value="ro"> Read-Only</label>
      </div>
      <button type="submit" class="fpcp-btn is-primary" <?= $domains === [] ? 'disabled' : '' ?>>Create</button>
      <?php if ($domains === []): ?><p class="fpcp-hint">Add a domain first to create additional Web Disk accounts.</p><?php endif; ?>
    </form>

    <h2 class="fpcp-h2">Manage Additional Web Disk Accounts</h2>
    <div class="fpcp-searchrow">
      <input type="search" class="fpcp-input" placeholder="Search" data-table-filter="#wd-table" aria-label="Search Web Disk accounts">
      <button type="button" class="fpcp-btn is-primary" data-table-filter-go="#wd-table">Go</button>
    </div>
    <table class="fpcp-table" id="wd-table">
      <thead><tr><th>Account</th><th>Directory</th><th>Actions</th></tr></thead>
      <tbody>
        <?php if ($accounts === []): ?>
          <tr class="fpcp-emptyrow"><td colspan="3">No additional web disks configured.</td></tr>
        <?php endif; ?>
        <?php foreach ($accounts as $a):
          $abs = WebDisk::homeFor((string)$me['username'], (string)$a['rel_dir']) ?: $homeReal; ?>
        <tr data-search="<?= $e(strtolower((string)$a['name'] . ' ' . (string)$a['rel_dir'])) ?>">
          <td><?= $e((string)$a['name']) ?></td>
          <td><a href="/files?path=<?= rawurlencode((string)$a['rel_dir']) ?>" target="_blank" rel="noopener" title="<?= $e($abs) ?>"><i data-lucide="house" class="fpcp-inline-icon"></i>/<?= $e((string)$a['rel_dir']) ?></a></td>
          <td class="fpcp-actions-cell">
            <a href="/webdisk?configure=<?= (int)$a['id'] ?>" class="fpcp-action"><i data-lucide="wrench" class="h-3.5 w-3.5"></i>Configure Client Access</a>
            <a href="/webdisk/config?login=<?= (int)$a['id'] ?>" class="fpcp-action"><i data-lucide="download" class="h-3.5 w-3.5"></i>Download Configuration Script</a>
            <a href="/webdisk?configure=<?= (int)$a['id'] ?>" class="fpcp-action"><i data-lucide="key-round" class="h-3.5 w-3.5"></i>Change Password</a>
            <form method="post" action="/webdisk/accounts/permissions" class="fpcp-inlineform">
              <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
              <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
              <input type="hidden" name="permissions" value="<?= $a['permissions'] === 'ro' ? 'rw' : 'ro' ?>">
              <button type="submit" class="fpcp-action as-link"><?= $a['permissions'] === 'ro' ? 'Set Read-Write' : 'Set Read-Only' ?></button>
            </form>
            <form method="post" action="/webdisk/accounts/delete" class="fpcp-inlineform"
                  data-confirm="Delete Web Disk account <?= $e(addslashes((string)$a['name'])) ?>? Files are kept."
                  data-confirm-title="Delete Web Disk account" data-confirm-ok="Delete" data-confirm-danger="1">
              <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
              <input type="hidden" name="id" value="<?= (int)$a['id'] ?>">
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
