<?php
/**
 * Databases — arranged like cPanel's "MySQL Databases":
 *   1. Create New Database
 *   2. Modify Databases (add an existing user to a database)
 *   3. Current Databases (one table)
 *   4. Current Users (one table)
 *
 * @var string $csrf
 * @var array $me, array $s
 * @var array $data   MariaDb::listing()
 * @var array $health MariaDb::health()
 * @var array|null $newCred
 * @var string|null $error, string|null $ok
 */
use Fpanel\Service\MariaDb;
use Fpanel\Service\PhpMyAdmin;

$e     = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$dbs   = (array)($data['databases'] ?? []);
$q     = (array)($data['quota'] ?? []);
$privs = MariaDb::PRIV_CHOICES;
$pmaReady  = PhpMyAdmin::available();
$privLabel = static fn (string $g): string => array_flip(MariaDb::PRIV_CHOICES)[$g] ?? $g;
$maxDb = (int)($q['max_db'] ?? 0);
$maxUs = (int)($q['max_users'] ?? 0);
$dbFull   = $maxDb > 0 && (int)($q['used_db'] ?? 0) >= $maxDb;
$userFull = $maxUs > 0 && (int)($q['used_users'] ?? 0) >= $maxUs;

// Flatten the table for the "Current Users" list.
$allUsers = [];
$allDbs   = $dbs;
$username = (string)($me['username'] ?? '');
foreach ($dbs as $d) {
    foreach ((array)($d['users'] ?? []) as $u) {
        $key = (int)$u['id'];
        if (!isset($allUsers[$key])) {
            $allUsers[$key] = $u + ['databases' => []];
        }
        $allUsers[$key]['databases'][] = MariaDb::physDb($username, (string)$d['name']);
    }
}
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-5 sm:px-6 lg:pl-[264px]">
  <div class="mx-auto max-w-6xl space-y-4">

    <div class="flex flex-wrap items-start gap-3">
      <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-300">
        <i data-lucide="database" class="h-5 w-5"></i>
      </span>
      <div class="min-w-0 flex-1">
        <h1 class="text-xl font-bold tracking-tight text-slate-900 dark:text-slate-50 sm:text-2xl">MySQL Databases</h1>
        <p class="mt-0.5 text-sm text-slate-500">
          <?= count($dbs) ?> database<?= count($dbs) === 1 ? '' : 's' ?> ·
          <?= count($allUsers) ?> user<?= count($allUsers) === 1 ? '' : 's' ?>
          <?php if ($maxDb > 0): ?>(quota <?= (int)($q['used_db'] ?? 0) ?>/<?= $maxDb ?>)<?php endif; ?>
        </p>
      </div>
      <a href="/databases" class="btn-icon" title="Reload"><i data-lucide="refresh-cw" class="h-4 w-4"></i></a>
    </div>

    <?php if (($health['ok'] ?? true) === false): ?>
      <div class="flex items-start gap-2 rounded border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:border-amber-500/30 dark:bg-amber-500/10 dark:text-amber-200">
        <i data-lucide="triangle-alert" class="mt-0.5 h-4 w-4 shrink-0"></i>
        <span><?= $e((string)($health['error'] ?? 'MariaDB cannot be reached.')) ?></span>
      </div>
    <?php endif; ?>
    <?php if (($error ?? '') !== ''): ?>
      <div class="rounded border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200">
        <i data-lucide="triangle-alert" class="mr-1 inline h-4 w-4"></i><?= $e($error) ?>
      </div>
    <?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?>
      <div class="rounded border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200">
        <i data-lucide="circle-check-big" class="mr-1 inline h-4 w-4"></i><?= $e($ok) ?>
      </div>
    <?php endif; ?>

    <?php if (!empty($newCred)): ?>
      <section class="card border-emerald-300 dark:border-emerald-500/40">
        <div class="border-b border-emerald-200 bg-emerald-50 px-4 py-2.5 text-sm font-semibold text-emerald-900 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-100">
          <i data-lucide="key-round" class="mr-1 inline h-4 w-4"></i>Save these credentials — the password is not shown again automatically.
        </div>
        <dl class="grid gap-x-6 gap-y-1 px-4 py-3 text-sm sm:grid-cols-2">
          <div class="flex gap-2"><dt class="w-24 shrink-0 text-slate-500">Database</dt><dd class="font-mono font-semibold text-slate-900 dark:text-slate-100"><?= $e($newCred['db'] ?? '') ?></dd></div>
          <div class="flex gap-2"><dt class="w-24 shrink-0 text-slate-500">User</dt><dd class="font-mono text-slate-700 dark:text-slate-300"><?= $e($newCred['user'] ?? '') ?></dd></div>
          <div class="flex gap-2"><dt class="w-24 shrink-0 text-slate-500">Host</dt><dd class="font-mono text-slate-700 dark:text-slate-300">localhost</dd></div>
          <div class="flex min-w-0 gap-2"><dt class="w-24 shrink-0 text-slate-500">Password</dt>
            <dd class="flex min-w-0 items-center gap-2">
              <code class="select-all break-all font-mono font-semibold text-slate-900 dark:text-slate-100"><?= $e($newCred['password'] ?? '') ?></code>
              <button type="button" class="btn-icon shrink-0" data-copy="<?= $e($newCred['password'] ?? '') ?>" title="Copy"><i data-lucide="copy" class="h-4 w-4"></i></button>
            </dd>
          </div>
        </dl>
      </section>
    <?php endif; ?>

    <!-- 1. Create New Database -->
    <section class="card">
      <div class="border-b border-slate-100 px-4 py-2.5 dark:border-slate-800">
        <h2 class="text-[13.5px] font-bold text-slate-800 dark:text-slate-100">Create New Database</h2>
      </div>
      <form method="post" action="/databases/create" class="flex flex-wrap items-end gap-2 px-4 py-3.5"
            onsubmit="var n=this.querySelector('[name=db]');this.querySelector('[name=user]').value=n.value;">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <input type="hidden" name="user" value="">
        <label class="min-w-0 flex-1">
          <span class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-slate-500">New Database</span>
          <div class="flex items-stretch">
            <span class="inline-flex items-center rounded-l border border-r-0 border-slate-300 bg-slate-50 px-2 font-mono text-[12px] text-slate-500 dark:border-slate-600 dark:bg-slate-800"><?= $e($me['username']) ?>_</span>
            <input name="db" placeholder="shop" pattern="[a-z0-9_]{1,32}" maxlength="32" required
                   class="input rounded-l-none font-mono" <?= $dbFull ? 'disabled' : '' ?>>
          </div>
        </label>
        <button class="btn-primary h-9" <?= $dbFull ? 'disabled' : '' ?>>
          <i data-lucide="database" class="h-4 w-4"></i>Create Database
        </button>
        <p class="w-full text-[11.5px] text-slate-500">
          The database and its user are prefixed with <span class="font-mono"><?= $e($me['username']) ?>_</span>;
          the password is generated automatically.
          <?php if ($pmaReady): ?>
            Manage with <a href="/databases" class="font-medium text-brand-600 hover:underline">phpMyAdmin</a> from the table below.
          <?php endif; ?>
        </p>
      </form>
    </section>

    <!-- 2. Modify Databases -->
    <?php if ($dbs !== []): ?>
    <section class="card">
      <div class="border-b border-slate-100 px-4 py-2.5 dark:border-slate-800">
        <h2 class="text-[13.5px] font-bold text-slate-800 dark:text-slate-100">Modify Databases</h2>
      </div>
      <form method="post" action="/databases/user-add" class="flex flex-wrap items-end gap-2 px-4 py-3.5">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <label>
          <span class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-slate-500">User</span>
          <input name="user" placeholder="app_user" pattern="[a-z0-9_]{1,16}" maxlength="16" required
                 class="input font-mono" <?= $userFull ? 'disabled' : '' ?>>
        </label>
        <label>
          <span class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-slate-500">Database</span>
          <select name="db" class="input font-mono">
            <?php foreach ($dbs as $d): ?>
              <option value="<?= (int)$d['id'] ?>"><?= $e(MariaDb::physDb($username, (string)$d['name'])) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>
          <span class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-slate-500">Privileges</span>
          <select name="priv" class="input">
            <?php foreach ($privs as $label => $_): ?>
              <option value="<?= $e($label) ?>"><?= $e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <button class="btn-primary h-9" <?= $userFull ? 'disabled' : '' ?>>
          <i data-lucide="user-plus" class="h-4 w-4"></i>Add User To Database
        </button>
      </form>
    </section>
    <?php endif; ?>

    <!-- 3. Current Databases -->
    <section class="card overflow-hidden">
      <div class="border-b border-slate-100 px-4 py-2.5 dark:border-slate-800">
        <h2 class="text-[13.5px] font-bold text-slate-800 dark:text-slate-100">Current Databases</h2>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-sm">
          <thead>
            <tr class="border-b border-slate-100 text-left dark:border-slate-800">
              <th class="px-4 py-2">Database</th>
              <th class="px-4 py-2">Size</th>
              <th class="px-4 py-2">Users</th>
              <th class="px-4 py-2 text-right">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <?php if ($dbs === []): ?>
              <tr><td colspan="4" class="px-4 py-8 text-center text-slate-500">No databases yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($dbs as $d):
              $dbId = (int)$d['id'];
              $users = (array)($d['users'] ?? []);
            ?>
            <tr class="odd:bg-white even:bg-slate-50/60 hover:bg-brand-50/40 dark:odd:bg-transparent dark:even:bg-slate-800/30">
              <td class="px-4 py-2.5">
                <div class="flex items-center gap-1.5">
                  <i data-lucide="database" class="h-4 w-4 shrink-0 text-slate-400"></i>
                  <span class="font-mono font-semibold text-slate-800 dark:text-slate-100"><?= $e(MariaDb::physDb($username, (string)$d['name'])) ?></span>
                </div>
              </td>
              <td class="px-4 py-2.5 tabular-nums text-slate-600 dark:text-slate-300"><?= number_format((int)$d['used_mb'], 2) ?> MB</td>
              <td class="px-4 py-2.5 font-mono text-[12px] text-slate-600 dark:text-slate-300">
                <?= $users === [] ? '<span class="text-slate-400">—</span>' : implode('<br>', array_map(static fn (array $u): string => htmlspecialchars(MariaDb::physUser($username, (string)$u['name'])), $users)) ?>
              </td>
              <td class="px-4 py-2.5">
                <div class="flex items-center justify-end gap-0.5">
                  <?php if ($pmaReady): foreach (array_slice($users, 0, 1) as $u): ?>
                    <form method="post" action="/databases/phpmyadmin" class="inline">
                      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                      <input type="hidden" name="db" value="<?= $e($dbId) ?>">
                      <input type="hidden" name="dbuser" value="<?= (int)$u['id'] ?>">
                      <button class="btn-icon" title="phpMyAdmin"><i data-lucide="table-2" class="h-4 w-4"></i></button>
                    </form>
                  <?php endforeach; endif; ?>
                  <form method="post" action="/databases/delete" class="inline"
                        data-confirm="Delete database <?= $e(MariaDb::physDb($username, (string)$d['name'])) ?>? All its contents are lost.">
                    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                    <input type="hidden" name="db" value="<?= $e($dbId) ?>">
                    <button class="btn-icon text-rose-600" title="Delete database"><i data-lucide="trash-2" class="h-4 w-4"></i></button>
                  </form>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>

    <!-- 4. Current Users -->
    <section class="card overflow-hidden">
      <div class="border-b border-slate-100 px-4 py-2.5 dark:border-slate-800">
        <h2 class="text-[13.5px] font-bold text-slate-800 dark:text-slate-100">Current Users</h2>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-sm">
          <thead>
            <tr class="border-b border-slate-100 text-left dark:border-slate-800">
              <th class="px-4 py-2">User</th>
              <th class="px-4 py-2">Database</th>
              <th class="px-4 py-2">Privileges</th>
              <th class="px-4 py-2 text-right">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <?php if ($allUsers === []): ?>
              <tr><td colspan="4" class="px-4 py-8 text-center text-slate-500">No database users yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($dbs as $d): foreach ((array)($d['users'] ?? []) as $u):
              $duId = (int)$u['id']; $dbId = (int)$d['id']; ?>
              <tr class="odd:bg-white even:bg-slate-50/60 hover:bg-brand-50/40 dark:odd:bg-transparent dark:even:bg-slate-800/30">
                <td class="px-4 py-2.5 font-mono font-semibold text-slate-800 dark:text-slate-100"><?= $e(MariaDb::physUser($username, (string)$u['name'])) ?></td>
                <td class="px-4 py-2.5 font-mono text-[12px] text-slate-600 dark:text-slate-300"><?= $e(MariaDb::physDb($username, (string)$d['name'])) ?></td>
                <td class="px-4 py-2.5">
                  <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[11px] font-semibold text-slate-600 dark:bg-slate-700 dark:text-slate-300"><?= $e($privLabel((string)$u['privileges'])) ?></span>
                </td>
                <td class="px-4 py-2.5">
                  <div class="flex items-center justify-end gap-0.5">
                    <form method="post" action="/databases/reveal" class="inline">
                      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                      <input type="hidden" name="db" value="<?= $e($dbId) ?>">
                      <input type="hidden" name="dbuser" value="<?= $duId ?>">
                      <button class="btn-icon" title="Show password"><i data-lucide="eye" class="h-4 w-4"></i></button>
                    </form>
                    <?php if (count((array)$d['users']) > 1): ?>
                    <form method="post" action="/databases/user-delete" class="inline"
                          data-confirm="Delete user <?= $e($u['name']) ?>?">
                      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                      <input type="hidden" name="db" value="<?= $e($dbId) ?>">
                      <input type="hidden" name="dbuser" value="<?= $duId ?>">
                      <button class="btn-icon text-rose-600" title="Delete user"><i data-lucide="user-x" class="h-4 w-4"></i></button>
                    </form>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>

    <p class="text-[11.5px] text-slate-500">
      Remote access: MySQL listens on <span class="font-mono">127.0.0.1</span> only. Ask the admin to allow a
      host before connecting from outside the server.
    </p>
  </div>
</main>
<script>
  document.querySelectorAll('[data-copy]').forEach(function (b) {
    b.addEventListener('click', async function () {
      try {
        await navigator.clipboard.writeText(b.getAttribute('data-copy'));
        b.classList.add('text-emerald-600');
        setTimeout(function () { b.classList.remove('text-emerald-600'); }, 1200);
      } catch (e) {}
    });
  });
</script>
</body>
