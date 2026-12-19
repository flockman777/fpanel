<?php
/**
 * How to Access SSH — real connection details for this server.
 * @var string $ip
 * @var int $port
 * @var array $users  unix login users (root, teman)
 * @var bool $passwordAuth
 * @var bool $keyAuth
 * @var string $hostname
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">
    <div class="fp-fm-top">
      <h1 class="fp-fm-title">How to Access SSH</h1>
      <span class="fp-du-total"><?= $e($hostname) ?> · port <?= (int)$port ?></span>
    </div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><span class="is-current">How to Access SSH</span>
    </nav>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Connection details</b></div>
      <table class="fp-fm-table">
        <tbody>
          <tr><td style="width:180px;color:#6b7d8d">Host / IP</td><td class="font-mono"><?= $e($ip) ?></td></tr>
          <tr><td style="color:#6b7d8d">Port</td><td class="font-mono"><?= (int)$port ?></td></tr>
          <tr><td style="color:#6b7d8d">Login users</td><td class="font-mono"><?= $e(implode(', ', $users)) ?></td></tr>
          <tr><td style="color:#6b7d8d">Authentication</td><td><?= $keyAuth ? 'SSH key <b>yes</b>' : 'SSH key <b>no</b>' ?> · <?= $passwordAuth ? 'password <b>yes</b>' : 'password <b>no</b>' ?></td></tr>
        </tbody>
      </table>
    </section>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Connect from a terminal</b></div>
      <div class="p-4 space-y-2 text-[12.5px] text-slate-700">
        <pre class="fp-log" style="max-height:none">ssh -p <?= (int)$port ?> root@<?= $e($ip) ?>

# or with your own key
ssh -i ~/.ssh/id_ed25519 -p <?= (int)$port ?> root@<?= $e($ip) ?></pre>
        <p>First time: generate a key on your computer, then add the public key to the server (ask the admin or put it in <span class="font-mono">/root/.ssh/authorized_keys</span>):</p>
        <pre class="fp-log" style="max-height:none">ssh-keygen -t ed25519 -C "nama@komputer"
cat ~/.ssh/id_ed25519.pub   # kirim baris ini ke admin</pre>
        <p>File transfer (SCP / SFTP) uses the same host, port and login:</p>
        <pre class="fp-log" style="max-height:none">scp -P <?= (int)$port ?> ./file.zip root@<?= $e($ip) ?>:/var/www/
sftp -P <?= (int)$port ?> root@<?= $e($ip) ?></pre>
      </div>
    </section>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Notes</b></div>
      <div class="p-4 space-y-1 text-[12.5px] text-slate-700">
        <p>· SSH login on this server is separate from the panel login. The panel user <b>admin</b> is not a Unix user — use <span class="font-mono">root</span> or <span class="font-mono">teman</span>.</p>
        <p>· fail2ban guards sshd (5 failed attempts → 1 hour ban).</p>
        <p>· If you prefer a browser shell, use <a href="/terminal" class="font-medium text-brand-600 hover:underline">Terminal</a> (ttyd, on demand).</p>
      </div>
    </section>
  </div>
</main>
</body>
