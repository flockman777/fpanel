<?php
/**
 * Databases › PostgreSQL Databases (cPanel-style single page).
 *
 * @var bool   $active_service
 * @var string $version
 * @var string $tab        databases|users|privileges|sql (kept for compatibility)
 * @var array  $dbs        name, owner, size, dbname
 * @var array  $roles      name, login, owned
 * @var array  $grants     db, role, priv
 * @var string $prefix
 * @var array|null $queryResult  ['ok'=>bool,'out'=>string,'error'=>?string]
 * @var string $querySql
 * @var int    $queryDbId
 * @var array  $me, string $csrf
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$tab = $tab ?? 'databases';
$queryResult = $queryResult ?? null;
$querySql = $querySql ?? '';
$queryDbId = (int)($queryDbId ?? 0);
$dbRows = \Fpanel\Database\Connection::all(
    'SELECT id, name, dbname FROM pg_databases WHERE user_id = :u ORDER BY name',
    ['u' => (int)$me['id']]
);
$dbIdByName = [];
foreach ($dbRows as $r) { $dbIdByName[(string)$r['dbname']] = (int)$r['id']; }
$grantsByDb = [];
foreach ((array)($grants ?? []) as $g) { $grantsByDb[(string)$g['db']][] = $g; }
if ($queryDbId === 0 && $dbRows !== []) { $queryDbId = (int)$dbRows[0]['id']; }
$username = (string)$me['username'];
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/databases-overview">Databases</a>
      <span>›</span><span class="is-current">PostgreSQL Databases</span>
    </nav>

    <h1 class="fpcp-h1">PostgreSQL Databases</h1>
    <div class="fpcp-toolbar" style="margin:-6px 0 8px">
      <span class="fpcp-muted">PostgreSQL Manager</span>
      <a href="/postgres" class="fpcp-btn is-soft is-sm fpcp-right"><i data-lucide="refresh-cw" class="h-3.5 w-3.5"></i>Refresh</a>
    </div>
    <p class="fpcp-intro">
      PostgreSQL Databases allow you to store a large amount of information in an easy to access manner. The databases
      themselves are not easily read by humans. PostgreSQL databases are required by many web applications including
      some bulletin boards, content management systems, and others. To use a database, you'll need to create it. Only
      PostgreSQL Users (different than mail or other users) that have privileges to access a database can read from or
      write to that database.
      <?php if ($active_service && $version !== ''): ?><span class="fpcp-muted">PostgreSQL v<?= $e($version) ?></span><?php endif; ?>
    </p>
    <p class="fpcp-intro"><a href="#pg-users">↓ Jump to PostgreSQL Users</a></p>

    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="fpcp-alert is-ok" role="status"><?= $e($ok) ?></div><?php endif; ?>

    <?php if (!$active_service): ?>
      <div class="fpcp-alert is-warn">PostgreSQL is stopped. PostgreSQL is optional and stays off by default on a small VPS.</div>
      <?php if (($me['role'] ?? '') === 'admin'): ?>
        <form method="post" action="/postgres/service" class="fpcp-inlineform">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="act" value="start">
          <button class="fpcp-btn is-primary">Start PostgreSQL</button>
        </form>
      <?php else: ?>
        <p class="fpcp-hint">Ask the server administrator to start PostgreSQL.</p>
      <?php endif; ?>
    <?php else: ?>

      <h2 class="fpcp-h2">Create New Database</h2>
      <form method="post" action="/postgres/create" class="fpcp-form" style="max-width:520px">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <input type="hidden" name="pass" value="">
        <div class="fpcp-field">
          <label for="pg-new-db">Database Name</label>
          <div class="fpcp-dirinput">
            <span><?= $e($prefix) ?></span>
            <input id="pg-new-db" name="name" class="fpcp-input" placeholder="" required pattern="[a-z][a-z0-9_]{2,31}"
                   maxlength="32" autocomplete="off">
          </div>
        </div>
        <button type="submit" class="fpcp-btn is-primary">Create Database</button>
      </form>

      <h2 class="fpcp-h2">Current Databases</h2>
      <div class="fpcp-searchrow">
        <input type="search" class="fpcp-input" placeholder="Search" data-table-filter="#pg-db-table" aria-label="Search PostgreSQL databases">
        <button type="button" class="fpcp-btn is-primary" data-table-filter-go="#pg-db-table">Go</button>
      </div>
      <table class="fpcp-table" id="pg-db-table">
        <thead><tr><th>Database</th><th>Size</th><th>Privileged Users</th><th>Actions</th></tr></thead>
        <tbody>
          <?php if (($dbs ?? []) === []): ?>
            <tr class="fpcp-emptyrow"><td colspan="4">There are no databases associated with your account.</td></tr>
          <?php endif; ?>
          <?php foreach ((array)($dbs ?? []) as $db): $id = $dbIdByName[(string)$db['name']] ?? 0; ?>
          <tr data-search="<?= $e(strtolower((string)$db['name'] . ' ' . (string)$db['owner'])) ?>">
            <td><?= $e((string)$db['name']) ?></td>
            <td><?= $e((string)$db['size']) ?></td>
            <td>
              <span class="fpcp-dbuser"><?= $e((string)$db['owner']) ?></span>
              <?php foreach (($grantsByDb[(string)$db['name']] ?? []) as $g): if ($g['role'] === (string)$db['owner']) continue; ?>
                <span class="fpcp-dbuser"><?= $e((string)$g['role']) ?> <span class="fpcp-muted">(<?= $e((string)$g['priv']) ?>)</span></span>
              <?php endforeach; ?>
            </td>
            <td class="fpcp-actions-cell">
              <?php if ($id > 0): ?>
              <form method="post" action="/postgres/delete" class="fpcp-inlineform"
                    data-confirm="Delete PostgreSQL database <?= $e(addslashes((string)$db['name'])) ?>?"
                    data-confirm-title="Delete database" data-confirm-ok="Delete" data-confirm-danger="1">
                <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                <input type="hidden" name="id" value="<?= $id ?>">
                <button type="submit" class="fpcp-action is-danger"><i data-lucide="trash-2" class="h-3.5 w-3.5"></i>Delete</button>
              </form>
              <?php else: ?>—<?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <h2 class="fpcp-h2" id="pg-users">PostgreSQL Users</h2>
      <p class="fpcp-intro"><a href="#pg-databases-top">↑ Jump to PostgreSQL Databases</a></p>

      <h3 class="fpcp-h3">Add New User</h3>
      <form method="post" action="/postgres/user" class="fpcp-form" data-pw style="max-width:520px">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <input type="hidden" name="act" value="create">
        <div class="fpcp-field">
          <label for="pg-u-name">Username</label>
          <div class="fpcp-dirinput">
            <span><?= $e($prefix) ?></span>
            <input id="pg-u-name" name="name" class="fpcp-input" placeholder="" required pattern="[a-z][a-z0-9_]{1,31}"
                   maxlength="32" autocomplete="off">
          </div>
        </div>
        <div class="fpcp-field">
          <label for="pg-u-pass">Password</label>
          <input id="pg-u-pass" type="password" name="pass" class="fpcp-input" required minlength="8" autocomplete="new-password" data-pw-input>
        </div>
        <div class="fpcp-field">
          <label for="pg-u-pass2">Password (Again)</label>
          <input id="pg-u-pass2" type="password" name="pass2" class="fpcp-input" required minlength="8" autocomplete="new-password" data-pw-again oninput="this.setCustomValidity(this.value !== document.getElementById('pg-u-pass').value ? 'Passwords do not match' : '')">
        </div>
        <div class="fpcp-strengthrow">
          <div class="fpcp-meter"><span data-pw-meter></span></div>
          <div class="fpcp-metertext" data-pw-text>Very Weak (0/100)</div>
          <button type="button" class="fpcp-btn is-soft" data-pw-btn>Password Generator</button>
        </div>
        <button type="submit" class="fpcp-btn is-primary">Create User</button>
      </form>

      <h3 class="fpcp-h3">Current Users</h3>
      <form method="post" action="/postgres/sync" class="fpcp-inlineform" style="margin-bottom:8px">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <button type="submit" class="fpcp-btn is-soft"><i data-lucide="refresh-cw" class="h-3.5 w-3.5"></i>Synchronize Grants</button>
      </form>
      <table class="fpcp-table">
        <thead><tr><th>Users</th><th>Actions</th></tr></thead>
        <tbody>
          <?php if (($roles ?? []) === []): ?>
            <tr class="fpcp-emptyrow"><td colspan="2">There are no PostgreSQL users associated with your account.</td></tr>
          <?php endif; ?>
          <?php foreach ((array)($roles ?? []) as $r): ?>
          <tr>
            <td><b><?= $e((string)$r['name']) ?></b> <?= $r['login'] ? '' : '<span class="fpcp-muted">(no login)</span>' ?></td>
            <td class="fpcp-actions-cell">
              <details class="fpcp-inline-details">
                <summary class="fpcp-action"><i data-lucide="key-round" class="h-3.5 w-3.5"></i>Change Password</summary>
                <form method="post" action="/postgres/user" class="fpcp-miniform">
                  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                  <input type="hidden" name="act" value="password">
                  <input type="hidden" name="role" value="<?= $e((string)$r['name']) ?>">
                  <input type="password" name="pass" class="fpcp-input" required minlength="8" placeholder="new password" autocomplete="new-password">
                  <button type="submit" class="fpcp-btn is-primary is-sm">Save</button>
                </form>
              </details>
              <form method="post" action="/postgres/user" class="fpcp-inlineform"
                    data-confirm="Delete PostgreSQL user <?= $e(addslashes((string)$r['name'])) ?>?"
                    data-confirm-title="Delete user" data-confirm-ok="Delete" data-confirm-danger="1">
                <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                <input type="hidden" name="act" value="delete">
                <input type="hidden" name="role" value="<?= $e((string)$r['name']) ?>">
                <button type="submit" class="fpcp-action is-danger"<?= (int)$r['owned'] > 0 ? ' disabled title="Drop or reassign the owned databases first"' : '' ?>><i data-lucide="trash-2" class="h-3.5 w-3.5"></i>Delete</button>
              </form>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <h2 class="fpcp-h2">Manage Privileges</h2>
      <div class="fpcp-two-col">
        <div>
          <h3 class="fpcp-h3">Grant database privileges</h3>
          <?php if (($dbs ?? []) === [] || ($roles ?? []) === []): ?>
            <p class="fpcp-hint">Create at least one database and one login user first.</p>
          <?php else: ?>
          <form method="post" action="/postgres/privilege" class="fpcp-form">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="act" value="grant">
            <div class="fpcp-field"><label for="pg-priv-db">Database</label>
              <select id="pg-priv-db" name="db_id" class="fpcp-input">
                <?php foreach ($dbRows as $dr): ?><option value="<?= (int)$dr['id'] ?>"><?= $e((string)$dr['dbname']) ?></option><?php endforeach; ?>
              </select>
            </div>
            <div class="fpcp-field"><label for="pg-priv-role">User</label>
              <select id="pg-priv-role" name="role" class="fpcp-input">
                <?php foreach ((array)$roles as $r): if (!$r['login']) continue; ?><option value="<?= $e((string)$r['name']) ?>"><?= $e((string)$r['name']) ?></option><?php endforeach; ?>
              </select>
            </div>
            <div class="fpcp-field"><label for="pg-priv-priv">Privilege</label>
              <select id="pg-priv-priv" name="priv" class="fpcp-input">
                <option value="CONNECT">CONNECT</option><option value="CREATE">CREATE</option>
                <option value="TEMP">TEMP</option><option value="ALL">ALL</option>
              </select>
            </div>
            <button type="submit" class="fpcp-btn is-primary">Grant</button>
          </form>
          <?php endif; ?>
        </div>
        <div>
          <h3 class="fpcp-h3">Current database privileges</h3>
          <?php if (($grants ?? []) === []): ?>
            <p class="fpcp-hint">No explicit database privileges yet.</p>
          <?php else: ?>
          <table class="fpcp-table is-plain">
            <thead><tr><th>Database</th><th>Role</th><th>Privilege</th><th></th></tr></thead>
            <tbody>
              <?php foreach ((array)$grants as $g): $gid = $dbIdByName[(string)$g['db']] ?? 0; ?>
              <tr>
                <td><?= $e((string)$g['db']) ?></td>
                <td><?= $e((string)$g['role']) ?></td>
                <td><?= $e((string)$g['priv']) ?></td>
                <td>
                  <?php if ($gid > 0 && $g['role'] !== 'PUBLIC'): ?>
                  <form method="post" action="/postgres/privilege" class="fpcp-inlineform">
                    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                    <input type="hidden" name="act" value="revoke">
                    <input type="hidden" name="db_id" value="<?= $gid ?>">
                    <input type="hidden" name="role" value="<?= $e((string)$g['role']) ?>">
                    <input type="hidden" name="priv" value="<?= $e((string)$g['priv']) ?>">
                    <button type="submit" class="fpcp-action is-danger">Revoke</button>
                  </form>
                  <?php else: ?>—<?php endif; ?>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
          <?php endif; ?>
        </div>
      </div>

      <h2 class="fpcp-h2">SQL Query</h2>
      <?php if (($dbs ?? []) === []): ?>
        <p class="fpcp-hint">Create a database first, then run SQL statements against it here.</p>
      <?php else: ?>
        <form method="post" action="/postgres/query" class="fpcp-form" style="max-width:760px">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="tab" value="sql">
          <div class="fpcp-field">
            <label for="pg-sql-db">Database</label>
            <select id="pg-sql-db" name="db_id" class="fpcp-input" style="max-width:340px">
              <?php foreach ($dbRows as $dr): ?><option value="<?= (int)$dr['id'] ?>" <?= (int)$dr['id'] === $queryDbId ? 'selected' : '' ?>><?= $e((string)$dr['dbname']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="fpcp-field">
            <label for="pg-sql">SQL statement</label>
            <textarea id="pg-sql" name="sql" class="fpcp-input" rows="5" required placeholder="SELECT * FROM ..."><?= $e($querySql) ?></textarea>
          </div>
          <button type="submit" class="fpcp-btn is-primary">Run Query</button>
        </form>
        <?php if ($queryResult !== null): ?>
          <?php if (empty($queryResult['ok'])): ?>
            <div class="fpcp-alert is-error" style="margin-top:10px"><?= $e((string)($queryResult['error'] ?? 'Query failed.')) ?></div>
          <?php else: ?>
            <h3 class="fpcp-h3">Result</h3>
            <pre class="fpcp-pre"><?= $e((string)($queryResult['out'] ?? '') !== '' ? (string)$queryResult['out'] : '(query returned no rows)') ?></pre>
          <?php endif; ?>
        <?php endif; ?>
        <p class="fpcp-hint">One statement at a time (no semicolons). Runs as the database owner role, scoped to the selected database.</p>
      <?php endif; ?>

    <?php endif; ?>
    <span id="pg-databases-top"></span>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
