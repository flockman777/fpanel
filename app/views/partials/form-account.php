<?php
/** Change password - a real action, no hosting backend needed yet */
$err = $err ?? null; $ok = $ok ?? null;
?>
<section class="card">
  <div class="flex items-center gap-2 border-b border-slate-100 px-4 py-3 dark:border-slate-800">
    <span class="grid h-7 w-7 place-items-center rounded-lg bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-300">
      <i data-lucide="key-round" class="h-4 w-4"></i></span>
    <h2 class="text-sm font-semibold text-slate-800 dark:text-slate-100">Change Password</h2>
  </div>
  <form method="post" action="/account/password" class="space-y-3 px-4 py-4">
    <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf) ?>">
    <?php if ($err): ?>
    <p class="rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-700 dark:bg-rose-500/10 dark:text-rose-300"><?= htmlspecialchars($err) ?></p>
    <?php elseif ($ok): ?>
    <p class="rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300"><?= htmlspecialchars($ok) ?></p>
    <?php endif; ?>
    <div class="grid gap-3 sm:grid-cols-3">
      <label class="block">
        <span class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">Current password</span>
        <input type="password" name="current_password" required autocomplete="current-password" class="input">
      </label>
      <label class="block">
        <span class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">New password</span>
        <input type="password" name="new_password" required minlength="8" autocomplete="new-password" class="input">
      </label>
      <label class="block">
        <span class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">Repeat the new password</span>
        <input type="password" name="confirm_password" required minlength="8" autocomplete="new-password" class="input">
      </label>
    </div>
    <button type="submit" class="btn-primary">
      <i data-lucide="check" class="h-4 w-4"></i>Save Password
    </button>
  </form>
</section>

<section class="card mt-3">
  <div class="flex items-center gap-2 border-b border-slate-100 px-4 py-3 dark:border-slate-800">
    <span class="grid h-7 w-7 place-items-center rounded-lg bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-300">
      <i data-lucide="mail" class="h-4 w-4"></i></span>
    <h2 class="text-sm font-semibold text-slate-800 dark:text-slate-100">Account Email</h2>
  </div>
  <form method="post" action="/account/email" class="space-y-3 px-4 py-4">
    <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf) ?>">
    <?php if (($emailErr ?? '') !== ''): ?>
    <p class="rounded-lg bg-rose-50 px-3 py-2 text-sm text-rose-700 dark:bg-rose-500/10 dark:text-rose-300"><?= htmlspecialchars($emailErr) ?></p>
    <?php elseif (($emailOk ?? '') !== ''): ?>
    <p class="rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300"><?= htmlspecialchars($emailOk) ?></p>
    <?php endif; ?>
    <?php if (($emailIsPlaceholder ?? false) === true): ?>
    <p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:bg-amber-500/10 dark:text-amber-200">
      This account still uses the installer placeholder <code>admin@example.tld</code>. Change it to your real address.
    </p>
    <?php endif; ?>
    <div class="grid gap-3 sm:grid-cols-[1fr_auto] sm:items-end">
      <label class="block">
        <span class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">Email address</span>
        <input type="email" name="email" required class="input" value="<?= htmlspecialchars((string)($email ?? '')) ?>" autocomplete="email">
      </label>
      <button type="submit" class="btn-primary">
        <i data-lucide="save" class="h-4 w-4"></i>Save Email
      </button>
    </div>
  </form>
</section>
