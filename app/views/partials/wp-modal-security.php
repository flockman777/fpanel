<?php
/** Security Measures modal. @var array $modalData, $activeSite; @var int $modalId */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$checks = (array)($modalData['checks'] ?? []);
?>
<div class="wps-modal" role="dialog" aria-modal="true" aria-label="Security Measures">
  <div class="wps-modal-head"><span>Security Measures</span><a class="wps-modal-x" href="/wordpress" aria-label="Close">×</a></div>
  <div class="wps-modal-body">
    <p style="font-size:12px;color:#55636f;margin:8px 0 10px">Live security checks for <b><?= $e((string)($activeSite['domain'] ?? '')) ?></b><?= !empty($activeSite['siteurl']) ? ' · ' . $e((string)$activeSite['siteurl']) : '' ?>.</p>
    <?php foreach ($checks as $c): ?>
      <div class="wps-check-result <?= !empty($c['ok']) ? 'is-ok' : 'is-bad' ?>">
        <span class="wps-cr-ico"><i data-lucide="<?= !empty($c['ok']) ? 'circle-check-big' : 'triangle-alert' ?>"></i></span>
        <div style="flex:1;min-width:0">
          <b><?= $e((string)$c['label']) ?></b>
          <small><?= $e((string)$c['detail']) ?></small>
          <?php if (!empty($c['link'])): ?><a href="<?= $e((string)$c['link']) ?>">Open →</a><?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  </div>
  <div class="wps-modal-foot"><a class="wps-btn wps-modal-close-btn" href="/wordpress">Close</a></div>
</div>
