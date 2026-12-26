<?php
/** Preferences › Contact Information. */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$prefs = (array)($prefs ?? []);
$n = (array)($prefs['notifications'] ?? []);
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/preferences-overview">Preferences</a>
      <span>›</span><span class="is-current">Contact Information</span>
    </nav>
    <h1 class="fpcp-h1">Contact Information</h1>
    <p class="fpcp-intro">Use this interface to set your account's contact information and preferences. Want to learn more? Read our <a href="/documentation">documentation</a>.</p>
    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="fpcp-alert is-ok" role="status"><?= $e($ok) ?></div><?php endif; ?>
    <div class="fpcp-alert is-warn" style="background:#fcf6df;border-color:#ecdaa3;color:#5e4c11">
      You may use an email address on a domain that this server hosts. However, we do not recommend this, because you may fail to receive messages when the server encounters problems. For example, if your mailbox exceeds its quota, you will not receive any new email, including notices.
    </div>
    <form method="post" action="/contact-information/save" class="fpcp-form" style="max-width:620px">
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <h2 class="fpcp-h2" style="margin-top:6px">Email</h2>
      <div class="fpcp-field">
        <label for="ci-email">Enter an email address to receive account notifications.</label>
        <input id="ci-email" type="email" name="email" class="fpcp-input" required value="<?= $e((string)$me['email']) ?>">
      </div>
      <div class="fpcp-field">
        <label for="ci-secondary">Enter a second email address to receive account notifications.</label>
        <input id="ci-secondary" type="email" name="secondary" class="fpcp-input" value="<?= $e((string)($prefs['secondary_email'] ?? '')) ?>">
      </div>
      <div class="fpcp-field">
        <label for="ci-pass">Your account's password:</label>
        <span class="fpcp-hint" style="margin:0">This is only required if you change your contact email addresses.</span>
        <input id="ci-pass" type="password" name="password" class="fpcp-input" autocomplete="current-password">
      </div>

      <h2 class="fpcp-h2">Push Notifications</h2>
      <div class="fpcp-field">
        <label for="ci-push">An access token for Pushbullet.</label>
        <input id="ci-push" type="text" name="push_token" class="fpcp-input" value="<?= $e((string)($prefs['push_token'] ?? '')) ?>" autocomplete="off">
      </div>

      <h2 class="fpcp-h2">Contact Preferences</h2>
      <p class="fpcp-tagline">Notify me when:</p>
      <?php
      $boxes = [
          'email_change' => 'My contact email address changes.',
          'disk_quota' => 'My account approaches its disk quota.',
          'ssl_expiry' => 'SSL certificate expiry.',
          'pass_change' => 'My account\'s password changes.',
          'external_link' => 'An external account links to my account for authentication.',
          'two_factor' => 'My account\'s two-factor authentication configuration changes.',
      ];
      foreach ($boxes as $k => $lab): $on = array_key_exists($k, $n) ? (bool)$n[$k] : true; ?>
        <label class="fpcp-checkrow"><input type="checkbox" name="notify[<?= $e($k) ?>]" value="1" <?= $on ? 'checked' : '' ?>><span><?= $e($lab) ?></span></label>
      <?php endforeach; ?>
      <div class="fpcp-field">
        <label>AutoSSL Notifications</label>
        <span class="fpcp-hint" style="margin:0">Notify me for:</span>
        <?php $as = (string)($n['autossl'] ?? 'default'); foreach (['default' => 'AutoSSL failures and deferrals only. (default)', 'failures' => 'AutoSSL failures only.', 'off' => 'Disable AutoSSL event notifications.'] as $k => $lab): ?>
          <label class="fpcp-radio"><input type="radio" name="autossl" value="<?= $e($k) ?>" <?= $as === $k ? 'checked' : '' ?>> <?= $e($lab) ?></label>
        <?php endforeach; ?>
      </div>
      <button type="submit" class="fpcp-btn is-primary">Save</button>
    </form>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
