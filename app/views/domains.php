<?php
/**
 * Domains — cPanel-style "Domains / List Domains" page.
 *
 *   Domains
 *   List Domains
 *   intro + documentation link
 *
 *   [Search ............]                [Create A New Domain]
 *   [ ] [Enable Force HTTPS Redirect v] [Go]   Displaying 1 through N out of N items
 *
 *   Domain | Document Root | Redirects To | Force HTTPS Redirect | Actions
 *
 * The create form lives in an in-page modal (GET ?create=1 works without JS).
 *
 * @var array $me, array $s, string $csrf
 * @var array $rows, array $phpInstalled, array $phpDefaults
 * @var string $phpDefault
 * @var int $subCount, $total, $from, $to, $pageNo, $pages, $perPage
 * @var string $q
 * @var bool $createOpen
 * @var string $oldName, $oldType
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$rows = (array)($rows ?? []);
$q = (string)($q ?? '');
$pages = max(1, (int)($pages ?? 1));
$pageNo = max(1, (int)($pageNo ?? 1));
$perPage = max(1, (int)($perPage ?? 20));
$pageHref = static function (int $p) use ($q): string {
    $params = [];
    if ($q !== '') { $params['q'] = $q; }
    if ($p > 1)   { $params['page'] = $p; }
    return '/domains' . ($params === [] ? '' : '?' . http_build_query($params));
};
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fp-dom-page">

    <nav class="fp-fm-crumbs fp-dom-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span>
      <span class="is-current">Domains</span>
    </nav>

    <!-- page header -->
    <section class="fp-dom-head">
      <div class="fp-dom-hero">
        <span class="fp-dom-icon"><i data-lucide="globe" class="h-5 w-5"></i></span>
        <div class="min-w-0">
          <h1 class="fp-dom-h1">Domains</h1>
          <p class="fp-dom-sub">List Domains</p>
        </div>
      </div>
      <p class="fp-dom-intro">
        Use this interface to view and manage the domains that belong to your account.
        Create a new domain, review each domain's document root and redirects, and enable or disable
        Force HTTPS Redirect for one or many domains. For more information, read the
        <a href="/documentation">Domains documentation</a>.
      </p>
    </section>

    <?php if (($error ?? '') !== ''): ?>
      <div class="fp-fm-alert is-error" role="alert">
        <i data-lucide="circle-alert" class="mr-1 inline h-4 w-4"></i><?= $e($error) ?>
      </div>
    <?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?>
      <div class="fp-fm-alert is-ok" role="status">
        <i data-lucide="circle-check-big" class="mr-1 inline h-4 w-4"></i><?= $e($ok) ?>
      </div>
    <?php endif; ?>

    <!-- list panel -->
    <section class="fp-fm-pane fp-dom-pane">

      <div class="fp-dom-top">
        <form class="fp-dom-search" method="get" action="/domains" role="search">
          <i data-lucide="search" class="fp-dom-search-icon"></i>
          <input type="search" name="q" value="<?= $e($q) ?>" placeholder="Search domains"
                 aria-label="Search domains" autocomplete="off">
          <?php if ($q !== ''): ?>
            <a href="/domains" class="fp-dom-search-x" aria-label="Clear search" title="Clear search">
              <i data-lucide="x" class="h-3.5 w-3.5"></i>
            </a>
          <?php endif; ?>
        </form>
        <a href="/domains?create=1" class="fp-dom-new" data-create-open>
          <i data-lucide="plus" class="h-4 w-4"></i>Create A New Domain
        </a>
      </div>

      <form method="post" action="/domains/bulk" id="domain-bulk-form">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <input type="hidden" name="q" value="<?= $e($q) ?>">
        <input type="hidden" name="page" value="<?= (int)$pageNo ?>">

        <div class="fp-dom-bulkbar">
          <label class="fp-dom-all" title="Select all domains on this page">
            <input type="checkbox" id="dom-check-all" aria-label="Select all domains on this page">
          </label>
          <label class="fp-dom-bulk-pick">
            <span class="sr-only">Bulk action for selected domains</span>
            <select name="bulk_action" aria-label="Bulk action">
              <option value="force_https_on">Enable Force HTTPS Redirect</option>
              <option value="force_https_off">Disable Force HTTPS Redirect</option>
            </select>
          </label>
          <button type="submit" class="fp-dom-apply" title="Apply the selected action to the ticked domains">Go</button>
          <span class="fp-dom-count">
            Displaying <?= (int)($from ?? 0) ?> through <?= (int)($to ?? 0) ?> out of <?= (int)($total ?? 0) ?> items
          </span>
        </div>

        <div class="fp-dom-tablewrap">
          <table class="fp-fm-table fp-dom-table">
            <thead>
              <tr>
                <th class="c-check"><span class="sr-only">Select</span></th>
                <th>Domain</th>
                <th>Document Root</th>
                <th>Redirects To</th>
                <th>Force HTTPS Redirect</th>
                <th class="c-act">Actions</th>
              </tr>
            </thead>
            <tbody>
              <?php if ($rows === []): ?>
                <tr>
                  <td colspan="6" class="is-empty">
                    <?php if ($q !== ''): ?>
                      No domains match &ldquo;<?= $e($q) ?>&rdquo;.
                      <a href="/domains">Clear search</a>
                    <?php else: ?>
                      No domains yet. Click
                      <a href="/domains?create=1" data-create-open>Create A New Domain</a>
                      to add your first one.
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endif; ?>

              <?php foreach ($rows as $r):
                $id      = (int)$r['id'];
                $isSub   = (int)($r['is_subdomain'] ?? 0) === 1;
                $sslLive = (bool)($r['ssl_live'] ?? false);
                $forceOn = (int)($r['force_https'] ?? 1) === 1;
                $parent  = (string)($r['parent_domain'] ?? '');
                $redirs  = (array)($r['redirects'] ?? []);
                $visit   = ($sslLive ? 'https://' : 'http://') . (string)$r['name'] . '/';
                $redirTitle = '';
                foreach ($redirs as $rd) {
                    $redirTitle .= ($redirTitle === '' ? '' : "\n")
                        . (string)$rd['path'] . ' → ' . (string)$rd['target'] . ' (' . (int)$rd['code'] . ')';
                }
              ?>
              <tr class="fm-item">
                <td class="c-check">
                  <input type="checkbox" name="ids[]" value="<?= $id ?>" class="dom-check"
                         aria-label="Select <?= $e((string)$r['name']) ?>">
                </td>
                <td class="c-name fp-dom-name">
                  <i data-lucide="<?= $isSub ? 'network' : 'globe' ?>" class="fp-fm-icon"></i>
                  <span class="fp-dom-namebox">
                    <a href="/domains/manage?id=<?= $id ?>"><?= $e((string)$r['name']) ?></a>
                    <?php if ($isSub): ?><span class="fp-dom-tag">subdomain</span><?php endif; ?>
                    <?php if ($isSub && $parent !== ''): ?>
                      <span class="fp-dom-parent">of <?= $e($parent) ?></span>
                    <?php endif; ?>
                  </span>
                </td>
                <td>
                  <span class="fp-mono fp-dom-doc" title="<?= $e((string)$r['docroot']) ?>"><?= $e((string)$r['docroot']) ?></span>
                </td>
                <td class="fp-dom-redir">
                  <?php if ($redirs === []): ?>
                    <span class="fp-dom-none">—</span>
                  <?php else:
                    $first = $redirs[0];
                    $extra = count($redirs) - 1;
                  ?>
                    <a href="/domains/manage?id=<?= $id ?>" class="fp-dom-redir-link" title="<?= $e($redirTitle) ?>">
                      <span class="fp-dom-redir-path"><?= $e((string)$first['path']) ?></span>
                      <span class="fp-dom-redir-target"><?= $e((string)$first['target']) ?></span>
                    </a>
                    <?php if ($extra > 0): ?>
                      <span class="fp-dom-more" title="<?= $e($redirTitle) ?>">+<?= $extra ?> more</span>
                    <?php endif; ?>
                  <?php endif; ?>
                </td>
                <td>
                  <?php if ($forceOn): ?>
                    <?php if ($sslLive): ?>
                      <span class="fp-dom-state is-on"><i data-lucide="lock" class="h-3 w-3"></i>On</span>
                    <?php else: ?>
                      <span class="fp-dom-state is-warn"
                            title="Force HTTPS is enabled, but no SSL certificate is active yet. Open Manage and click Issue SSL to activate the redirect.">
                        <i data-lucide="circle-alert" class="h-3 w-3"></i>On
                      </span>
                    <?php endif; ?>
                  <?php else: ?>
                    <span class="fp-dom-state is-off">Off</span>
                  <?php endif; ?>
                </td>
                <td class="c-act fp-dom-actions">
                  <a href="/domains/manage?id=<?= $id ?>" class="fp-dom-manage">Manage</a>
                  <a href="<?= $e($visit) ?>" target="_blank" rel="noopener"
                     class="btn-icon fp-dom-visit" title="Visit <?= $e((string)$r['name']) ?> (opens in a new tab)"
                     aria-label="Visit <?= $e((string)$r['name']) ?>">
                    <i data-lucide="external-link" class="h-4 w-4"></i>
                  </a>
                </td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>

        <?php if ($pages > 1): ?>
          <div class="fp-dom-pager">
            <span>Page <?= (int)$pageNo ?> of <?= (int)$pages ?></span>
            <?php if ($pageNo > 1): ?>
              <a class="fp-dom-pagebtn" href="<?= $e($pageHref($pageNo - 1)) ?>">Previous</a>
            <?php endif; ?>
            <?php if ($pageNo < $pages): ?>
              <a class="fp-dom-pagebtn" href="<?= $e($pageHref($pageNo + 1)) ?>">Next</a>
            <?php endif; ?>
          </div>
        <?php endif; ?>
      </form>
    </section>
  </div>
</main>

<!-- Create A New Domain (in-page modal; no browser popup) -->
<div id="create-domain-modal" class="fp-dom-modal"<?= !empty($createOpen) ? '' : ' hidden' ?>>
  <div class="fp-modal-box" role="dialog" aria-modal="true" aria-labelledby="create-domain-title">
    <div class="fp-modal-head">
      <h2 id="create-domain-title">Create A New Domain</h2>
      <a href="/domains" class="fp-modal-x" data-create-close aria-label="Close">×</a>
    </div>
    <form method="post" action="/domains">
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <div class="fp-modal-body">
        <label class="fp-modal-field">
          <span>Domain</span>
          <input type="text" name="name" required placeholder="example.com" autocomplete="off"
                 pattern="[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+"
                 value="<?= $e((string)($oldName ?? '')) ?>" class="input font-mono">
        </label>
        <div class="fp-dom-formgrid">
          <label class="fp-modal-field">
            <span>Type</span>
            <select name="type" class="input">
              <option value="php"<?= ($oldType ?? 'php') === 'php' ? ' selected' : '' ?>>PHP (default)</option>
              <option value="static"<?= ($oldType ?? 'php') === 'static' ? ' selected' : '' ?>>Static (HTML/CSS only)</option>
            </select>
          </label>
          <label class="fp-dom-sslcheck">
            <input type="checkbox" name="issue_tls" value="1" checked>
            <span>
              <b>Free SSL (Let's Encrypt)</b>
              <small>Issued automatically after the domain is created.</small>
            </span>
          </label>
        </div>
        <p class="fp-modal-note">
          PHP version default <span class="font-mono"><?= $e((string)($phpDefault ?? '8.3')) ?></span> — change per domain in
          <a href="/multiphp" class="font-medium text-brand-600 hover:underline">MultiPHP Manager</a>.
          Docroot <span class="font-mono">/var/www/<?= $e((string)($me['username'] ?? '')) ?>/&lt;domain&gt;/public</span>.
          For Node.js, Python and other runtimes, open the
          <a href="/apps" class="font-medium text-brand-600 hover:underline">Node.js / Python App</a> page.
        </p>
      </div>
      <div class="fp-modal-foot">
        <a href="/domains" class="fp-btn-plain fp-dom-cancel" data-create-close>Cancel</a>
        <button type="submit" class="btn-primary"><i data-lucide="plus" class="h-4 w-4"></i>Create A New Domain</button>
      </div>
    </form>
  </div>
</div>

<script>
(function () {
  var modal = document.getElementById('create-domain-modal');
  if (modal) {
    var open = function (e) {
      if (e) { e.preventDefault(); }
      modal.hidden = false;
      var input = modal.querySelector('input[name="name"]');
      if (input) { input.focus(); }
    };
    var close = function (e) {
      if (e) { e.preventDefault(); }
      modal.hidden = true;
    };
    document.querySelectorAll('[data-create-open]').forEach(function (el) {
      el.addEventListener('click', open);
    });
    document.querySelectorAll('[data-create-close]').forEach(function (el) {
      el.addEventListener('click', close);
    });
    modal.addEventListener('click', function (e) {
      if (e.target === modal) { modal.hidden = true; }
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !modal.hidden) { modal.hidden = true; }
    });
  }

  // Bulk select: header checkbox mirrors the row checkboxes on this page.
  var all = document.getElementById('dom-check-all');
  var boxes = Array.prototype.slice.call(document.querySelectorAll('.dom-check'));
  var refresh = function () {
    if (!all) { return; }
    var picked = boxes.filter(function (b) { return b.checked; }).length;
    all.checked = boxes.length > 0 && picked === boxes.length;
    all.indeterminate = picked > 0 && picked < boxes.length;
  };
  if (all) {
    all.addEventListener('change', function () {
      boxes.forEach(function (b) { b.checked = all.checked; });
      refresh();
    });
  }
  boxes.forEach(function (b) { b.addEventListener('change', refresh); });
  refresh();
})();
</script>
</body>
</html>
