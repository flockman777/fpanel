<?php
/** Preferences › Password & Security. */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/preferences-overview">Preferences</a>
      <span>›</span><span class="is-current">Password &amp; Security</span>
    </nav>
    <h1 class="fpcp-h1">Password &amp; Security</h1>
    <h2 class="fpcp-h2">Change Password</h2>
    <div class="fpcp-info"><div>Change your account password below. Password strength is important in web hosting; we strongly recommend using the Password Generator to create your password. Follow the tips below to keep your password safe.<br><b>Note: If you change your password, you will end your current session.</b></div></div>
    <div class="fpcp-alert is-warn" style="background:#fcf6df;border-color:#ecdaa3;color:#5e4c11">Your existing API tokens continue to work after you change your password. In the <a href="/api-tokens">Manage API Tokens</a> interface, revoke any tokens that you do not recognize or no longer need. To replace a token that a connected service uses, create a new token, update the service to use it, and then revoke the old token.</div>
    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="fpcp-alert is-ok" role="status"><?= $e($ok) ?></div><?php endif; ?>
    <form method="post" action="/password-security/save" class="fpcp-form" style="max-width:520px" data-pw>
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <div class="fpcp-field">
        <label for="ps-old">Old Password</label>
        <input id="ps-old" type="password" name="old" class="fpcp-input" required autocomplete="current-password">
      </div>
      <div class="fpcp-field">
        <label for="ps-new">New Password</label>
        <input id="ps-new" type="password" name="new" class="fpcp-input" required minlength="8" autocomplete="new-password" data-pw-input>
      </div>
      <div class="fpcp-field">
        <label for="ps-new2">New Password (Again):</label>
        <input id="ps-new2" type="password" name="new2" class="fpcp-input" required minlength="8" autocomplete="new-password" data-pw-again>
      </div>
      <div class="fpcp-strengthrow" style="max-width:100%">
        <div class="fpcp-meter"><span data-pw-meter></span></div>
        <div class="fpcp-metertext" data-pw-text>Very Weak (0/100)</div>
        <button type="button" class="fpcp-btn is-soft" data-pw-btn>Password Generator</button>
      </div>
      <button type="submit" class="fpcp-btn is-primary">Change your password now!</button>
    </form>
    <h2 class="fpcp-h2">Protect your password:</h2>
    <p class="fpcp-intro">
      Don't write down your password, memorize it. In particular, don't write it down and leave it anywhere, and don't place it in an unencrypted file! Use unrelated passwords for systems controlled by different organizations. Don't give or share your password, in particular to someone claiming to be from computer support or a vendor unless you are sure they are who they say they are. Don't let anyone watch you enter your password. Don't enter your password on a computer you don't trust. Use the password for a limited time and change it periodically.
    </p>
    <h2 class="fpcp-h2">Choose a hard-to-guess password:</h2>
    <ul class="fpcp-list">
      <li>The system attempts to prevent particularly insecure passwords, but it is not foolproof.</li>
      <li>Do not use words that are in a dictionary, names, or any personal information (for example, your birthday or phone number).</li>
      <li>Avoid simple patterns. Instead, use UPPER and lower case letters, numbers, and symbols. Make certain that your password is at least eight characters long.</li>
    </ul>
    <p><a href="/preferences-overview" class="fpcp-back"><i data-lucide="circle-arrow-left" class="h-3.5 w-3.5"></i>Go Back</a></p>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
