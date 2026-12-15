<?php
/**
 * Cache Services — Redis / Valkey / Memcached, toggled on demand.
 * Redis and Valkey share port 6379, so only one can be active at a time.
 *
 * @var array $me, array $s, string $csrf
 * @var array $status  CacheService::status()
 * @var bool $available
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$svcs = [
    'redis'     => ['Redis',     'In-memory key-value store (port 6379). Many PHP/WordPress apps expect it.', 'database-zap'],
    'valkey'    => ['Valkey',    'Open-source fork of Redis (BSD). Same protocol, port 6379 — run instead of Redis.', 'database-zap'],
    'memcached' => ['Memcached', 'Simple memory cache (port 11211), often used by PHP sessions and WordPress.', 'memory-stick'],
];
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">
    <div class="fp-fm-top">
      <h1 class="fp-fm-title">Cache Services</h1>
      <a href="/cache" class="fp-fm-btn ml-auto"><i data-lucide="refresh-cw" class="h-4 w-4"></i><span>Reload</span></a>
    </div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><span class="is-current">Cache Services</span>
    </nav>

    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><p class="fp-fm-alert is-ok"><?= $e($ok) ?></p><?php endif; ?>
    <?php if (!$available): ?>
      <p class="fp-fm-alert is-error">The cache helper (fpanel-cache) is not installed.</p>
    <?php endif; ?>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Optional cache services</b>
        <span class="ml-auto text-[11.5px] text-slate-500">Off by default — start only what you need (small VPS friendly).</span></div>
      <table class="fp-fm-table">
        <thead><tr><th>Service</th><th>Status</th><th>Description</th><th class="c-act"></th></tr></thead>
        <tbody>
          <?php foreach ($svcs as $key => [$label, $desc, $icon]): $st = (string)($status[$key] ?? 'missing'); ?>
            <tr class="fm-item">
              <td class="c-name"><i data-lucide="<?= $e($icon) ?>" class="fp-fm-icon"></i><b><?= $e($label) ?></b></td>
              <td>
                <span class="fp-code <?= $st === 'active' ? '' : ($st === 'inactive' ? 'is-bad' : 'is-warn') ?>">
                  <?= $e($st === 'active' ? 'Running' : ($st === 'inactive' ? 'Stopped' : $st)) ?>
                </span>
              </td>
              <td class="text-[12px] text-slate-600"><?= $e($desc) ?></td>
              <td class="c-act">
                <form method="post" action="/cache">
                  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                  <input type="hidden" name="svc" value="<?= $e($key) ?>">
                  <input type="hidden" name="on" value="<?= $st === 'active' ? '0' : '1' ?>">
                  <button class="fp-btn-plain text-[11.5px]" <?= $st === 'missing' ? 'disabled' : '' ?>>
                    <?= $st === 'active' ? 'Stop' : 'Start' ?>
                  </button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>

    <p class="text-[11.5px] text-slate-500">
      PHP extensions: redis, apcu, memcached are already installed for every PHP version on this server.
      Enable Redis and Valkey cannot both run at the same time (both bind port 6379).
    </p>
  </div>
</main>
</body>
