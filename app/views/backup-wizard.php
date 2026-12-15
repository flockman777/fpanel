<?php
/**
 * Backup Wizard — cPanel's step-by-step flow on top of the Backup service.
 * Steps: 1) choose a backup (full / files / database), 2) confirm, 3) result.
 *
 * @var array $me, array $s, string $csrf
 * @var array $data  Backup::listing()
 * @var array $dbs   databases belonging to the admin
 * @var bool $ready
 * @var string $step  'choose' | 'confirm' | 'done'
 * @var string $kind  'full' | 'files' | 'db'
 * @var string $db    selected database (kind=db)
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$items = (array)($data['items'] ?? []);
$kinds = ['full' => ['Backup Everything', 'Panel database, website files, MariaDB dumps, and configuration.', 'archive']];
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">

    <div class="fp-fm-top">
      <h1 class="fp-fm-title">Backup Wizard</h1>
      <a href="/backups" class="fp-fm-btn ml-auto"><i data-lucide="archive" class="h-4 w-4"></i><span>Backup</span></a>
    </div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><a href="/files">Files</a>
      <span class="sep">›</span><span class="is-current">Backup Wizard</span>
    </nav>

    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><p class="fp-fm-alert is-ok"><?= $e($ok) ?></p><?php endif; ?>

    <!-- steps -->
    <ol class="fp-wiz-steps">
      <li class="<?= $step === 'choose' ? 'is-on' : ($step !== 'choose' ? 'is-done' : '') ?>"><b>1</b> Choose</li>
      <li class="<?= $step === 'confirm' ? 'is-on' : ($step === 'done' ? 'is-done' : '') ?>"><b>2</b> Confirm</li>
      <li class="<?= $step === 'done' ? 'is-on' : '' ?>"><b>3</b> Done</li>
    </ol>

    <?php if ($step === 'choose'): ?>
      <section class="fp-fm-pane">
        <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Step 1 — What do you want to back up?</b></div>
        <form method="post" action="/backup-wizard" class="p-4 grid gap-3 sm:grid-cols-3">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="step" value="confirm">
          <?php foreach ($kinds as $k => [$label, $desc, $icon]): ?>
            <label class="fp-wiz-card">
              <input type="radio" name="kind" value="<?= $e($k) ?>" <?= $k === 'full' ? 'checked' : '' ?>>
              <span class="fp-wiz-icon"><i data-lucide="<?= $e($icon) ?>" class="h-6 w-6"></i></span>
              <span class="fp-wiz-name"><?= $e($label) ?></span>
              <span class="fp-wiz-desc"><?= $e($desc) ?></span>
              <?php if ($k === 'db'): ?>
                <select name="db" class="input mt-2 w-full text-xs" onclick="event.stopPropagation()">
                  <?php if ($dbs === []): ?><option value="">(no database)</option><?php endif; ?>
                  <?php foreach ($dbs as $d): ?>
                    <option value="<?= $e((string)$d['name']) ?>"><?= $e((string)$d['name']) ?></option>
                  <?php endforeach; ?>
                </select>
              <?php endif; ?>
            </label>
          <?php endforeach; ?>
          <div class="sm:col-span-3">
            <button class="btn-primary h-8 px-3 text-xs" <?= $ready ? '' : 'disabled' ?>>Continue</button>
          </div>
        </form>
      </section>

    <?php elseif ($step === 'confirm'): ?>
      <section class="fp-fm-pane">
        <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Step 2 — Confirm</b></div>
        <div class="p-4 space-y-3">
          <p class="text-sm text-slate-700">
            You are about to create: <b><?= $e($kinds[$kind][0] ?? $kind) ?></b>
            <?= $kind === 'db' && $db !== '' ? ' for database <b class="font-mono">' . $e($db) . '</b>' : '' ?>.
          </p>
          <p class="text-xs text-slate-500">The archive is stored in <span class="font-mono">/var/backups/fpanel</span> on the server. This can take a while on large accounts.</p>
          <form method="post" action="/backup-wizard" class="flex gap-2">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="step" value="run">
            <input type="hidden" name="kind" value="<?= $e($kind) ?>">
            <input type="hidden" name="db" value="<?= $e($db) ?>">
            <button class="btn-primary h-8 px-3 text-xs"><i data-lucide="archive" class="h-3.5 w-3.5"></i>Generate Backup</button>
            <a href="/backup-wizard" class="fp-btn-plain" style="display:inline-flex;align-items:center">Back</a>
          </form>
        </div>
      </section>

    <?php else: ?>
      <section class="fp-fm-pane">
        <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Step 3 — Done</b></div>
        <div class="p-4 space-y-3">
          <p class="text-sm text-slate-700"><?= $e((string)($ok ?: 'Backup finished.')) ?></p>
          <a href="/backup-wizard" class="btn-primary h-8 px-3 text-xs inline-flex items-center">Create another backup</a>
        </div>
      </section>
    <?php endif; ?>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Existing backups</b></div>
      <table class="fp-fm-table">
        <thead><tr><th>Backup</th><th class="c-size">Size</th><th class="c-date">Created</th></tr></thead>
        <tbody>
          <?php if ($items === []): ?><tr><td colspan="3" class="is-empty">No backups yet.</td></tr><?php endif; ?>
          <?php foreach (array_slice($items, 0, 10) as $it): ?>
            <tr class="fm-item">
              <td class="c-name"><i data-lucide="archive" class="fp-fm-icon"></i><?= $e((string)$it['name']) ?></td>
              <td class="c-size"><?= $e((string)$it['size_human']) ?></td>
              <td class="c-date"><?= $e((string)$it['created_utc']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>
  </div>
</main>
</body>
