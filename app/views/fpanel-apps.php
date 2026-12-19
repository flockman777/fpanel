<?php
/** FPanel Apps — one-click apps that can be installed on a domain. */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$apps = [
    ['WordPress', 'wordpress', 'Blog, CMS and store. Database and admin account are created automatically.', '/wordpress', 'Install'],
    ['Adminer', 'adminer', 'Single-file database manager for MySQL/MariaDB and PostgreSQL.', '/adminer/', 'Open'],
    ['phpMyAdmin', 'phpmyadmin', 'Web MySQL/MariaDB client. Per-database one-time tokens.', '/databases', 'Open'],
    ['Static site', 'static', 'Plain HTML/CSS/JS — create a static domain and edit files with the File Manager.', '/domains', 'Create domain'],
    ['Node.js app', 'node', 'Run a Node.js app behind a domain with systemd supervision and nginx proxy.', '/apps', 'Setup app'],
    ['Python app', 'python', 'Run a Python (gunicorn/WSGI) app behind a domain with its own virtualenv.', '/apps', 'Setup app'],
    ['Ruby app', 'ruby', 'Run a Ruby app behind a domain using the installed Ruby runtime.', '/apps', 'Setup app'],
    ['Bun app', 'bun', 'Run a Bun app behind a domain when Bun is installed on the server.', '/apps', 'Setup app'],
    ['Deno app', 'deno', 'Run a Deno app behind a domain when Deno is installed on the server.', '/apps', 'Setup app'],
    ['Go app', 'go', 'Run a Go service behind a domain when the Go toolchain is installed.', '/apps', 'Setup app'],
    ['Rust app', 'rust', 'Run a Rust (Cargo) service behind a domain when Cargo is installed.', '/apps', 'Setup app'],
    ['Git Deploy', 'git', 'Clone and deploy a Git repository into a domain docroot and pull updates.', '/git-deploy', 'Open'],
    ['Let’s Encrypt SSL', 'ssl', 'Issue and manage Let’s Encrypt certificates per domain (HTTP-01 or DNS-01).', '/domains', 'Manage SSL'],
    ['PostgreSQL + Adminer', 'postgres', 'Optional PostgreSQL service with Adminer for web administration.', '/postgres', 'Open'],
];
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">
    <div class="fp-fm-top">
      <h1 class="fp-fm-title">FPanel Apps</h1>
      <a href="/fpanel-apps" class="fp-fm-btn ml-auto"><i data-lucide="refresh-cw" class="h-4 w-4"></i><span>Reload</span></a>
    </div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><span class="is-current">FPanel Apps</span>
    </nav>
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
      <?php foreach ($apps as [$name, $slug, $desc, $href, $cta]): ?>
        <section class="fp-fm-pane">
          <div class="fp-fm-toolbar"><b style="font-size:13px;color:#2f3f4d"><?= $e($name) ?></b></div>
          <div class="p-4 space-y-3">
            <p class="text-[12.5px] text-slate-600" style="min-height:54px"><?= $e($desc) ?></p>
            <a href="<?= $e($href) ?>" class="btn-primary h-8 px-3 text-xs inline-flex items-center"><?= $e($cta) ?></a>
          </div>
        </section>
      <?php endforeach; ?>
    </div>
    <p class="text-[11.5px] text-slate-500">All catalog entries point to working panel pages. Additional open-source apps can be added as they are packaged.</p>
  </div>
</main>
</body>
