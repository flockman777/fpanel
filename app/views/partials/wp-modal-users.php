<?php
/** Manage Users modal. @var string $modalTab; @var array $modalData, $activeSite; @var int $modalId; @var string $csrf */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$tab = $modalTab === 'add' ? 'add' : 'password';
$users = (array)($modalData['users'] ?? []);
$base = '/wordpress?modal=users&id=' . (int)$modalId . '&tab=';
?>
<div class="wps-modal" role="dialog" aria-modal="true" aria-label="Manage Users">
  <div class="wps-modal-head"><span>Manage Users</span><a class="wps-modal-x" href="/wordpress" aria-label="Close">×</a></div>
  <div class="wps-modal-body">
    <?php if (($error ?? '') !== ''): ?><div class="wps-alert is-error" style="margin:8px 0"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="wps-alert is-ok" style="margin:8px 0"><?= $e($ok) ?></div><?php endif; ?>
    <div class="wps-user-tabs">
      <a class="<?= $tab === 'password' ? 'is-active' : '' ?>" href="<?= $e($base) ?>password">Change Password</a>
      <a class="<?= $tab === 'add' ? 'is-active' : '' ?>" href="<?= $e($base) ?>add">Add User</a>
    </div>
    <?php if ($tab === 'password'): ?>
      <form method="post" action="/wordpress/<?= (int)$modalId ?>/users/password" class="wps-users-form" data-wps-users-form>
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <div class="wps-field">
          <label class="wps-label" for="wps-user-select">Username</label>
          <select id="wps-user-select" name="user_login" class="wps-select" required>
            <option value="">Select User</option>
            <?php foreach ($users as $u): ?>
              <option value="<?= $e((string)$u['user_login']) ?>"><?= $e((string)$u['user_login']) ?><?= !empty($u['roles']) ? ' (' . $e((string)$u['roles']) . ')' : '' ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="wps-field">
          <label class="wps-label" for="wps-user-pass">Password</label>
          <div class="wps-pw-group">
            <div class="wps-pw-wrap">
              <input id="wps-user-pass" name="password" type="password" required minlength="8" maxlength="72" autocomplete="new-password" class="wps-input" data-wps-pw value="">
              <div class="wps-pw-actions">
                <button type="button" class="wps-pw-toggle" data-wps-pw-toggle>Show</button>
                <button type="button" class="wps-pw-key" data-wps-pw-gen title="Generate a strong password"><i data-lucide="key-round"></i></button>
              </div>
            </div>
          </div>
        </div>
        <div class="wps-users-foot">
          <button class="wps-btn wps-btn-primary" style="height:32px">Save</button>
          <a class="wps-btn wps-modal-close-btn" style="height:32px" href="/wordpress">Close</a>
        </div>
      </form>
    <?php else: ?>
      <form method="post" action="/wordpress/<?= (int)$modalId ?>/users/add" class="wps-users-form" data-wps-users-form>
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <div class="wps-field">
          <label class="wps-label" for="wps-new-login">Username</label>
          <input id="wps-new-login" name="user_login" class="wps-input" required maxlength="60" autocomplete="off" placeholder="username">
        </div>
        <div class="wps-field">
          <label class="wps-label" for="wps-new-email">Email</label>
          <input id="wps-new-email" name="user_email" type="email" class="wps-input" required maxlength="120" placeholder="user@example.com">
        </div>
        <div class="wps-field">
          <label class="wps-label" for="wps-new-pass">Password</label>
          <div class="wps-pw-group">
            <div class="wps-pw-wrap">
              <input id="wps-new-pass" name="password" type="password" required minlength="8" maxlength="72" autocomplete="new-password" class="wps-input" data-wps-pw value="">
              <div class="wps-pw-actions">
                <button type="button" class="wps-pw-toggle" data-wps-pw-toggle>Show</button>
                <button type="button" class="wps-pw-key" data-wps-pw-gen title="Generate a strong password"><i data-lucide="key-round"></i></button>
              </div>
            </div>
          </div>
        </div>
        <div class="wps-field">
          <label class="wps-label" for="wps-new-role">Role</label>
          <select id="wps-new-role" name="role" class="wps-select">
            <option value="subscriber">Subscriber</option>
            <option value="contributor">Contributor</option>
            <option value="author">Author</option>
            <option value="editor">Editor</option>
            <option value="administrator">Administrator</option>
          </select>
        </div>
        <div class="wps-users-foot">
          <button class="wps-btn wps-btn-primary" style="height:32px">Save</button>
          <a class="wps-btn wps-modal-close-btn" style="height:32px" href="/wordpress">Close</a>
        </div>
      </form>
    <?php endif; ?>
  </div>
</div>
