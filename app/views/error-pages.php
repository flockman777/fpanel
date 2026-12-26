<?php
/** Advanced › Error Pages. */
use Fpanel\Service\ErrorPages;
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$domains = (array)($domains ?? []);
$domain = $domain ?? null;
$key = (string)($key ?? '404');
$body = (string)($body ?? '');
$showAll = ($_GET['all'] ?? '') === '1';
$common = [400 => 'Bad request', 401 => 'Authorization required', 403 => 'Forbidden', 404 => 'Not found', 500 => 'Internal server error'];
$all = [400, 401, 402, 403, 404, 405, 406, 407, 408, 409, 410, 411, 412, 413, 414, 415, 416, 417, 422, 429, 500, 501, 502, 503, 504, 505];
$keyFor = static function (int $code): string {
    if (in_array($code, [400, 401, 403, 404, 500], true)) { return (string)$code; }
    if ($code >= 500) { return '50x'; }
    return '404';
};
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/advanced-overview">Advanced</a>
      <span>›</span><span class="is-current">Error Pages</span>
    </nav>
    <h1 class="fpcp-h1">Error Pages</h1>
    <p class="fpcp-intro">
      An error page informs a visitor when there is a problem accessing your site. Each type of problem has its own code.
      For example, a visitor who enters a nonexistent URL will see a 404 error, while an unauthorized user trying to access
      a restricted area of your site will see a 401 error.
    </p>
    <p class="fpcp-intro">
      Basic error pages are automatically provided by the web server. However, you can create a custom error page for any
      valid HTTP status code beginning in 4 or 5.
    </p>
    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="fpcp-alert is-ok" role="status"><?= $e($ok) ?></div><?php endif; ?>

    <h2 class="fpcp-h2">Step 1 - Select Domain to Manage Error Pages</h2>
    <form method="get" action="/error-pages" class="fpcp-form">
      <div class="fpcp-field">
        <label for="ep-domain">Managing</label>
        <select id="ep-domain" name="domain" class="fpcp-input" style="max-width:420px" onchange="this.form.submit()">
          <?php foreach ($domains as $d): ?>
            <option value="<?= $e((string)$d['name']) ?>" <?= $domain && $domain['name'] === $d['name'] ? 'selected' : '' ?>><?= $e((string)$d['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <noscript><button class="fpcp-btn is-primary">Select</button></noscript>
    </form>

    <?php if ($domain === null): ?>
      <div class="fpcp-alert is-warn">Add a domain first to edit error pages.</div>
    <?php else: ?>
      <h2 class="fpcp-h2">Step 2 - Edit Error Pages for: <?= $e((string)$domain['name']) ?></h2>
      <div class="fpcp-scantabs">
        <a href="/error-pages?domain=<?= rawurlencode((string)$domain['name']) ?>" class="<?= !$showAll ? 'is-active' : '' ?>">Edit Common Error Codes</a>
        <a href="/error-pages?domain=<?= rawurlencode((string)$domain['name']) ?>&amp;all=1" class="<?= $showAll ? 'is-active' : '' ?>">Show All HTTP Error Status Codes</a>
      </div>
      <p class="fpcp-intro">Click one of the common error pages below to edit:</p>
      <div class="fpcp-errorlinks">
        <?php foreach ($all as $code): if (!$showAll && !isset($common[$code])) { continue; } ?>
          <a href="/error-pages?domain=<?= rawurlencode((string)$domain['name']) ?>&amp;key=<?= $e($keyFor($code)) ?>&amp;code=<?= $code ?>" class="<?= $keyFor($code) === $key ? 'is-current' : '' ?>"><b><?= $code ?></b> <?= $e($common[$code] ?? (isset(ErrorPages::PAGES[$keyFor($code)]) ? ErrorPages::PAGES[$keyFor($code)] : 'HTTP error')) ?></a>
        <?php endforeach; ?>
      </div>
      <section class="fpcp-panel">
        <div class="fpcp-panel-head"><b><?= $e($key) ?> — <?= $e((string)$domain['name']) ?></b><span class="fpcp-muted"><?= $e(ErrorPages::PAGES[$key] ?? '') ?></span></div>
        <form method="post" action="/error-pages" class="fpcp-panel-body">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="domain_id" value="<?= (int)$domain['id'] ?>">
          <input type="hidden" name="key" value="<?= $e($key) ?>">
          <textarea name="body" rows="16" spellcheck="false" class="fpcp-input" style="max-width:none;font-family:ui-monospace,Menlo,monospace;font-size:12px;height:auto"><?= $e($body) ?></textarea>
          <p style="margin-top:10px"><button type="submit" class="fpcp-btn is-primary">Save Page</button></p>
        </form>
      </section>
    <?php endif; ?>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
