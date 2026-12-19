<?php
/**
 * ModSecurity / WAF — per-domain toggle lives in Domain Manage → Domain Features.
 * @var bool $available  module + CRS installed
 * @var array $domains   domains with modsec state
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">
    <div class="fp-fm-top"><h1 class="fp-fm-title">ModSecurity / WAF</h1>
      <span class="fp-du-total"><?= $available ? 'ModSecurity + OWASP CRS ready' : 'not installed' ?></span></div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><a href="/security">Security</a>
      <span class="sep">›</span><span class="is-current">ModSecurity</span>
    </nav>
    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Web Application Firewall</b>
        <span class="ml-auto fp-code <?= $available ? '' : 'is-warn' ?>"><?= $available ? 'installed & blocking' : 'not installed' ?></span></div>
      <div class="p-4 space-y-2 text-[12.5px] text-slate-700">
        <p><b>libnginx-mod-http-modsecurity</b> + <b>OWASP Core Rule Set</b> terpasang; mode <span class="font-mono">SecRuleEngine On</span> (memblokir). Aktifkan per domain lewat <a href="/domains" class="font-medium text-brand-600 hover:underline">Domains → Manage → Domain Features → ModSecurity</a>.</p>
        <p>Diuji pada <span class="font-mono">wp.fpanel.my.id</span>: request normal 200, SQLi → 403, XSS → 403, wp-login 200. Jika ada rule yang terlalu agresif, matikan ModSecurity untuk domain itu saja tanpa mematikan domain lain.</p>
      </div>
    </section>
    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Per-domain WAF status</b></div>
      <table class="fp-fm-table">
        <thead><tr><th>Domain</th><th>ModSecurity</th><th class="c-act"></th></tr></thead>
        <tbody>
          <?php if ($domains === []): ?><tr><td colspan="3" class="is-empty">No domain yet.</td></tr><?php endif; ?>
          <?php foreach ($domains as $d): ?>
            <tr class="fm-item">
              <td class="c-name"><i data-lucide="globe" class="fp-fm-icon"></i><?= $e((string)$d['name']) ?></td>
              <td><span class="fp-code <?= (int)$d['modsec'] ? '' : 'is-warn' ?>"><?= (int)$d['modsec'] ? 'enabled' : 'disabled' ?></span></td>
              <td class="c-act"><a class="fp-fm-btn" href="/domains/manage?id=<?= (int)$d['id'] ?>"><span>Manage</span></a></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>
  </div>
</main>
</body>
