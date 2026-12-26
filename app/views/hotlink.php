<?php
/**
 * Security › Hotlink Protection.
 *
 * @var array  $me, string $csrf
 * @var array  $domains
 * @var array  $current  selected domain row
 * @var array  $cfg      Hotlink::forDomain()
 * @var bool   $enabled
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$domains = (array)($domains ?? []);
$current = $current ?? null;
$cfg = (array)($cfg ?? []);
$enabled = !empty($enabled);
$currentId = $current !== null ? (int)$current['id'] : 0;
$urlsVal = (string)($cfg['urls'] ?? '');
if (trim($urlsVal) === '' && $domains !== []) {
    $lines = [];
    foreach ($domains as $d) {
        $lines[] = 'http://' . $d['name'];
        $lines[] = 'https://' . $d['name'];
    }
    $urlsVal = implode("\n", $lines);
}
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/security-overview">Security</a>
      <span>›</span><span class="is-current">Hotlink Protection</span>
    </nav>
    <h1 class="fpcp-h1">Hotlink Protection</h1>
    <p class="fpcp-intro">
      Hotlink protection prevents other websites from directly linking to files (as specified below) on your website.
      Other sites will still be able to link to any file type that you don't specify below (ie. html files). An example
      of hotlinking would be using a &lt;img&gt; tag to display an image from your site from somewhere else on the net.
      The end result is that the other site is stealing your bandwidth. List all sites below from which you wish to
      allow direct links. This system attempts to add all sites it knows you own to the list; however, you may need to
      add others.
    </p>
    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="fpcp-alert is-ok" role="status"><?= $e($ok) ?></div><?php endif; ?>
    <?php if ($current === null): ?>
      <div class="fpcp-alert is-warn">Add a domain first to configure Hotlink Protection.</div>
    <?php else: ?>

    <?php if (count($domains) > 1): ?>
      <form method="get" action="/hotlink" class="fpcp-toolbar" style="margin-top:0">
        <label for="hl-domain" class="fpcp-muted">Domain:</label>
        <select id="hl-domain" name="domain" class="fpcp-input" style="max-width:300px;height:29px" onchange="this.form.submit()">
          <?php foreach ($domains as $d): ?>
            <option value="<?= (int)$d['id'] ?>" <?= (int)$d['id'] === $currentId ? 'selected' : '' ?>><?= $e((string)$d['name']) ?></option>
          <?php endforeach; ?>
        </select>
      </form>
    <?php endif; ?>

    <div class="fpcp-info">
      <div>
        <b>Hotlink protection is currently <?= $enabled ? 'enabled' : 'disabled' ?>.</b><br>
        <span class="fpcp-muted">Active for <?= $e((string)$current['name']) ?>.</span>
      </div>
      <form method="post" action="/hotlink/toggle" class="fpcp-inlineform">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <input type="hidden" name="domain_id" value="<?= $currentId ?>">
        <input type="hidden" name="enabled" value="<?= $enabled ? '0' : '1' ?>">
        <button type="submit" class="fpcp-btn <?= $enabled ? 'is-soft' : 'is-primary' ?>"><?= $enabled ? 'Disable' : 'Enable' ?></button>
      </form>
    </div>

    <h2 class="fpcp-h2">Configure Hotlink Protection</h2>
    <form method="post" action="/hotlink/save" class="fpcp-form" style="max-width:640px">
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <input type="hidden" name="domain_id" value="<?= $currentId ?>">
      <div class="fpcp-field">
        <label for="hl-urls">URLs to allow access:</label>
        <textarea id="hl-urls" name="urls" class="fpcp-input" rows="9" style="max-width:520px;font-family:ui-monospace,Menlo,monospace;font-size:11.5px"><?= $e($urlsVal) ?></textarea>
        <span class="fpcp-hint">One domain or URL per line.</span>
      </div>
      <div class="fpcp-field">
        <label for="hl-ext">Block direct access for the following extensions (comma-separated):</label>
        <textarea id="hl-ext" name="extensions" class="fpcp-input" rows="3" style="max-width:520px"><?= $e((string)($cfg['extensions'] ?? 'jpg,jpeg,gif,png,bmp')) ?></textarea>
      </div>
      <label class="fpcp-checkrow">
        <input type="checkbox" name="allow_direct" value="1" <?= !empty($cfg['allow_direct']) ? 'checked' : '' ?>>
        Allow direct requests (for example, when you enter the URL of an image in a browser).
      </label>
      <p class="fpcp-hint"><b>NOTE:</b> You must select the "Allow direct requests" checkbox when you use hotlink protection for files that you want visitors to view in QuickTime (for example, Mac Users).</p>
      <div class="fpcp-field">
        <label for="hl-redirect">Redirect the request to the following URL:</label>
        <input id="hl-redirect" type="url" name="redirect_url" class="fpcp-input" maxlength="500"
               value="<?= $e((string)($cfg['redirect_url'] ?? '')) ?>" placeholder="https://example.com/image.png">
      </div>
      <div class="fpcp-formactions">
        <button type="submit" class="fpcp-btn is-primary">Submit</button>
        <a href="/security-overview" class="fpcp-back"><i data-lucide="circle-arrow-left" class="h-3.5 w-3.5"></i>Go Back</a>
      </div>
    </form>
    <?php endif; ?>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
