<?php
/**
 * @var string $title, string $lead, string $icon
 * @var array $me, array $s, string $csrf
 * @var array $rows, array $cols, string $empty
 * @var string $panel, bool $noTable
 */
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">
    <div class="fp-fm-top">
      <h1 class="fp-fm-title"><?= htmlspecialchars($title) ?></h1>
      <span class="ml-auto text-[11.5px] text-slate-500"><?= htmlspecialchars($lead) ?></span>
    </div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><span class="is-current"><?= htmlspecialchars($title) ?></span>
    </nav>

    <?php if (($panel ?? '') !== ''): require __DIR__ . '/partials/' . $panel . '.php'; endif; ?>

    <?php if (($noTable ?? false) === true) { /* the table already lives inside the panel */ } else { ?>
    <section class="fp-fm-pane overflow-hidden">
      <?php if ($rows === []): ?>
        <div class="p-10 text-center">
          <i data-lucide="inbox" class="mx-auto h-8 w-8 text-slate-300"></i>
          <p class="mt-3 text-sm font-medium text-slate-700 dark:text-slate-200"><?= htmlspecialchars($empty) ?></p>
          <p class="mt-1 text-sm text-slate-500">Data will appear here once created.</p>
        </div>
      <?php else: ?>
      <div class="overflow-x-auto">
        <table class="w-full text-sm">
          <thead>
            <tr class="border-b border-slate-100 text-left text-xs uppercase tracking-wide text-slate-500 dark:border-slate-800">
              <?php foreach ($cols as $c): ?>
              <th class="px-4 py-2.5 font-semibold"><?= htmlspecialchars($c) ?></th>
              <?php endforeach; ?>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
            <?php foreach ($rows as $r): ?>
            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/50">
              <?php foreach ($r as $cell): ?>
              <td class="px-4 py-2.5 text-slate-700 dark:text-slate-300"><?= htmlspecialchars((string)$cell) ?></td>
              <?php endforeach; ?>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <?php endif; ?>
    </section>
    <?php } ?>
  </div>
</main>
</body>
</html>
