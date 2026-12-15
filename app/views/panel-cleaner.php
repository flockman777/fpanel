<?php
/**
 * Panel Cleaner — run housekeeping (sessions, old logs, audit log, temp files).
 *
 * @var array $me, array $s, string $csrf
 * @var array|null $result  Housekeeping::run() result
 * @var array $last         last saved summary (optional)
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$counts = (array)($result['counts'] ?? []);
$extra  = (array)($result['extra'] ?? []);
$labels = [
    'sessions' => 'Expired sessions', 'audit_log' => 'Old audit log rows', 'login' => 'Old login attempts',
    'login_links' => 'Used login links', 'devices' => 'Revoked devices', 'nginx_logs' => 'Orphan nginx logs',
    'temp_uploads' => 'Temp upload files', 'pma_tokens' => 'Expired phpMyAdmin tokens',
    'panel_cache_files' => 'Panel temp files',
];
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">
    <div class="fp-fm-top">
      <h1 class="fp-fm-title">Panel Cleaner</h1>
      <a href="/panel-cleaner" class="fp-fm-btn ml-auto"><i data-lucide="refresh-cw" class="h-4 w-4"></i><span>Reload</span></a>
    </div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><span class="is-current">Panel Cleaner</span>
    </nav>

    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><p class="fp-fm-alert is-ok"><?= $e($ok) ?></p><?php endif; ?>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Clean up panel junk</b>
        <span class="ml-auto text-[11.5px] text-slate-500">Only expired / old data — never accounts, domains or sites.</span></div>
      <div class="p-4 flex flex-wrap items-center gap-2">
        <form method="post" action="/panel-cleaner" class="inline">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="act" value="clean">
          <button class="btn-primary h-9"><i data-lucide="brush-cleaning" class="h-4 w-4"></i>Clean Now</button>
        </form>
        <form method="post" action="/panel-cleaner" class="inline">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="act" value="dry">
          <button class="fp-btn-plain" style="height:36px">Preview (dry run)</button>
        </form>
        <span class="text-[11.5px] text-slate-500">
          Expired sessions, audit log &gt; 90 days, login attempts &gt; 7 days, orphan nginx logs &gt; 3 days, temp uploads &gt; 6 hours.
        </span>
      </div>
    </section>

    <?php if (is_array($result) && !empty($result['ok'])): ?>
      <section class="fp-fm-pane">
        <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Result</b></div>
        <table class="fp-fm-table">
          <thead><tr><th>Item</th><th class="c-size">Count</th></tr></thead>
          <tbody>
            <?php foreach (array_merge($counts, $extra) as $k => $n): ?>
              <tr><td><?= $e($labels[$k] ?? $k) ?></td><td class="c-size"><?= (int)$n ?></td></tr>
            <?php endforeach; ?>
            <?php if ($counts === [] && $extra === []): ?><tr><td colspan="2" class="is-empty">Nothing to clean.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </section>
    <?php endif; ?>
  </div>
</main>
</body>
