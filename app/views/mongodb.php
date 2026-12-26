<?php
/**
 * Exclusive — MongoDB Server (per-account FerretDB on a private unix socket).
 *
 * @var array $st  Ferret::status()
 * @var array $me, string $csrf
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$activated = !empty($st['activated']);
$running   = !empty($st['running']);
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="ex-page">
    <?php $heroTitle = 'MongoDB Server'; $heroDesc = 'A personal MongoDB database server for your account, on a private unix socket. Create databases and users, back them up, and import or export data.'; $heroIcon = 'leaf'; require __DIR__ . '/partials/ex-hero.php'; ?>

    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><p class="fp-fm-alert is-ok"><?= $e($ok) ?></p><?php endif; ?>

    <?php if (!$activated): ?>
      <section class="ex-card">
        <div class="ex-card-head">Activate MongoDB</div>
        <div class="ex-card-body">
          <p style="margin:0 0 8px;font-size:13px;color:#2f3f4d">MongoDB is not active for your account yet.</p>
          <ul class="ex-check-list">
            <li><i data-lucide="check"></i><span>Your own database server, not shared with other accounts</span></li>
            <li><i data-lucide="check"></i><span>Unix socket — fast and private, no TCP port exposed</span></li>
            <li><i data-lucide="check"></i><span>MongoDB wire protocol (FerretDB <?= $e((string)$st['version']) ?>, open source)</span></li>
            <li><i data-lucide="check"></i><span>Your data stays in your account directory when you stop it</span></li>
          </ul>
          <form method="post" action="/mongodb">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="action" value="activate">
            <button class="ex-btn is-primary"<?= empty($st['binary']) ? ' disabled' : '' ?>><i data-lucide="play"></i>Activate</button>
          </form>
          <?php if (empty($st['binary'])): ?><p class="ex-help">The open-source FerretDB binary is not installed on this server.</p><?php endif; ?>
        </div>
      </section>
    <?php else: ?>
      <section class="ex-status-card">
        <span class="ex-status-dot <?= $running ? 'is-on' : '' ?>"></span>
        <div>
          <div class="ex-status-title"><?= $running ? 'Running' : 'Stopped' ?></div>
          <div class="ex-status-sub">
            <?php if ($running): ?>
              MongoDB is listening on its private unix socket<?= (int)$st['data_bytes'] > 0 ? ' · data on disk ' . $e(\Fpanel\Service\Stats::bytes((int)$st['data_bytes'])) : '' ?>.
            <?php else: ?>
              Your data is kept. Press Start to run MongoDB again.
            <?php endif; ?>
          </div>
        </div>
        <?php if ($running): ?>
          <form method="post" action="/mongodb">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="action" value="stop">
            <button class="ex-btn is-red"><i data-lucide="x"></i>Stop</button>
          </form>
        <?php else: ?>
          <form method="post" action="/mongodb">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="action" value="start">
            <button class="ex-btn is-primary"><i data-lucide="play"></i>Start</button>
          </form>
        <?php endif; ?>
      </section>

      <section class="ex-card">
        <div class="ex-card-head"><i data-lucide="network"></i>Connection</div>
        <div class="ex-card-body">
          <label class="ex-row-title" for="ex-mongo-sock" style="display:block;margin-bottom:6px">Unix socket</label>
          <div class="ex-copy-row" style="margin-bottom:12px">
            <input id="ex-mongo-sock" class="ex-input is-mono" readonly value="<?= $e($st['socket']) ?>">
            <button type="button" class="ex-icon-btn" data-ex-copy="#ex-mongo-sock" title="Copy"><i data-lucide="copy"></i></button>
          </div>
          <label class="ex-row-title" for="ex-mongo-uri" style="display:block;margin-bottom:6px">Connection string</label>
          <div class="ex-copy-row">
            <input id="ex-mongo-uri" class="ex-input is-mono" readonly value="<?= $e($st['uri']) ?>">
            <button type="button" class="ex-icon-btn" data-ex-copy="#ex-mongo-uri" title="Copy"><i data-lucide="copy"></i></button>
          </div>
          <p class="ex-help">Data directory: <?= $e($st['data_dir']) ?>. The socket is owned by your account only. FerretDB v1 does not implement user authentication, so access is protected by the private socket permission instead of a password.</p>
        </div>
      </section>

      <section class="ex-card ex-danger">
        <div class="ex-card-head"><i data-lucide="triangle-alert"></i>Danger zone</div>
        <div class="ex-row">
          <div class="ex-row-main">
            <div class="ex-row-title">Deactivate</div>
            <div class="ex-row-sub">Stop MongoDB and remove its configuration. Your saved data stays in <?= $e($st['data_dir']) ?>.</div>
          </div>
          <form method="post" action="/mongodb">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="action" value="deactivate">
            <button class="ex-btn is-red"><i data-lucide="trash"></i>Deactivate</button>
          </form>
        </div>
      </section>
    <?php endif; ?>
  </div>
</main>
<script src="/assets/js/exclusive.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
