<?php
/** Manage Plugin Sets modal. @var array $modalData, $catalog; @var string $csrf */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$selected = (array)($modalData['selected'] ?? []);
$next = (string)($modalData['next'] ?? '/wordpress/install');
?>
<div class="wps-modal is-wide" role="dialog" aria-modal="true" aria-label="Manage Plugin Sets">
  <div class="wps-modal-head"><span>Manage Plugin Sets</span><a class="wps-modal-x" href="/wordpress" aria-label="Close">×</a></div>
  <div class="wps-modal-body">
    <?php if (($error ?? '') !== ''): ?><div class="wps-alert is-error" style="margin:8px 0"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="wps-alert is-ok" style="margin:8px 0"><?= $e($ok) ?></div><?php endif; ?>
    <p style="font-size:12px;color:#55636f;margin:8px 0 10px">Choose the real wordpress.org plugins that should be pre-checked in the installer's <b>Select Plugins</b> section.</p>
    <form method="post" action="/wordpress/plugin-sets">
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <input type="hidden" name="next" value="<?= $e($next) ?>">
      <div class="wps-plugin-grid">
        <?php foreach ($catalog as $key => $p): $checked = in_array((string)$key, $selected, true); ?>
          <label class="wps-ptile<?= $checked ? ' is-checked' : '' ?>">
            <input type="checkbox" name="plugins[]" value="<?= $e((string)$key) ?>" <?= $checked ? 'checked' : '' ?>>
            <span class="wps-ptile-icon" style="background:<?= $e((string)$p['color']) ?>"><i data-lucide="<?= $e((string)$p['icon']) ?>"></i></span>
            <span style="min-width:0">
              <span class="wps-ptile-name" style="display:block"><?= $e((string)$p['name']) ?></span>
              <span class="wps-ptile-vendor" style="display:block"><?= $e((string)$p['vendor']) ?></span>
            </span>
            <span class="wps-ptile-check"><i data-lucide="check"></i></span>
          </label>
        <?php endforeach; ?>
      </div>
      <div style="display:flex;justify-content:flex-end;gap:8px;margin-top:14px">
        <a class="wps-btn wps-modal-close-btn" style="height:32px" href="<?= $e($next) ?>">Close</a>
        <button class="wps-btn wps-btn-primary" style="height:32px">Save Plugin Set</button>
      </div>
    </form>
  </div>
</div>
