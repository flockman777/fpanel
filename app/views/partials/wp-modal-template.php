<?php
/** Create Template modal. @var array $modalData, $activeSite; @var int $modalId; @var string $csrf */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$templates = (array)($modalData['templates'] ?? []);
?>
<div class="wps-modal" role="dialog" aria-modal="true" aria-label="Create Template">
  <div class="wps-modal-head"><span>Create Template</span><a class="wps-modal-x" href="/wordpress" aria-label="Close">×</a></div>
  <div class="wps-modal-body">
    <?php if (($error ?? '') !== ''): ?><div class="wps-alert is-error" style="margin:8px 0"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="wps-alert is-ok" style="margin:8px 0"><?= $e($ok) ?></div><?php endif; ?>
    <p style="font-size:12px;color:#55636f;margin:8px 0 10px">Save the current site title, description, language and installed plugin set of <b><?= $e((string)($activeSite['domain'] ?? '')) ?></b> as a reusable installer template.</p>
    <form method="post" action="/wordpress/<?= (int)$modalId ?>/templates" class="wps-users-form">
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <div class="wps-field">
        <label class="wps-label" for="wps-tpl-name">Template name</label>
        <input id="wps-tpl-name" name="name" class="wps-input" required maxlength="80" placeholder="e.g. My Blog base">
      </div>
      <div class="wps-users-foot" style="padding-top:0">
        <button class="wps-btn wps-btn-primary" style="height:32px">Save Template</button>
        <a class="wps-btn wps-modal-close-btn" style="height:32px" href="/wordpress">Close</a>
      </div>
    </form>
    <div class="wps-tpl-list">
      <div class="wps-label" style="margin-bottom:4px">Saved templates</div>
      <?php if ($templates === []): ?>
        <p style="font-size:12px;color:#7b8995;margin:4px 0 0">No templates yet.</p>
      <?php endif; ?>
      <?php foreach ($templates as $t): ?>
        <div class="wps-tpl-row">
          <span><b><?= $e((string)$t['name']) ?></b> <small>· <?= $e((string)$t['created_at']) ?> UTC</small></span>
          <span style="display:flex;gap:6px;align-items:center">
            <a class="wps-btn wps-btn-outline wps-btn-xs" href="/wordpress/install?template=<?= (int)$t['id'] ?>">Use in Installer</a>
            <form method="post" action="/wordpress/templates/<?= (int)$t['id'] ?>/delete" style="display:inline" data-confirm="Delete template <?= $e((string)$t['name']) ?>?" data-confirm-title="Delete template" data-confirm-ok="Delete" data-confirm-danger="1">
              <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
              <button class="wps-btn wps-btn-danger wps-btn-xs" title="Delete template"><i data-lucide="trash"></i></button>
            </form>
          </span>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="wps-modal-foot"><a class="wps-btn wps-modal-close-btn" href="/wordpress">Close</a></div>
</div>
