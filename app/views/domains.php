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

    <!-- Domains group tiles (cPanel keeps Subdomains/Aliases/Redirects under Domains) -->
    <?php
    $firstId = (int)($rows[0]['id'] ?? 0);
    $group = [
        ['/domains',            'Domains',   'globe',        $cnt,            true],
        ['/subdomains',         'Subdomains','network',      (int)($subCount ?? 0), true],
        ['/domains/manage?id=' . $firstId, 'Aliases', 'link', $aliasTotal,     $firstId > 0],
        ['/domains/manage?id=' . $firstId, 'Redirects','shuffle', $redirectTotal, $firstId > 0],
    ];
    ?>
    <section class="card">
      <div class="border-b border-slate-100 px-4 py-2.5 dark:border-slate-800">
        <h2 class="text-[13.5px] font-bold text-slate-800 dark:text-slate-100">Domains</h2>
      </div>
      <div class="grid grid-cols-2 gap-2 p-3 sm:grid-cols-4">
        <?php foreach ($group as [$href, $label, $icon, $n, $on]): ?>
          <a href="<?= $on ? $e($href) : '#' ?>"
             class="group flex flex-col items-center gap-1.5 rounded-md border border-slate-200 bg-white px-2 py-3 text-center transition dark:border-slate-700 dark:bg-slate-800/60
                    <?= $on ? 'hover:border-brand-300 hover:bg-brand-50/50 dark:hover:bg-slate-800' : 'cursor-not-allowed opacity-50' ?>">
            <span class="grid h-10 w-10 place-items-center rounded-md bg-slate-50 text-slate-600 dark:bg-slate-700/60 dark:text-slate-300
                         <?= $on ? 'group-hover:text-brand-600' : '' ?>">
              <i data-lucide="<?= $e($icon) ?>" class="h-5 w-5"></i>
            </span>
            <span class="text-[12px] font-semibold text-slate-800 dark:text-slate-100"><?= $e($label) ?></span>
            <span class="text-[11px] text-slate-500 dark:text-slate-400"><?= (int)$n ?> item</span>
          </a>
        <?php endforeach; ?>
      </div>
    </section>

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
      <form method="post" action="/domains" class="flex flex-wrap items-end gap-2 px-4 py-3.5">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <label class="min-w-0 flex-1">
          <span class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-slate-500">Domain</span>
          <input type="text" name="name" required placeholder="example.com" autocomplete="off"
                 pattern="[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+"
                 class="input font-mono">
        </label>
        <label class="block">
          <span class="mb-1 block text-[11px] font-semibold uppercase tracking-wide text-slate-500">Type</span>
          <select name="type" class="input">
            <option value="php" selected>PHP (default)</option>
            <option value="static">Static (HTML/CSS only)</option>
          </select>
        </label>
        <label class="flex h-9 items-center gap-2 text-[12px] text-slate-600 dark:text-slate-400">
          <input type="checkbox" name="issue_tls" value="1" checked
                 class="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500">
          <span>Free SSL (Let's Encrypt)</span>
        </label>
        <button class="btn-primary h-9"><i data-lucide="plus" class="h-4 w-4"></i>Submit</button>
        <p class="w-full text-[11.5px] leading-relaxed text-slate-500">
          PHP version default <span class="font-mono"><?= $e($phpDefault) ?></span> — change per domain in
          <a href="/multiphp" class="font-medium text-brand-600 hover:underline">MultiPHP Manager</a>.
          Docroot <span class="font-mono">/var/www/<?= $e($me['username']) ?>/&lt;domain&gt;/public</span>.
          For Node.js, Python and other runtimes, open the
          <a href="/apps" class="font-medium text-brand-600 hover:underline">Node.js / Python App</a> page.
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
              <th class="w-9 px-2 py-2"><input type="checkbox" class="h-3.5 w-3.5 rounded border-slate-300" aria-label="Select all"></th>
              <th class="px-3 py-2">Domains</th>
              <th class="px-3 py-2">Document Root</th>
              <th class="hidden px-3 py-2 sm:table-cell">Force HTTPS Redirect</th>
              <th class="hidden px-3 py-2 md:table-cell">Aliases</th>
              <th class="hidden px-3 py-2 md:table-cell">Redirects</th>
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
              $id      = (int)$r['id'];
              $isSub   = (int)($r['is_subdomain'] ?? 0) === 1;
              $sslLive = (bool)($r['ssl_live'] ?? false);
            ?>
            <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
              <td class="px-2 py-2.5"><input type="checkbox" name="domain[]" value="<?= $id ?>" class="h-3.5 w-3.5 rounded border-slate-300"></td>
              <td class="px-3 py-2.5">
                <div class="flex flex-wrap items-center gap-1.5">
                  <i data-lucide="<?= $isSub ? 'network' : 'globe' ?>" class="h-4 w-4 shrink-0 text-slate-400"></i>
                  <a href="/domains/manage?id=<?= $id ?>" class="font-mono text-[13px] font-semibold text-slate-800 hover:text-brand-600 hover:underline dark:text-slate-100"><?= $e($r['name']) ?></a>
                  <?php if ($isSub): ?>
                    <span class="rounded-full bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-slate-500 dark:bg-slate-800">subdomain</span>
                  <?php endif; ?>
                </div>
                <?php if ($isSub && ($r['parent_domain'] ?? '') !== ''): ?>
                  <span class="block pl-6 text-[11px] text-slate-400">of <?= $e($r['parent_domain']) ?></span>
                <?php endif; ?>
              </td>
              <td class="px-3 py-2.5 font-mono text-[11.5px] text-slate-500"><?= $e($r['docroot']) ?></td>
              <td class="hidden px-3 py-2.5 sm:table-cell">
                <?php if ($sslLive): ?>
                  <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300">
                    <i data-lucide="lock" class="h-3 w-3"></i>On
                  </span>
                <?php else: ?>
                  <span class="inline-block rounded-full bg-slate-100 px-2 py-0.5 text-[11px] text-slate-500 dark:bg-slate-800 dark:text-slate-400">Off</span>
                <?php endif; ?>
              </td>
              <td class="hidden px-3 py-2.5 tabular-nums text-slate-500 md:table-cell"><?= (int)($r['alias_count'] ?? 0) ?></td>
              <td class="hidden px-3 py-2.5 tabular-nums text-slate-500 md:table-cell"><?= (int)($r['redirect_count'] ?? 0) ?></td>
              <td class="px-3 py-2.5 text-right">
                <a href="https://<?= $e($r['name']) ?>/" target="_blank" rel="noopener"
                   class="btn-icon" title="Visit site (opens in a new tab)">
                  <i data-lucide="external-link" class="h-4 w-4"></i>
                </a>
                <a href="/domains/manage?id=<?= $id ?>"
                   class="inline-flex items-center gap-1 rounded border border-slate-300 bg-white px-2.5 py-1 text-[12px] font-semibold text-slate-700 hover:bg-slate-50 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-200">
                  Manage
                </a>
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
