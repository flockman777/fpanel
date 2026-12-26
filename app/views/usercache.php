<?php
/**
 * Exclusive — per-account Redis / Valkey / Memcached page.
 *
 * @var string $svc        redis|valkey|memcached
 * @var array  $st         UserCache::status()
 * @var array  $memOptions UserCache::MEM_OPTIONS
 * @var array  $me, string $csrf
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$svcLabel = (string)$st['label'];
$svcIcon  = $svc === 'redis' ? 'layers' : ($svc === 'valkey' ? 'hexagon' : 'memory-stick');
$running = !empty($st['running']);
$installed = !empty($st['installed']);
$samples = (array)($st['samples'] ?? []);
$slug = static fn (string $s): string => strtolower(preg_replace('/[^a-z0-9]+/i', '', $s) ?? 'x');
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="ex-page">
    <?php $heroTitle = $svcLabel . ' Server'; $heroDesc = (string)\Fpanel\Service\UserCache::SVCS[$svc]['desc']; $heroIcon = $svcIcon; require __DIR__ . '/partials/ex-hero.php'; ?>

    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><p class="fp-fm-alert is-ok"><?= $e($ok) ?></p><?php endif; ?>

    <?php if (!$installed): ?>
      <section class="ex-card">
        <div class="ex-card-head">Install <?= $e($svcLabel) ?></div>
        <div class="ex-card-body">
          <p style="margin:0 0 8px;font-size:13px;color:#2f3f4d"><?= $e($svcLabel) ?> is not installed for your account yet.</p>
          <ul class="ex-check-list">
            <li><i data-lucide="check"></i><span>User-level — no root required</span></li>
            <li><i data-lucide="check"></i><span>Unix socket — fast and private</span></li>
            <li><i data-lucide="check"></i><span>Your own instance, not shared with other accounts</span></li>
            <li><i data-lucide="check"></i><span>Memory limit can be changed later (<?= $e(implode('/', $memOptions)) ?> MB)</span></li>
          </ul>
          <form method="post" action="/<?= $e($svc) ?>">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="action" value="install">
            <span class="ex-row-title" style="display:block;margin-bottom:6px">Memory limit</span>
            <div class="ex-row-ctl">
              <select name="memory_mb" class="ex-select">
                <?php foreach ($memOptions as $mb): ?>
                  <option value="<?= (int)$mb ?>" <?= (int)$mb === (int)$st['memory_mb'] ? 'selected' : '' ?>><?= (int)$mb ?> MB</option>
                <?php endforeach; ?>
              </select>
              <button class="ex-btn is-primary"><i data-lucide="plus"></i>Install</button>
            </div>
          </form>
        </div>
      </section>
    <?php else: ?>
      <section class="ex-status-card">
        <span class="ex-status-dot <?= $running ? 'is-on' : '' ?>"></span>
        <div>
          <div class="ex-status-title"><?= $running ? 'Running' : 'Stopped' ?></div>
          <div class="ex-status-sub">
            <?php if ($running): ?>
              <?= $e($svcLabel) ?> is listening on its private unix socket<?= (int)$st['data_bytes'] > 0 ? ' · data on disk ' . $e(\Fpanel\Service\Stats::bytes((int)$st['data_bytes'])) : '' ?>.
            <?php else: ?>
              Your data is kept. Press Start to run <?= $e($svcLabel) ?> again.
            <?php endif; ?>
          </div>
        </div>
        <?php if ($running): ?>
          <form method="post" action="/<?= $e($svc) ?>">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="action" value="stop">
            <button class="ex-btn is-red"><i data-lucide="x"></i>Stop</button>
          </form>
        <?php else: ?>
          <form method="post" action="/<?= $e($svc) ?>">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="action" value="start">
            <button class="ex-btn is-primary"><i data-lucide="play"></i>Start</button>
          </form>
        <?php endif; ?>
      </section>

      <section class="ex-card">
        <div class="ex-card-head"><i data-lucide="sliders-horizontal"></i>Settings</div>
        <form method="post" action="/<?= $e($svc) ?>" class="ex-row">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="action" value="memory">
          <div class="ex-row-main">
            <div class="ex-row-title">Memory limit</div>
            <div class="ex-row-sub">Used the next time <?= $e($svcLabel) ?> starts.</div>
          </div>
          <div class="ex-row-ctl">
            <select name="memory_mb" class="ex-select">
              <?php foreach ($memOptions as $mb): ?>
                <option value="<?= (int)$mb ?>" <?= (int)$mb === (int)$st['memory_mb'] ? 'selected' : '' ?>><?= (int)$mb ?> MB</option>
              <?php endforeach; ?>
            </select>
            <button class="ex-btn is-primary">Apply</button>
          </div>
        </form>
      </section>

      <section class="ex-card">
        <div class="ex-card-head"><i data-lucide="network"></i>Connection</div>
        <div class="ex-card-body">
          <label class="ex-row-title" for="ex-sock" style="display:block;margin-bottom:6px">Socket path</label>
          <div class="ex-copy-row" style="margin-bottom:12px">
            <input id="ex-sock" class="ex-input is-mono" readonly value="<?= $e($st['socket']) ?>">
            <button type="button" class="ex-icon-btn" data-ex-copy="#ex-sock" title="Copy"><i data-lucide="copy"></i></button>
          </div>
          <div class="ex-tabs" data-ex-tabs="#ex-samples" role="tablist">
            <?php $i = 0; foreach ($samples as $lang => $snippet): $key = 'lang' . $i; ?>
              <button type="button" class="ex-tab<?= $i === 0 ? ' is-active' : '' ?>" data-ex-tab="<?= $e($key) ?>" role="tab"><?= $e($lang) ?></button>
            <?php $i++; endforeach; ?>
          </div>
          <div id="ex-samples">
            <?php $i = 0; foreach ($samples as $lang => $snippet): $key = 'lang' . $i; ?>
              <pre class="ex-code" data-ex-pane="<?= $e($key) ?>"<?= $i === 0 ? '' : ' hidden' ?>><?= $e($snippet) ?></pre>
            <?php $i++; endforeach; ?>
          </div>
        </div>
      </section>

      <section class="ex-card ex-danger">
        <div class="ex-card-head"><i data-lucide="triangle-alert"></i>Danger zone</div>
        <div class="ex-row">
          <div class="ex-row-main">
            <div class="ex-row-title">Flush all data</div>
            <div class="ex-row-sub">Delete every key in <?= $e($svcLabel) ?>. This cannot be undone.</div>
          </div>
          <form method="post" action="/<?= $e($svc) ?>">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="action" value="flush">
            <button class="ex-btn is-red"><i data-lucide="trash"></i>Flush all</button>
          </form>
        </div>
        <div class="ex-row">
          <div class="ex-row-main">
            <div class="ex-row-title">Uninstall</div>
            <div class="ex-row-sub">Stop <?= $e($svcLabel) ?> and remove its configuration. Your saved data stays in <?= $e($st['data_dir']) ?>.</div>
          </div>
          <form method="post" action="/<?= $e($svc) ?>">
            <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
            <input type="hidden" name="action" value="uninstall">
            <button class="ex-btn is-red"><i data-lucide="trash"></i>Uninstall</button>
          </form>
        </div>
      </section>
    <?php endif; ?>
  </div>
</main>
<script src="/assets/js/exclusive.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
