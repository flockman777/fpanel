<?php
/**
 * Per-domain extras: Aliases (parked domains) + Redirects.
 *
 * @var array $me, array $s, string $csrf
 * @var array $d, array $aliases, array $redirects
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$id = (int)$d['id'];
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-5 sm:px-6 lg:pl-[264px]">
  <div class="mx-auto max-w-5xl space-y-4">

    <div class="flex flex-wrap items-start gap-3">
      <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-300">
        <i data-lucide="globe" class="h-5 w-5"></i>
      </span>
      <div class="min-w-0 flex-1">
        <nav class="text-xs text-slate-500">
          <a href="/domains" class="hover:underline">Domains</a>
          <span class="mx-1">/</span>
          <span class="font-medium text-slate-700 dark:text-slate-300"><?= $e($d['name']) ?></span>
        </nav>
        <h1 class="mt-0.5 text-xl font-bold tracking-tight text-slate-900 dark:text-slate-50 sm:text-2xl"><?= $e($d['name']) ?></h1>
        <p class="mt-0.5 text-sm text-slate-500">
          <?= $e($d['type']) ?><?= $d['php_version'] !== null ? ' · PHP ' . $e($d['php_version']) : '' ?>
          <?= (int)($d['is_subdomain'] ?? 0) === 1 ? ' · subdomain of ' . $e((string)$d['parent_domain']) : '' ?>
          · <span class="font-mono"><?= $e($d['docroot']) ?></span>
        </p>
      </div>
    </div>

    <?php if (($error ?? '') !== ''): ?>
      <div class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-500/30 dark:bg-rose-500/10 dark:text-rose-200"><?= $e($error) ?></div>
    <?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?>
      <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200"><?= $e($ok) ?></div>
    <?php endif; ?>

    <?php
    $sslLive = \Fpanel\Service\LetsEncrypt::hasCert((string)$d['name']);
    $sslDays = \Fpanel\Service\LetsEncrypt::daysLeft((string)$d['name']);
    ?>
    <!-- SSL -->
    <section class="card overflow-hidden">
      <div class="flex items-center gap-2 border-b border-slate-100 px-4 py-3 dark:border-slate-800">
        <span class="grid h-7 w-7 place-items-center rounded-lg bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-300">
          <i data-lucide="shield-check" class="h-4 w-4"></i></span>
        <div class="min-w-0 flex-1">
          <h2 class="text-sm font-semibold text-slate-800 dark:text-slate-100">SSL / HTTPS</h2>
          <p class="text-xs text-slate-500">
            <?php if ($sslLive): ?>
              Certificate active<?= $sslDays !== null ? ' · expires in ' . (int)$sslDays . ' days' : '' ?>. HTTP is redirected to HTTPS.
              Auto-renewal by certbot runs twice a day (renews when under 30 days left).
            <?php else: ?>
              No certificate yet. Issue one once the DNS A record points to this server.
            <?php endif; ?>
          </p>
        </div>
        <div class="flex items-center gap-1.5">
          <?php if ($sslLive): ?>
            <form method="post" action="/domains/ssl"
                  data-confirm="Renew / reissue the certificate for <?= $e($d['name']) ?> now? Let's Encrypt allows a limited number of reissues per week."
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
                  data-confirm="Revoke the certificate for <?= $e($d['name']) ?>? The site will fall back to HTTP until a new one is issued."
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

    <!-- Aliases (parked domains) -->
    <section class="card overflow-hidden">
      <div class="flex items-center gap-2 border-b border-slate-100 px-4 py-3 dark:border-slate-800">
        <span class="grid h-7 w-7 place-items-center rounded-lg bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-300">
          <i data-lucide="link" class="h-4 w-4"></i></span>
        <div>
          <h2 class="text-sm font-semibold text-slate-800 dark:text-slate-100">Aliases (parked domains)</h2>
          <p class="text-xs text-slate-500">Extra domain names served by this same site and docroot.</p>
        </div>
      </div>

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

    <!-- Redirects -->
    <section class="card overflow-hidden">
      <div class="flex items-center gap-2 border-b border-slate-100 px-4 py-3 dark:border-slate-800">
        <span class="grid h-7 w-7 place-items-center rounded-lg bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-300">
          <i data-lucide="forward" class="h-4 w-4"></i></span>
        <div>
          <h2 class="text-sm font-semibold text-slate-800 dark:text-slate-100">Redirects</h2>
          <p class="text-xs text-slate-500">Send a path (or a whole folder) somewhere else. Use <code>/old/*</code> for a prefix.</p>
        </div>
      </div>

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

    <!-- Domain features -->
    <section class="card overflow-hidden">
      <div class="flex items-center gap-2 border-b border-slate-100 px-4 py-3 dark:border-slate-800">
        <span class="grid h-7 w-7 place-items-center rounded-lg bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-300">
          <i data-lucide="sliders-horizontal" class="h-4 w-4"></i></span>
        <div>
          <h2 class="text-sm font-semibold text-slate-800 dark:text-slate-100">Domain Features</h2>
          <p class="text-xs text-slate-500">Nginx rules applied to this domain (the vhost is rebuilt on save).</p>
        </div>
      </div>
      <?php $f = (array)($features ?? ['force_https' => 1]); ?>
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

    <!-- Danger zone -->
    <section class="card border-rose-200 dark:border-rose-500/30">
      <div class="flex flex-wrap items-center gap-3 px-4 py-3">
        <div class="min-w-0 flex-1">
          <h2 class="text-sm font-semibold text-rose-700 dark:text-rose-300">Remove Domain</h2>
          <p class="text-xs text-slate-500">Deletes the nginx vhost and the docroot files. This cannot be undone.</p>
        </div>
        <form method="post" action="/domains/delete"
              data-confirm="Delete domain <?= $e($d['name']) ?>? The vhost and docroot files are deleted too.">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="id" value="<?= $id ?>">
          <button class="inline-flex items-center gap-1.5 rounded border border-rose-300 bg-white px-3 py-1.5 text-xs font-semibold text-rose-700 hover:bg-rose-50 dark:bg-slate-800">
            <i data-lucide="trash" class="h-3.5 w-3.5"></i>Delete Domain
          </button>
        </form>
      </div>
    </section>

  </div>
</main>
