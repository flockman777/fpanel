<?php
/** Security › Two-Factor Authentication. */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$enabled = !empty($totpEnabled);
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/security-overview">Security</a>
      <span>›</span><span class="is-current">Two-Factor Authentication</span>
    </nav>
    <h1 class="fpcp-h1">Two-Factor Authentication</h1>
    <p class="fpcp-intro">
      Two-factor authentication (2FA) is an improved security measure that requires two forms of identification:
      your password and a generated security code. When 2FA is enabled, an app on your smartphone supplies a code you
      must enter with your password to log in.
    </p>
    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="fpcp-alert is-ok" role="status"><?= $e($ok) ?></div><?php endif; ?>
    <?php if ($enabled): ?>
      <div class="fpcp-info">
        <div>
          <b>Two-factor authentication is enabled for your account.</b><br>
          <span class="fpcp-muted"><?= (int)($recoveryLeft ?? 0) ?> recovery code(s) remaining. Login requires a 6-digit code from your authenticator app.</span>
        </div>
        <a href="/security" class="fpcp-btn is-primary">Manage Two-Factor Authentication</a>
      </div>
    <?php else: ?>
      <div class="fpcp-alert is-warn" style="display:flex;align-items:center;gap:12px">
        <span style="display:inline-grid;place-items:center;width:28px;height:28px;border-radius:50%;background:#e2b93b;color:#fff;font-weight:700">!</span>
        <span style="flex:1">Two-factor authentication is not configured for your account.</span>
      </div>
      <a href="/security" class="fpcp-btn is-primary">Set Up Two-Factor Authentication</a>
      <p class="fpcp-hint">The setup wizard shows a QR code, confirms a 6-digit code, and gives you one-time recovery codes.</p>
    <?php endif; ?>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
