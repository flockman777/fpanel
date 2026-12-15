<?php
/**
 * Remote MySQL — allow database users to connect from another host.
 *
 * @var array $me, array $s, string $csrf
 * @var array $dbs  MariaDb::listing()
 * @var bool $enabled
 * @var bool $available
 * @var array|null $newCred
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$dbs = (array)($dbs ?? []);
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">
    <div class="fp-fm-top">
      <h1 class="fp-fm-title">Remote Database Access</h1>
      <span class="fp-du-total"><?= $enabled ? 'Remote access ON' : 'Remote access OFF' ?></span>
      <a href="/remote-mysql" class="fp-fm-btn ml-auto"><i data-lucide="refresh-cw" class="h-4 w-4"></i><span>Reload</span></a>
    </div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><a href="/databases">Databases</a>
      <span class="sep">›</span><span class="is-current">Remote Database Access</span>
    </nav>
    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><p class="fp-fm-alert is-ok"><?= $e($ok) ?></p><?php endif; ?>

    <?php if (!empty($newCred)): ?>
      <section class="fp-fm-pane">
        <div class="fp-fm-toolbar"><b style="font-size:12px;color:#1f7a43">Remote credentials — save now (shown once)</b></div>
        <dl class="grid gap-x-6 gap-y-1 p-4 text-sm sm:grid-cols-2">
          <div class="flex gap-2"><dt class="w-24 text-slate-500">Server</dt><dd class="font-mono"><?= $e(\Fpanel\Service\Stats::publicIp()) ?></dd></div>
          <div class="flex gap-2"><dt class="w-24 text-slate-500">Port</dt><dd class="font-mono">3306</dd></div>
          <div class="flex gap-2"><dt class="w-24 text-slate-500">Database</dt><dd class="font-mono"><?= $e((string)$newCred['db']) ?></dd></div>
          <div class="flex gap-2"><dt class="w-24 text-slate-500">User</dt><dd class="font-mono"><?= $e((string)$newCred['user']) ?>@<?= $e((string)$newCred['host']) ?></dd></div>
          <div class="flex gap-2 sm:col-span-2"><dt class="w-24 text-slate-500">Password</dt><dd class="font-mono font-semibold"><?= $e((string)$newCred['pass']) ?></dd></div>
        </dl>
      </section>
    <?php endif; ?>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Remote access</b></div>
      <form method="post" action="/remote-mysql/toggle" class="p-4 flex flex-wrap items-center gap-3">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <input type="hidden" name="on" value="<?= $enabled ? '0' : '1' ?>">
        <button class="btn-primary h-9" <?= $available ? '' : 'disabled' ?>>
          <i data-lucide="<?= $enabled ? 'globe-lock' : 'globe-lock' ?>" class="h-4 w-4"></i><?= $enabled ? 'Disable remote access' : 'Enable remote access' ?>
        </button>
        <span class="text-[11.5px] text-slate-500">
          Opens MariaDB <span class="font-mono">bind-address 0.0.0.0</span> + port 3306 in ufw. Only turn on while you need it.
        </span>
      </form>
    </section>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Add a remote host to a database user</b></div>
      <?php if ($dbs === []): ?>
        <p class="p-6 text-sm text-slate-500">No database yet. <a href="/databases" class="font-medium text-brand-600 hover:underline">Create one</a>.</p>
      <?php else: ?>
      <form method="post" action="/remote-mysql/add" class="grid gap-3 p-4 sm:grid-cols-4 sm:items-end">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <label class="block">
          <span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Database user</span>
          <select name="dbuser" class="input w-full font-mono">
            <?php foreach ($dbs as $d): foreach ((array)($d['users'] ?? []) as $u): ?>
              <option value="<?= (int)$u['id'] ?>"><?= $e((string)$u['name']) ?> (<?= $e((string)$d['name']) ?>)</option>
            <?php endforeach; endforeach; ?>
          </select>
        </label>
        <label class="block">
          <span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Allowed host</span>
          <input name="host" required class="input w-full font-mono" placeholder="% (any) or 203.0.113.7">
        </label>
        <div class="sm:col-span-2">
          <button class="btn-primary h-9" <?= ($enabled && $available) ? '' : 'disabled' ?>><i data-lucide="user-plus" class="h-4 w-4"></i>Add Remote Access</button>
          <?php if (!$enabled): ?><span class="ml-2 text-[11.5px] text-slate-500">Enable remote access first.</span><?php endif; ?>
        </div>
      </form>
      <?php endif; ?>
    </section>
  </div>
</main>
</body>
