<?php
/** Clone installation modal. @var array $modalData, $activeSite; @var int $modalId; @var string $csrf */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$domains = (array)($modalData['domains'] ?? []);
?>
<div class="wps-modal" role="dialog" aria-modal="true" aria-label="Clone Installation">
  <div class="wps-modal-head"><span>Clone Installation</span><a class="wps-modal-x" href="/wordpress" aria-label="Close">×</a></div>
  <div class="wps-modal-body">
    <?php if (($error ?? '') !== ''): ?><div class="wps-alert is-error" style="margin:8px 0"><?= $e($error) ?></div><?php endif; ?>
    <p style="font-size:12px;color:#55636f;margin:8px 0 10px">Copy <b><?= $e((string)($activeSite['domain'] ?? '')) ?></b> (files + database) to another PHP domain or subdirectory. URLs in the copy are rewritten to the new location and a new database is created.</p>
    <form method="post" action="/wordpress/<?= (int)$modalId ?>/clone" class="wps-users-form">
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <div class="wps-field">
        <label class="wps-label" for="wps-clone-domain">Target domain</label>
        <select id="wps-clone-domain" name="target_domain_id" class="wps-select" required>
          <?php foreach ($domains as $d): ?>
            <option value="<?= (int)$d['id'] ?>"><?= $e((string)$d['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="wps-field">
        <label class="wps-label" for="wps-clone-dir">Target directory (in the domain docroot)</label>
        <input id="wps-clone-dir" name="in_dir" class="wps-input" value="clone" placeholder="e.g. clone or leave empty for docroot">
        <div class="wps-hint">Leave empty to use the domain document root.</div>
      </div>
      <div class="wps-users-foot" style="padding-top:0">
        <button class="wps-btn wps-btn-primary" style="height:32px">Clone</button>
        <a class="wps-btn wps-modal-close-btn" style="height:32px" href="/wordpress">Close</a>
      </div>
    </form>
  </div>
</div>
