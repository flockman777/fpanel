<?php
/**
 * Documentation — guide index linking to the panel's features.
 * @var string $ip
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$docs = [
    ['Domains', 'Add a domain, subdomain, alias, redirect, SSL certificate and per-domain features (CSP, hotlink, page cache, ModSecurity).', '/domains', 'globe'],
    ['File Manager', 'Browse, upload, edit, compress/extract, change permissions, View source; folder tree; search.', '/files', 'folder-open'],
    ['Databases', 'Create/delete MySQL databases and users, phpMyAdmin (one-time links), remote MySQL, PostgreSQL and Adminer.', '/databases', 'database'],
    ['WordPress Manager', 'Install WordPress with live progress, one-click auto-login to wp-admin, update core/plugins/themes, remove (files + DB).', '/wordpress', 'panels-top-left'],
    ['FTP / FTPS Accounts', 'Virtual pure-ftpd users chrooted to the home folder. FTPS (explicit TLS) on port 21; passive ports 35000–35100.', '/ftp-accounts', 'network'],
    ['Web Disk (WebDAV)', 'Mount your files as a drive over WebDAV on port 2078, on demand.', '/webdisk', 'hard-drive-upload'],
    ['DNS / Zone Editor', 'The server runs NSD: edit A/AAAA/CNAME/TXT/MX records for fpanel.my.id. Dynamic DNS via API token.', '/zone-editor', 'list'],
    ['SSL / Let\'s Encrypt', 'Issue or revoke a certificate per domain from Domains → Manage; Force HTTPS redirect is a toggle there too.', '/domains', 'lock'],
    ['Node.js / Python / Ruby / Go apps', 'Deploy apps as systemd units with reverse proxy; runtimes: see Runtime Manager.', '/apps', 'box'],
    ['Metrics', 'Visitors, errors, raw access logs, GoAccess reports, site quality checks, resource usage.', '/metrics', 'chart-line'],
    ['Security', '2FA, SSL status, IP blocker, API tokens, ModSecurity, ClamAV scanner.', '/security', 'shield'],
    ['Terminal', 'On-demand browser terminal (ttyd) with a random one-time path token.', '/terminal', 'terminal'],
    ['Backup', 'Manual backup + Backup Wizard; archives in /var/backups/fpanel.', '/backups', 'archive'],
    ['API Tokens & Dynamic DNS', 'Create bearer tokens; POST/GET /api/dyndns?token=&host=&ip= to update an A record.', '/api-tokens', 'key-round'],
    ['SSH access', 'Connect with ssh/sftp on port 22.', '/how-to-ssh', 'terminal'],
];
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">
    <div class="fp-fm-top">
      <h1 class="fp-fm-title">Documentation</h1>
      <span class="fp-du-total">server <?= $e($ip) ?></span>
    </div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><span class="is-current">Documentation</span>
    </nav>
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
      <?php foreach ($docs as [$title, $desc, $href, $icon]): ?>
        <a href="<?= $e($href) ?>"<?= $href === '/files' ? ' target="_blank" rel="noopener"' : '' ?> class="fp-fm-pane" style="text-decoration:none;display:block">
          <div class="fp-fm-toolbar"><b class="fp-tb fp-tb-lg inline-flex items-center" style="gap:7px"><i data-lucide="<?= $e($icon) ?>" class="h-4 w-4"></i><?= $e($title) ?></b></div>
          <div class="p-4"><p class="text-[12.5px] text-slate-600" style="min-height:56px"><?= $e($desc) ?></p></div>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</main>
</body>
