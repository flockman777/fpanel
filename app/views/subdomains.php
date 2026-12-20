<?php
/**
 * Subdomains: blog.example.com created inside the parent domain's docroot.
 *
 * @var array $me, array $s, string $csrf
 * @var array $parents, array $subdomains, array $phpInstalled
 * @var string $phpDefault
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-5 sm:px-6 lg:pl-[264px]">
  <div class="mx-auto max-w-5xl space-y-4">

    <div class="flex flex-wrap items-start gap-3">
      <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-300">
        <i data-lucide="network" class="h-5 w-5"></i>
      </span>
      <div class="min-w-0">
        <nav class="text-xs text-slate-500">
          <a href="/domains" class="hover:underline">Domains</a><span class="mx-1">/</span><span class="font-medium text-slate-700 dark:text-slate-300">Subdomains</span>
        </nav>
        <h1 class="mt-0.5 text-xl font-bold tracking-tight text-slate-900 dark:text-slate-50 sm:text-2xl">Subdomains</h1>
        <p class="mt-0.5 text-sm text-slate-500">
          The files live inside the parent domain, e.g. <span class="font-mono">/var/www/<?= $e($me['username']) ?>/example.com/blog</span>.
        </p>
      </div>
    </div>

    <?php if (($error ?? '') !== ''): ?>
      <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200"><?= $e($error) ?></div>
    <?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?>
      <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200"><?= $e($ok) ?></div>
    <?php endif; ?>

    <section class="card">
      <div class="flex items-center gap-2 border-b border-slate-100 px-4 py-3 dark:border-slate-800">
        <span class="grid h-7 w-7 place-items-center rounded-lg bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-300">
          <i data-lucide="plus" class="h-4 w-4"></i></span>
        <h2 class="text-sm font-semibold text-slate-800 dark:text-slate-100">Create Subdomain</h2>
      </div>

      <?php if ($parents === []): ?>
        <p class="px-4 py-6 text-sm text-slate-500">
          You need a domain first. <a href="/domains" class="font-medium text-brand-600 hover:underline">Add a domain</a>.
        </p>
      <?php else: ?>
      <form method="post" action="/subdomains" class="grid gap-3 px-4 py-4 sm:grid-cols-[1fr_1fr_1fr_1fr]">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">

        <label class="block">
          <span class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">Subdomain</span>
          <input name="label" required placeholder="blog" class="input font-mono" autocomplete="off">
        </label>

        <label class="block">
          <span class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">Domain</span>
          <select name="parent" class="input font-mono">
            <?php foreach ($parents as $p): ?>
              <option value="<?= $e($p['name']) ?>"><?= $e($p['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="block">
          <span class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">Type</span>
          <select name="type" class="input">
            <option value="php">PHP</option>
            <option value="static">Static</option>
          </select>
        </label>

        <label class="block">
          <span class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">PHP version</span>
          <select name="php_version" class="input">
            <?php foreach ($phpInstalled as $v): ?>
              <option value="<?= $e($v) ?>" <?= $v === $phpDefault ? 'selected' : '' ?>><?= $e($v) ?></option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="flex items-center gap-2 text-sm sm:col-span-2">
          <input type="checkbox" name="issue_tls" value="1" checked
                 class="h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500">
          <span class="text-slate-600 dark:text-slate-400">Issue SSL automatically (DNS must already point here)</span>
        </label>

        <div class="sm:col-span-2 sm:text-right">
          <button class="btn-primary"><i data-lucide="plus" class="h-4 w-4"></i>Create Subdomain</button>
        </div>
      </form>
      <?php endif; ?>
    </section>

    <section class="card overflow-hidden">
      <div class="border-b border-slate-100 px-4 py-3 dark:border-slate-800">
        <h2 class="text-sm font-semibold text-slate-800 dark:text-slate-100">Your subdomains</h2>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-sm">
          <thead>
            <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-slate-500 dark:border-slate-800">
              <th class="px-4 py-2">Subdomain</th>
              <th class="px-4 py-2">Parent</th>
              <th class="px-4 py-2">Docroot</th>
              <th class="px-4 py-2">PHP</th>
              <th class="px-4 py-2"></th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <?php if ($subdomains === []): ?>
              <tr><td colspan="5" class="px-4 py-8 text-center text-slate-500">No subdomain yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($subdomains as $sd): ?>
              <tr>
                <td class="px-4 py-2 font-mono font-medium text-slate-800 dark:text-slate-100"><?= $e($sd['name']) ?></td>
                <td class="px-4 py-2 font-mono text-slate-600 dark:text-slate-300"><?= $e((string)$sd['parent_domain']) ?></td>
                <td class="px-4 py-2 font-mono text-xs text-slate-500"><?= $e($sd['docroot']) ?></td>
                <td class="px-4 py-2 text-slate-600 dark:text-slate-300"><?= $e((string)($sd['php_version'] ?? '-')) ?></td>
                <td class="px-4 py-2 text-right">
                  <a href="/domains/manage?id=<?= (int)$sd['id'] ?>" class="btn-icon" title="Aliases & redirects">
                    <i data-lucide="sliders-horizontal" class="h-4 w-4"></i></a>
                  <form method="post" action="/domains/delete" class="inline"
                        data-confirm="Delete subdomain <?= $e($sd['name']) ?>?">
                    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                    <input type="hidden" name="id" value="<?= (int)$sd['id'] ?>">
                    <button class="btn-icon text-rose-600" title="Delete"><i data-lucide="trash" class="h-4 w-4"></i></button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>

  </div>
</main>
