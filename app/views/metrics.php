<?php
/**
 * Metrics — Visitors, Errors, Raw Access (cPanel Metrics group).
 * Reads the per-domain nginx logs the panel already writes.
 *
 * @var array $me, array $s, string $csrf
 * @var array $domains
 * @var array|null $domain
 * @var string $view   'visitors' | 'errors' | 'raw'
 * @var array $data    DomainLogs::visitors() or tail()
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$tabs = ['visitors' => 'Visitors', 'errors' => 'Errors', 'raw' => 'Raw Access'];
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">

    <div class="fp-fm-top">
      <h1 class="fp-fm-title">Metrics</h1>
      <?php if ($domains !== []): ?>
        <form method="get" action="/metrics" class="fp-fm-path">
          <input type="hidden" name="view" value="<?= $e($view) ?>">
          <label for="mdom">Domain</label>
          <select id="mdom" name="domain" class="input" onchange="this.form.submit()">
            <?php foreach ($domains as $d): ?>
              <option value="<?= $e((string)$d['name']) ?>" <?= $domain && $domain['name'] === $d['name'] ? 'selected' : '' ?>><?= $e((string)$d['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </form>
      <?php endif; ?>
    </div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><span class="is-current">Metrics</span>
    </nav>

    <div class="fp-metrics-tabs">
      <?php foreach ($tabs as $k => $label): ?>
        <a href="/metrics?view=<?= $e($k) ?>&domain=<?= rawurlencode((string)($domain['name'] ?? '')) ?>"
           class="<?= $view === $k ? 'is-on' : '' ?>"><?= $e($label) ?></a>
      <?php endforeach; ?>
    </div>

    <?php if (!$domain): ?>
      <section class="fp-fm-pane p-6 text-sm text-slate-500">No domain yet. <a href="/domains" class="font-medium text-brand-600 hover:underline">Add a domain</a>.</section>
    <?php elseif (empty($data['ok'])): ?>
      <p class="fp-fm-alert is-error"><?= $e((string)($data['error'] ?? 'No log available.')) ?></p>
    <?php elseif ($view === 'visitors'): ?>
      <div class="grid gap-3 lg:grid-cols-2">
        <section class="fp-fm-pane">
          <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Top visitors (IP)</b><span class="ml-auto text-[11.5px] text-slate-500"><?= (int)$data['hits'] ?> hits scanned</span></div>
          <table class="fp-fm-table">
            <thead><tr><th>IP Address</th><th class="c-size">Hits</th></tr></thead>
            <tbody>
              <?php if (($data['ips'] ?? []) === []): ?><tr><td colspan="2" class="is-empty">No access yet.</td></tr><?php endif; ?>
              <?php foreach ((array)($data['ips'] ?? []) as $ip => $n): ?>
                <tr><td style="font-family:ui-monospace,Menlo,monospace;font-size:12px"><?= $e((string)$ip) ?></td><td class="c-size"><?= (int)$n ?></td></tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </section>
        <section class="fp-fm-pane">
          <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Top paths</b></div>
          <table class="fp-fm-table">
            <thead><tr><th>Path</th><th class="c-size">Hits</th></tr></thead>
            <tbody>
              <?php if (($data['paths'] ?? []) === []): ?><tr><td colspan="2" class="is-empty">No access yet.</td></tr><?php endif; ?>
              <?php foreach ((array)($data['paths'] ?? []) as $path => $n): ?>
                <tr><td style="font-family:ui-monospace,Menlo,monospace;font-size:12px;word-break:break-all"><?= $e((string)$path) ?></td><td class="c-size"><?= (int)$n ?></td></tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </section>
        <section class="fp-fm-pane lg:col-span-2">
          <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">HTTP status codes</b></div>
          <div class="p-4 flex flex-wrap gap-2">
            <?php foreach ((array)($data['codes'] ?? []) as $code => $n): ?>
              <span class="fp-code <?= ((int)$code >= 400) ? 'is-bad' : (((int)$code >= 300) ? 'is-warn' : '') ?>"><?= $e((string)$code) ?> · <?= (int)$n ?></span>
            <?php endforeach; ?>
          </div>
        </section>
      </div>
    <?php else: ?>
      <section class="fp-fm-pane">
        <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b"><?= $view === 'errors' ? 'Error log' : 'Access log' ?> — <?= $e((string)$domain['name']) ?></b>
          <span class="ml-auto text-[11.5px] text-slate-500">last <?= count((array)($data['lines'] ?? [])) ?> lines</span></div>
        <pre class="fp-log"><?php foreach ((array)($data['lines'] ?? []) as $ln) { echo $e((string)$ln) . "\n"; } ?></pre>
      </section>
    <?php endif; ?>
  </div>
</main>
</body>
