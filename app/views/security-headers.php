<?php
/**
 * Exclusive — Security Headers per domain (applied in the nginx vhost).
 *
 * @var array  $domains   rows from AccountDomains::forUser() + sec (config) / active_headers
 * @var string $configure domain name whose editor is open ('' = none)
 * @var array  $defs      SecurityHeaders::DEFS
 * @var array  $me, string $csrf
 * @var string|null $error, string|null $ok
 */
use Fpanel\Service\SecurityHeaders;

$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="ex-page">
    <?php $heroTitle = 'Security Headers'; $heroDesc = "Configure HTTP security response headers per domain. Headers are applied to the domain's nginx configuration — no server restart required."; $heroIcon = 'shield-check'; require __DIR__ . '/partials/ex-hero.php'; ?>

    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><p class="fp-fm-alert is-ok"><?= $e($ok) ?></p><?php endif; ?>

    <section class="ex-card">
      <div class="ex-toolbar">
        <input class="ex-filter" type="search" placeholder="Filter domains..." data-ex-filter="#sechdr-table" aria-label="Filter domains">
        <div class="ex-toolbar-right">
          <a href="/security-headers" class="ex-btn is-plain"><i data-lucide="refresh-cw"></i>Refresh</a>
        </div>
      </div>
      <div class="ex-table-wrap">
        <table class="ex-table" id="sechdr-table">
          <thead><tr><th>Domain</th><th>Type</th><th>Active Headers</th><th>Action</th></tr></thead>
          <tbody>
            <?php if (($domains ?? []) === []): ?>
              <tr><td colspan="4" class="ex-empty">No domain yet. <a href="/domains">Add a domain</a> to get started.</td></tr>
            <?php endif; ?>
            <?php foreach (($domains ?? []) as $d):
              $name = (string)$d['name'];
              $kind = strtolower((string)$d['kind']);
              $cfg = (array)($d['sec'] ?? SecurityHeaders::defaults());
              $cnt = (int)($d['active_headers'] ?? 0);
              $isOpen = $configure !== '' && $configure === $name;
            ?>
            <tr data-ex-row="<?= $e($name) ?>">
              <td><span class="ex-dom"><?= $e($name) ?></span></td>
              <td><span class="ex-type is-<?= $e($kind) ?>"><?= $e((string)$d['kind']) ?></span></td>
              <td>
                <?php if ($cnt === 0): ?>
                  <span class="ex-chip is-gray"><i data-lucide="shield"></i>None</span>
                <?php else: ?>
                  <span class="ex-chip is-green"><i data-lucide="shield-check"></i><?= $cnt ?> header<?= $cnt === 1 ? '' : 's' ?> active</span>
                <?php endif; ?>
              </td>
              <td class="ex-act">
                <?php if ($isOpen): ?>
                  <a class="ex-btn is-plain is-sm" href="/security-headers"><i data-lucide="x"></i>Close</a>
                <?php else: ?>
                  <a class="ex-btn is-blue-outline is-sm" href="/security-headers?configure=<?= urlencode($name) ?>#hdr-<?= $e($d['id']) ?>"><i data-lucide="settings"></i>Configure</a>
                <?php endif; ?>
              </td>
            </tr>
            <?php if ($isOpen): ?>
            <tr class="ex-hdr-open" data-ex-for="<?= $e($name) ?>" id="hdr-<?= (int)$d['id'] ?>">
              <td colspan="4">
                <div class="ex-hdr-panel">
                  <div class="ex-hdr-title"><i data-lucide="shield"></i>Security Headers for <?= $e($name) ?></div>
                  <form method="post" action="/security-headers/save" class="ex-hdr-form">
                    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                    <input type="hidden" name="domain_id" value="<?= (int)$d['id'] ?>">
                    <?php foreach ($defs as $key => $def):
                      $on = !empty($cfg['enabled'][$key]);
                      $val = (string)($cfg['values'][$key] ?? $def['default']);
                    ?>
                    <div class="ex-hdr-item">
                      <div class="ex-hdr-label">
                        <b><?= $e($def['label']) ?></b>
                        <small><?= $e($def['desc']) ?></small>
                      </div>
                      <div class="ex-hdr-ctl">
                        <?php if (($def['type'] ?? 'text') === 'select'): ?>
                          <select name="value[<?= $e($key) ?>]" class="ex-select">
                            <?php foreach ((array)$def['options'] as $opt): ?>
                              <option value="<?= $e($opt) ?>" <?= $opt === $val ? 'selected' : '' ?>><?= $e($opt) ?></option>
                            <?php endforeach; ?>
                          </select>
                        <?php elseif (($def['type'] ?? 'text') === 'textarea'): ?>
                          <textarea name="value[<?= $e($key) ?>]" class="ex-textarea" rows="2"><?= $e($val) ?></textarea>
                        <?php else: ?>
                          <input type="text" name="value[<?= $e($key) ?>]" class="ex-input<?= !empty($def['fixed']) ? ' is-mono' : '' ?>" value="<?= $e($val) ?>"<?= !empty($def['fixed']) ? ' readonly' : '' ?>>
                        <?php endif; ?>
                        <?php if (!empty($def['warn'])): ?>
                          <span class="ex-hdr-warn"><i data-lucide="triangle-alert"></i><?= $e($def['warn']) ?></span>
                        <?php endif; ?>
                      </div>
                      <label class="ex-hdr-switch">
                        <span class="ex-switch">
                          <input type="checkbox" class="ex-switch-input" name="enabled[<?= $e($key) ?>]" value="1" data-hdr="<?= $e($key) ?>" <?= $on ? 'checked' : '' ?>>
                          <span></span>
                        </span>
                        <span class="ex-switch-state<?= $on ? ' is-on' : '' ?>"><?= $on ? 'Enabled' : 'Disabled' ?></span>
                      </label>
                    </div>
                    <?php endforeach; ?>
                    <div class="ex-hdr-foot">
                      <button type="button" class="ex-btn is-plain is-sm" data-ex-hdr-rec><i data-lucide="wand-sparkles"></i>Recommended</button>
                      <button type="button" class="ex-btn is-plain is-sm" data-ex-hdr-all><i data-lucide="circle-check-big"></i>Enable All</button>
                      <button type="button" class="ex-btn is-plain is-sm" data-ex-hdr-none><i data-lucide="circle-x"></i>Disable All</button>
                      <div class="ex-right">
                        <button type="submit" form="hdr-remove-form" class="ex-btn is-red is-sm"><i data-lucide="trash"></i>Remove All</button>
                        <button class="ex-btn is-primary is-sm"><i data-lucide="save"></i>Save</button>
                      </div>
                    </div>
                  </form>
                  <form method="post" action="/security-headers/remove" id="hdr-remove-form" hidden>
                    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                    <input type="hidden" name="domain_id" value="<?= (int)$d['id'] ?>">
                  </form>
                </div>
              </td>
            </tr>
            <?php endif; ?>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
    <p class="ex-help">Headers are written into the domain's nginx vhost and validated before saving. HSTS is only sent over HTTPS; domain TLS baseline headers stay active unless you configure that header here.</p>
  </div>
</main>
<script src="/assets/js/exclusive.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
