<?php
/** Security › SSH Access. */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$ip = (string)($ip ?? '');
$port = (int)($port ?? 22);
$hostname = (string)($hostname ?? '');
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/security-overview">Security</a>
      <span>›</span><span class="is-current">SSH Access</span>
    </nav>
    <h1 class="fpcp-h1">SSH Access</h1>
    <p class="fpcp-intro">
      SSH allows secure file transfer and remote logins over the internet. Your connection via SSH is encrypted allowing
      the secure connection. In this section you can manage your SSH keys to allow automation when logging in via SSH.
      Using public key authentication is an alternative to password authentication. Since the private key must be held
      to authenticate, it is virtually impossible to brute force. You can import existing keys, generate new keys, as
      well as manage/delete keys.
    </p>
    <p class="fpcp-intro">
      SSH (Secure Shell) is a program to log into another computer/server over a network securely. It provides strong
      authentication and secure communications over insecure channels. Your login, commands, text are all encrypted
      when using SSH.
    </p>

    <h2 class="fpcp-h2">Manage SSH Keys</h2>
    <p class="fpcp-intro">
      The public and private key are similar to a puzzle. They are created together to use during the login/authentication
      process. The public key resides on the server (the remote location). The private key resides locally on your
      computer/server. When you attempt to log in to a server, the public and private key are compared. If they “match”,
      then you will be allowed to log in to the server location.
    </p>
    <a href="/ssh-keys" class="fpcp-btn is-primary">Manage SSH Keys</a>
    <p class="fpcp-hint">Server: <code><?= $e($ip) ?></code> · port <code><?= $port ?></code> · hostname <code><?= $e($hostname) ?></code></p>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $assetV ?>"></script>
</body>
</html>
