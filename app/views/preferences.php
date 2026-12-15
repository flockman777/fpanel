<?php
/**
 * Preferences — Change Language, Contact Information (cPanel: Preferences).
 *
 * @var array $me, array $s, string $csrf
 * @var string $lang, string $contactEmail, string $contactNotify
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$langs = ['en' => 'English', 'id' => 'Bahasa Indonesia'];
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">

    <div class="fp-fm-top">
      <h1 class="fp-fm-title">Preferences</h1>
      <a href="/account" class="fp-fm-btn ml-auto"><i data-lucide="user" class="h-4 w-4"></i><span>Profile</span></a>
    </div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><span class="is-current">Preferences</span>
    </nav>

    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><p class="fp-fm-alert is-ok"><?= $e($ok) ?></p><?php endif; ?>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Change Language</b></div>
      <form method="post" action="/preferences/language" class="flex flex-wrap items-end gap-3 p-4">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <label class="min-w-0 flex-1 sm:max-w-xs">
          <span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Panel language</span>
          <select name="lang" class="input w-full">
            <?php foreach ($langs as $k => $label): ?>
              <option value="<?= $e($k) ?>" <?= $lang === $k ? 'selected' : '' ?>><?= $e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <button class="btn-primary h-9"><i data-lucide="languages" class="h-3.5 w-3.5"></i>Change Language</button>
        <span class="text-[11.5px] text-slate-500">Stored per account; menus and labels follow the chosen language where translations exist.</span>
      </form>
    </section>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Contact Information</b></div>
      <form method="post" action="/preferences/contact" class="grid gap-3 p-4 sm:grid-cols-[1fr_auto]">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <label class="block">
          <span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Contact email address</span>
          <input name="contact_email" type="email" required class="input w-full" value="<?= $e($contactEmail) ?>"
                 placeholder="you@example.com">
          <span class="mt-1 block text-[11.5px] text-slate-500">Used for account notices. Prefer an address that is not hosted on this server.</span>
        </label>
        <div class="flex items-end">
          <button class="btn-primary h-9"><i data-lucide="save" class="h-3.5 w-3.5"></i>Save</button>
        </div>
      </form>
    </section>
  </div>
</main>
</body>
