<?php
/**
 * Advanced › Track DNS (Domain Lookup + Trace Route).
 * @var array $me, string $csrf
 * @var array|null $result, string|null $trace, string $host
 */
use Fpanel\Service\Advanced;
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$host = (string)($host ?? '');
$result = $result ?? null;
$trace = $trace ?? null;
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/advanced-overview">Advanced</a>
      <span>›</span><span class="is-current">Track DNS</span>
    </nav>
    <h1 class="fpcp-h1">Track DNS</h1>
    <p class="fpcp-intro">
      Network Tools allow a user to find out information about any domain, or to trace the route from the server your
      site is on to the computer you are accessing FPanel from. Finding out information about a domain can be useful in
      making sure your DNS is set up properly as you will find out information about your IP address as well as your DNS.
    </p>
    <h2 class="fpcp-h2">Domain Lookup</h2>
    <p class="fpcp-intro">The Domain Lookup tool allows you to find out the IP address of any domain, as well as DNS information about that domain. This can be a very useful tool right after your site is set up or after DNS changes have been made to make sure your DNS is set up properly.</p>
    <form method="get" action="/track-dns" class="fpcp-form" style="max-width:520px">
      <div class="fpcp-field">
        <label for="td-host">Enter a domain to look up:</label>
        <input id="td-host" name="host" class="fpcp-input" value="<?= $e($host) ?>" placeholder="example.com" required>
      </div>
      <button type="submit" class="fpcp-btn is-primary">Look Up</button>
    </form>
    <?php if (is_array($result)): ?>
      <?php if (empty($result['ok'])): ?>
        <div class="fpcp-alert is-error"><?= $e((string)($result['error'] ?? 'Lookup failed.')) ?></div>
      <?php else: ?>
        <table class="fpcp-table is-plain" style="max-width:700px;margin-top:12px">
          <thead><tr><th>Record</th><th>Value</th></tr></thead>
          <tbody>
            <?php foreach (['A','AAAA','MX','NS','CNAME','TXT'] as $type): foreach ((array)($result[$type] ?? []) as $val): ?>
              <tr><td><?= $e($type) ?></td><td><code><?= $e((string)$val) ?></code></td></tr>
            <?php endforeach; endforeach; ?>
            <?php if (!empty($result['ptr'])): ?><tr><td>PTR</td><td><code><?= $e((string)$result['ptr']) ?></code></td></tr><?php endif; ?>
          </tbody>
        </table>
        <?php if (empty($result['A']) && empty($result['AAAA']) && empty($result['CNAME'])): ?><p class="fpcp-hint">No A/AAAA/CNAME records were returned for <?= $e($host) ?>.</p><?php endif; ?>
      <?php endif; ?>
    <?php endif; ?>

    <h2 class="fpcp-h2">Trace Route</h2>
    <p class="fpcp-intro">This function allows you to trace the route from the computer you are accessing FPanel from to the server your site is on (i.e. the number of servers and what servers your data must pass through to get to your site).</p>
    <form method="get" action="/track-dns" class="fpcp-inlineform">
      <input type="hidden" name="host" value="<?= $e($host !== '' ? $host : (string)($me['email'] ?? '')) ?>">
      <input type="hidden" name="trace" value="1">
      <button type="submit" class="fpcp-btn is-primary">Trace</button>
    </form>
    <?php if ($trace !== null): ?>
      <pre class="fpcp-pre" style="max-width:820px;margin-top:10px"><?= $e($trace) ?></pre>
    <?php endif; ?>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
