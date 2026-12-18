<?php
/** ModSecurity / WAF status page. */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">
    <div class="fp-fm-top"><h1 class="fp-fm-title">ModSecurity / WAF</h1></div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><a href="/security">Security</a>
      <span class="sep">›</span><span class="is-current">ModSecurity</span>
    </nav>
    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Web Application Firewall</b>
        <span class="ml-auto fp-code is-warn">not installed</span></div>
      <div class="p-4 space-y-2 text-[12.5px] text-slate-700">
        <p>This server runs <b>nginx</b>. ModSecurity needs an nginx built with the ModSecurity/Coraza connector; Ubuntu's nginx package does not include it, and compiling a custom nginx would add weight and risk on this VPS.</p>
        <p>When you want a WAF later, the lightweight open-source path is <b>Coraza</b> (OWASP, Apache-2.0) either as a Caddy module or a custom nginx build with <code>ngx_http_modsecurity_module</code>, plus the OWASP Core Rule Set. Nothing is installed now — this page is honest about it instead of pretending.</p>
        <p>Other hardening that <i>is</i> active: Force HTTPS, CSP, XML-RPC block, hotlink protection (per domain), Let's Encrypt, login rate limiting, 2FA, CSRF, audit log, and on-demand ClamAV scanning.</p>
      </div>
    </section>
  </div>
</main>
</body>
