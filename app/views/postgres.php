<?php
/**
 * Exclusive — PostgreSQL Manager (Databases / Users / Privileges / SQL Query).
 *
 * @var bool   $active_service
 * @var string $version
 * @var string $tab        databases|users|privileges|sql
 * @var array  $dbs        name, owner, size
 * @var array  $roles      name, login, owned
 * @var array  $grants     db, role, priv
 * @var string $prefix
 * @var array  $queryResult  null | ['ok'=>bool,'out'=>string,'error'=>?string]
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
$dbIdByName = [];
$dbRows = \Fpanel\Database\Connection::all(
    'SELECT id, name, dbname FROM pg_databases WHERE user_id = :u ORDER BY name',
    ['u' => (int)$me['id']]
);
foreach ($dbRows as $r) { $dbIdByName[(string)$r['dbname']] = (int)$r['id']; }
$firstDbId = $dbRows === [] ? 0 : (int)$dbRows[0]['id'];
if ($queryDbId === 0) { $queryDbId = $firstDbId; }
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="ex-page">
    <?php $heroTitle = 'PostgreSQL Manager'; $heroDesc = 'Manage your PostgreSQL databases, users, and privileges. Run SQL queries directly from the browser — all scoped to your FPanel account.'; $heroIcon = 'database'; require __DIR__ . '/partials/ex-hero.php'; ?>

    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><p class="fp-fm-alert is-ok"><?= $e($ok) ?></p><?php endif; ?>

    <div class="ex-strip">
      <span class="ex-chip <?= $active_service ? 'is-green' : 'is-red' ?>">PostgreSQL</span>
      <?php if ($active_service && $version !== ''): ?><span class="ex-chip is-gray">v<?= $e($version) ?></span><?php endif; ?>
      <span class="ex-sep">·</span>
      <span class="ex-chip is-gray"><?= count($dbs ?? []) ?> DBs</span>
      <span class="ex-sep">·</span>
      <span class="ex-chip is-gray"><?= count($roles ?? []) ?> users</span>
      <div class="ex-strip-right">
        <?php if ($active_service && ($me['role'] ?? '') === 'admin'): ?>
          <form method="post" action="/postgres/service" class="ex-inline-form">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="act" value="stop">
            <button class="ex-btn is-plain is-sm"><i data-lucide="x"></i>Stop</button>
          </form>
        <?php endif; ?>
        <a href="/postgres?tab=<?= $e($tab) ?>" class="ex-btn is-plain is-sm"><i data-lucide="refresh-cw"></i>Refresh</a>
      </div>
    </div>

    <?php if (!$active_service): ?>
      <section class="ex-card">
        <div class="ex-card-head">PostgreSQL is stopped</div>
        <div class="ex-card-body">
          <p style="margin:0 0 10px;font-size:13px;color:#3d4b58">PostgreSQL is optional and stays off by default on a small VPS. It uses about 30–50 MB RAM when running.</p>
          <?php if (($me['role'] ?? '') === 'admin'): ?>
            <form method="post" action="/postgres/service">
              <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
              <input type="hidden" name="act" value="start">
              <button class="ex-btn is-primary"><i data-lucide="play"></i>Start PostgreSQL</button>
            </form>
          <?php else: ?>
            <p class="ex-help">Ask the server administrator to start PostgreSQL.</p>
          <?php endif; ?>
        </div>
      </section>
    <?php else: ?>
      <nav class="ex-tabs" aria-label="PostgreSQL sections">
        <a class="ex-tab<?= $tab === 'databases' ? ' is-active' : '' ?>" href="/postgres?tab=databases"><i data-lucide="database"></i>Databases</a>
        <a class="ex-tab<?= $tab === 'users' ? ' is-active' : '' ?>" href="/postgres?tab=users"><i data-lucide="users"></i>Users</a>
        <a class="ex-tab<?= $tab === 'privileges' ? ' is-active' : '' ?>" href="/postgres?tab=privileges"><i data-lucide="key-round"></i>Privileges</a>
        <a class="ex-tab<?= $tab === 'sql' ? ' is-active' : '' ?>" href="/postgres?tab=sql"><i data-lucide="terminal"></i>SQL Query</a>
      </nav>

      <?php if ($tab === 'databases'): ?>
        <section class="ex-card">
          <div class="ex-card-head">Create Database</div>
          <div class="ex-card-body">
            <form method="post" action="/postgres/create" class="ex-form-row">
              <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
              <div>
                <label for="pg-dbname">Database name</label>
                <div class="ex-field-addon">
                  <span class="ex-addon"><?= $e($prefix) ?></span>
                  <input id="pg-dbname" name="name" class="ex-input" placeholder="database_name" required pattern="[a-z][a-z0-9_]{2,31}" autocomplete="off">
                </div>
              </div>
              <div>
                <label for="pg-dbpass">Password</label>
                <input id="pg-dbpass" type="password" name="pass" class="ex-input" required minlength="8" placeholder="min 8 chars" autocomplete="new-password">
              </div>
              <button class="ex-btn is-primary"><i data-lucide="plus"></i>Create</button>
            </form>
            <p class="ex-help">Letters, digits, underscores. FPanel will add your username prefix automatically. Password: 8–128 characters using letters, digits and . _ @ # % + = : -</p>
          </div>
        </section>
        <section class="ex-card">
          <div class="ex-card-head">Your Databases <span class="ex-muted" style="font-weight:400">(<?= count($dbs ?? []) ?>)</span></div>
          <?php if (($dbs ?? []) === []): ?>
            <div class="ex-card-body" style="text-align:center;color:#7a8896;padding:26px 16px">No databases yet. Create one above.</div>
          <?php else: ?>
            <div class="ex-table-wrap">
              <table class="ex-table">
                <thead><tr><th>Database</th><th>Owner</th><th>Size</th><th>Action</th></tr></thead>
                <tbody>
                  <?php foreach ($dbs as $db): $id = $dbIdByName[$db['name']] ?? 0; ?>
                  <tr>
                    <td><span class="ex-dom"><?= $e($db['name']) ?></span></td>
                    <td><?= $e($db['owner']) ?></td>
                    <td><?= $e($db['size']) ?></td>
                    <td class="ex-act">
                      <?php if ($id > 0): ?>
                      <form method="post" action="/postgres/delete" class="ex-inline-form">
                        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                        <input type="hidden" name="id" value="<?= $id ?>">
                        <button class="ex-btn is-red is-sm"><i data-lucide="trash"></i>Delete</button>
                      </form>
                      <?php else: ?>—<?php endif; ?>
                    </td>
                  </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </section>

      <?php elseif ($tab === 'users'): ?>
        <section class="ex-card">
          <div class="ex-card-head">Create User</div>
          <div class="ex-card-body">
            <form method="post" action="/postgres/user" class="ex-form-row">
              <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
              <input type="hidden" name="act" value="create">
              <div>
                <label for="pg-uname">User name</label>
                <div class="ex-field-addon">
                  <span class="ex-addon"><?= $e($prefix) ?></span>
                  <input id="pg-uname" name="name" class="ex-input" placeholder="username" required pattern="[a-z][a-z0-9_]{1,31}" autocomplete="off">
                </div>
              </div>
              <div>
                <label for="pg-upass">Password</label>
                <input id="pg-upass" type="password" name="pass" class="ex-input" required minlength="8" placeholder="min 8 chars" autocomplete="new-password">
              </div>
              <button class="ex-btn is-primary"><i data-lucide="user-plus"></i>Create User</button>
            </form>
            <p class="ex-help">Creates a login role named <?= $e($prefix) ?>&lt;name&gt;. Users can be granted privileges on your databases from the Privileges tab.</p>
          </div>
        </section>
        <section class="ex-card">
          <div class="ex-card-head">Your Users <span class="ex-muted" style="font-weight:400">(<?= count($roles ?? []) ?>)</span></div>
          <?php if (($roles ?? []) === []): ?>
            <div class="ex-card-body" style="text-align:center;color:#7a8896;padding:26px 16px">No users yet. Create one above.</div>
          <?php else: ?>
            <div class="ex-table-wrap">
              <table class="ex-table">
                <thead><tr><th>User</th><th>Can login</th><th>Owned DBs</th><th>Action</th></tr></thead>
                <tbody>
                  <?php foreach ($roles as $r): ?>
                  <tr>
                    <td><span class="ex-dom"><?= $e($r['name']) ?></span></td>
                    <td><?= $r['login'] ? '<span class="ex-chip is-green"><i data-lucide="check"></i>Yes</span>' : '<span class="ex-chip is-gray">No</span>' ?></td>
                    <td><?= (int)$r['owned'] ?></td>
                    <td class="ex-act">
                      <details style="display:inline-block">
                        <summary class="ex-btn is-plain is-sm" style="list-style:none"><i data-lucide="key-round"></i>Reset password</summary>
                        <form method="post" action="/postgres/user" style="display:flex;gap:6px;margin-top:6px">
                          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                          <input type="hidden" name="act" value="password">
                          <input type="hidden" name="role" value="<?= $e($r['name']) ?>">
                          <input type="password" name="pass" class="ex-input" required minlength="8" placeholder="new password" autocomplete="new-password" style="width:150px">
                          <button class="ex-btn is-primary is-sm">Save</button>
                        </form>
                      </details>
                      <form method="post" action="/postgres/user" class="ex-inline-form" style="margin-left:6px">
                        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                        <input type="hidden" name="act" value="delete">
                        <input type="hidden" name="role" value="<?= $e($r['name']) ?>">
                        <button class="ex-btn is-red is-sm"<?= (int)$r['owned'] > 0 ? ' disabled title="Drop or reassign the owned databases first"' : '' ?>><i data-lucide="trash"></i>Delete</button>
                      </form>
                    </td>
                  </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </section>

      <?php elseif ($tab === 'privileges'): ?>
        <section class="ex-card">
          <div class="ex-card-head">Grant database privileges</div>
          <div class="ex-card-body">
            <?php if (($dbs ?? []) === [] || ($roles ?? []) === []): ?>
              <p class="ex-muted" style="margin:0">Create at least one database and one login user first.</p>
            <?php else: ?>
            <form method="post" action="/postgres/privilege" class="ex-form-row">
              <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
              <input type="hidden" name="act" value="grant">
              <div><label for="pg-priv-db">Database</label>
                <select id="pg-priv-db" name="db_id" class="ex-select is-mono">
                  <?php foreach ($dbRows as $dr): ?><option value="<?= (int)$dr['id'] ?>"><?= $e((string)$dr['dbname']) ?></option><?php endforeach; ?>
                </select>
              </div>
              <div><label for="pg-priv-role">User</label>
                <select id="pg-priv-role" name="role" class="ex-select is-mono">
                  <?php foreach ($roles as $r): if ($r['login']): ?><option value="<?= $e($r['name']) ?>"><?= $e($r['name']) ?></option><?php endif; endforeach; ?>
                </select>
              </div>
              <div><label for="pg-priv-priv">Privilege</label>
                <select id="pg-priv-priv" name="priv" class="ex-select">
                  <option value="CONNECT">CONNECT</option>
                  <option value="CREATE">CREATE</option>
                  <option value="TEMP">TEMP</option>
                  <option value="ALL">ALL</option>
                </select>
              </div>
              <button class="ex-btn is-primary"><i data-lucide="key-round"></i>Grant</button>
            </form>
            <p class="ex-help">Privileges are granted on the selected database to a role in your account.</p>
            <?php endif; ?>
          </div>
        </section>
        <section class="ex-card">
          <div class="ex-card-head">Current database privileges</div>
          <?php if (($grants ?? []) === []): ?>
            <div class="ex-card-body" style="text-align:center;color:#7a8896;padding:26px 16px">No explicit database privileges yet.</div>
          <?php else: ?>
            <div class="ex-table-wrap">
              <table class="ex-table">
                <thead><tr><th>Database</th><th>Role</th><th>Privilege</th><th>Action</th></tr></thead>
                <tbody>
                  <?php foreach ($grants as $g): $gid = $dbIdByName[$g['db']] ?? 0; ?>
                  <tr>
                    <td><span class="ex-dom"><?= $e($g['db']) ?></span></td>
                    <td><?= $e($g['role']) ?></td>
                    <td><span class="ex-chip is-blue"><?= $e($g['priv']) ?></span></td>
                    <td class="ex-act">
                      <?php if ($gid > 0 && $g['role'] !== 'PUBLIC'): ?>
                      <form method="post" action="/postgres/privilege" class="ex-inline-form">
                        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                        <input type="hidden" name="act" value="revoke">
                        <input type="hidden" name="db_id" value="<?= $gid ?>">
                        <input type="hidden" name="role" value="<?= $e($g['role']) ?>">
                        <input type="hidden" name="priv" value="<?= $e($g['priv']) ?>">
                        <button class="ex-btn is-red is-sm"><i data-lucide="x"></i>Revoke</button>
                      </form>
                      <?php else: ?>—<?php endif; ?>
                    </td>
                  </tr>
                  <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          <?php endif; ?>
        </section>

      <?php else: ?>
        <section class="ex-card">
          <div class="ex-card-head">SQL Query</div>
          <div class="ex-card-body">
            <?php if (($dbs ?? []) === []): ?>
              <p class="ex-muted" style="margin:0">Create a database first, then run SQL statements against it here.</p>
            <?php else: ?>
              <form method="post" action="/postgres/query">
                <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                <input type="hidden" name="tab" value="sql">
                <div class="ex-form-row" style="margin-bottom:10px">
                  <div><label for="pg-sql-db">Database</label>
                    <select id="pg-sql-db" name="db_id" class="ex-select is-mono">
                      <?php foreach ($dbRows as $dr): ?><option value="<?= (int)$dr['id'] ?>" <?= (int)$dr['id'] === $queryDbId ? 'selected' : '' ?>><?= $e((string)$dr['dbname']) ?></option><?php endforeach; ?>
                    </select>
                  </div>
                  <button class="ex-btn is-primary"><i data-lucide="play"></i>Run Query</button>
                </div>
                <label for="pg-sql" class="ex-row-title" style="display:block;margin-bottom:6px">SQL statement</label>
                <textarea id="pg-sql" name="sql" class="ex-textarea" rows="6" required placeholder="SELECT * FROM ..." style="font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:12px"><?= $e($querySql) ?></textarea>
                <p class="ex-help">One statement at a time (no semicolons). Runs as the database owner role, scoped to the selected database. Allowed: SELECT, WITH, INSERT, UPDATE, DELETE, CREATE/ALTER/DROP TABLE, TRUNCATE, EXPLAIN, SHOW.</p>
              </form>
              <?php if ($queryResult !== null): ?>
                <?php if (empty($queryResult['ok'])): ?>
                  <p class="fp-fm-alert is-error" style="margin-top:12px"><?= $e((string)($queryResult['error'] ?? 'Query failed.')) ?></p>
                <?php else: ?>
                  <div class="ex-row-title" style="margin:14px 0 6px">Result</div>
                  <pre class="ex-code"><?= $e((string)($queryResult['out'] ?? '') !== '' ? (string)$queryResult['out'] : '(query returned no rows)') ?></pre>
                <?php endif; ?>
              <?php endif; ?>
            <?php endif; ?>
          </div>
        </section>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</main>
<script src="/assets/js/exclusive.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
