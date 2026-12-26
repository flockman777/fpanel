<?php
/**
 * Exclusive — Force to HTTPS per domain.
 *
 * @var array $domains  id, name, kind, enabled (force_https), ssl_live
 * @var array $me, string $csrf
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="ex-page">
    <?php $heroTitle = 'Force to HTTPS'; $heroDesc = "Automatically redirect all HTTP traffic to HTTPS for your domains and subdomains. Writes redirect rules into each domain's nginx configuration."; $heroIcon = 'lock-keyhole'; require __DIR__ . '/partials/ex-hero.php'; ?>

    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><p class="fp-fm-alert is-ok"><?= $e($ok) ?></p><?php endif; ?>

    <section class="ex-card">
      <div class="ex-toolbar">
        <input class="ex-filter" type="search" placeholder="Filter domains..." data-ex-filter="#forcehttps-table" aria-label="Filter domains">
        <div class="ex-toolbar-right">
          <a href="/force-https" class="ex-btn is-plain"><i data-lucide="refresh-cw"></i>Refresh</a>
        </div>
      </div>
      <div class="ex-table-wrap">
        <table class="ex-table" id="forcehttps-table">
          <thead><tr><th>Domain</th><th>Type</th><th>HTTPS Status</th><th>Action</th></tr></thead>
          <tbody>
            <?php if (($domains ?? []) === []): ?>
              <tr><td colspan="4" class="ex-empty">No domain yet. <a href="/domains">Add a domain</a> to get started.</td></tr>
            <?php endif; ?>
            <?php foreach (($domains ?? []) as $d):
              $on = (int)$d['enabled'] === 1;
              $ssl = !empty($d['ssl_live']);
              $kind = strtolower((string)($d['kind'] ?? 'addon'));
            ?>
            <tr data-ex-row="<?= $e((string)$d['name']) ?>">
              <td><span class="ex-dom"><?= $e((string)$d['name']) ?></span></td>
              <td><span class="ex-type is-<?= $e($kind) ?>"><?= $e((string)($d['kind'] ?? 'ADDON')) ?></span></td>
              <td>
                <?php if ($on && $ssl): ?>
                  <span class="ex-chip is-green"><i data-lucide="lock"></i>Active</span>
                <?php elseif ($on && !$ssl): ?>
                  <span class="ex-chip is-amber" title="Install an SSL certificate to activate the redirect"><i data-lucide="triangle-alert"></i>Inactive — needs SSL</span>
                <?php else: ?>
                  <span class="ex-chip is-gray"><i data-lucide="lock-open"></i>Inactive</span>
                <?php endif; ?>
              </td>
              <td class="ex-act">
                <form method="post" action="/feature/toggle" class="ex-inline-form">
                  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                  <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                  <input type="hidden" name="feature" value="force_https">
                  <input type="hidden" name="on" value="<?= $on ? '0' : '1' ?>">
                  <?php if ($on): ?>
                    <button class="ex-btn is-plain is-sm"><i data-lucide="lock-open"></i>Deactivate</button>
                  <?php else: ?>
                    <button class="ex-btn is-green is-sm"><i data-lucide="lock"></i>Activate</button>
                  <?php endif; ?>
                </form>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </section>
    <p class="ex-help">Force HTTPS needs an installed SSL certificate for the domain; without one the domain stays on HTTP. Manage certificates in <a href="/ssl" style="color:#2f8bd0">SSL/TLS Certificates</a>.</p>
  </div>
</main>
<script src="/assets/js/exclusive.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
