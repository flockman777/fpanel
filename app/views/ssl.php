<?php
/**
 * SSL/TLS Certificates — cPanel-style page with seven tabs:
 * Wizard, Status, Certificates, Keys, Requests, Installation, Settings.
 *
 * @var string $csrf
 * @var string $tab
 * @var array  $tabs
 * @var array  $domains
 * @var array  $statusRows
 * @var array  $certs
 * @var array  $keys
 * @var array  $csrs
 * @var array  $hosts
 * @var array  $hostByDomain
 * @var array  $certInstalledOn
 * @var string $settingsKey
 * @var array  $keyTypes
 * @var string $form
 * @var int    $installCertId, $installDomainId, $editCertId, $editCsrId, $detailsDomainId
 * @var array|null $installCert, $editCert, $editCsr, $detailsHost
 * @var string|null $error, $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/version.txt') ?: '');
$assetV = $assetV !== '' ? $assetV : (trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1');
$split = static function (string $s): array {
    return array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', $s) ?: []), static fn (string $v): bool => $v !== ''));
};
$keyLabel = static function (string $k): string {
    if ($k === 'system') {
        return \Fpanel\Service\SslManager::SYSTEM_KEY_LABEL;
    }
    return \Fpanel\Service\SslManager::KEY_TYPES[$k]['label'] ?? $k;
};
$resolvedKey = static function (string $k): string {
    return $k === 'system' ? 'rsa-2048' : (isset(\Fpanel\Service\SslManager::KEY_TYPES[$k]) ? $k : 'rsa-2048');
};
$fmtLong = static function (?string $utc): string {
    if ($utc === null || $utc === '') {
        return '—';
    }
    $ts = strtotime($utc . ' UTC');
    return $ts === false ? '—' : gmdate('F j, Y', $ts);
};
$allDomainsForSelect = $domains;
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="ssl-page">
    <h1 class="ssl-title">SSL/TLS Certificates</h1>

    <nav class="ssl-tabs" aria-label="SSL/TLS sections">
      <?php foreach ($tabs as $tk => $tl): ?>
        <a href="/ssl?tab=<?= $e($tk) ?>" class="ssl-tab<?= $tab === $tk ? ' is-active' : '' ?>"<?= $tab === $tk ? ' aria-current="page"' : '' ?>><?= $e($tl) ?></a>
      <?php endforeach; ?>
    </nav>

    <?php if (($error ?? '') !== ''): ?><div class="ssl-alert is-error" role="alert"><i data-lucide="circle-alert"></i><span><?= $e($error) ?></span></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="ssl-alert is-ok" role="status"><i data-lucide="circle-check"></i><span><?= $e($ok) ?></span></div><?php endif; ?>

    <?php /* ============================================================ WIZARD */ ?>
    <?php if ($tab === 'wizard'): ?>
      <p class="ssl-lead">You can use this interface to issue and install SSL certificates for your account. For more information on this interface, read the <a class="ssl-link" href="/documentation">documentation</a>.</p>

      <div class="ssl-info" data-ssl-info>
        <span class="ssl-info-icon"><i data-lucide="info"></i></span>
        <div class="ssl-info-body">
          <h3>What is an SSL certificate, and why do I want one?</h3>
          <p>An SSL certificate allows visitors to communicate with your websites over secure connections—for example, to submit credit card payment information.</p>
          <h3>What is this interface for?</h3>
          <p>Use this interface to issue and install SSL certificates for your account. Note that multiple domain names can refer to the same website. For example, domains that you configure in the panel’s “Aliases” interface will refer to your account’s primary website.<br>
          We recommend that each SSL-secured website have a certificate that secures all of the website’s domains.</p>
        </div>
        <button type="button" class="ssl-info-x" data-ssl-info-close aria-label="Dismiss">&times;</button>
      </div>

      <h2 class="ssl-h2">Issue a certificate</h2>
      <?php if ($domains === []): ?>
        <div class="ssl-panel ssl-empty">No domain yet. <a class="ssl-link" href="/domains">Add a domain</a> first, then issue a certificate here.</div>
      <?php else: ?>
        <form method="post" action="/ssl" class="ssl-panel" data-ssl-wizard>
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="action" value="wizard_issue">
          <div class="ssl-panel-head">Add the domains that you want to secure with this certificate.</div>
          <div class="ssl-toolbar">
            <div class="ssl-search">
              <i data-lucide="search"></i>
              <input type="search" placeholder="my.domain.com" aria-label="Search domains" data-ssl-wizard-search>
            </div>
            <div class="ssl-toolbar-right">
              <label class="ssl-pagesize">Page Size
                <select data-ssl-page-size aria-label="Domains per page">
                  <option value="10">10</option>
                  <option value="20" selected>20</option>
                  <option value="50">50</option>
                  <option value="100">100</option>
                </select>
              </label>
              <div class="ssl-pager" data-ssl-pager></div>
            </div>
          </div>
          <ul class="ssl-domain-list" data-ssl-wizard-list>
            <?php foreach ($domains as $d):
              $st = (string)$d['ssl_status'];
              $errTxt = trim((string)$d['ssl_error']); ?>
              <li class="ssl-domain-item" data-domain="<?= $e(strtolower((string)$d['name'])) ?>">
                <label class="ssl-domain-check">
                  <input type="checkbox" name="domains[]" value="<?= (int)$d['id'] ?>">
                  <span class="ssl-domain-name"><?= $e((string)$d['name']) ?></span>
                </label>
                <?php if ($st === 'error'): ?>
                  <span class="ssl-dcv-badge" title="<?= $e($errTxt) ?>">Domain Control Validation failed: DNS-based DCV failed.</span>
                <?php elseif ($st === 'active'): ?>
                  <span class="ssl-dcv-ok">Certificate active</span>
                <?php endif; ?>
              </li>
            <?php endforeach; ?>
          </ul>
          <p class="ssl-empty-filter" data-ssl-wizard-empty hidden>No domains match your search.</p>
          <div class="ssl-panel-foot">
            <button type="submit" class="ssl-btn ssl-btn-primary"><i data-lucide="lock"></i>Issue Certificate</button>
            <span class="ssl-foot-note">Let’s Encrypt issues the certificate with HTTP-01 validation and installs it on the selected domains.</span>
          </div>
        </form>
      <?php endif; ?>

    <?php /* ============================================================ STATUS */ ?>
    <?php elseif ($tab === 'status'): ?>
      <p class="ssl-lead">You can use this interface to view the SSL status of your domains. For more information on this interface, read the <a class="ssl-link" href="/documentation">documentation</a>.</p>
      <p class="ssl-note"><em>Because some entries contain raw log data, the system may not translate it into the chosen language or locale.</em></p>

      <div class="ssl-status-toolbar">
        <div class="ssl-search">
          <i data-lucide="search"></i>
          <input type="search" placeholder="Search" aria-label="Search domains" data-ssl-status-search>
        </div>
        <span class="ssl-count" data-ssl-status-count><strong>Showing</strong> <?= count($statusRows) ?> of <?= count($statusRows) ?> domains</span>
      </div>

      <div class="ssl-status-head" aria-hidden="true">
        <div>Domain</div>
        <div>Certificate Status</div>
      </div>
      <div class="ssl-status-list" data-ssl-status-list>
        <?php if ($statusRows === []): ?>
          <div class="ssl-panel ssl-empty">No domain yet. <a class="ssl-link" href="/domains">Add a domain</a>.</div>
        <?php endif; ?>
        <?php foreach ($statusRows as $sd):
          $h = $sd['install'] ?? null;
          $isOk = $h !== null && empty($h['expired']);
          $isErr = $h === null && (string)$sd['ssl_status'] === 'error';
          $cls = $isOk ? 'is-ok' : ($isErr ? 'is-err' : ($h !== null ? 'is-exp' : 'is-none'));
          $domName = strtolower((string)$sd['name']); ?>
          <article class="ssl-status-card <?= $cls ?>" data-domain="<?= $e($domName) ?>">
            <div class="ssl-status-icon">
              <?php if ($isOk): ?><i data-lucide="lock-keyhole"></i>
              <?php elseif ($h !== null): ?><i data-lucide="lock"></i>
              <?php elseif ($isErr): ?><i data-lucide="ban"></i>
              <?php else: ?><i data-lucide="lock-open"></i><?php endif; ?>
            </div>
            <div class="ssl-status-name"><?= $e((string)$sd['name']) ?></div>
            <div class="ssl-status-body">
              <?php if ($h !== null): ?>
                <?php $isLe = (string)($h['source'] ?? '') === 'letsencrypt'; ?>
                <div class="ssl-status-title">
                  <i data-lucide="lock" class="ssl-status-mini"></i>
                  <?= $isLe ? 'AutoSSL Domain Validated' : $e((string)($h['provider'] ?: 'SSL')) . ' Certificate Installed' ?>
                </div>
                <p class="ssl-status-sub">
                  <?php if (!empty($h['expired'])): ?>
                    Expired on <?= $e($fmtLong($h['valid_to'] ?? null)) ?>.
                  <?php else: ?>
                    Expires on <?= $e($fmtLong($h['valid_to'] ?? null)) ?>.
                    <?= !empty($h['auto_renew']) ? 'The certificate will renew via AutoSSL.' : 'This certificate does not renew automatically.' ?>
                  <?php endif; ?>
                </p>
                <?php if ((string)$sd['ssl_status'] === 'error' && trim((string)$sd['ssl_error']) !== ''): ?>
                  <p class="ssl-status-warn">Last renewal warning: <?= $e((string)$sd['ssl_error']) ?></p>
                <?php endif; ?>
                <a class="ssl-link ssl-ext" href="/ssl?tab=installation&amp;details=<?= (int)$sd['id'] ?>">View Certificate <i data-lucide="external-link"></i></a>
              <?php elseif ($isErr): ?>
                <div class="ssl-err-title">An error occurred the last time AutoSSL ran, on <?= $e($fmtLong((string)($sd['updated_at'] ?? ''))) ?>:</div>
                <div class="ssl-err-box">
                  <i data-lucide="file-text"></i>
                  <span><?= $e((string)$sd['ssl_error']) ?></span>
                </div>
                <a class="ssl-link ssl-ext" href="/ssl?tab=wizard">View Certificate <i data-lucide="external-link"></i></a>
              <?php else: ?>
                <p class="ssl-status-sub">No SSL certificate is installed for this domain.</p>
                <a class="ssl-link" href="/ssl?tab=wizard">Issue a certificate</a>
              <?php endif; ?>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
      <p class="ssl-empty-filter" data-ssl-status-empty hidden>No domains match your search.</p>

    <?php /* ====================================================== CERTIFICATES */ ?>
    <?php elseif ($tab === 'certificates'): ?>
      <div class="ssl-section-head">
        <h2 class="ssl-h2">SSL Certificates</h2>
        <div class="ssl-head-links">
          <a class="ssl-link" href="/ssl?tab=certificates&amp;form=upload">Upload a Certificate.</a>
          <a class="ssl-link" href="/ssl?tab=certificates&amp;form=selfsigned">Generate a self-signed certificate.</a>
        </div>
      </div>
      <p class="ssl-lead">You can use a self-signed certificate or a trusted certificate from an SSL Certificate Authority. If you plan to use a self-signed certificate for one of your sites, you can generate it below. To use a trusted certificate, upload or provide the certificate below, after you have received the SSL certificate from your trusted provider.</p>

      <?php if ($form === 'upload'): ?>
        <form method="post" action="/ssl" class="ssl-panel ssl-form-panel">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="action" value="cert_upload">
          <div class="ssl-panel-head">Upload an SSL Certificate <a class="ssl-cancel" href="/ssl?tab=certificates">Cancel</a></div>
          <div class="ssl-form-grid">
            <label class="ssl-field ssl-field-full">
              <span>Description <small>(optional)</small></span>
              <input type="text" name="description" maxlength="255" placeholder="e.g. Wildcard certificate for example.com">
            </label>
            <label class="ssl-field ssl-field-full">
              <span>Certificate (PEM) <b>*</b></span>
              <textarea name="certificate" rows="7" required spellcheck="false" placeholder="-----BEGIN CERTIFICATE-----&#10;...&#10;-----END CERTIFICATE-----"></textarea>
            </label>
            <label class="ssl-field ssl-field-full">
              <span>Private Key (PEM) <b>*</b></span>
              <textarea name="private_key" rows="6" required spellcheck="false" placeholder="-----BEGIN PRIVATE KEY-----&#10;...&#10;-----END PRIVATE KEY-----"></textarea>
            </label>
            <label class="ssl-field ssl-field-full">
              <span>CA Bundle / Chain <small>(optional)</small></span>
              <textarea name="chain" rows="4" spellcheck="false" placeholder="-----BEGIN CERTIFICATE-----&#10;...&#10;-----END CERTIFICATE-----"></textarea>
            </label>
          </div>
          <div class="ssl-panel-foot">
            <button type="submit" class="ssl-btn ssl-btn-primary"><i data-lucide="upload"></i>Upload Certificate</button>
            <span class="ssl-foot-note">The certificate and private key must match. Encrypted private keys are not supported.</span>
          </div>
        </form>
      <?php elseif ($form === 'selfsigned'): ?>
        <form method="post" action="/ssl" class="ssl-panel ssl-form-panel">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="action" value="cert_selfsigned">
          <div class="ssl-panel-head">Generate a Self-Signed Certificate <a class="ssl-cancel" href="/ssl?tab=certificates">Cancel</a></div>
          <div class="ssl-form-grid">
            <label class="ssl-field">
              <span>Domains (one per line or comma separated) <b>*</b></span>
              <textarea name="domains" rows="3" required spellcheck="false" placeholder="example.com&#10;www.example.com"></textarea>
            </label>
            <label class="ssl-field">
              <span>Key Type</span>
              <select name="key_type">
                <?php foreach ($keyTypes as $kt => $kv): ?>
                  <option value="<?= $e($kt) ?>"<?= $kt === $settingsKey ? ' selected' : '' ?>><?= $e($kv['label']) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <label class="ssl-field">
              <span>Valid for (days)</span>
              <input type="number" name="days" value="365" min="1" max="3650">
            </label>
            <label class="ssl-field">
              <span>Description <small>(optional)</small></span>
              <input type="text" name="description" maxlength="255" placeholder="e.g. Local development certificate">
            </label>
          </div>
          <div class="ssl-panel-foot">
            <button type="submit" class="ssl-btn ssl-btn-primary"><i data-lucide="badge-check"></i>Generate Self-Signed Certificate</button>
            <span class="ssl-foot-note">The self-signed certificate is added to the certificate list; install it on a domain from the table below.</span>
          </div>
        </form>
      <?php endif; ?>

      <?php if ($editCert !== null): ?>
        <form method="post" action="/ssl" class="ssl-panel ssl-form-panel">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="action" value="cert_edit">
          <input type="hidden" name="id" value="<?= (int)$editCert['id'] ?>">
          <div class="ssl-panel-head">Edit Certificate Description <a class="ssl-cancel" href="/ssl?tab=certificates">Cancel</a></div>
          <div class="ssl-form-grid">
            <label class="ssl-field ssl-field-full">
              <span>Description</span>
              <input type="text" name="description" maxlength="255" required value="<?= $e((string)$editCert['description']) ?>">
            </label>
          </div>
          <div class="ssl-panel-foot">
            <button type="submit" class="ssl-btn ssl-btn-primary"><i data-lucide="save"></i>Save</button>
          </div>
        </form>
      <?php endif; ?>

      <?php if ($installCertId > 0 || $installDomainId > 0): ?>
        <form method="post" action="/ssl" class="ssl-panel ssl-form-panel">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="action" value="cert_install">
          <div class="ssl-panel-head">Install an SSL Certificate on a Domain <a class="ssl-cancel" href="/ssl?tab=certificates">Cancel</a></div>
          <div class="ssl-form-grid">
            <label class="ssl-field">
              <span>Certificate <b>*</b></span>
              <select name="cert_id" required>
                <option value="">Choose a certificate…</option>
                <?php foreach ($certs as $c): ?>
                  <option value="<?= (int)$c['id'] ?>"<?= (int)$c['id'] === $installCertId ? ' selected' : '' ?>>
                    <?= $e((string)$c['description'] . ' — ' . (string)$c['domains'] . ' (' . ($c['provider'] ?: $c['issuer']) . ')') ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </label>
            <label class="ssl-field">
              <span>Domain <b>*</b></span>
              <select name="domain_id" required>
                <option value="">Choose a domain…</option>
                <?php foreach ($allDomainsForSelect as $d): ?>
                  <option value="<?= (int)$d['id'] ?>"<?= (int)$d['id'] === $installDomainId ? ' selected' : '' ?>><?= $e((string)$d['name']) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
          </div>
          <div class="ssl-panel-foot">
            <button type="submit" class="ssl-btn ssl-btn-primary"><i data-lucide="download"></i>Install Certificate</button>
            <span class="ssl-foot-note">The certificate must include the selected domain (or a matching wildcard). The nginx vhost is rebuilt to serve HTTPS.</span>
          </div>
        </form>
      <?php endif; ?>

      <h3 class="ssl-h3">Certificates on Server</h3>
      <div class="ssl-table-wrap">
        <table class="ssl-table">
          <thead>
            <tr>
              <th>Domains</th>
              <th>Issuer</th>
              <th>Expiration (UTC)</th>
              <th>Key Type</th>
              <th>Description</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php if ($certs === []): ?>
              <tr><td colspan="6" class="ssl-empty">No certificates on the server yet. Upload a certificate or generate a self-signed certificate above.</td></tr>
            <?php endif; ?>
            <?php foreach ($certs as $c):
              $doms = $split((string)$c['domains']);
              $exp = $c['valid_to'] ?? null;
              $days = \Fpanel\Service\SslManager::daysLeft($exp);
              $expired = $exp !== null && $exp !== '' && strtotime((string)$exp . ' UTC') < time();
              $installedOn = $certInstalledOn[(int)$c['id']] ?? []; ?>
              <tr>
                <td class="ssl-cell-domains">
                  <?php if ($doms === []): ?><span class="ssl-muted">—</span><?php endif; ?>
                  <?php foreach ($doms as $dn): ?><div><?= $e($dn) ?></div><?php endforeach; ?>
                </td>
                <td><?= $e((string)($c['provider'] ?: ($c['issuer'] ?: '—'))) ?></td>
                <td>
                  <?= $e(\Fpanel\Service\SslManager::fmtDate($exp)) ?>
                  <?php if ($exp !== null && $exp !== '' && $days !== null): ?>
                    <span class="ssl-sub <?= $expired ? 'is-bad' : '' ?>"><?= $expired ? 'expired' : (int)$days . ' days left' ?></span>
                  <?php endif; ?>
                </td>
                <td><?= $e((string)($c['key_type'] ?: '—')) ?></td>
                <td>
                  <div><?= $e((string)($c['description'] ?: $c['name'])) ?></div>
                  <?php if ((string)$c['source'] === 'letsencrypt'): ?><span class="ssl-badge-le">AutoSSL</span><?php endif; ?>
                  <?php if ($installedOn !== []): ?><span class="ssl-sub">Installed on: <?= $e(implode(', ', $installedOn)) ?></span><?php endif; ?>
                </td>
                <td class="ssl-actions">
                  <a class="ssl-link" href="/ssl?tab=certificates&amp;edit=<?= (int)$c['id'] ?>"><i data-lucide="pencil"></i>Edit</a>
                  <form method="post" action="/ssl" class="ssl-inline"
                        data-confirm="Delete the certificate for <?= $e((string)$c['domains']) ?>? This removes it from the server." data-confirm-ok="Delete" data-confirm-danger="1">
                    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                    <input type="hidden" name="action" value="cert_delete">
                    <input type="hidden" name="id" value="<?= (int)$c['id'] ?>">
                    <button type="submit" class="ssl-link is-danger"><i data-lucide="trash-2"></i>Delete</button>
                  </form>
                  <a class="ssl-link" href="/ssl?tab=certificates&amp;install=<?= (int)$c['id'] ?>"><i data-lucide="circle-down"></i>Install</a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

    <?php /* ================================================================ KEYS */ ?>
    <?php elseif ($tab === 'keys'): ?>
      <h2 class="ssl-h2">Private Keys</h2>
      <p class="ssl-lead">Private keys are used to encrypt traffic between your website and its visitors. Generate a key here to use with a Certificate Signing Request (CSR) or a certificate. Keep private keys secret.</p>

      <h3 class="ssl-h3">Private Keys on Server</h3>
      <div class="ssl-table-wrap">
        <table class="ssl-table">
          <thead><tr><th>Description</th><th>Type</th><th>Created (UTC)</th><th>Actions</th></tr></thead>
          <tbody>
            <?php if ($keys === []): ?>
              <tr><td colspan="4" class="ssl-empty">No private keys on the server yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($keys as $k): ?>
              <tr>
                <td><?= $e((string)$k['description']) ?></td>
                <td><?= $e((string)$k['key_type']) ?></td>
                <td><?= $e(\Fpanel\Service\SslManager::fmtDate((string)$k['created_at'])) ?></td>
                <td class="ssl-actions">
                  <form method="post" action="/ssl" class="ssl-inline"
                        data-confirm="Delete private key &quot;<?= $e((string)$k['description']) ?>&quot;? This cannot be undone." data-confirm-ok="Delete" data-confirm-danger="1">
                    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                    <input type="hidden" name="action" value="key_delete">
                    <input type="hidden" name="id" value="<?= (int)$k['id'] ?>">
                    <button type="submit" class="ssl-link is-danger"><i data-lucide="trash-2"></i>Delete</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <h3 class="ssl-h3">Generate a New Key</h3>
      <form method="post" action="/ssl" class="ssl-panel ssl-form-panel">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <input type="hidden" name="action" value="key_generate">
        <div class="ssl-form-grid">
          <label class="ssl-field">
            <span>Key Type</span>
            <select name="key_type">
              <?php foreach ($keyTypes as $kt => $kv): ?>
                <option value="<?= $e($kt) ?>"<?= $kt === $settingsKey ? ' selected' : '' ?>><?= $e($kv['label']) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="ssl-field">
            <span>Description <small>(optional)</small></span>
            <input type="text" name="description" maxlength="255" placeholder="e.g. Key for store.example.com">
          </label>
        </div>
        <div class="ssl-panel-foot">
          <button type="submit" class="ssl-btn ssl-btn-primary"><i data-lucide="key-round"></i>Generate Key</button>
        </div>
      </form>

    <?php /* ============================================================ REQUESTS */ ?>
    <?php elseif ($tab === 'requests'): ?>
      <h2 class="ssl-h2">SSL Certificate Signing Request</h2>
      <p class="ssl-lead">If you obtain a certificate from a trusted SSL provider, you must complete the Certificate Signing Request form to provide the information needed to generate your SSL certificate.</p>

      <h3 class="ssl-h3">Certificate Signing Requests on Server</h3>
      <div class="ssl-table-wrap">
        <table class="ssl-table">
          <thead><tr><th>Domains</th><th>Created (UTC)</th><th>Description</th><th>Actions</th></tr></thead>
          <tbody>
            <?php if ($csrs === []): ?>
              <tr><td colspan="4" class="ssl-empty">No certificate signing requests on the server yet.</td></tr>
            <?php endif; ?>
            <?php foreach ($csrs as $r): ?>
              <tr>
                <td><?= $e((string)$r['domains']) ?></td>
                <td><?= $e(\Fpanel\Service\SslManager::fmtDate((string)$r['created_at'])) ?></td>
                <td><?= $e((string)$r['description']) ?></td>
                <td class="ssl-actions">
                  <a class="ssl-link" href="/ssl?tab=requests&amp;edit_csr=<?= (int)$r['id'] ?>"><i data-lucide="pencil"></i>Edit</a>
                  <form method="post" action="/ssl" class="ssl-inline"
                        data-confirm="Delete the CSR for <?= $e((string)$r['domains']) ?>?" data-confirm-ok="Delete" data-confirm-danger="1">
                    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                    <input type="hidden" name="action" value="csr_delete">
                    <input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
                    <button type="submit" class="ssl-link is-danger"><i data-lucide="trash-2"></i>Delete</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <h3 class="ssl-h3"><?= $editCsr !== null ? 'Edit Certificate Signing Request (CSR)' : 'Generate a New Certificate Signing Request (CSR)' ?></h3>
      <p class="ssl-lead">Use this form to generate a new certificate signing request for your domain. Your SSL certificate authority (CA) will ask for a certificate signing request to complete the certificate purchase. Your CA may require specific information in the form below.</p>
      <form method="post" action="/ssl" class="ssl-panel ssl-form-panel">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <input type="hidden" name="action" value="<?= $editCsr !== null ? 'csr_update' : 'csr_generate' ?>">
        <?php if ($editCsr !== null): ?><input type="hidden" name="id" value="<?= (int)$editCsr['id'] ?>"><?php endif; ?>
        <div class="ssl-form-grid">
          <label class="ssl-field ssl-field-full">
            <span>Key <b>*</b></span>
            <select name="key_choice">
              <?php if ($editCsr !== null && !empty($editCsr['key_path'])): ?>
                <option value="keep" selected>Keep the current private key</option>
              <?php endif; ?>
              <?php foreach (['rsa-2048', 'ecdsa-p384', 'ecdsa-p256', 'rsa-4096'] as $kt):
                $selectedNew = $editCsr === null && $resolvedKey($settingsKey) === $kt; ?>
                <option value="new:<?= $e($kt) ?>"<?= $selectedNew ? ' selected' : '' ?>>Generate a new “<?= $e($keyLabel($kt)) ?>” key.</option>
              <?php endforeach; ?>
              <?php if ($keys !== []): ?>
                <optgroup label="Use an existing private key">
                  <?php foreach ($keys as $k): ?>
                    <option value="use:<?= (int)$k['id'] ?>"><?= $e((string)$k['description'] . ' (' . (string)$k['key_type'] . ')') ?></option>
                  <?php endforeach; ?>
                </optgroup>
              <?php endif; ?>
            </select>
          </label>
          <label class="ssl-field ssl-field-full">
            <span>Domains <b>*</b></span>
            <textarea name="domains" rows="3" required spellcheck="false" placeholder="example.com&#10;www.example.com"><?= $e((string)($editCsr['domains'] ?? '')) ?></textarea>
          </label>
          <label class="ssl-field ssl-field-full">
            <span>Description <small>(optional, defaults to the primary domain)</small></span>
            <input type="text" name="description" maxlength="255" value="<?= $e((string)($editCsr['description'] ?? '')) ?>" placeholder="e.g. store.example.com">
          </label>
        </div>
        <div class="ssl-panel-foot">
          <button type="submit" class="ssl-btn ssl-btn-primary"><i data-lucide="file-plus"></i><?= $editCsr !== null ? 'Save CSR' : 'Generate CSR' ?></button>
          <?php if ($editCsr !== null): ?><a class="ssl-cancel" href="/ssl?tab=requests">Cancel</a><?php endif; ?>
        </div>
      </form>

    <?php /* ======================================================== INSTALLATION */ ?>
    <?php elseif ($tab === 'installation'): ?>
      <h2 class="ssl-h2">Manage SSL Hosts</h2>
      <p class="ssl-lead">This interface lets you configure SSL for your domains.</p>
      <p class="ssl-lead">An SSL certificate can secure one or more domains; to create an SSL host for a domain, you must have a certificate that secures that domain. Each SSL certificate has a matching key file that must also be present to install the certificate. SSL certificates for production use usually also require a CA bundle, which this page will automatically try to obtain from the server; in the event that the server cannot find the required CA bundle, you will need to paste it here.</p>

      <div class="ssl-info ssl-info-blue">
        <p>You may only create SSL hosts for domains that are currently attached to your account. Before you install an SSL certificate for a domain that is not listed below, you must go to the <a class="ssl-link" href="/domains">Domains</a> page and attach the domain to your account.</p>
      </div>
      <div class="ssl-info ssl-info-blue">
        <p>To give website clients the best experience, ensure that each SSL website’s certificate matches every domain on the website.</p>
        <p>When you install a valid certificate onto a website, the system also configures email, calendar, web disk, and panel-related services to use that certificate for all of the website’s domains that match the certificate. Requests to these services from SNI-enabled clients via the matching domains will receive the installed certificate.</p>
        <p>For more information, read our <a class="ssl-link" href="/documentation">SSL Installation Workflow</a> documentation.</p>
      </div>

      <?php if ($detailsHost !== null): ?>
        <div class="ssl-panel ssl-details-panel">
          <div class="ssl-panel-head">Certificate Details — <?= $e((string)$detailsHost['name']) ?> <a class="ssl-cancel" href="/ssl?tab=installation">Close</a></div>
          <dl class="ssl-details">
            <dt>Domains</dt><dd><?= $e((string)($detailsHost['cert_domains'] ?: $detailsHost['name'])) ?></dd>
            <dt>Issued By</dt><dd><?= $e((string)($detailsHost['provider'] ?: ($detailsHost['issuer'] ?? '—'))) ?></dd>
            <dt>Valid From</dt><dd><?= $e($fmtLong($detailsHost['valid_from'] ?? null)) ?></dd>
            <dt>Valid To</dt><dd><?= $e($fmtLong($detailsHost['valid_to'] ?? null)) ?> <?php if (!empty($detailsHost['expired'])): ?><span class="ssl-sub is-bad">expired</span><?php endif; ?></dd>
            <dt>Key Type</dt><dd><?= $e((string)($detailsHost['key_type'] ?: '—')) ?></dd>
            <dt>Serial Number</dt><dd class="ssl-mono"><?= $e((string)($detailsHost['serial'] ?: '—')) ?></dd>
            <dt>Source</dt><dd><?= $e((string)($detailsHost['source'] ?: '—')) ?><?= !empty($detailsHost['auto_renew']) ? ' (auto-renewed by certbot)' : '' ?></dd>
            <dt>Installed On</dt><dd><?= $e($fmtLong($detailsHost['installed_at'] ?? null)) ?></dd>
            <dt>Document Root</dt><dd class="ssl-mono"><?= $e((string)($detailsHost['docroot'] ?? '')) ?></dd>
            <dt>Certificate File</dt><dd class="ssl-mono ssl-break"><?= $e((string)($detailsHost['install_cert_path'] ?? '')) ?></dd>
          </dl>
        </div>
      <?php endif; ?>

      <h3 class="ssl-h3">Manage Installed SSL Websites</h3>
      <div class="ssl-table-wrap">
        <table class="ssl-table ssl-hosts-table">
          <thead><tr><th>FQDNs</th><th>Certificate Expiration</th><th>Document Root</th><th>Actions</th></tr></thead>
          <tbody>
            <?php if ($hosts === []): ?>
              <tr><td colspan="4" class="ssl-empty">No SSL websites are installed yet. Issue a certificate in the <a class="ssl-link" href="/ssl?tab=wizard">Wizard</a> or install one from <a class="ssl-link" href="/ssl?tab=certificates">Certificates</a>.</td></tr>
            <?php endif; ?>
            <?php foreach ($hosts as $h):
              $domName = (string)$h['name'];
              $certDomains = (string)($h['cert_domains'] ?? '');
              $fqdns = [$domName];
              $www = 'www.' . strtolower($domName);
              if (strpos(strtolower($domName), 'www.') !== 0 && \Fpanel\Service\SslManager::certCovers($certDomains, $www) && !in_array($www, $fqdns, true)) {
                  $fqdns[] = $www;
              }
              foreach (($h['aliases'] ?? []) as $al) {
                  $an = (string)$al['name'];
                  if (!in_array($an, $fqdns, true)) {
                      $fqdns[] = $an;
                  }
              }
              $exp = $h['valid_to'] ?? null;
              $days = $h['days_left'] ?? null;
              $expired = !empty($h['expired']); ?>
              <tr>
                <td class="ssl-cell-domains">
                  <?php foreach ($fqdns as $i => $fq):
                    $covered = \Fpanel\Service\SslManager::certCovers($certDomains, (string)$fq); ?>
                    <div class="ssl-fqdn <?= $i === 0 ? 'is-primary' : '' ?>">
                      <i data-lucide="<?= $covered ? 'lock' : 'lock-open' ?>" class="ssl-fqdn-lock <?= $covered ? 'is-ok' : 'is-bad' ?>"></i>
                      <span><?= $e((string)$fq) ?></span>
                    </div>
                  <?php endforeach; ?>
                </td>
                <td>
                  <?= $e(\Fpanel\Service\SslManager::fmtDate($exp)) ?>
                  <?php if ($exp !== null && $exp !== '' && $days !== null): ?>
                    <span class="ssl-sub <?= $expired ? 'is-bad' : '' ?>"><?= $expired ? 'expired' : (int)$days . ' days left' ?></span>
                  <?php endif; ?>
                </td>
                <td class="ssl-docroot"><i data-lucide="house"></i><span class="ssl-break"><?= $e((string)$h['docroot']) ?></span></td>
                <td class="ssl-actions ssl-actions-col">
                  <form method="post" action="/ssl" class="ssl-inline"
                        data-confirm="Uninstall the SSL host for <?= $e($domName) ?>? The domain will serve over HTTP only. The certificate stays on the server." data-confirm-ok="Uninstall" data-confirm-danger="1">
                    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                    <input type="hidden" name="action" value="host_uninstall">
                    <input type="hidden" name="domain_id" value="<?= (int)$h['domain_id'] ?>">
                    <button type="submit" class="ssl-link">Uninstall</button>
                  </form>
                  <?php if (!empty($h['cert_id'])): ?>
                    <a class="ssl-link" href="/ssl?tab=certificates&amp;install=<?= (int)$h['cert_id'] ?>&amp;domain=<?= (int)$h['domain_id'] ?>">Update Certificate</a>
                    <a class="ssl-link" href="/ssl?tab=installation&amp;details=<?= (int)$h['domain_id'] ?>">Certificate Details</a>
                    <a class="ssl-link" href="/ssl?tab=certificates&amp;install=<?= (int)$h['cert_id'] ?>">Use Certificate for New Site</a>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

    <?php /* ============================================================ SETTINGS */ ?>
    <?php elseif ($tab === 'settings'): ?>
      <div class="ssl-settings-card">
        <div class="ssl-settings-head">
          <span>DEFAULT SSL/TLS KEY TYPE</span>
          <span class="ssl-help">Show Help Text <i data-lucide="circle-help"></i></span>
        </div>
        <form method="post" action="/ssl">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <input type="hidden" name="action" value="settings_save">
          <div class="ssl-settings-body">
            <p class="ssl-lead">The default key type for SSL/TLS certificates and CSRs.</p>
            <?php foreach ($keyTypes as $kt => $kv):
              $isCurrent = $settingsKey === $kt; ?>
              <label class="ssl-radio-row">
                <input type="radio" name="default_key_type" value="<?= $e($kt) ?>"<?= $isCurrent ? ' checked' : '' ?>>
                <span class="ssl-radio-text">
                  <span class="ssl-radio-label">
                    <?= $e((string)$kv['label']) ?>
                    <?php if ($kt === 'system'): ?><span class="ssl-pill is-green">Recommended</span><?php endif; ?>
                    <?php if ($isCurrent): ?><span class="ssl-pill is-blue">Current</span><?php endif; ?>
                  </span>
                  <?php if ($kt === 'system'): ?>
                    <span class="ssl-radio-sub">Current value: <?= $e($keyLabel($settingsKey)) ?></span>
                  <?php endif; ?>
                </span>
              </label>
            <?php endforeach; ?>
          </div>
          <div class="ssl-settings-foot">
            <button type="submit" class="ssl-btn ssl-btn-primary"><i data-lucide="save"></i>Save</button>
          </div>
        </form>
      </div>
    <?php endif; ?>
  </div>
</main>
<script src="/assets/js/ssl.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
