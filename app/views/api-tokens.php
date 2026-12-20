<?php
/**
 * API Tokens — bearer tokens for machine calls (Dynamic DNS).
 *
 * @var array $me, array $s, string $csrf
 * @var array $rows
 * @var string|null $newToken  shown once right after creation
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
      <h1 class="fp-fm-title">Manage API Tokens</h1>
      <a href="/api-tokens" class="fp-fm-btn ml-auto"><i data-lucide="refresh-cw" class="h-4 w-4"></i><span>Reload</span></a>
    </div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><a href="/security">Security</a>
      <span class="sep">›</span><span class="is-current">API Tokens</span>
    </nav>

    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><p class="fp-fm-alert is-ok"><?= $e($ok) ?></p><?php endif; ?>

    <?php if (!empty($newToken)): ?>
      <section class="fp-fm-pane">
        <div class="fp-fm-toolbar"><b style="font-size:12px;color:#1f7a43">New token — copy it now, it is not shown again</b></div>
        <div class="p-4">
          <code style="display:block;padding:10px 12px;background:#f6f9fb;border:1px solid #d9e1e8;border-radius:3px;font-size:12.5px;word-break:break-all"><?= $e($newToken) ?></code>
        </div>
      </section>
    <?php endif; ?>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Create a token</b></div>
      <form method="post" action="/api-tokens/create" class="flex flex-wrap items-end gap-2 p-4">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <label class="min-w-0 flex-1">
          <span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Token name</span>
          <input name="name" required maxlength="64" class="input w-full" placeholder="router-rumah / ddns">
        </label>
        <button class="btn-primary h-9"><i data-lucide="key-round" class="h-3.5 w-3.5"></i>Create Token</button>
      </form>
    </section>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Your tokens</b></div>
      <table class="fp-fm-table">
        <thead><tr><th>Name</th><th>Created</th><th>Last used</th><th class="c-act"></th></tr></thead>
        <tbody>
          <?php if ($rows === []): ?><tr><td colspan="4" class="is-empty">No token yet.</td></tr><?php endif; ?>
          <?php foreach ($rows as $r): ?>
            <tr class="fm-item">
              <td class="c-name"><i data-lucide="key-round" class="fp-fm-icon"></i><?= $e((string)$r['name']) ?></td>
              <td style="font-size:12px;color:#5a6d7c"><?= $e((string)$r['created_at']) ?></td>
              <td style="font-size:12px;color:#5a6d7c"><?= $e((string)($r['last_used_at'] ?? '—')) ?></td>
              <td class="c-act">
                <form method="post" action="/api-tokens/delete"
                      data-confirm="Revoke token <?= $e(addslashes((string)$r['name'])) ?>?" data-confirm-ok="Delete" data-confirm-danger="1">
                  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                  <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                  <button class="fp-fm-dots" title="Revoke">×</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Dynamic DNS endpoint</b></div>
      <div class="p-4 text-[12.5px] text-slate-700 space-y-2">
        <p>Point a hostname in your zone to your current IP with one request (token in the query or <code>Authorization: Bearer</code>):</p>
        <code style="display:block;padding:8px 10px;background:#f6f9fb;border:1px solid #d9e1e8;border-radius:3px;word-break:break-all">https://&lt;domain&gt;/api/dyndns?token=TOKEN&amp;host=home.fpanel.my.id&amp;ip=203.0.113.9</code>
        <p class="text-slate-500">If <code>ip</code> is left out, the caller's address is used. The A record is created or updated and the zone is reloaded automatically.</p>
      </div>
    </section>
  </div>
</main>
</body>
