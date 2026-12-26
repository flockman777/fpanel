<?php
/**
 * WordPress Installer / Progress / Success / Remote Import (Softaculous-style).
 *
 * @var string $stage form|progress|done|remote
 * @var string $tab, string $mode quick|custom
 * @var array $domains, $versions, $catalog, $extraSets, $languages, $templates, $defaults
 * @var array $me, $job
 * @var string $latest, $csrf
 * @var string|null $error, $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$stage = (string)($stage ?? 'form');
$tab = (string)($tab ?? 'install');
$mode = (string)($mode ?? 'quick');
$domains = (array)($domains ?? []);
$versions = (array)($versions ?? []);
$latest = (string)($latest ?? ($versions[0] ?? ''));
$catalog = (array)($catalog ?? []);
$extraSets = (array)($extraSets ?? []);
$languages = (array)($languages ?? []);
$templates = (array)($templates ?? []);
$defaults = (array)($defaults ?? []);
$job = (array)($job ?? []);
$bodyClass = '';
$d = static function (string $k, mixed $def = '') use ($defaults): mixed { return $defaults[$k] ?? $def; };
$selProto = (string)$d('protocol', 'https');
$selDomain = (string)$d('domain', '');
$defDomain = $selDomain !== '' ? $selDomain : (string)($domains[0]['name'] ?? '');
$defInDir = (string)$d('in_dir', 'wp');
$previewUrl = $selProto . '://' . $defDomain . ($defInDir !== '' ? '/' . trim($defInDir, '/') : '');
$jobUrl = (string)($job['url'] ?? '');
$jobAdmin = (string)($job['admin_url'] ?? ($jobUrl !== '' ? rtrim($jobUrl, '/') . '/wp-admin/' : ''));
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="wps-embed wps-wrap">
    <div class="wps-welcome">Welcome <?= $e((string)($me['username'] ?? '')) ?></div>
    <?php
    $wpsTab = $stage === 'remote' ? 'import' : $tab;
    $wpsMode = $mode;
    require __DIR__ . '/partials/wp-wphead.php';
    ?>
    <?php if (($error ?? '') !== ''): ?><div class="wps-alert is-error"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="wps-alert is-ok"><?= $e($ok) ?></div><?php endif; ?>

    <?php if ($stage === 'form' && $tab !== 'install'): ?>
      <div class="wps-card wps-info-tabs">
        <?php if ($tab === 'overview'): ?>
          <h2>WordPress <?= $e($latest) ?> — Overview</h2>
          <p>WordPress is the most popular open-source publishing platform. FPanel installs a fresh copy of WordPress <?= $e($latest) ?> from wordpress.org, creates a dedicated MariaDB database and user, writes <code>wp-config.php</code> with fresh salts, and enables the nginx page cache for the domain.</p>
          <p><b>Requirements:</b> a PHP domain with a writable document root, MariaDB running, and PHP 8.x. HTTPS needs an installed SSL certificate.</p>
          <ul>
            <li>Install in the domain root or in a subdirectory (for example <code>/wp</code>).</li>
            <li>Optional site settings, language pack, multisite, WP-Cron control and debug mode.</li>
            <li>Optional real plugins from wordpress.org, including FPanel W3TC with a preconfigured unix-socket cache.</li>
            <li>Manage plugins, themes, users, backups, cloning and security from WordPress Management.</li>
          </ul>
        <?php elseif ($tab === 'features'): ?>
          <h2>Features</h2>
          <ul>
            <li>One-click background install with live step-by-step progress.</li>
            <li>Subdirectory installs with nginx front-controller routing.</li>
            <li>Choose protocol (http/https), WordPress version, site title, description and language.</li>
            <li>Optional plugins: Limit Login Attempts, MCP Adapter, Classic Editor, WP Mail SMTP, Elementor and more.</li>
            <li>FPanel W3TC: W3 Total Cache installed and preconfigured for page cache, browser cache and object cache over your account's Valkey unix socket.</li>
            <li>Management: plugins/themes/users modals, auto-updates, visibility, cron, debug mode, backups, restore, clone and security scan.</li>
          </ul>
        <?php elseif ($tab === 'screenshots'): ?>
          <h2>Screenshots</h2>
          <p>WordPress ships with block themes such as Twenty Twenty-Five. See live demos and screenshots at <a href="https://wordpress.org/showcase/" target="_blank" rel="noopener">wordpress.org/showcase</a>.</p>
        <?php elseif ($tab === 'demo'): ?>
          <h2>Demo</h2>
          <p>Try WordPress without installing: <a href="https://wordpress.org/playground/" target="_blank" rel="noopener">WordPress Playground</a>. When you are ready, go back to <a href="/wordpress/install">Install</a>.</p>
        <?php elseif ($tab === 'ratings'): ?>
          <h2>Ratings</h2>
          <p>WordPress is rated 4.5 out of 5 stars based on thousands of reviews on <a href="https://wordpress.org/" target="_blank" rel="noopener">wordpress.org</a>.</p>
        <?php elseif ($tab === 'reviews'): ?>
          <h2>Reviews</h2>
          <p>Read community reviews and support topics at <a href="https://wordpress.org/support/forum/5/" target="_blank" rel="noopener">wordpress.org/support</a>.</p>
        <?php else: ?>
          <h2>Import</h2>
          <p>Already have a backup archive from another FPanel WordPress installation? Use <a href="/wordpress/remote-import">Remote Import</a> to download it from a public URL and restore it into one of your domains.</p>
        <?php endif; ?>
        <p style="margin-top:18px"><a class="wps-btn wps-btn-primary" href="/wordpress/install">Go to Install</a></p>
      </div>

    <?php elseif ($stage === 'progress'): ?>
      <?php
      $jState = (string)($job['state'] ?? 'running');
      $jStep  = (string)($job['step'] ?? 'waiting');
      $jPct   = isset($job['percent']) ? (int)$job['percent'] : \Fpanel\Service\Wp::percentFor($jStep);
      $jPct   = max(0, min(100, $jPct));
      ?>
      <div class="wps-progress-wrap">
        <div class="wps-progress-card" data-wps-progress data-job="<?= (int)($job['job'] ?? 0) ?>" data-domain="<?= $e((string)($job['domain'] ?? '')) ?>" data-started="<?= (int)(isset($job['started']) ? strtotime((string)$job['started'] . ' UTC') : time()) ?>">
          <div class="wps-progress-top">
            <div class="wps-progress-step"><span class="wps-spinner"></span><span data-wps-step-label><?= $e(\Fpanel\Service\Wp::friendlyStep($jStep)) ?></span></div>
            <div class="wps-progress-pct" data-wps-pct><?= $jPct ?> %</div>
          </div>
          <div class="wps-progress-bar"><span data-wps-bar style="width:<?= $jPct ?>%"></span></div>
          <div class="wps-progress-time" data-wps-time>0:00</div>
          <ul class="wps-steps" data-wps-steps></ul>
        </div>
        <p class="wps-progress-note" data-wps-progress-note>NOTE: This may take 3-4 minutes. Please do not leave this page until the progress bar reaches 100%.</p>
      </div>

    <?php elseif ($stage === 'done'): ?>
      <div class="wps-success">
        <h2>Congratulations, the software was installed successfully</h2>
        <p>WordPress has been successfully installed at :<br>
          <a href="<?= $e($jobUrl) ?>" target="_blank" rel="noopener"><?= $e($jobUrl) ?></a></p>
        <p>Administrative URL : <a href="<?= $e($jobAdmin) ?>" target="_blank" rel="noopener"><?= $e($jobAdmin) ?></a></p>
        <p>We hope the installation process was easy.</p>
        <?php if (!empty($job['warnings'])): ?>
          <div class="wps-alert is-error" style="margin-top:14px">Some optional steps reported warnings:
<?= $e(implode("\n", array_map('strval', (array)$job['warnings']))) ?></div>
        <?php endif; ?>
        <div class="wps-note-box">
          <b>NOTE:</b> This is the FPanel WordPress installer. It installs WordPress from wordpress.org and configures the domain's nginx cache. For support with a plugin or theme, contact the plugin/theme vendor or the WordPress community.
          <br><br>Regards,<br>FPanel WordPress Installer
        </div>
        <div class="wps-success-btns">
          <a class="wps-btn wps-btn-outline" href="/wordpress">Return to WordPress Management</a>
          <a class="wps-btn wps-btn-outline" href="/wordpress/install">Return to Overview</a>
        </div>
      </div>

    <?php elseif ($stage === 'remote'): ?>
      <div class="wps-card wps-card-pad" style="max-width:680px;margin:0 auto">
        <h2 class="wps-sec-title">Remote Import</h2>
        <p style="font-size:13px;color:#3d4b58;line-height:1.65;margin-top:0">Download an FPanel WordPress backup archive (<code>.tar.gz</code> containing files + <code>database.sql</code> + <code>manifest.json</code>) from a public URL and restore it into one of your domains. URLs pointing to private/local networks are refused.</p>
        <form method="post" action="/wordpress/remote-import" style="margin-top:14px">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <div class="wps-field" style="margin-bottom:12px">
            <label class="wps-label" for="wps-remote-url">Backup archive URL</label>
            <div class="wps-sub">Public http(s) URL to the .tar.gz archive</div>
            <input id="wps-remote-url" name="url" type="url" required class="wps-input is-mono" placeholder="https://example.com/backup.tar.gz">
          </div>
          <div class="wps-two" style="gap:14px">
            <div class="wps-field">
              <label class="wps-label" for="wps-remote-domain">Target domain</label>
              <select id="wps-remote-domain" name="domain" class="wps-select" required>
                <?php foreach ($domains as $dom): ?><option value="<?= $e((string)$dom['name']) ?>"><?= $e((string)$dom['name']) ?></option><?php endforeach; ?>
              </select>
            </div>
            <div class="wps-field">
              <label class="wps-label" for="wps-remote-dir">In directory (optional)</label>
              <input id="wps-remote-dir" name="in_dir" class="wps-input" placeholder="e.g. wp or leave empty">
            </div>
          </div>
          <div style="display:flex;gap:8px;align-items:center;margin-top:12px">
            <button class="wps-btn wps-btn-primary"><i data-lucide="cloud-upload"></i>Import Backup</button>
            <a class="wps-btn wps-btn-plain" href="/wordpress">Back to WordPress Management</a>
          </div>
        </form>
      </div>

    <?php else: ?>
      <form method="post" action="/wordpress/install" id="wps-install-form">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">

        <section class="wps-card">
          <div class="wps-card-pad">
            <div class="wps-head-row">
              <h2 class="wps-sec-title" style="margin-bottom:0">Software Setup</h2>
              <button type="submit" class="wps-btn wps-btn-primary"><?= $mode === 'custom' ? 'Custom Install' : 'Quick Install' ?></button>
            </div>
            <div class="wps-setup-grid">
              <div>
                <label class="wps-label" for="wps-domain-select">Choose Installation URL</label>
                <div class="wps-sub">Please choose the URL to install the software</div>
                <?php if ($mode === 'quick'): ?>
                  <div class="wps-url-row">
                    <select name="protocol" class="wps-select" data-wps-proto aria-label="Protocol">
                      <option value="https://" <?= $selProto === 'https' ? 'selected' : '' ?>>https://</option>
                      <option value="http://" <?= $selProto === 'http' ? 'selected' : '' ?>>http://</option>
                    </select>
                    <select id="wps-domain-select" name="domain" class="wps-select" data-wps-domain required>
                      <?php foreach ($domains as $dom): ?>
                        <option value="<?= $e((string)$dom['name']) ?>" data-ssl="<?= !empty($dom['ssl_live']) ? '1' : '0' ?>" <?= (string)$dom['name'] === $defDomain ? 'selected' : '' ?>><?= $e((string)$dom['name']) ?></option>
                      <?php endforeach; ?>
                    </select>
                    <input name="in_dir" class="wps-input" data-wps-indir value="<?= $e($defInDir) ?>" placeholder="wp" aria-label="In directory">
                  </div>
                  <div class="wps-url-hints">
                    <span>Choose Protocol <span class="wps-info" title="https:// requires an installed SSL certificate">i</span></span>
                    <span>Choose Domain <span class="wps-info" title="Only PHP domains can run WordPress">i</span></span>
                    <span>In Directory <span class="wps-info" title="Leave empty to install in the domain document root">i</span></span>
                  </div>
                <?php else: ?>
                  <div class="wps-url-row is-custom">
                    <select name="domain" class="wps-select" data-wps-domain required>
                      <?php foreach ($domains as $dom): ?>
                        <option value="<?= $e((string)$dom['name']) ?>" data-ssl="<?= !empty($dom['ssl_live']) ? '1' : '0' ?>" <?= (string)$dom['name'] === $defDomain ? 'selected' : '' ?>><?= $e((string)$dom['name']) ?></option>
                      <?php endforeach; ?>
                    </select>
                    <input name="in_dir" class="wps-input" data-wps-indir value="<?= $e($defInDir) ?>" placeholder="wp" aria-label="In directory">
                  </div>
                  <div class="wps-url-hints is-custom">
                    <span>Choose Domain <span class="wps-info" title="Only PHP domains can run WordPress">i</span></span>
                    <span>In Directory <span class="wps-info" title="Leave empty to install in the domain document root">i</span></span>
                  </div>
                  <input type="hidden" name="protocol" value="<?= $selProto === 'https' ? 'https://' : 'http://' ?>" data-wps-proto-value>
                <?php endif; ?>
                <div class="wps-url-preview">Your installation URL : <span data-wps-url-preview data-default-proto="<?= $e($selProto . '://') ?>" data-domain="<?= $e($defDomain) ?>"><?= $e($previewUrl) ?></span></div>
              </div>
              <div>
                <label class="wps-label" for="wps-version">Choose the version you want to install</label>
                <div class="wps-sub">Please select the version to install.</div>
                <select id="wps-version" name="version" class="wps-select">
                  <?php foreach ($versions as $v): ?>
                    <option value="<?= $e((string)$v) ?>" <?= (string)$v === (string)$d('version', $latest) ? 'selected' : '' ?>><?= $e((string)$v) ?></option>
                  <?php endforeach; ?>
                </select>
              </div>
            </div>
          </div>
        </section>

        <?php if ($mode === 'quick'): ?>
        <div class="wps-two">
          <section class="wps-card">
            <div class="wps-card-pad">
              <h2 class="wps-sec-title">Site Settings</h2>
              <div class="wps-field">
                <label class="wps-label" for="wps-title">Site Name</label>
                <input id="wps-title" name="title" class="wps-input" maxlength="120" value="<?= $e((string)$d('site_title', 'My Blog')) ?>">
              </div>
              <div class="wps-field">
                <label class="wps-label" for="wps-desc">Site Description</label>
                <input id="wps-desc" name="desc" class="wps-input" maxlength="300" value="<?= $e((string)$d('site_desc', 'My WordPress Blog')) ?>">
              </div>
              <label class="wps-check-line"><input type="checkbox" name="multisite" value="1"> Enable Multisite (WPMU) <span class="wps-info" title="Converts the install to a WordPress Multisite network (attempted after install; reported as a warning if it fails)">i</span></label>
              <label class="wps-check-line"><input type="checkbox" name="disable_cron" value="1"> Disable WordPress Cron <span class="wps-info" title="Defines DISABLE_WP_CRON true in wp-config.php so system cron can run wp-cron.php">i</span></label>
            </div>
          </section>
          <section class="wps-card">
            <div class="wps-card-pad">
              <h2 class="wps-sec-title">Admin Account</h2>
              <div class="wps-field">
                <label class="wps-label" for="wps-admin-user">Admin Username</label>
                <input id="wps-admin-user" name="admin_user" class="wps-input" required maxlength="60" autocomplete="off" value="<?= $e((string)$d('admin_user', '')) ?>">
              </div>
              <div class="wps-field">
                <label class="wps-label" for="wps-admin-pass">Admin Password</label>
                <div class="wps-pw-group">
                  <div class="wps-pw-wrap">
                    <input id="wps-admin-pass" name="admin_password" type="password" required minlength="8" maxlength="72" autocomplete="new-password" class="wps-input" data-wps-pw value="">
                    <div class="wps-pw-actions">
                      <button type="button" class="wps-pw-toggle" data-wps-pw-toggle>Hide</button>
                      <button type="button" class="wps-pw-key" data-wps-pw-gen title="Generate a strong password"><i data-lucide="key-round"></i></button>
                    </div>
                  </div>
                  <div class="wps-pw-meter" data-wps-pw-meter><span></span></div>
                  <div class="wps-pw-text" data-wps-pw-text>Bad (0/100)</div>
                </div>
              </div>
              <div class="wps-field" style="margin-bottom:0">
                <label class="wps-label" for="wps-admin-email">Admin Email</label>
                <input id="wps-admin-email" name="admin_email" type="email" required maxlength="120" class="wps-input" value="<?= $e((string)$d('admin_email', '')) ?>">
              </div>
            </div>
          </section>
        </div>

        <section class="wps-card">
          <div class="wps-card-pad">
            <div class="wps-plugins-head">
              <h2 class="wps-sec-title">Select Plugins</h2>
              <a class="wps-btn wps-btn-primary" href="/wordpress?modal=sets&amp;next=<?= rawurlencode('/wordpress/install?mode=quick') ?>">Manage Plugin Sets</a>
            </div>
            <p class="wps-plugins-note">Choose real wordpress.org plugins to install and activate automatically.</p>
            <div class="wps-plugin-grid">
              <?php foreach ($catalog as $key => $p):
                $checked = !empty($defaults['plugins'][$key]);
              ?>
                <label class="wps-ptile<?= $checked ? ' is-checked' : '' ?>">
                  <input type="checkbox" name="plugins[]" value="<?= $e($key) ?>" <?= $checked ? 'checked' : '' ?>>
                  <span class="wps-ptile-icon" style="background:<?= $e((string)$p['color']) ?>"><i data-lucide="<?= $e((string)$p['icon']) ?>"></i></span>
                  <span style="min-width:0">
                    <span class="wps-ptile-name" style="display:block"><?= $e((string)$p['name']) ?></span>
                    <span class="wps-ptile-vendor" style="display:block"><?= $e((string)$p['vendor']) ?></span>
                  </span>
                  <span class="wps-ptile-check"><i data-lucide="check"></i></span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>
        </section>
        <?php endif; ?>

        <?php if ($mode === 'custom'): ?>
        <div class="wps-two">
          <section class="wps-card">
            <div class="wps-card-pad">
              <h2 class="wps-sec-title">Admin Account</h2>
              <div class="wps-field">
                <label class="wps-label" for="wps-admin-user2">Admin Username</label>
                <input id="wps-admin-user2" name="admin_user" class="wps-input" required maxlength="60" autocomplete="off" value="<?= $e((string)$d('admin_user', '')) ?>">
              </div>
              <div class="wps-field">
                <label class="wps-label" for="wps-admin-pass2">Admin Password</label>
                <div class="wps-pw-group">
                  <div class="wps-pw-wrap">
                    <input id="wps-admin-pass2" name="admin_password" type="password" required minlength="8" maxlength="72" autocomplete="new-password" class="wps-input" data-wps-pw value="">
                    <div class="wps-pw-actions">
                      <button type="button" class="wps-pw-toggle" data-wps-pw-toggle>Hide</button>
                      <button type="button" class="wps-pw-key" data-wps-pw-gen title="Generate a strong password"><i data-lucide="key-round"></i></button>
                    </div>
                  </div>
                  <div class="wps-pw-meter" data-wps-pw-meter><span></span></div>
                  <div class="wps-pw-text" data-wps-pw-text>Bad (0/100)</div>
                </div>
              </div>
              <div class="wps-field" style="margin-bottom:0">
                <label class="wps-label" for="wps-admin-email2">Admin Email</label>
                <input id="wps-admin-email2" name="admin_email" type="email" required maxlength="120" class="wps-input" value="<?= $e((string)$d('admin_email', '')) ?>">
              </div>
            </div>
          </section>
          <section class="wps-card">
            <div class="wps-card-pad">
              <h2 class="wps-sec-title">Extended Settings</h2>
              <label class="wps-label">Select plugins/themes sets</label>
              <?php foreach ($extraSets as $key => $set): $checked = !empty($defaults['sets'][$key]); ?>
                <label class="wps-check-line" style="margin-bottom:10px">
                  <input type="checkbox" name="sets[]" value="<?= $e($key) ?>" <?= $checked ? 'checked' : '' ?>>
                  <span><b style="font-weight:600"><?= $e((string)$set['label']) ?></b> <span class="wps-info" title="<?= $e((string)$set['desc']) ?>">i</span></span>
                </label>
              <?php endforeach; ?>
              <?php if (!empty($templates)): ?>
                <div class="wps-field">
                  <label class="wps-label" for="wps-language-2">Select Language</label>
                  <select id="wps-language-2" name="language" class="wps-select">
                    <?php foreach ($languages as $code => $lang): ?>
                      <option value="<?= $e($code) ?>" <?= (string)$d('language', 'en_US') === (string)$code ? 'selected' : '' ?>><?= $e($lang) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
              <?php else: ?>
                <div class="wps-field" style="margin-bottom:0">
                  <label class="wps-label" for="wps-language-2">Select Language</label>
                  <select id="wps-language-2" name="language" class="wps-select">
                    <?php foreach ($languages as $code => $lang): ?>
                      <option value="<?= $e($code) ?>" <?= (string)$d('language', 'en_US') === (string)$code ? 'selected' : '' ?>><?= $e($lang) ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
              <?php endif; ?>
            </div>
          </section>
        </div>
        <?php else: ?>
        <section class="wps-card wps-ext-card">
          <div class="wps-card-pad">
            <h2 class="wps-sec-title">Extended Settings</h2>
            <label class="wps-label">Select plugins/themes sets</label>
            <div style="display:flex;gap:26px;flex-wrap:wrap;margin-bottom:12px">
              <?php foreach ($extraSets as $key => $set): $checked = !empty($defaults['sets'][$key]); ?>
                <label class="wps-check-line" style="margin-bottom:0">
                  <input type="checkbox" name="sets[]" value="<?= $e($key) ?>" <?= $checked ? 'checked' : '' ?>>
                  <span><?= $e((string)$set['label']) ?> <span class="wps-info" title="<?= $e((string)$set['desc']) ?>">i</span></span>
                </label>
              <?php endforeach; ?>
            </div>
            <div class="wps-field" style="margin-bottom:0">
              <label class="wps-label" for="wps-language">Select Language</label>
              <select id="wps-language" name="language" class="wps-select">
                <?php foreach ($languages as $code => $lang): ?>
                  <option value="<?= $e($code) ?>" <?= (string)$d('language', 'en_US') === (string)$code ? 'selected' : '' ?>><?= $e($lang) ?></option>
                <?php endforeach; ?>
              </select>
            </div>
          </div>
        </section>
        <?php endif; ?>

        <details class="wps-advanced">
          <summary>Advanced Options</summary>
          <div class="wps-advanced-body">
            <div class="wps-two" style="gap:18px">
              <div>
                <label class="wps-label" for="wps-auto-core">Auto Upgrade WordPress Core</label>
                <select id="wps-auto-core" name="auto_core" class="wps-select">
                  <option value="minor" selected>Upgrade to Minor versions only</option>
                  <option value="major">Upgrade to Major versions</option>
                  <option value="disabled">Disabled</option>
                </select>
              </div>
              <div>
                <label class="wps-label">WordPress settings</label>
                <label class="wps-check-line"><input type="checkbox" name="debug_mode" value="1"> Enable Debug Mode (WP_DEBUG)</label>
                <?php if (!empty($templates)): ?>
                  <div class="wps-hint" style="margin-top:6px">Load a saved template:
                    <?php foreach ($templates as $tplRow): ?>
                      <a href="/wordpress/install?template=<?= (int)$tplRow['id'] ?><?= $mode === 'custom' ? '&amp;mode=custom' : '' ?>" style="color:#0a86c8;margin-left:6px"><?= $e((string)$tplRow['name']) ?></a>
                    <?php endforeach; ?>
                  </div>
                <?php endif; ?>
              </div>
            </div>
          </div>
        </details>

        <div class="wps-submit-row">
          <button type="submit" class="wps-btn wps-btn-primary" id="wp-install-submit" style="min-width:112px">Install</button>
        </div>
        <div class="wps-email-row">
          <label for="wps-email-to">Email installation details to :</label>
          <input id="wps-email-to" name="email_to" type="email" class="wps-input" placeholder="">
        </div>
      </form>
    <?php endif; ?>
    <?php require __DIR__ . '/partials/wp-footer.php'; ?>
  </div>
</main>
<script src="/assets/js/wp-suite.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
