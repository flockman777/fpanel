<?php
/**
 * Redirects — all URLs redirects across the user's domains in one page.
 * @var string $csrf
 * @var array $rows  domain, domain_id, path, target, code, id
 * @var string|null $error, $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">
    <div class="fp-fm-top">
      <span class="grid h-8 w-8 place-items-center rounded-md bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-300">
        <i data-lucide="shuffle" class="h-4 w-4"></i>
      </span>
      <h1 class="fp-fm-title">Redirects</h1>
    </div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><a href="/domains">Domains</a>
      <span class="sep">›</span><span class="is-current">Redirects</span>
    </nav>
    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><p class="fp-fm-alert is-ok"><?= $e($ok) ?></p><?php endif; ?>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b class="fp-tb">Redirects per domain</b>
        <span class="ml-auto text-[11.5px] text-slate-500">Add or remove redirects from the domain's Manage page.</span></div>
      <table class="fp-fm-table">
        <thead><tr><th>Domain</th><th>Path</th><th>Target</th><th>Code</th><th class="c-act"></th></tr></thead>
        <tbody>
          <?php if (($rows ?? []) === []): ?><tr><td colspan="5" class="is-empty">No redirect yet. Open a domain → Redirects to add one.</td></tr><?php endif; ?>
          <?php foreach (($rows ?? []) as $r): ?>
            <tr class="fm-item">
              <td class="c-name"><i data-lucide="globe" class="fp-fm-icon"></i><?= $e((string)$r['domain']) ?></td>
              <td class="fp-mono"><?= $e((string)$r['path']) ?></td>
              <td class="fp-mono truncate" style="max-width:280px"><?= $e((string)$r['target']) ?></td>
              <td><?= (int)$r['code'] ?></td>
              <td class="c-act"><a class="fp-fm-btn" href="/domains/manage?id=<?= (int)$r['domain_id'] ?>">Manage</a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>
  </div>
</main>
</body>
</html>
