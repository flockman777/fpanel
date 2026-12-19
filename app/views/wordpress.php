<?php
/**
 * WordPress Manager — cPanel-style: toolbar, one table of installations, and
 * an Install WordPress panel. All actions post to the existing endpoints.
 *
 * @var string $csrf
 * @var array $me, array $s
 * @var array $sites, array $versions, array $domains
 * @var string $latest
 * @var array|null $job
 * @var bool $running
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$sites    = (array)($sites ?? []);
$versions = (array)($versions ?? []);
$domains  = (array)($domains ?? []);
$latest   = (string)($latest ?? ($versions[0] ?? ''));
$job      = (array)($job ?? []);
$running  = (bool)($running ?? false);
$outdated = 0;
foreach ($sites as $w) {
    if ($latest !== '' && version_compare((string)$w['core_version'], $latest, '<')) { $outdated++; }
}
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">

    <!-- top strip -->
    <div class="fp-fm-top">
      <span class="fp-wp-mark"><img src="/assets/img/wordpress-wmark.png" alt="" width="24" height="24"></span>
      <h1 class="fp-fm-title">WordPress Manager</h1>
      <span class="fp-du-total"><?= count($sites) ?> installation<?= count($sites) === 1 ? '' : 's' ?><?= $outdated > 0 ? ' · ' . $outdated . ' outdated' : '' ?></span>
      <a href="/wordpress" class="fp-fm-btn ml-auto"><i data-lucide="refresh-cw" class="h-4 w-4"></i><span>Reload</span></a>
      <a href="#install" id="wp-install-link" class="fp-fm-btn"><i data-lucide="plus" class="h-4 w-4"></i><span>Install WordPress</span></a>
    </div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><span class="is-current">WordPress Manager</span>
    </nav>

    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><p class="fp-fm-alert is-ok"><?= $e($ok) ?></p><?php endif; ?>

    <?php if ($job !== []): ?>
      <?php
        $state = (string)($job['state'] ?? '');
        $done  = $state === 'done';
        $fail  = $state === 'error';
        $pct   = isset($job['percent']) ? (int)$job['percent'] : ($done ? 100 : \Fpanel\Service\Wp::percentFor((string)($job['step'] ?? '')));
        $pct   = max(0, min(100, $pct));
      ?>
      <section class="fp-fm-pane" id="wp-job" data-job="<?= (int)($job['job'] ?? 0) ?>" data-state="<?= $e($state) ?>">
        <div class="fp-fm-toolbar">
          <b id="wp-job-title" style="font-size:12px;color:<?= $fail ? '#a02525' : ($done ? '#1f7a43' : '#40596b') ?>">
            <?= $running ? 'Installing WordPress' : ($done ? 'Installation complete' : 'Installation failed') ?>
            at <span id="wp-job-domain"><?= $e((string)($job['domain'] ?? '')) ?></span>
          </b>
          <span class="ml-auto text-[11.5px] <?= $fail ? 'font-semibold text-rose-700' : 'text-slate-500' ?>" id="wp-job-step"><?= $e((string)($job['step'] ?? '')) ?></span>
        </div>
        <div class="px-4 py-3">
          <div class="fp-wp-progress"><span id="wp-job-bar" style="width:<?= $pct ?>%"></span></div>
          <div class="mt-1 flex items-center justify-between text-[11.5px] text-slate-500">
            <span><?= $running ? 'This runs in the background — you can leave the page.' : ($done ? 'WordPress is ready. The list below has been refreshed.' : 'Installation failed.') ?></span>
            <span id="wp-job-pct"><?= $pct ?>%</span>
          </div>
        </div>
      </section>
    <?php endif; ?>

    <!-- installations -->
    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar">
        <b style="font-size:12px;color:#40596b">WordPress installations</b>
        <div class="fp-fm-search" style="margin-left:auto">
          <i data-lucide="search" class="h-3.5 w-3.5"></i>
          <input id="wp-filter" type="search" placeholder="Search domains" aria-label="Search installations">
        </div>
      </div>
      <table class="fp-fm-table" id="wp-list">
        <thead>
          <tr>
            <th>Domain</th>
            <th class="c-type">WordPress</th>
            <th class="c-type">Status</th>
            <th class="c-date">Installed</th>
            <th class="c-act" style="width:190px">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php if ($sites === []): ?>
            <tr><td colspan="5" class="is-empty">No WordPress site yet. Use <b>Install WordPress</b> above.</td></tr>
          <?php endif; ?>
          <?php foreach ($sites as $w):
            $dname = (string)$w['domain_name'];
            $cur   = (string)$w['core_version'];
            $newer = $latest !== '' && version_compare($cur, $latest, '<');
            $stage = (int)$w['is_staging'] === 1;
          ?>
          <tr class="fm-item" data-search="<?= $e(strtolower($dname)) ?>">
            <td class="c-name">
              <span class="fp-wp-mark"><img src="/assets/img/wordpress-wmark.png" alt="" width="20" height="20"></span>
              <a href="https://<?= $e($dname) ?>/" target="_blank" rel="noopener"><?= $e($dname) ?></a>
            </td>
            <td class="c-type">
              <span style="font-family:ui-monospace,Menlo,monospace;font-size:12px"><?= $e($cur) ?></span>
              <?php if ($newer): ?><span class="fp-code is-warn" style="margin-left:4px">→ <?= $e($latest) ?></span><?php endif; ?>
            </td>
            <td class="c-type">
              <span class="fp-code <?= $stage ? 'is-warn' : '' ?>"><?= $stage ? 'Staging' : 'Live' ?></span>
            </td>
            <td class="c-date"><?= $e(substr((string)$w['created_at'], 0, 10)) ?></td>
            <td class="c-act" style="white-space:nowrap">
              <a href="/wordpress/<?= (int)$w['id'] ?>/manage" class="fp-fm-btn" title="Manage"><i data-lucide="sliders-horizontal" class="h-4 w-4"></i><span>Manage</span></a>
              <form method="post" action="/wordpress/login" class="inline" target="_blank" rel="noopener">
                <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                <input type="hidden" name="id" value="<?= (int)$w['id'] ?>">
                <button class="fp-fm-btn" title="Log in to wp-admin without typing a password"><i data-lucide="log-in" class="h-4 w-4"></i><span>Login</span></button>
              </form>
              <button type="button" class="btn-icon text-rose-600" title="Remove WordPress (files + database)"
                      data-wp-remove="<?= (int)$w['id'] ?>" data-wp-domain="<?= $e($dname) ?>"><i data-lucide="trash" class="h-4 w-4"></i></button>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>

    <!-- install -->
    <section id="install" class="fp-fm-pane scroll-mt-4">
      <div class="fp-fm-toolbar"><img src="/assets/img/wordpress-standard.png" alt="WordPress" width="20" height="20" style="margin-right:6px"><b style="font-size:12px;color:#40596b">Install WordPress</b>
        <span class="ml-auto text-[11.5px] text-slate-500">Database + user are created automatically. Ready in 1–2 minutes.</span></div>
      <?php if ($domains === []): ?>
        <p class="p-6 text-sm text-slate-500">WordPress needs a <b>PHP</b> domain. <a href="/domains" class="font-medium text-brand-600 hover:underline">Create a domain</a> first.</p>
      <?php else: ?>
      <form method="post" action="/wordpress/install" id="wp-install" class="grid gap-3 p-4 sm:grid-cols-3">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <label class="block">
          <span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Domain</span>
          <select name="domain" required class="input w-full font-mono">
            <?php foreach ($domains as $d): ?><option value="<?= $e((string)$d['name']) ?>"><?= $e((string)$d['name']) ?></option><?php endforeach; ?>
          </select>
        </label>
        <label class="block">
          <span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">WordPress version</span>
          <select name="version" class="input w-full">
            <?php foreach ($versions as $v): ?>
              <option value="<?= $e((string)$v) ?>" <?= (string)$v === $latest ? 'selected' : '' ?>><?= $e((string)$v) ?><?= (string)$v === $latest ? ' (latest)' : '' ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="block">
          <span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Site title</span>
          <input name="title" maxlength="120" class="input w-full" placeholder="My Shop">
        </label>
        <label class="block">
          <span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Admin username</span>
          <input name="admin_user" required maxlength="60" autocomplete="off" class="input w-full">
        </label>
        <label class="block">
          <span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Admin password</span>
          <input type="password" name="admin_password" required minlength="8" maxlength="72" autocomplete="new-password" class="input w-full">
        </label>
        <label class="block">
          <span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Admin email</span>
          <input type="email" name="admin_email" required maxlength="120" class="input w-full">
        </label>
        <label class="flex items-center gap-2 text-[12.5px] text-slate-600 sm:col-span-2">
          <input type="checkbox" name="is_staging" value="1" class="h-4 w-4 rounded border-slate-300 text-brand-600">
          Mark as staging (not a production site)
        </label>
        <div class="sm:col-span-3">
          <button class="btn-primary h-9" <?= $running ? 'disabled' : '' ?>><i data-lucide="download" class="h-4 w-4"></i>Install WordPress</button>
        </div>
      </form>
      <?php endif; ?>
    </section>

    <!-- remove confirmation (in-page, no browser dialog) -->
    <div id="wp-modal" hidden>
      <div class="fp-modal-box" role="dialog" aria-modal="true" aria-labelledby="wp-modal-title">
        <div class="fp-modal-head">
          <h2 id="wp-modal-title">Remove WordPress</h2>
          <button type="button" class="fp-modal-x" data-wp-cancel aria-label="Close">×</button>
        </div>
        <form method="post" action="/wordpress/uninstall">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="id" id="wp-modal-id" value="">
          <div class="fp-modal-body">
            <p class="fp-modal-note">Remove <b id="wp-modal-domain"></b> from WordPress Manager?</p>
            <p class="fp-modal-note" style="color:#a02525">All WordPress files in the document root and its database will be deleted. This cannot be undone.</p>
          </div>
          <div class="fp-modal-foot">
            <button type="button" class="fp-btn-plain" data-wp-cancel>Cancel</button>
            <button type="submit" class="btn-primary" style="background:#c0392b">Remove WordPress</button>
          </div>
        </form>
      </div>
    </div>
  </div>
</main>
<script>
  (function () {
    var input = document.getElementById('wp-filter');
    if (input) {
      input.addEventListener('input', function () {
        var q = this.value.trim().toLowerCase();
        document.querySelectorAll('#wp-list tbody tr[data-search]').forEach(function (tr) {
          tr.hidden = !!q && tr.getAttribute('data-search').indexOf(q) === -1;
        });
      });
    }

    // Remove confirmation modal (no browser confirm popup).
    var wpModal = document.getElementById('wp-modal');
    if (wpModal) {
      document.querySelectorAll('[data-wp-remove]').forEach(function (b) {
        b.addEventListener('click', function () {
          document.getElementById('wp-modal-id').value = b.getAttribute('data-wp-remove');
          document.getElementById('wp-modal-domain').textContent = b.getAttribute('data-wp-domain') || '';
          wpModal.hidden = false;
        });
      });
      document.querySelectorAll('[data-wp-cancel]').forEach(function (b) {
        b.addEventListener('click', function () { wpModal.hidden = true; });
      });
      wpModal.addEventListener('click', function (e) { if (e.target === wpModal) { wpModal.hidden = true; } });
      document.addEventListener('keydown', function (e) { if (e.key === 'Escape') { wpModal.hidden = true; } });
    }

    var job = document.getElementById('wp-job');
    if (!job) { return; }
    var state = job.getAttribute('data-state');
    var title = document.getElementById('wp-job-title');
    var step  = document.getElementById('wp-job-step');
    var bar   = document.getElementById('wp-job-bar');
    var pct   = document.getElementById('wp-job-pct');

    function paint(j) {
      if (step) { step.textContent = j.step || ''; }
      if (bar)  { bar.style.width = (j.percent || 0) + '%'; }
      if (pct)  { pct.textContent = (j.percent || 0) + '%'; }
      if (j.state === 'done') {
        if (bar) { bar.style.background = '#2f9e62'; }
        if (title) { title.textContent = 'Installation complete at ' + (j.domain || ''); title.style.color = '#1f7a43'; }
      } else if (j.state === 'error') {
        if (bar) { bar.style.background = '#c0392b'; }
        if (title) { title.textContent = 'Installation failed at ' + (j.domain || ''); title.style.color = '#a02525'; }
      } else if (title) {
        title.textContent = 'Installing WordPress at ' + (j.domain || '');
      }
    }

    if (state === 'running') {
      var timer = setInterval(function () {
        fetch('/wordpress/job', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
          .then(function (r) { return r.json(); })
          .then(function (j) {
            if (!j || !j.ok) { return; }
            paint(j);
            if (!j.running) {
              clearInterval(timer);
              // Let the final state be seen for a moment, then refresh the list.
              setTimeout(function () { location.reload(); }, 900);
            }
          })
          .catch(function () { /* keep the last state, retry next tick */ });
      }, 900);
    }
  })();
</script>
</body>
</html>
