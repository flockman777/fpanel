<?php
/**
 * Databases › Manage My Databases (cPanel-style: databases + users).
 *
 * @var array  $me, $s, string $csrf
 * @var array  $data    MariaDb::listing()
 * @var array  $health  MariaDb::health()
 * @var array|null $newCred
 * @var string|null $error, string|null $ok
 */
use Fpanel\Service\MariaDb;

$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$dbs   = (array)($data['databases'] ?? []);
$q     = (array)($data['quota'] ?? []);
$username = (string)$me['username'];
$maxDb = (int)($q['max_db'] ?? 0);
$maxUs = (int)($q['max_users'] ?? 0);
$dbFull   = $maxDb > 0 && (int)($q['used_db'] ?? 0) >= $maxDb;
$userFull = $maxUs > 0 && (int)($q['used_users'] ?? 0) >= $maxUs;

// Group database users by logical name (a user can be granted on several DBs).
$grouped = [];
$attachSources = [];
foreach ($dbs as $d) {
    foreach ((array)($d['users'] ?? []) as $u) {
        $name = (string)$u['name'];
        if (!isset($grouped[$name])) {
            $grouped[$name] = ['name' => $name, 'rows' => [], 'first' => $u, 'dbs' => []];
            $attachSources[$name] = ['id' => (int)$u['id'], 'name' => $name, 'db' => (string)$d['name'], 'db_id' => (int)$d['id']];
        }
        $grouped[$name]['rows'][] = ['user' => $u, 'db' => $d];
        $grouped[$name]['dbs'][] = (string)$d['name'];
    }
}
$privTotal = count(MariaDb::PRIV_LIST);
$privLabel = static function (string $raw) use ($privTotal): string {
    $raw = trim($raw);
    if ($raw === 'ALL PRIVILEGES') {
        return 'All Privileges';
    }
    $parts = array_values(array_filter(array_map('trim', explode(',', $raw))));
    if ($parts === []) {
        return 'None';
    }
    if (count($parts) >= $privTotal) {
        return 'All Privileges';
    }
    if (count($parts) <= 3) {
        return implode(', ', $parts);
    }
    return count($parts) . ' privileges';
};
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/databases-overview">Databases</a>
      <span>›</span><span class="is-current">Manage My Databases</span>
    </nav>

    <h1 class="fpcp-h1">Manage My Databases</h1>
    <p class="fpcp-intro">
      Manage large amounts of information over the web easily. Databases are necessary to run many web-based
      applications, such as bulletin boards, content management systems, and online shopping carts. For more
      information, read the <a href="/documentation">documentation</a>.
    </p>
    <p class="fpcp-intro"><a href="#database-users">↓ Jump to Database Users</a></p>

    <?php if (($health['ok'] ?? true) === false): ?>
      <div class="fpcp-alert is-error"><?= $e((string)($health['error'] ?? 'MariaDB cannot be reached.')) ?></div>
    <?php endif; ?>
    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="fpcp-alert is-ok" role="status"><?= $e($ok) ?></div><?php endif; ?>
    <?php if (!empty($newCred)): ?>
      <div class="fpcp-alert is-ok">
        <b>Save these credentials:</b>
        Database <code><?= $e((string)($newCred['db'] ?? '')) ?></code> ·
        User <code><?= $e((string)($newCred['user'] ?? '')) ?></code> ·
        Password <code><?= $e((string)($newCred['password'] ?? '')) ?></code> ·
        Host <code>localhost</code>
      </div>
    <?php endif; ?>

    <h2 class="fpcp-h2" id="manage-databases">Create New Database</h2>
    <form method="post" action="/databases/create" class="fpcp-form">
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <input type="hidden" name="user" value="">
      <div class="fpcp-field">
        <label for="db-new-name">New Database:</label>
        <div class="fpcp-dirinput" style="max-width:430px">
          <span><?= $e($username) ?>_</span>
          <input id="db-new-name" name="db" class="fpcp-input" placeholder="" required pattern="[a-z0-9_]{1,32}"
                 maxlength="32" autocomplete="off" <?= $dbFull ? 'disabled' : '' ?>>
        </div>
      </div>
      <button type="submit" class="fpcp-btn is-primary" <?= $dbFull ? 'disabled' : '' ?>>Create Database</button>
      <?php if ($dbFull): ?><p class="fpcp-hint">Database quota is full (<?= (int)($q['used_db'] ?? 0) ?>/<?= $maxDb ?>).</p><?php endif; ?>
    </form>

    <h2 class="fpcp-h2">Modify Databases</h2>
    <div class="fpcp-modblock">
      <form method="post" action="/databases/check" class="fpcp-modrow">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <input type="hidden" name="action" value="check">
        <label for="db-check">Check Database</label>
        <select id="db-check" name="db" class="fpcp-input" <?= $dbs === [] ? 'disabled' : '' ?>>
          <?php foreach ($dbs as $d): ?>
            <option value="<?= (int)$d['id'] ?>"><?= $e(MariaDb::physDb($username, (string)$d['name'])) ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="fpcp-btn is-primary" <?= $dbs === [] ? 'disabled' : '' ?>>Check Database</button>
      </form>
      <form method="post" action="/databases/check" class="fpcp-modrow">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <input type="hidden" name="action" value="repair">
        <label for="db-repair">Repair Database</label>
        <select id="db-repair" name="db" class="fpcp-input" <?= $dbs === [] ? 'disabled' : '' ?>>
          <?php foreach ($dbs as $d): ?>
            <option value="<?= (int)$d['id'] ?>"><?= $e(MariaDb::physDb($username, (string)$d['name'])) ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" class="fpcp-btn is-primary" <?= $dbs === [] ? 'disabled' : '' ?>>Repair Database</button>
      </form>
    </div>

    <h2 class="fpcp-h2">Current Databases</h2>
    <div class="fpcp-searchrow">
      <input type="search" class="fpcp-input" placeholder="Search" data-table-filter="#db-table" aria-label="Search databases">
      <button type="button" class="fpcp-btn is-primary" data-table-filter-go="#db-table">Go</button>
    </div>
    <table class="fpcp-table" id="db-table">
      <thead><tr><th>Database</th><th>Size</th><th>Privileged Users</th><th>Actions</th></tr></thead>
      <tbody>
        <?php if ($dbs === []): ?>
          <tr class="fpcp-emptyrow"><td colspan="4">There are no databases associated with your account.</td></tr>
        <?php endif; ?>
        <?php foreach ($dbs as $d):
          $dbId = (int)$d['id'];
          $physDb = MariaDb::physDb($username, (string)$d['name']);
          $users = (array)($d['users'] ?? []);
          $size = (float)$d['used_mb'];
          $sizeTxt = $size >= 1 ? number_format($size, 2) . ' MB' : number_format($size * 1024, 2) . ' KB';
        ?>
        <tr data-search="<?= $e(strtolower($physDb)) ?>">
          <td><?= $e($physDb) ?></td>
          <td><?= $e($sizeTxt) ?></td>
          <td>
            <?php if ($users === []): ?>
              <span class="fpcp-muted">—</span>
            <?php else: foreach ($users as $u):
              $uId = (int)$u['id'];
              $uLink = '/databases?privileges=1&db=' . $dbId . '&user=' . $uId;
            ?>
              <span class="fpcp-dbuser">
                <a href="<?= $e($uLink) ?>" title="Manage user privileges"><?= $e(MariaDb::physUser($username, (string)$u['name'])) ?></a>
                <span class="fpcp-muted" title="<?= $e($privLabel((string)$u['privileges'])) ?>">(<?= $e($privLabel((string)$u['privileges'])) ?>)</span>
              </span>
            <?php endforeach; endif; ?>
          </td>
          <td class="fpcp-actions-cell">
            <details class="fpcp-inline-details">
              <summary class="fpcp-action"><i data-lucide="pencil" class="h-3.5 w-3.5"></i>Rename</summary>
              <form method="post" action="/databases/rename" class="fpcp-miniform">
                <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                <input type="hidden" name="db" value="<?= $dbId ?>">
                <input type="text" name="name" class="fpcp-input" required pattern="[a-z0-9_]{1,32}" maxlength="32"
                       value="<?= $e((string)$d['name']) ?>" aria-label="New database name">
                <button type="submit" class="fpcp-btn is-primary is-sm">Rename</button>
              </form>
            </details>
            <form method="post" action="/databases/delete" class="fpcp-inlineform"
                  data-confirm="Delete database <?= $e($physDb) ?>? All its contents are lost."
                  data-confirm-title="Delete database" data-confirm-ok="Delete" data-confirm-danger="1">
              <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
              <input type="hidden" name="db" value="<?= $dbId ?>">
              <button type="submit" class="fpcp-action is-danger"><i data-lucide="trash-2" class="h-3.5 w-3.5"></i>Delete</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <h2 class="fpcp-h2" id="database-users">Database Users</h2>
    <p class="fpcp-intro"><a href="#manage-databases">↑ Jump to Databases</a></p>

    <h3 class="fpcp-h3">Add New User</h3>
    <form method="post" action="/databases/user-create" class="fpcp-form" data-pw>
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <div class="fpcp-field">
        <label for="db-u-name">Username</label>
        <div class="fpcp-dirinput" style="max-width:430px">
          <span><?= $e($username) ?>_</span>
          <input id="db-u-name" type="text" name="user" class="fpcp-input" required pattern="[a-z0-9_]{1,16}"
                 maxlength="16" autocomplete="off" <?= ($dbFull || $dbs === [] || $userFull) ? 'disabled' : '' ?>>
        </div>
      </div>
      <div class="fpcp-field">
        <label for="db-u-pass">Password</label>
        <input id="db-u-pass" type="password" name="pass" class="fpcp-input" required minlength="8" autocomplete="new-password" data-pw-input <?= ($dbs === [] || $userFull) ? 'disabled' : '' ?>>
      </div>
      <div class="fpcp-field">
        <label for="db-u-pass2">Password (Again)</label>
        <input id="db-u-pass2" type="password" name="pass2" class="fpcp-input" required minlength="8" autocomplete="new-password" data-pw-again <?= ($dbs === [] || $userFull) ? 'disabled' : '' ?>>
      </div>
      <div class="fpcp-strengthrow">
        <div class="fpcp-meter"><span data-pw-meter></span></div>
        <div class="fpcp-metertext" data-pw-text>Very Weak (0/100)</div>
        <button type="button" class="fpcp-btn is-soft" data-pw-btn>Password Generator</button>
      </div>
      <div class="fpcp-field">
        <label for="db-u-db">Database</label>
        <select id="db-u-db" name="db" class="fpcp-input" style="max-width:430px" required <?= ($dbs === [] || $userFull) ? 'disabled' : '' ?>>
          <?php foreach ($dbs as $d): ?>
            <option value="<?= (int)$d['id'] ?>"><?= $e(MariaDb::physDb($username, (string)$d['name'])) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <button type="submit" class="fpcp-btn is-primary" <?= ($dbs === [] || $userFull) ? 'disabled' : '' ?>>Create User</button>
      <?php if ($dbs === []): ?><p class="fpcp-hint">Create a database first to add a user.</p><?php endif; ?>
      <?php if ($userFull): ?><p class="fpcp-hint">Database user quota is full (<?= (int)($q['used_users'] ?? 0) ?>/<?= $maxUs ?>).</p><?php endif; ?>
    </form>

    <h3 class="fpcp-h3">Add User To Database</h3>
    <form method="post" action="/databases/user-attach" class="fpcp-form">
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <div class="fpcp-field">
        <label for="db-attach-user">User</label>
        <select id="db-attach-user" name="source" class="fpcp-input" style="max-width:430px" required <?= ($grouped === [] || $dbs === []) ? 'disabled' : '' ?>>
          <?php foreach ($attachSources as $src): ?>
            <option value="<?= (int)$src['id'] ?>"><?= $e(MariaDb::physUser($username, (string)$src['name'])) ?> (<?= $e((string)$src['db']) ?>)</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="fpcp-field">
        <label for="db-attach-db">Database</label>
        <select id="db-attach-db" name="db" class="fpcp-input" style="max-width:430px" required <?= ($grouped === [] || $dbs === []) ? 'disabled' : '' ?>>
          <?php foreach ($dbs as $d): ?>
            <option value="<?= (int)$d['id'] ?>"><?= $e(MariaDb::physDb($username, (string)$d['name'])) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <button type="submit" class="fpcp-btn is-primary" <?= ($grouped === [] || $dbs === []) ? 'disabled' : '' ?>>Add</button>
    </form>

    <h3 class="fpcp-h3">Current Users</h3>
    <table class="fpcp-table">
      <thead><tr><th>Users</th><th>Actions</th></tr></thead>
      <tbody>
        <?php if ($grouped === []): ?>
          <tr class="fpcp-emptyrow"><td colspan="2">There are no database users yet.</td></tr>
        <?php endif; ?>
        <?php foreach ($grouped as $g):
          $physUser = MariaDb::physUser($username, (string)$g['name']);
        ?>
        <tr>
          <td>
            <b><?= $e($physUser) ?></b>
            <span class="fpcp-muted">(<?= $e(implode(', ', $g['dbs'])) ?>)</span>
          </td>
          <td class="fpcp-actions-cell">
            <details class="fpcp-inline-details">
              <summary class="fpcp-action"><i data-lucide="key-round" class="h-3.5 w-3.5"></i>Change Password</summary>
              <form method="post" action="/databases/user-pass" class="fpcp-miniform">
                <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                <input type="hidden" name="user" value="<?= $e((string)$g['name']) ?>">
                <input type="password" name="pass" class="fpcp-input" required minlength="8" placeholder="New password" autocomplete="new-password">
                <input type="password" name="pass2" class="fpcp-input" required minlength="8" placeholder="Repeat password" autocomplete="new-password">
                <button type="submit" class="fpcp-btn is-primary is-sm">Save</button>
              </form>
            </details>
            <details class="fpcp-inline-details">
              <summary class="fpcp-action"><i data-lucide="pencil" class="h-3.5 w-3.5"></i>Rename</summary>
              <form method="post" action="/databases/user-rename" class="fpcp-miniform">
                <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                <input type="hidden" name="old" value="<?= $e((string)$g['name']) ?>">
                <input type="text" name="new" class="fpcp-input" required pattern="[a-z0-9_]{1,16}" maxlength="16"
                       placeholder="new_user" autocomplete="off">
                <button type="submit" class="fpcp-btn is-primary is-sm">Rename</button>
              </form>
            </details>
            <form method="post" action="/databases/user-delete-account" class="fpcp-inlineform"
                  data-confirm="Delete database user <?= $e(addslashes($physUser)) ?> from all databases?"
                  data-confirm-title="Delete database user" data-confirm-ok="Delete" data-confirm-danger="1">
              <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
              <input type="hidden" name="user" value="<?= $e((string)$g['name']) ?>">
              <button type="submit" class="fpcp-action is-danger"><i data-lucide="trash-2" class="h-3.5 w-3.5"></i>Delete</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <p class="fpcp-hint">Database names and users are prefixed with <code><?= $e($username) ?>_</code>. Passwords are encrypted and can be revealed from a user's row on the database list.</p>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
