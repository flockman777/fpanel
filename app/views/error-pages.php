<?php
/**
 * Error Pages — custom 403/404/50x pages per domain (cPanel: Advanced > Error Pages).
 * @var array $me, array $s, string $csrf
 * @var array $domains, array|null $domain
 * @var string $key, string $body
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$pages = ['404' => '404 Not Found', '403' => '403 Forbidden', '50x' => '500/502/503/504 Server Error'];
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">
    <div class="fp-fm-top">
      <h1 class="fp-fm-title">Error Pages</h1>
      <?php if ($domains !== []): ?>
      <form method="get" action="/error-pages" class="fp-fm-path">
        <input type="hidden" name="key" value="<?= $e($key) ?>">
        <label for="epdom">Domain</label>
        <select id="epdom" name="domain" class="input" onchange="this.form.submit()">
          <?php foreach ($domains as $d): ?>
            <option value="<?= $e((string)$d['name']) ?>" <?= $domain && $domain['name'] === $d['name'] ? 'selected' : '' ?>><?= $e((string)$d['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </form>
      <?php endif; ?>
    </div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><span class="is-current">Error Pages</span>
    </nav>
    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><p class="fp-fm-alert is-ok"><?= $e($ok) ?></p><?php endif; ?>

    <?php if (!$domain): ?>
      <section class="fp-fm-pane p-6 text-sm text-slate-500">No domain yet. <a href="/domains" class="font-medium text-brand-600 hover:underline">Add a domain</a>.</section>
    <?php else: ?>
      <div class="fp-metrics-tabs">
        <?php foreach ($pages as $k => $label): ?>
          <a href="/error-pages?domain=<?= rawurlencode((string)$domain['name']) ?>&key=<?= $e($k) ?>" class="<?= $key === $k ? 'is-on' : '' ?>"><?= $e($label) ?></a>
        <?php endforeach; ?>
      </div>
      <section class="fp-fm-pane">
        <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b"><?= $e($pages[$key] ?? $key) ?> — <?= $e((string)$domain['name']) ?></b>
          <span class="ml-auto text-[11.5px] text-slate-500">HTML file <span class="font-mono"><?= $e(\Fpanel\Service\ErrorPages::PAGES[$key] ?? '') ?></span> in the docroot</span></div>
        <form method="post" action="/error-pages" class="p-4 space-y-3">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="domain_id" value="<?= (int)$domain['id'] ?>">
          <input type="hidden" name="key" value="<?= $e($key) ?>">
          <textarea name="body" rows="18" spellcheck="false" class="w-full rounded border border-slate-300 bg-slate-50 p-3 font-mono text-[12.5px] leading-relaxed text-slate-800 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-100"><?= $e($body) ?></textarea>
          <button class="btn-primary h-9"><i data-lucide="save" class="h-4 w-4"></i>Save Page</button>
        </form>
      </section>
    <?php endif; ?>
  </div>
</main>
</body>
