<?php
/**
 * Manage the "<domain>" Domain — cPanel-style domain management page.
 *
 *   Domains
 *   List Domains / Manage the Domain
 *   intro + documentation link
 *
 *   Manage the "domain" Domain
 *
 *   ┌ UPDATE THE DOMAIN ───────────┐   DOMAIN INFORMATION
 *   │ New Document Root [field]    │   Domain:           domain
 *   │ Domain Name  domain  Rename  │   Redirects To:     https://domain
 *   │ [Update]         Return      │   Document Root:    /domain/public
 *   ├ REMOVE THE DOMAIN ───────────┤   Show Additional Details
 *   │ Warning ...                  │
 *   │ [Remove Domain]              │   ┌ Additional Resources ──────┐
 *   └──────────────────────────────┘   └────────────────────────────┘
 *
 *   Below: SSL / HTTPS, Aliases, Redirects, Domain Features panels.
 *
 * @var array $me, array $s, string $csrf
 * @var array $d, array $aliases, array $redirects, array $features
 * @var string $home
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$id       = (int)$d['id'];
$name     = (string)$d['name'];
$username = (string)($me['username'] ?? '');
$home     = rtrim((string)($home ?? ('/var/www/' . $username)), '/');
$docroot  = (string)$d['docroot'];
$relDocroot = str_starts_with($docroot, $home . '/')
    ? substr($docroot, strlen($home) + 1)
    : ltrim($docroot, '/');
$sslHost  = null;
try {
    $sslHost = \Fpanel\Service\SslManager::installedForDomain($name);
} catch (\Throwable $e) {
    $sslHost = null;
}
$sslLive  = $sslHost !== null;
$sslDays  = $sslHost['days_left'] ?? null;
$sslAuto  = !empty($sslHost['auto_renew']);
$f        = (array)($features ?? ['force_https' => 1]);
$forceOn  = !empty($f['force_https']);
$redirectTo = ($sslLive && $forceOn) ? 'https://' . $name : 'http://' . $name;
$filesHref  = '/files?path=' . rawurlencode($relDocroot);
$parentName = (string)($d['parent_domain'] ?? '');
$typeLabel  = ((string)$d['type'] === 'static') ? 'Static (HTML/CSS only)' : 'PHP (default)';
$created    = (string)($d['created_at'] ?? '');
$sslLabel   = $sslLive
    ? 'Active' . ($sslDays !== null ? ' · ' . (int)$sslDays . ' days left' : '')
    : ((string)($d['ssl_status'] ?? 'none') === 'error' ? 'Error' : 'None');
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fp-dom-page fp-dm-page">

    <!-- page header -->
    <section class="fp-dom-head">
      <div class="fp-dom-h1">Domains</div>
      <nav class="fp-dm-crumb" aria-label="Breadcrumb">
        <a href="/domains">List Domains</a>
        <span class="sep">/</span>
        <span class="is-current">Manage the Domain</span>
      </nav>
      <p class="fp-dom-intro">
        Use this interface to manage your domains. For more information, read the
        <a href="/documentation">documentation</a>.
      </p>
    </section>

    <h1 class="fp-dm-title">Manage the &ldquo;<?= $e($name) ?>&rdquo; Domain</h1>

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

    <div class="fp-dm-grid">

      <!-- ============================ LEFT COLUMN ============================ -->
      <div class="fp-dm-col">

        <!-- UPDATE THE DOMAIN -->
        <section class="fp-dm-card" id="update">
          <div class="fp-dm-cardhead"><h2>Update the Domain</h2></div>
          <form method="post" action="/domains/docroot" class="fp-dm-updateform">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="domain_id" value="<?= $id ?>">
            <div class="fp-dm-cardbody">
              <div>
                <label class="fp-dm-label" for="dm-docroot">
                  New Document Root
                  <span class="fp-dm-help" title="Update the directory where you want the files for this domain to exist.">?</span>
                </label>
                <p class="fp-dm-hint">Update the directory where you want the files for this domain to exist.</p>
                <div class="fp-dm-path">
                  <span class="fp-dm-path-prefix" title="<?= $e($home) ?>/">
                    <i data-lucide="house" class="h-3.5 w-3.5"></i><span>/</span>
                  </span>
                  <input id="dm-docroot" class="fp-dm-path-input" type="text" name="docroot"
                         value="<?= $e($relDocroot) ?>" required autocomplete="off" spellcheck="false"
                         aria-describedby="dm-docroot-full">
                </div>
                <p class="fp-dm-pathfull" id="dm-docroot-full">
                  Full path: <span class="font-mono"><?= $e($home) ?>/<span id="dm-docroot-preview"><?= $e($relDocroot) ?></span></span>
                </p>
              </div>

              <div class="fp-dm-fieldrow">
                <span class="fp-dm-label">Domain Name</span>
                <div class="fp-dm-domainname">
                  <span class="font-mono"><?= $e($name) ?></span>
                  <button type="button" class="fp-dm-link" data-rename-open>Rename</button>
                </div>
              </div>
            </div>
            <div class="fp-dm-cardfoot">
              <button type="submit" class="btn-primary fp-dm-updatebtn">
                <i data-lucide="save" class="h-3.5 w-3.5"></i>Update
              </button>
              <a href="/domains" class="fp-dm-return">
                <i data-lucide="undo-2" class="h-3.5 w-3.5"></i>Return To Domains
              </a>
            </div>
          </form>
        </section>

        <!-- REMOVE THE DOMAIN -->
        <section class="fp-dm-card is-danger" id="remove">
          <div class="fp-dm-cardhead"><h2>Remove the Domain</h2></div>
          <div class="fp-dm-cardbody">
            <p class="fp-dm-warn">
              <strong>Warning:</strong> If you remove the &ldquo;<?= $e($name) ?>&rdquo; domain, it will permanently
              delete the domain from your account. You cannot undo this action. This will also delete the
              domain&rsquo;s document root (<span class="font-mono"><?= $e($docroot) ?></span>) and the files inside it.
            </p>
            <form method="post" action="/domains/delete" class="fp-dm-removeform"
                  data-confirm="Delete domain <?= $e($name) ?>? The nginx vhost and document root files (<?= $e($docroot) ?>) will be deleted. This cannot be undone."
                  data-confirm-ok="Remove Domain" data-confirm-danger="1">
              <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
              <input type="hidden" name="id" value="<?= $id ?>">
              <button type="submit" class="fp-dm-dangerbtn">
                <i data-lucide="trash" class="h-3.5 w-3.5"></i>Remove Domain
              </button>
            </form>
          </div>
        </section>
      </div>

      <!-- ============================ RIGHT COLUMN ============================ -->
      <aside class="fp-dm-col fp-dm-side">

        <!-- DOMAIN INFORMATION -->
        <section class="fp-dm-info" aria-labelledby="dm-info-title">
          <h2 class="fp-dm-infohead" id="dm-info-title">Domain Information</h2>
          <dl class="fp-dm-inforows">
            <div class="fp-dm-inforow">
              <dt>Domain:</dt>
              <dd><?= $e($name) ?></dd>
            </div>
            <div class="fp-dm-inforow">
              <dt>Redirects To:</dt>
              <dd>
                <?= $e($redirectTo) ?>
                <?php if ($forceOn && !$sslLive): ?>
                  <span class="fp-dm-note">Force HTTPS is on, but no SSL certificate is active yet.</span>
                <?php endif; ?>
              </dd>
            </div>
            <div class="fp-dm-inforow">
              <dt>Document Root:</dt>
              <dd>
                <a href="<?= $e($filesHref) ?>" target="_blank" rel="noopener" class="fp-dm-doclink" title="Open in File Manager: <?= $e($docroot) ?>">
                  <i data-lucide="house" class="h-3.5 w-3.5"></i>/<?= $e($relDocroot) ?>
                </a>
              </dd>
            </div>
          </dl>

          <button type="button" class="fp-dm-details-toggle" data-details-toggle aria-expanded="false" aria-controls="dm-details">
            <i data-lucide="eye" class="h-3.5 w-3.5"></i><span data-details-text>Show Additional Details</span>
          </button>

          <dl class="fp-dm-inforows fp-dm-details" id="dm-details" hidden>
            <div class="fp-dm-inforow">
              <dt>Type:</dt>
              <dd><?= $e($typeLabel) ?><?= $d['php_version'] !== null ? ' · PHP ' . $e((string)$d['php_version']) : '' ?></dd>
            </div>
            <div class="fp-dm-inforow">
              <dt>Status:</dt>
              <dd><?= $e((string)($d['status'] ?? 'active')) ?></dd>
            </div>
            <div class="fp-dm-inforow">
              <dt>SSL Certificate:</dt>
              <dd><?= $e($sslLabel) ?></dd>
            </div>
            <?php if ($parentName !== ''): ?>
              <div class="fp-dm-inforow">
                <dt>Subdomain Of:</dt>
                <dd><?= $e($parentName) ?></dd>
              </div>
            <?php endif; ?>
            <div class="fp-dm-inforow">
              <dt>Aliases:</dt>
              <dd><?= count($aliases) ?></dd>
            </div>
            <div class="fp-dm-inforow">
              <dt>Redirects:</dt>
              <dd><?= count($redirects) ?></dd>
            </div>
            <?php if ($created !== ''): ?>
              <div class="fp-dm-inforow">
                <dt>Created:</dt>
                <dd><?= $e($created) ?></dd>
              </div>
            <?php endif; ?>
          </dl>
        </section>

        <!-- ADDITIONAL RESOURCES -->
        <section class="fp-dm-card fp-dm-resources" aria-labelledby="dm-res-title">
          <div class="fp-dm-cardhead"><h2 id="dm-res-title">Additional Resources</h2></div>
          <ul class="fp-dm-reslist">
            <li>
              <a href="#ssl">
                <span>Manage SSL / HTTPS</span>
                <i data-lucide="external-link" class="h-3.5 w-3.5"></i>
              </a>
            </li>
            <li>
              <a href="#redirects">
                <span>Modify The Redirects</span>
                <i data-lucide="external-link" class="h-3.5 w-3.5"></i>
              </a>
            </li>
            <li>
              <a href="#aliases">
                <span>Manage Aliases (Parked Domains)</span>
                <i data-lucide="external-link" class="h-3.5 w-3.5"></i>
              </a>
            </li>
            <li>
              <a href="/subdomains">
                <span>Manage Subdomains</span>
                <i data-lucide="external-link" class="h-3.5 w-3.5"></i>
              </a>
            </li>
            <li>
              <a href="/apps">
                <span>Node.js / Python App</span>
                <i data-lucide="external-link" class="h-3.5 w-3.5"></i>
              </a>
            </li>
            <li>
              <a href="/multiphp">
                <span>MultiPHP Manager</span>
                <i data-lucide="external-link" class="h-3.5 w-3.5"></i>
              </a>
            </li>
          </ul>
        </section>
      </aside>
    </div>

    <!-- ============================ SSL / HTTPS ============================ -->
    <section class="fp-dm-card fp-dm-panel" id="ssl">
      <div class="fp-dm-cardhead"><h2>SSL / HTTPS</h2></div>
      <div class="fp-dm-panelbody fp-dm-sslrow">
        <p class="fp-dm-paneltext">
          <?php if ($sslLive): ?>
            Certificate active<?= $sslDays !== null ? ' · expires in ' . (int)$sslDays . ' days' : '' ?>. HTTP is redirected to HTTPS.
            <?php if ($sslAuto): ?>
              Auto-renewal by certbot runs twice a day (renews when under 30 days left).
            <?php else: ?>
              This certificate was installed from the <a href="/ssl?tab=installation" class="text-brand-700 underline">SSL/TLS Certificates</a> page and does not renew automatically.
            <?php endif; ?>
          <?php else: ?>
            No certificate yet. Issue one once the DNS A record points to this server.
          <?php endif; ?>
        </p>
        <div class="fp-dm-sslactions">
          <?php if ($sslLive && $sslAuto): ?>
            <form method="post" action="/domains/ssl"
                  data-confirm="Renew / reissue the certificate for <?= $e($name) ?> now? Let's Encrypt allows a limited number of reissues per week."
                  data-confirm-ok="Renew">
              <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
              <input type="hidden" name="id" value="<?= $id ?>">
              <input type="hidden" name="action" value="renew">
              <button class="btn-secondary h-8 px-3 text-xs" title="Force a new certificate from Let's Encrypt">
                <i data-lucide="refresh-cw" class="h-3.5 w-3.5"></i>Renew / Reissue
              </button>
            </form>
          <?php endif; ?>
          <form method="post" action="/domains/ssl"
                <?php if ($sslLive): ?>
                  data-confirm="Revoke the certificate for <?= $e($name) ?>? The site will fall back to HTTP until a new one is issued."
                  data-confirm-ok="Revoke" data-confirm-danger="1"
                <?php endif; ?>>
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="id" value="<?= $id ?>">
            <?php if ($sslLive): ?>
              <input type="hidden" name="action" value="revoke">
              <button class="btn-icon text-rose-600" title="Revoke and remove the certificate">
                <i data-lucide="shield-off" class="h-4 w-4"></i>
              </button>
            <?php else: ?>
              <input type="hidden" name="action" value="issue">
              <button class="btn-primary h-8 px-3 text-xs"><i data-lucide="lock" class="h-3.5 w-3.5"></i>Issue SSL</button>
            <?php endif; ?>
          </form>
        </div>
      </div>
    </section>

    <!-- ============================ ALIASES ============================ -->
    <section class="fp-dm-card fp-dm-panel" id="aliases">
      <div class="fp-dm-cardhead"><h2>Aliases (Parked Domains)</h2></div>
      <p class="fp-dm-panelintro">Extra domain names served by this same site and docroot.</p>
      <form method="post" action="/domains/alias" class="flex flex-wrap items-end gap-2 px-4 py-3">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <input type="hidden" name="domain_id" value="<?= $id ?>">
        <label class="min-w-0 flex-1">
          <span class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">Alias domain</span>
          <input name="name" required placeholder="alias-example.com" class="input font-mono" autocomplete="off">
        </label>
        <button class="btn-primary"><i data-lucide="plus" class="h-4 w-4"></i>Add Alias</button>
      </form>
      <table class="w-full text-sm">
        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
          <?php if ($aliases === []): ?>
            <tr><td class="px-4 py-6 text-center text-slate-500">No alias yet.</td></tr>
          <?php endif; ?>
          <?php foreach ($aliases as $a): ?>
            <tr>
              <td class="px-4 py-2 font-mono text-slate-800 dark:text-slate-100"><?= $e($a['name']) ?></td>
              <td class="px-4 py-2 text-right">
                <form method="post" action="/domains/alias/delete" class="inline"
                      data-confirm="Remove alias <?= $e($a['name']) ?>?">
                  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                  <input type="hidden" name="domain_id" value="<?= $id ?>">
                  <input type="hidden" name="alias_id" value="<?= (int)$a['id'] ?>">
                  <button class="btn-icon text-rose-600" title="Remove"><i data-lucide="trash" class="h-4 w-4"></i></button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>

    <!-- ============================ REDIRECTS ============================ -->
    <section class="fp-dm-card fp-dm-panel" id="redirects">
      <div class="fp-dm-cardhead"><h2>Redirects</h2></div>
      <p class="fp-dm-panelintro">Send a path (or a whole folder) somewhere else. Use <code>/old/*</code> for a prefix.</p>
      <form method="post" action="/domains/redirect" class="grid gap-2 px-4 py-3 sm:grid-cols-[1fr_2fr_auto_auto] sm:items-end">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <input type="hidden" name="domain_id" value="<?= $id ?>">
        <label>
          <span class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">Path</span>
          <input name="path" required value="/" class="input font-mono">
        </label>
        <label>
          <span class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">Target</span>
          <input name="target" required placeholder="https://example.com/new" class="input font-mono">
        </label>
        <label>
          <span class="mb-1 block text-xs font-medium text-slate-600 dark:text-slate-400">Code</span>
          <select name="code" class="input">
            <option value="301">301 permanent</option>
            <option value="302">302 temporary</option>
            <option value="307">307</option>
            <option value="308">308</option>
          </select>
        </label>
        <button class="btn-primary"><i data-lucide="plus" class="h-4 w-4"></i>Add</button>
      </form>
      <table class="w-full text-sm">
        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
          <?php if ($redirects === []): ?>
            <tr><td class="px-4 py-6 text-center text-slate-500">No redirect yet.</td></tr>
          <?php endif; ?>
          <?php foreach ($redirects as $r): ?>
            <tr>
              <td class="px-4 py-2 font-mono text-slate-800 dark:text-slate-100"><?= $e($r['path']) ?></td>
              <td class="px-2 py-2 text-slate-400"><i data-lucide="arrow-right" class="h-3.5 w-3.5"></i></td>
              <td class="px-2 py-2 truncate font-mono text-slate-600 dark:text-slate-300"><?= $e($r['target']) ?></td>
              <td class="px-2 py-2 text-xs text-slate-500"><?= (int)$r['code'] ?></td>
              <td class="px-4 py-2 text-right">
                <form method="post" action="/domains/redirect/delete" class="inline"
                      data-confirm="Remove this redirect?">
                  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                  <input type="hidden" name="domain_id" value="<?= $id ?>">
                  <input type="hidden" name="redirect_id" value="<?= (int)$r['id'] ?>">
                  <button class="btn-icon text-rose-600" title="Remove"><i data-lucide="trash" class="h-4 w-4"></i></button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>

    <!-- ============================ DOMAIN FEATURES ============================ -->
    <section class="fp-dm-card fp-dm-panel" id="features">
      <div class="fp-dm-cardhead"><h2>Domain Features</h2></div>
      <p class="fp-dm-panelintro">Nginx rules applied to this domain (the vhost is rebuilt on save).</p>
      <form method="post" action="/domains/features" class="grid gap-2 px-4 py-3 sm:grid-cols-2">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <input type="hidden" name="domain_id" value="<?= $id ?>">
        <?php
        $opts = [
            'force_https'  => ['Force HTTPS Redirect', 'HTTP visitors are sent to HTTPS (needs a certificate).'],
            'csp'          => ['Content-Security-Policy (CSP)', 'Adds a strict CSP response header.'],
            'hotlink'      => ['Hotlink Protection', 'Static files only load from this site itself.'],
            'xmlrpc_block' => ['Block XML-RPC', 'Disables /xmlrpc.php (common attack target).'],
            'autoindex'    => ['Directory Indexes', 'Show a file listing when there is no index file.'],
            'page_cache'   => ['Page Cache (Speed Booster / Nginx Cache)', 'Cache anonymous PHP pages for 30 minutes (logged-in users bypass it).'],
            'modsec'       => ['ModSecurity (OWASP CRS)', 'Web application firewall for this domain.'],
        ];
        foreach ($opts as $k => [$label, $hint]): ?>
          <label class="flex items-start gap-2 rounded border border-slate-200 px-3 py-2 text-sm dark:border-slate-700">
            <input type="checkbox" name="<?= $e($k) ?>" value="1" <?= !empty($f[$k]) ? 'checked' : '' ?>
                   class="mt-0.5 h-4 w-4 rounded border-slate-300 text-brand-600 focus:ring-brand-500">
            <span><span class="block font-medium text-slate-700 dark:text-slate-200"><?= $e($label) ?></span>
              <span class="block text-xs text-slate-500"><?= $e($hint) ?></span></span>
          </label>
        <?php endforeach; ?>
        <div class="sm:col-span-2">
          <button class="btn-primary h-8 px-3 text-xs"><i data-lucide="save" class="h-3.5 w-3.5"></i>Save Features</button>
        </div>
      </form>
    </section>

  </div>
</main>

<!-- Rename domain (in-page modal; no browser popup) -->
<div id="rename-domain-modal" class="fp-dom-modal" hidden>
  <div class="fp-modal-box" role="dialog" aria-modal="true" aria-labelledby="rename-domain-title">
    <div class="fp-modal-head">
      <h2 id="rename-domain-title">Rename Domain</h2>
      <button type="button" class="fp-modal-x" data-rename-close aria-label="Close">&times;</button>
    </div>
    <form method="post" action="/domains/rename">
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <input type="hidden" name="domain_id" value="<?= $id ?>">
      <div class="fp-modal-body">
        <label class="fp-modal-field">
          <span>New Domain Name</span>
          <input type="text" name="name" required value="<?= $e($name) ?>" class="input font-mono" autocomplete="off"
                 pattern="[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+">
        </label>
        <p class="fp-modal-note">
          Renaming updates the nginx vhost and, when the domain still uses its default folder,
          moves the document root to match the new name. Subdomains, aliases and redirects stay linked.
          <strong>The current SSL certificate cannot cover the new name</strong> — issue a new certificate from
          this page after renaming. Rename is unavailable while a Node.js / Python app is attached.
        </p>
      </div>
      <div class="fp-modal-foot">
        <button type="button" class="fp-btn-plain fp-dom-cancel" data-rename-close>Cancel</button>
        <button type="submit" class="btn-primary"><i data-lucide="pencil" class="h-3.5 w-3.5"></i>Rename Domain</button>
      </div>
    </form>
  </div>
</div>

<script>
(function () {
  var modal = document.getElementById('rename-domain-modal');
  if (modal) {
    var open = function (ev) {
      if (ev) { ev.preventDefault(); }
      modal.hidden = false;
      var input = modal.querySelector('input[name="name"]');
      if (input) { input.focus(); input.select(); }
    };
    var close = function (ev) {
      if (ev) { ev.preventDefault(); }
      modal.hidden = true;
    };
    document.querySelectorAll('[data-rename-open]').forEach(function (el) {
      el.addEventListener('click', open);
    });
    document.querySelectorAll('[data-rename-close]').forEach(function (el) {
      el.addEventListener('click', close);
    });
    modal.addEventListener('click', function (ev) {
      if (ev.target === modal) { modal.hidden = true; }
    });
    document.addEventListener('keydown', function (ev) {
      if (ev.key === 'Escape' && !modal.hidden) { modal.hidden = true; }
    });
  }

  var toggle = document.querySelector('[data-details-toggle]');
  var details = document.getElementById('dm-details');
  if (toggle && details) {
    toggle.addEventListener('click', function () {
      var show = details.hidden;
      details.hidden = !show;
      toggle.setAttribute('aria-expanded', show ? 'true' : 'false');
      var label = toggle.querySelector('[data-details-text]');
      if (label) { label.textContent = show ? 'Hide Additional Details' : 'Show Additional Details'; }
    });
  }

  var pathInput = document.getElementById('dm-docroot');
  var preview = document.getElementById('dm-docroot-preview');
  if (pathInput && preview) {
    pathInput.addEventListener('input', function () {
      preview.textContent = pathInput.value.replace(/^\/+/, '');
    });
  }
})();
</script>
</body>
</html>
