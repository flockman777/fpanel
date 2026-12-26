<?php
/**
 * Preferences › Account Preferences.
 * @var array $me, string $csrf, array $prefs, array $langs
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$prefs = (array)($prefs ?? []);
$langs = (array)($langs ?? ['en' => 'English', 'id' => 'Bahasa Indonesia']);
$n = (array)($prefs['notifications'] ?? []);
$lang = (string)($me['language'] ?? 'en');
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/preferences-overview">Preferences</a>
      <span>›</span><span class="is-current">Account Preferences</span>
    </nav>
    <h1 class="fpcp-h1">Account Preferences</h1>
    <p class="fpcp-tagline">Update your settings for FPanel.</p>
    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="fpcp-alert is-ok" role="status"><?= $e($ok) ?></div><?php endif; ?>

    <div class="fpcp-prefgrid">
      <div class="fpcp-prefcol">
        <section class="fpcp-prefcard">
          <h2><i data-lucide="user-round" class="h-4 w-4"></i>Contact Information</h2>
          <p>Enter an email address to receive account notifications and password reset confirmations. We recommend using email addresses from different servers to avoid delivery issues if your mailbox reaches its limit.</p>
          <form method="post" action="/account-preferences/contact" class="fpcp-form" style="max-width:none">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <div class="fpcp-field">
              <label for="ap-primary">Primary Email Address <span style="color:#b33">*</span></label>
              <input id="ap-primary" type="email" name="email" class="fpcp-input" required value="<?= $e((string)$me['email']) ?>">
            </div>
            <div class="fpcp-field">
              <label for="ap-secondary">Secondary Email Address</label>
              <input id="ap-secondary" type="email" name="secondary" class="fpcp-input" value="<?= $e((string)($prefs['secondary_email'] ?? '')) ?>">
            </div>
            <div class="fpcp-field">
              <label for="ap-pass">Account Password <span style="color:#b33">*</span></label>
              <div class="fpcp-pwrow" style="max-width:none">
                <input id="ap-pass" type="password" name="password" class="fpcp-input" autocomplete="current-password" placeholder="Required if you change your primary email">
                <button type="button" class="fpcp-btn is-soft" data-pw-view="#ap-pass" title="Show/hide"><i data-lucide="eye" class="h-3.5 w-3.5"></i></button>
              </div>
              <span class="fpcp-hint">Only required when changing the primary email address.</span>
            </div>
            <div class="fpcp-formactions">
              <button type="submit" class="fpcp-btn is-primary">Save Changes</button>
              <a href="/account-preferences" class="fpcp-back">Cancel</a>
            </div>
          </form>
        </section>

        <section class="fpcp-prefcard">
          <form method="post" action="/account-preferences/notifications" class="fpcp-form" style="max-width:none">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <h2><i data-lucide="mail" class="h-4 w-4"></i>Contact Preferences</h2>
            <p>Select which notifications you would like to receive by email. Notify me when:</p>
            <?php
            $boxes = [
                'email_change' => 'My contact email address changes. (The system will notify you at your current and previous contact email addresses.)',
                'disk_quota' => 'My account approaches its disk quota.',
                'ssl_expiry' => 'SSL certificate expiry. (The system will notify you if a non-AutoSSL certificate will expire soon.)',
                'pass_change' => 'My account\'s password changes. (The system will notify you when the password changes because of a user request.)',
                'external_link' => 'An external account links to my account for authentication.',
                'two_factor' => 'My account\'s two-factor authentication configuration changes.',
            ];
            foreach ($boxes as $k => $label): $on = array_key_exists($k, $n) ? (bool)$n[$k] : true; ?>
              <label class="fpcp-checkrow"><input type="checkbox" name="notify[<?= $e($k) ?>]" value="1" <?= $on ? 'checked' : '' ?>><span><?= $e($label) ?></span></label>
            <?php endforeach; ?>
            <div class="fpcp-field">
              <label>AutoSSL Notifications</label>
              <?php $as = (string)($n['autossl'] ?? 'default'); foreach (['default' => 'AutoSSL failures and deferrals only. (default)', 'failures' => 'AutoSSL failures only.', 'off' => 'Disable AutoSSL event notifications.'] as $k => $lab): ?>
                <label class="fpcp-radio"><input type="radio" name="autossl" value="<?= $e($k) ?>" <?= $as === $k ? 'checked' : '' ?>> <?= $e($lab) ?></label>
              <?php endforeach; ?>
            </div>
            <button type="submit" class="fpcp-btn is-primary">Save Changes</button>
          </form>
        </section>
      </div>

      <div class="fpcp-prefcol">
        <section class="fpcp-prefcard">
          <h2><i data-lucide="bell" class="h-4 w-4"></i>System Notifications</h2>
          <p>System notifications show you errors, warnings, and success messages. Select the interface location in the dropdown to set where you want to see system notifications.</p>
          <form method="post" action="/account-preferences/notifications" class="fpcp-form" style="max-width:none">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="only_system" value="1">
            <input type="hidden" name="autossl" value="<?= $e((string)($n['autossl'] ?? 'default')) ?>">
            <?php foreach (array_keys($boxes) as $k): ?><input type="hidden" name="notify[<?= $e($k) ?>]" value="<?= array_key_exists($k, $n) && !$n[$k] ? '0' : '1' ?>"><?php endforeach; ?>
            <div class="fpcp-field">
              <select name="system_notifications" class="fpcp-input">
                <?php $pos = (string)($n['system_notifications'] ?? 'top-right'); foreach (['top-right' => 'top-right', 'top-left' => 'top-left', 'bottom-right' => 'bottom-right', 'bottom-left' => 'bottom-left'] as $k => $lab): ?>
                  <option value="<?= $e($k) ?>" <?= $pos === $k ? 'selected' : '' ?>><?= $e($lab) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <button type="submit" class="fpcp-btn is-primary">Save Changes</button>
          </form>
        </section>

        <section class="fpcp-prefcard">
          <h2><i data-lucide="languages" class="h-4 w-4"></i>Change Language</h2>
          <p>Set your preferred language.</p>
          <form method="post" action="/account-preferences/language" class="fpcp-form" style="max-width:none">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <div class="fpcp-field">
              <label for="ap-lang">Language</label>
              <select id="ap-lang" name="lang" class="fpcp-input">
                <?php foreach ($langs as $k => $lab): ?><option value="<?= $e($k) ?>" <?= $lang === $k ? 'selected' : '' ?>><?= $e($lab) ?></option><?php endforeach; ?>
              </select>
            </div>
            <button type="submit" class="fpcp-btn is-primary">Save Changes</button>
          </form>
        </section>

        <section class="fpcp-prefcard">
          <h2>Push Notifications</h2>
          <p>Add your access token for Pushbullet.</p>
          <form method="post" action="/account-preferences/push" class="fpcp-form" style="max-width:none">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <div class="fpcp-field">
              <label for="ap-push">Access Token</label>
              <div class="fpcp-pwrow" style="max-width:none">
                <input id="ap-push" type="password" name="push_token" class="fpcp-input" value="<?= $e((string)($prefs['push_token'] ?? '')) ?>" autocomplete="off">
                <button type="button" class="fpcp-btn is-soft" data-pw-view="#ap-push" title="Show/hide"><i data-lucide="eye" class="h-3.5 w-3.5"></i></button>
              </div>
            </div>
            <button type="submit" class="fpcp-btn is-primary">Save Changes</button>
          </form>
        </section>

        <section class="fpcp-prefcard">
          <h2><i data-lucide="lock" class="h-4 w-4"></i>Change Password</h2>
          <p>Change your account password below. Password strength is important in web hosting. We strongly recommend using the Password Generator to create your password.</p>
          <p><b>Note: If you change your current password, you will end your session.</b></p>
          <form method="post" action="/password-security/save" class="fpcp-form" style="max-width:none" data-pw>
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="back" value="/account-preferences">
            <div class="fpcp-field">
              <label for="ap-old">Account Password <span style="color:#b33">*</span></label>
              <div class="fpcp-pwrow" style="max-width:none">
                <input id="ap-old" type="password" name="old" class="fpcp-input" required autocomplete="current-password">
                <button type="button" class="fpcp-btn is-soft" data-pw-view="#ap-old"><i data-lucide="eye" class="h-3.5 w-3.5"></i></button>
              </div>
            </div>
            <div class="fpcp-field">
              <label for="ap-new">New Password <span style="color:#b33">*</span></label>
              <div class="fpcp-pwrow" style="max-width:none">
                <input id="ap-new" type="password" name="new" class="fpcp-input" required minlength="8" autocomplete="new-password" data-pw-input>
                <button type="button" class="fpcp-btn is-soft" data-pw-btn>Generate</button>
                <button type="button" class="fpcp-btn is-soft" data-pw-view="#ap-new"><i data-lucide="eye" class="h-3.5 w-3.5"></i></button>
              </div>
              <div class="fpcp-meter"><span data-pw-meter></span></div>
              <div class="fpcp-metertext" data-pw-text style="text-align:left">Very Weak (0/100)</div>
            </div>
            <div class="fpcp-field">
              <label for="ap-new2">New Password (Again) <span style="color:#b33">*</span></label>
              <input id="ap-new2" type="password" name="new2" class="fpcp-input" required minlength="8" autocomplete="new-password" data-pw-again>
            </div>
            <div class="fpcp-formactions">
              <button type="submit" class="fpcp-btn is-primary">Save Password</button>
              <a href="/account-preferences" class="fpcp-back">Cancel</a>
            </div>
          </form>
        </section>
      </div>
    </div>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
