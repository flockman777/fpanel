<?php
/**
 * Exclusive — WordPress Accelerator.
 *
 * @var array $domains  rows from AccountDomains::forUser() + wp_version
 * @var array $backends valkey|memcached => bool running
 * @var bool  $wpcli
 * @var array $me, string $csrf
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="ex-page">
    <?php $heroTitle = 'WordPress Accelerator'; $heroDesc = 'Turbocharge every WordPress site with the nginx page cache and unix-socket Memcached or Valkey — zero configuration needed.'; $heroIcon = 'gauge'; require __DIR__ . '/partials/ex-hero.php'; ?>

    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><p class="fp-fm-alert is-ok"><?= $e($ok) ?></p><?php endif; ?>

    <div class="ex-strip">
      <span>Cache backends:</span>
      <a class="ex-chip <?= !empty($backends['valkey']) ? 'is-green' : 'is-red' ?>" href="/valkey" style="text-decoration:none">
        <i data-lucide="database"></i>Valkey — <?= !empty($backends['valkey']) ? 'running' : 'not running' ?>
      </a>
      <a class="ex-chip <?= !empty($backends['memcached']) ? 'is-green' : 'is-red' ?>" href="/memcached" style="text-decoration:none">
        <i data-lucide="memory-stick"></i>Memcached — <?= !empty($backends['memcached']) ? 'running' : 'not running' ?>
      </a>
      <span class="ex-chip <?= !empty($wpcli) ? 'is-green' : 'is-red' ?>">
        <i data-lucide="<?= !empty($wpcli) ? 'check' : 'x' ?>"></i>WP-CLI
      </span>
    </div>

    <section class="ex-card">
      <div class="ex-toolbar">
        <input class="ex-filter" type="search" placeholder="Filter domains..." data-ex-filter="#wpacc-table" aria-label="Filter domains">
        <div class="ex-toolbar-right">
          <form method="post" action="/wordpress-accelerator" class="ex-inline-form">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="action" value="enable_all">
            <button class="ex-btn is-primary"><i data-lucide="zap"></i>Enable All WP Sites</button>
          </form>
          <a href="/wordpress-accelerator" class="ex-btn is-plain"><i data-lucide="refresh-cw"></i>Refresh</a>
        </div>
      </div>
      <div class="ex-table-wrap">
        <table class="ex-table" id="wpacc-table">
          <thead>
            <tr><th>Domain</th><th>Type</th><th>WordPress</th><th>Accelerator</th><th>Cache</th><th>Actions</th></tr>
          </thead>
          <tbody>
            <?php if (($domains ?? []) === []): ?>
              <tr><td colspan="6" class="ex-empty">No domain yet. <a href="/domains">Add a domain</a> to get started.</td></tr>
            <?php endif; ?>
            <?php foreach (($domains ?? []) as $d):
              $wp = !empty($d['wp_version']);
              $acc = !empty($d['page_cache']);
              $kind = strtolower((string)$d['kind']);
            ?>
            <tr data-ex-row="<?= $e((string)$d['name']) ?>">
              <td><span class="ex-dom"><?= $e((string)$d['name']) ?></span></td>
              <td><span class="ex-type is-<?= $e($kind) ?>"><?= $e((string)$d['kind']) ?></span></td>
              <td>
                <?php if ($wp): ?>
                  <span class="ex-chip is-green"><i data-lucide="check"></i>Installed <?= $e((string)$d['wp_version']) ?></span>
                <?php else: ?>
                  <span class="ex-chip is-red"><i data-lucide="circle-x"></i>Not found</span>
                <?php endif; ?>
              </td>
              <td>
                <?php if (!$wp): ?>
                  <span class="ex-chip is-gray"><i data-lucide="minus"></i>N/A</span>
                <?php elseif ($acc): ?>
                  <span class="ex-chip is-green"><i data-lucide="zap"></i>Active</span>
                <?php else: ?>
                  <span class="ex-chip is-gray"><i data-lucide="minus"></i>Inactive</span>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($wp && $acc): ?>
                  <span class="ex-chip is-blue">Nginx page cache</span>
                <?php else: ?>—<?php endif; ?>
              </td>
              <td class="ex-act">
                <?php if ($wp): ?>
                  <form method="post" action="/wordpress-accelerator" class="ex-inline-form">
                    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                    <input type="hidden" name="action" value="toggle">
                    <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                    <input type="hidden" name="on" value="<?= $acc ? '0' : '1' ?>">
                    <button class="ex-btn <?= $acc ? 'is-plain' : 'is-green' ?> is-sm">
                      <i data-lucide="<?= $acc ? 'x' : 'zap' ?>"></i><?= $acc ? 'Disable' : 'Enable' ?>
                    </button>
                  </form>
                  <a class="ex-btn is-plain is-sm" href="/domains/manage?id=<?= (int)$d['id'] ?>">Manage</a>
                <?php else: ?>
                  <a class="ex-btn is-link" href="/wordpress"><i data-lucide="plus"></i>Install WP</a>
                <?php endif; ?>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
    <p class="ex-help">The accelerator turns on the nginx FastCGI page cache for the domain (anonymous visitors get cached HTML; logged-in WordPress users bypass it). Enable a Valkey or Memcached instance from its page for object caching.</p>
  </div>
</main>
<script src="/assets/js/exclusive.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
