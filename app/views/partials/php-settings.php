<?php // ---- Per-domain PHP settings (applied via fastcgi_param PHP_VALUE) ---- ?>
<?php
$e        = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$defaults = (array)($phpDefaults ?? []);
$domRows  = (array)($rows ?? []);
?>
<?php if ($domRows !== []): ?>
<section class="card mt-4 overflow-hidden">
  <div class="border-b border-slate-100 px-4 py-3 dark:border-slate-800">
    <h2 class="text-sm font-semibold text-slate-900 dark:text-slate-100">Per-domain PHP settings</h2>
    <p class="mt-0.5 text-xs text-slate-500">
      The values here apply only to that domain. Extensions are managed separately on the
      <strong>PHP Extensions</strong> page.
    </p>
  </div>
  <div class="divide-y divide-slate-100 dark:divide-slate-800">
    <?php foreach ($domRows as $dr):
      if (($dr['type'] ?? '') !== 'php') { continue; }
      $did   = (int)$dr['id'];
      $uname = (string)$me['username'];
      $own   = \Fpanel\Service\PhpSettings::forDomain($uname, $did);
      $cur   = array_merge((array)$defaults, $own);
      $isDef = $own === [];
      $ph    = static fn (string $k): string => (string)($defaults[$k] ?? '');
    ?>
    <details class="group">
      <summary class="flex cursor-pointer list-none items-center gap-2 px-4 py-3 hover:bg-slate-50 dark:hover:bg-slate-800/50">
        <i data-lucide="chevron-right" class="h-4 w-4 shrink-0 text-slate-400 transition group-open:rotate-90"></i>
        <span class="font-mono text-sm text-slate-900 dark:text-slate-100"><?= $e((string)$dr['name']) ?></span>
        <?php if ($isDef): ?>
          <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-medium text-slate-500 dark:bg-slate-700 dark:text-slate-400">default</span>
        <?php else: ?>
          <span class="rounded bg-brand-50 px-1.5 py-0.5 text-[10px] font-medium text-brand-700 dark:bg-brand-500/15 dark:text-brand-300">modified</span>
        <?php endif; ?>
        <span class="ml-auto text-xs text-slate-500">PHP <?= $e((string)($dr['rt'] ?? '-')) ?></span>
      </summary>
      <form method="post" action="/domains/php-settings" class="space-y-3 bg-slate-50/60 px-4 pb-4 pt-1 dark:bg-slate-800/30">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <input type="hidden" name="domain" value="<?= $e($did) ?>">
        <input type="hidden" name="act" value="save">
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4">
          <?php foreach ([
              'memory_limit'                => 'Memory limit',
              'upload_max_filesize'         => 'Upload maks',
              'post_max_size'               => 'POST maks',
              'max_execution_time'          => 'Exec time',
              'max_input_vars'              => 'Input vars',
              'opcache.memory_consumption'   => 'OPcache RAM',
              'opcache.max_accelerated_files'=> 'OPcache files',
          ] as $key => $label): ?>
            <label class="block">
              <span class="mb-1 block text-[11px] font-medium text-slate-600 dark:text-slate-400"><?= $e($label) ?></span>
              <input name="ini_<?= $e($key) ?>" value="<?= $e((string)($cur[$key] ?? '')) ?>"
                     class="input h-9 text-xs" placeholder="<?= $e($ph($key)) ?>">
            </label>
          <?php endforeach; ?>
          <label class="block">
            <span class="mb-1 block text-[11px] font-medium text-slate-600 dark:text-slate-400">Display errors</span>
            <select name="ini_display_errors" class="input h-9 text-xs">
              <option value="0" <?= (($cur['display_errors'] ?? '0') === '0') ? 'selected' : '' ?>>off</option>
              <option value="1" <?= (($cur['display_errors'] ?? '0') === '1') ? 'selected' : '' ?>>on</option>
            </select>
          </label>
          <label class="block">
            <span class="mb-1 block text-[11px] font-medium text-slate-600 dark:text-slate-400">OPcache</span>
            <select name="ini_opcache.enable" class="input h-9 text-xs">
              <option value="1" <?= (($cur['opcache.enable'] ?? '1') === '1') ? 'selected' : '' ?>>enabled</option>
              <option value="0" <?= (($cur['opcache.enable'] ?? '1') === '0') ? 'selected' : '' ?>>disabled</option>
            </select>
          </label>
        </div>
        <button class="btn-primary h-9 px-3 text-sm"><i data-lucide="save" class="h-4 w-4"></i><span>Save</span></button>
      </form>
      <form method="post" action="/domains/php-settings" class="px-4 pb-4">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <input type="hidden" name="domain" value="<?= $e($did) ?>">
        <input type="hidden" name="act" value="reset">
        <button class="btn-icon" title="Revert to the server default"
                data-confirm-click="Restore PHP settings for <?= $e(addslashes((string)$dr['name'])) ?> to defaults?" data-confirm-danger="1">
          <i data-lucide="undo-2" class="h-4 w-4"></i>
        </button>
      </form>
    </details>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>
