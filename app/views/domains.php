<?php
/**
 * Domains — cPanel-style: feature tiles, "Create A New Domain" bar, then the
 * domain table with per-row actions.
 *
 * @var array $me, array $s, string $csrf
 * @var array $rows, array $phpInstalled, array $phpDefaults
 * @var string $phpDefault
 * @var int $subCount
 * @var string|null $error, string|null $ok
 */
$e  = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$q  = static fn (string $s): string => rawurlencode($s);
$cnt = count($rows);
$aliasTotal = 0;
$redirectTotal = 0;
foreach ($rows as $r) {
    $aliasTotal    += (int)($r['alias_count'] ?? 0);
    $redirectTotal += (int)($r['redirect_count'] ?? 0);
}
$tiles = [
    ['/domains',    'Domains',   'globe',      $cnt],
    ['/subdomains', 'Subdomains','network',    (int)($subCount ?? 0)],
    ['/domains/manage?id=' . (int)($rows[0]['id'] ?? 0), 'Aliases & Redirects', 'shuffle', $aliasTotal + $redirectTotal],
];
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-5 sm:px-6 lg:pl-[264px]">
  <div class="mx-auto max-w-6xl space-y-4">

    <div class="flex flex-wrap items-start gap-3">
      <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-300">
        <i data-lucide="globe" class="h-5 w-5"></i>
      </span>
      <div class="min-w-0">
        <h1 class="text-xl font-bold tracking-tight text-slate-900 dark:text-slate-50 sm:text-2xl">Domains</h1>
        <p class="mt-0.5 text-sm text-slate-500">Manage your website domains, subdomains, aliases and redirects.</p>
      </div>
    </div>

    <!-- feature tiles -->
    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
      <?php foreach ($tiles as [$href, $label, $icon, $n]): ?>
        <a href="<?= $e($href) ?>" class="card flex items-center gap-2.5 px-3 py-3 hover:border-brand-300 hover:bg-brand-50/40 dark:hover:bg-slate-800">
          <span class="grid h-9 w-9 shrink-0 place-items-center rounded-md border border-slate-200 bg-white text-slate-600 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300">
            <i data-lucide="<?= $e($icon) ?>" class="h-4 w-4"></i>
          </span>
          <span class="min-w-0">
            <span class="block truncate text-[13px] font-semibold text-slate-800 dark:text-slate-100"><?= $e($label) ?></span>
            <span class="block text-[11.5px] text-slate-500"><?= (int)$n ?> item</span>
          </span>
        </a>
      <?php endforeach; ?>
    </div>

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

    <!-- create -->
    <section class="card">
      <div class="border-b border-slate-100 px-4 py-2.5 dark:border-slate-800">
        <h2 class="text-[13.5px] font-bold text-slate-800 dark:text-slate-100">Create A New Domain</h2>
      </div>
      <form method="post" action="/domains" class="grid gap-2.5 px-4 py-3.5 sm:grid-cols-[minmax(0,2fr)_9rem_9rem_auto] sm:items-end">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <label>
          <span class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-slate-500">Domain</span>
          <input type="text" name="name" required placeholder="example.com" autocomplete="off"
                 pattern="[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+"
                 class="input font-mono">
        </label>
        <label>
          <span class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-slate-500">Type</span>
          <select name="type" class="input" data-type-select>
            <?php foreach (\Fpanel\Service\DomainManager::TYPES as $t): ?>
              <option value="<?= $e($t) ?>"><?= $t === 'php' ? 'PHP' : 'Static' ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label data-php-row>
          <span class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-slate-500">PHP</span>
          <select name="php_version" class="input">
            <?php foreach ($phpInstalled as $v): ?>
              <option value="<?= $e($v) ?>" <?= $v === $phpDefault ? 'selected' : '' ?>><?= $e($v) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <button class="btn-primary h-9"><i data-lucide="plus" class="h-4 w-4"></i>Submit</button>

        <p class="text-[11.5px] leading-relaxed text-slate-500 sm:col-span-4">
          Docroot: <span class="font-mono">/var/www/<?= $e($me['username']) ?>/&lt;domain&gt;/public</span> ·
          A record must point to <span class="font-mono"><?= $e(\Fpanel\Service\Stats::publicIp()) ?></span> ·
          <label class="inline-flex items-center gap-1.5 align-middle">
            <input type="checkbox" name="issue_tls" value="1" checked class="h-3.5 w-3.5 rounded border-slate-300 text-brand-600 focus:ring-brand-500">
            issue SSL automatically
          </label>
        </p>
      </form>
    </section>

    <!-- list -->
    <section class="card overflow-hidden">
      <div class="flex items-center gap-2 border-b border-slate-100 px-4 py-2.5 dark:border-slate-800">
        <h2 class="text-[13.5px] font-bold text-slate-800 dark:text-slate-100">Domains</h2>
        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-[11px] font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300"><?= $cnt ?></span>
        <a href="/domains" class="btn-icon ml-auto" title="Reload"><i data-lucide="refresh-cw" class="h-4 w-4"></i></a>
      </div>

      <div class="overflow-x-auto">
        <table class="w-full text-sm">
          <thead>
            <tr class="border-b border-slate-100 text-left dark:border-slate-800">
              <th class="w-10 px-3 py-2"></th>
              <th class="px-3 py-2">Domain</th>
              <th class="hidden px-3 py-2 md:table-cell">Document Root</th>
              <th class="px-3 py-2">PHP</th>
              <th class="hidden px-3 py-2 sm:table-cell">Aliases</th>
              <th class="hidden px-3 py-2 sm:table-cell">Redirects</th>
              <th class="px-3 py-2">SSL</th>
              <th class="px-3 py-2 text-right">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <?php if ($rows === []): ?>
              <tr><td colspan="8" class="px-4 py-10 text-center text-slate-500">
                No domain yet. Create one above to get a docroot and nginx vhost.
              </td></tr>
            <?php endif; ?>

            <?php foreach ($rows as $r):
              $id       = (int)$r['id'];
              $isSub    = (int)($r['is_subdomain'] ?? 0) === 1;
              $sslLive  = (bool)($r['ssl_live'] ?? false);
              $sslDays  = $r['ssl_days'] ?? null;
              $sslErr   = (string)($r['ssl_error'] ?? '');
            ?>
            <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
              <td class="px-3 py-2.5 text-slate-300"><i data-lucide="<?= $isSub ? 'network' : 'globe' ?>" class="h-4 w-4"></i></td>
              <td class="px-3 py-2.5">
                <div class="flex flex-wrap items-center gap-1.5">
                  <a href="/domains/manage?id=<?= $id ?>" class="font-mono text-[13px] font-semibold text-slate-800 hover:text-brand-600 hover:underline dark:text-slate-100"><?= $e($r['name']) ?></a>
                  <?php if ($isSub): ?>
                    <span class="rounded-full bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-slate-500 dark:bg-slate-800">subdomain</span>
                  <?php endif; ?>
                </div>
                <?php if ($isSub && ($r['parent_domain'] ?? '') !== ''): ?>
                  <span class="block text-[11px] text-slate-400">of <?= $e($r['parent_domain']) ?></span>
                <?php endif; ?>
              </td>
              <td class="hidden px-3 py-2.5 font-mono text-[11.5px] text-slate-500 md:table-cell"><?= $e($r['docroot']) ?></td>
              <td class="px-3 py-2.5 text-slate-700 dark:text-slate-300"><?= $e($r['rt'] !== '' ? $r['rt'] : $r['type']) ?></td>
              <td class="hidden px-3 py-2.5 tabular-nums text-slate-500 sm:table-cell"><?= (int)($r['alias_count'] ?? 0) ?></td>
              <td class="hidden px-3 py-2.5 tabular-nums text-slate-500 sm:table-cell"><?= (int)($r['redirect_count'] ?? 0) ?></td>
              <td class="px-3 py-2.5">
                <?php if ($sslLive): ?>
                  <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300">
                    <i data-lucide="lock" class="h-3 w-3"></i>HTTPS<?= $sslDays !== null ? ' · ' . (int)$sslDays . 'd' : '' ?>
                  </span>
                <?php elseif ($sslErr !== ''): ?>
                  <span class="inline-block max-w-[12rem] truncate rounded-full bg-rose-50 px-2 py-0.5 text-[11px] text-rose-700 dark:bg-rose-500/10 dark:text-rose-300" title="<?= $e($sslErr) ?>">failed</span>
                <?php else: ?>
                  <span class="inline-block rounded-full bg-slate-100 px-2 py-0.5 text-[11px] text-slate-500 dark:bg-slate-800 dark:text-slate-400">HTTP</span>
                <?php endif; ?>
              </td>
              <td class="px-3 py-2.5">
                <div class="flex items-center justify-end gap-0.5">
                  <a href="/domains/manage?id=<?= $id ?>" class="btn-icon" title="Manage aliases & redirects"><i data-lucide="sliders-horizontal" class="h-4 w-4"></i></a>

                  <form method="post" action="/domains/ssl" class="inline">
                    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <?php if ($sslLive): ?>
                      <input type="hidden" name="action" value="revoke">
                      <button class="btn-icon" title="Revoke certificate"><i data-lucide="shield-off" class="h-4 w-4"></i></button>
                    <?php else: ?>
                      <input type="hidden" name="action" value="issue">
                      <button class="btn-icon text-emerald-600" title="Issue certificate"><i data-lucide="shield-check" class="h-4 w-4"></i></button>
                    <?php endif; ?>
                  </form>

                  <form method="post" action="/domains/delete" class="inline"
                        data-confirm="Delete domain <?= $e($r['name']) ?>? The vhost and docroot files are deleted too.">
                    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                    <input type="hidden" name="id" value="<?= $id ?>">
                    <button class="btn-icon text-rose-600" title="Delete"><i data-lucide="trash" class="h-4 w-4"></i></button>
                  </form>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>

    <?php require __DIR__ . '/partials/php-settings.php'; ?>

  </div>
</main>
