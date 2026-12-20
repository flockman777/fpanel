<?php
/**
 * User Manager — create/delete other panel users (admin only) + set state.
 * @var array $me, string $csrf
 * @var array $rows  users
 * @var string|null $error, string|null $ok, string|null $newPass (shown once after create)
 */
use Fpanel\Service\PasswordHasher;
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">
    <div class="fp-fm-top"><h1 class="fp-fm-title">User Manager</h1><span class="fp-du-total"><?= count($rows) ?> users</span></div>
    <nav class="fp-fm-crumbs"><a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a><span class="sep">›</span><a href="/account">Profile</a><span class="sep">›</span><span class="is-current">User Manager</span></nav>
    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><p class="fp-fm-alert is-ok"><?= $e($ok) ?></p><?php endif; ?>
    <?php if (!empty($newPass)): ?>
      <section class="fp-fm-pane"><div class="fp-fm-toolbar"><b style="font-size:12px;color:#1f7a43">One-time password — copy it now</b></div>
        <div class="p-4"><code style="display:block;padding:10px 12px;background:#f6f9fb;border:1px solid #d9e1e8;border-radius:3px;word-break:break-all"><?= $e($newPass) ?></code></div></section>
    <?php endif; ?>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Create a user</b><span class="ml-auto text-[11.5px] text-slate-500">Password: min 10 chars, upper+lower+digit.</span></div>
      <form method="post" action="/user-manager/create" class="grid gap-3 p-4 sm:grid-cols-4 sm:items-end">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <label class="block"><span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Username</span><input name="username" required class="input w-full font-mono" autocomplete="off"></label>
        <label class="block"><span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Email</span><input name="email" type="email" required class="input w-full"></label>
        <label class="block"><span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Role</span><select name="role" class="input w-full"><option value="user">user</option><option value="admin">admin</option></select></label>
        <label class="block"><span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Password</span><input name="password" type="password" required minlength="10" class="input w-full" autocomplete="new-password"></label>
        <div class="sm:col-span-4"><button class="btn-primary h-9"><i data-lucide="user-plus" class="h-4 w-4"></i>Create User</button></div>
      </form>
    </section>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Users</b></div>
      <table class="fp-fm-table">
        <thead><tr><th>User</th><th>Email</th><th>Role</th><th>Status</th><th>Last login</th><th class="c-act"></th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
            <tr class="fm-item">
              <td class="c-name"><i data-lucide="user" class="fp-fm-icon"></i><?= $e((string)$r['username']) ?></td>
              <td style="font-size:12px"><?= $e((string)$r['email']) ?></td>
              <td><span class="fp-code"><?= $e((string)$r['role']) ?></span></td>
              <td><span class="fp-code <?= $r['status'] === 'active' ? '' : 'is-warn' ?>"><?= $e((string)$r['status']) ?></span></td>
              <td style="font-size:11.5px;color:#5a6d7c"><?= $e((string)($r['last_login_at'] ?? '—')) ?></td>
              <td class="c-act">
                <?php if ((int)$r['id'] !== (int)$me['id']): ?>
                <form method="post" action="/user-manager/delete" data-confirm="Delete user <?= $e(addslashes((string)$r['username'])) ?>?" data-confirm-ok="Delete" data-confirm-danger="1">
                  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                  <button class="fp-fm-dots" title="Delete">×</button>
                </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>
  </div>
</main>
</body>
