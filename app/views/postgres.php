<?php
/** PostgreSQL Databases — optional, service starts on demand. */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">
    <div class="fp-fm-top">
      <h1 class="fp-fm-title">PostgreSQL Databases</h1>
      <span class="fp-du-total"><?= $active_service ? 'Service running' : 'Service stopped' ?></span>
      <a href="/postgres" class="fp-fm-btn ml-auto"><i data-lucide="refresh-cw" class="h-4 w-4"></i><span>Reload</span></a>
    </div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><a href="/databases">Databases</a>
      <span class="sep">›</span><span class="is-current">PostgreSQL Databases</span>
    </nav>
    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><p class="fp-fm-alert is-ok"><?= $e($ok) ?></p><?php endif; ?>

    <?php if (!$active_service): ?>
      <section class="fp-fm-pane">
        <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">PostgreSQL is stopped</b></div>
        <div class="p-4 flex flex-wrap items-center gap-3">
          <p class="text-sm text-slate-600">PostgreSQL is optional and stays off by default on a small VPS. It uses about 30–50 MB RAM when running.</p>
          <form method="post" action="/postgres/service"><input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="act" value="start">
            <button class="btn-primary h-9"><i data-lucide="play" class="h-4 w-4"></i>Start PostgreSQL</button></form>
        </div>
      </section>
    <?php else: ?>
      <section class="fp-fm-pane">
        <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Create a PostgreSQL database</b>
          <form method="post" action="/postgres/service" class="ml-auto"><input type="hidden" name="_csrf" value="<?= $e($csrf) ?>"><input type="hidden" name="act" value="stop">
            <button class="fp-btn-plain text-[11.5px]">Stop service</button></form></div>
        <form method="post" action="/postgres/create" class="grid gap-3 p-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <label class="block"><span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Database name (prefix <?= $e($prefix) ?>)</span>
            <input name="name" required pattern="[a-z][a-z0-9_]{2,31}" class="input w-full font-mono" placeholder="appdb"></label>
          <label class="block"><span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Password (min 8)</span>
            <input name="pass" type="password" required minlength="8" class="input w-full" autocomplete="new-password"></label>
          <button class="btn-primary h-9"><i data-lucide="plus" class="h-4 w-4"></i>Create</button>
        </form>
      </section>
      <section class="fp-fm-pane">
        <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Your PostgreSQL databases</b></div>
        <table class="fp-fm-table">
          <thead><tr><th>Database</th><th>Owner</th><th class="c-size">Size</th><th class="c-act"></th></tr></thead>
          <tbody>
            <?php if ($dbs === []): ?><tr><td colspan="4" class="is-empty">No PostgreSQL database yet.</td></tr><?php endif; ?>
            <?php foreach ($dbs as $d): ?>
              <tr class="fm-item">
                <td class="c-name"><i data-lucide="database" class="fp-fm-icon"></i><?= $e($d['name']) ?></td>
                <td style="font-family:ui-monospace,Menlo,monospace;font-size:12px"><?= $e($d['owner']) ?></td>
                <td class="c-size"><?= $e($d['size']) ?></td>
                <td class="c-act">
                  <form method="post" action="/postgres/delete" data-confirm="Delete <?= $e(addslashes($d['name'])) ?>?" data-confirm-ok="Delete" data-confirm-danger="1">
                    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                    <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                    <button class="fp-fm-dots" title="Delete">×</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </section>
    <?php endif; ?>
  </div>
</main>
</body>
