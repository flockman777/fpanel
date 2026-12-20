<?php
/**
 * Directory Privacy — password-protect a folder inside a domain's document root.
 *
 * @var array $me, array $s, string $csrf
 * @var array $domains, array $rows
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">

    <div class="fp-fm-top">
      <h1 class="fp-fm-title">Directory Privacy</h1>
      <a href="/files" class="fp-fm-btn ml-auto"><i data-lucide="folder-open" class="h-4 w-4"></i><span>File Manager</span></a>
    </div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><a href="/files">Files</a>
      <span class="sep">›</span><span class="is-current">Directory Privacy</span>
    </nav>

    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><p class="fp-fm-alert is-ok"><?= $e($ok) ?></p><?php endif; ?>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Protect a folder</b></div>
      <?php if ($domains === []): ?>
        <p class="p-6 text-sm text-slate-500">You need a domain first. <a href="/domains" class="font-medium text-brand-600 hover:underline">Add a domain</a>.</p>
      <?php else: ?>
      <form method="post" action="/directory-privacy" class="grid gap-3 p-4 sm:grid-cols-4">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <label class="block">
          <span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Domain</span>
          <select name="domain_id" class="input w-full">
            <?php foreach ($domains as $d): ?>
              <option value="<?= (int)$d['id'] ?>"><?= $e((string)$d['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="block">
          <span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Folder</span>
          <input name="path" class="input w-full font-mono" placeholder="private (empty = whole site)">
        </label>
        <label class="block">
          <span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Username</span>
          <input name="user" class="input w-full" required autocomplete="off" placeholder="tamu">
        </label>
        <label class="block">
          <span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Password</span>
          <input name="pass" type="password" class="input w-full" required minlength="6" autocomplete="new-password">
        </label>
        <div class="sm:col-span-4">
          <button class="btn-primary h-8 px-3 text-xs"><i data-lucide="lock" class="h-3.5 w-3.5"></i>Save</button>
          <span class="ml-2 text-[11.5px] text-slate-500">The folder asks for a username and password before it opens.</span>
        </div>
      </form>
      <?php endif; ?>
    </section>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Protected folders</b></div>
      <table class="fp-fm-table">
        <thead><tr><th>Domain</th><th>Folder</th><th>User</th><th>Created</th><th class="c-act"></th></tr></thead>
        <tbody>
          <?php if ($rows === []): ?>
            <tr><td colspan="5" class="is-empty">Nothing is protected yet.</td></tr>
          <?php endif; ?>
          <?php foreach ($rows as $r): ?>
            <tr class="fm-item">
              <td class="c-name"><i data-lucide="globe" class="fp-fm-icon"></i><?= $e((string)$r['domain']) ?></td>
              <td style="font-family:ui-monospace,Menlo,monospace;font-size:12px">/<?= $e((string)$r['path']) ?>/</td>
              <td><?= $e((string)$r['user']) ?></td>
              <td style="font-size:12px;color:#5a6d7c"><?= $e((string)$r['created_at']) ?></td>
              <td class="c-act">
                <form method="post" action="/directory-privacy/remove"
                      data-confirm="Remove the password from /<?= $e(addslashes((string)$r['path'])) ?>/ ?" data-confirm-ok="Delete" data-confirm-danger="1">
                  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                  <input type="hidden" name="domain_id" value="<?= (int)$r['domain_id'] ?>">
                  <input type="hidden" name="path" value="<?= $e((string)$r['path']) ?>">
                  <button class="fp-fm-dots" title="Remove protection">×</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>
  </div>
</main>
</body>
