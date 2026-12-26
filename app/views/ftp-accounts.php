<?php
/**
 * FTP Accounts — pure-ftpd virtual users chrooted to the account home.
 *
 * @var array $me, array $s, string $csrf
 * @var array $rows
 * @var bool $available
 * @var string $home
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$tls = (bool)($tls ?? false);
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">

    <div class="fp-fm-top">
      <h1 class="fp-fm-title">FTP Accounts</h1>
      <span class="fp-du-total"><?= count($rows) ?> account<?= count($rows) === 1 ? '' : 's' ?></span>
      <a href="/ftp-accounts" class="fp-fm-btn ml-auto"><i data-lucide="refresh-cw" class="h-4 w-4"></i><span>Reload</span></a>
      <a href="/files" target="_blank" rel="noopener" class="fp-fm-btn"><i data-lucide="folder-open" class="h-4 w-4"></i><span>File Manager</span></a>
    </div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><a href="/files" target="_blank" rel="noopener">Files</a>
      <span class="sep">›</span><span class="is-current">FTP Accounts</span>
    </nav>

    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><p class="fp-fm-alert is-ok"><?= $e($ok) ?></p><?php endif; ?>
    <?php if (!$available): ?>
      <p class="fp-fm-alert is-error">FTP support is not installed on this server (pure-ftpd + /usr/local/sbin/fpanel-ftp).</p>
    <?php endif; ?>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b class="fp-tb">Create an FTP account</b></div>
      <form method="post" action="/ftp-accounts" class="grid gap-3 p-4 sm:grid-cols-3">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <label class="block">
          <span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">FTP username</span>
          <input name="user" required pattern="[a-z0-9][a-z0-9_]{2,15}" maxlength="16" autocomplete="off"
                 class="input w-full font-mono" placeholder="situs">
        </label>
        <label class="block">
          <span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Password</span>
          <input name="pass" type="password" required minlength="8" autocomplete="new-password" class="input w-full">
        </label>
        <label class="block">
          <span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Repeat password</span>
          <input name="pass2" type="password" required minlength="8" autocomplete="new-password" class="input w-full">
        </label>
        <div class="sm:col-span-3 flex flex-wrap items-center gap-3">
          <button class="btn-primary h-8 px-3 text-xs" <?= $available ? '' : 'disabled' ?>>
            <i data-lucide="user-plus" class="h-3.5 w-3.5"></i>Create FTP Account
          </button>
          <span class="text-[11.5px] text-slate-500">
            Host <b class="font-mono"><?= $e(\Fpanel\Service\Stats::publicIp()) ?></b> · port <b>21</b>
            <?php if ($tls): ?> · <b>FTPS (explicit TLS)</b> available<?php else: ?> (plain FTP)<?php endif; ?> ·
            folder <b class="font-mono"><?= $e($home) ?></b>
          </span>
        </div>
      </form>
    </section>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b class="fp-tb">FTP accounts</b></div>
      <table class="fp-fm-table">
        <thead><tr><th>FTP user</th><th>Directory</th><th>Created</th><th class="c-act"></th></tr></thead>
        <tbody>
          <?php if ($rows === []): ?>
            <tr><td colspan="4" class="is-empty">No FTP account yet.</td></tr>
          <?php endif; ?>
          <?php foreach ($rows as $r): ?>
            <tr class="fm-item">
              <td class="c-name"><i data-lucide="user" class="fp-fm-icon"></i><?= $e((string)$r['name']) ?></td>
              <td style="font-family:ui-monospace,Menlo,monospace;font-size:12px"><?= $e((string)$r['home']) ?></td>
              <td class="fp-dim fp-sm"><?= $e((string)$r['created_at']) ?></td>
              <td class="c-act">
                <form method="post" action="/ftp-accounts/delete"
                      data-confirm="Delete FTP account <?= $e(addslashes((string)$r['name'])) ?>?" data-confirm-ok="Delete" data-confirm-danger="1">
                  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                  <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                  <button class="fp-fm-dots" title="Delete">×</button>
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
