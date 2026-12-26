<?php
/** Advanced › Terminal (on-demand ttyd). */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$running = !empty($running);
$available = !empty($available);
$url = (string)($url ?? '');
$csrf = (string)($csrf ?? '');
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/advanced-overview">Advanced</a>
      <span>›</span><span class="is-current">Terminal</span>
    </nav>
    <h1 class="fpcp-h1">Terminal</h1>
    <p class="fpcp-intro">This interface provides command line access to your account on the server.</p>
    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <?php if (!$available): ?>
      <div class="fpcp-alert is-warn">ttyd is not installed on this server.</div>
    <?php elseif (!$running): ?>
      <form method="post" action="/terminal/start" class="fpcp-inlineform">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <button type="submit" class="fpcp-btn is-primary"><i data-lucide="play" class="h-3.5 w-3.5"></i>Start Terminal</button>
      </form>
      <p class="fpcp-hint">The terminal runs on demand as <b>www-data</b> (not root) and opens inside this page.</p>
    <?php else: ?>
      <div class="fpcp-toolbar">
        <b>www-data@<?= $e((string)(gethostname() ?: 'fpanel')) ?>:~</b>
        <form method="post" action="/terminal/reload" class="fpcp-inlineform fpcp-right">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <button type="submit" class="fpcp-btn is-soft is-sm"><i data-lucide="refresh-cw" class="h-3.5 w-3.5"></i>Reconnect</button>
        </form>
        <form method="post" action="/terminal/stop" class="fpcp-inlineform"
              data-confirm="Stop the terminal?" data-confirm-title="Stop Terminal" data-confirm-ok="Stop" data-confirm-danger="1">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <button type="submit" class="fpcp-btn is-danger is-sm"><i data-lucide="square" class="h-3.5 w-3.5"></i>Stop</button>
        </form>
      </div>
      <iframe id="fp-terminal-frame" title="Terminal" src="<?= $e($url) ?>"
              style="display:block;width:100%;height:70vh;min-height:460px;border:1px solid #2b3440;background:#000"></iframe>
    <?php endif; ?>
  </div>
</main>
<script>window.addEventListener('load',function(){var f=document.getElementById('fp-terminal-frame');if(f&&f.contentWindow){try{f.focus();}catch(e){}}});</script>
</body>
</html>
