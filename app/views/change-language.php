<?php
/** Preferences › Change Language. */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$langs = (array)($langs ?? ['en' => 'English', 'id' => 'Bahasa Indonesia']);
$lang = (string)($me['language'] ?? 'en');
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/preferences-overview">Preferences</a>
      <span>›</span><span class="is-current">Change Language</span>
    </nav>
    <h1 class="fpcp-h1">Change Language</h1>
    <p class="fpcp-intro">This function allows you to change the language displayed in your FPanel interface.</p>
    <div class="fpcp-info"><div><b>Update to Account Preferences:</b> Use the <a href="/account-preferences">Account Preferences</a> interface to change your panel interface language together with your other preferences.</div></div>
    <h2 class="fpcp-h2">Change Language</h2>
    <div class="fpcp-info"><div>Your account's language is set to “<?= $e($langs[$lang] ?? $lang) ?>”.</div></div>
    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="fpcp-alert is-ok"><?= $e($ok) ?></div><?php endif; ?>
    <form method="post" action="/change-language" class="fpcp-form" style="max-width:500px">
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <div class="fpcp-field">
        <label for="cl-lang">Select a Language</label>
        <select id="cl-lang" name="lang" class="fpcp-input">
          <?php foreach ($langs as $k => $lab): ?><option value="<?= $e($k) ?>" <?= $lang === $k ? 'selected' : '' ?>><?= $e($lab) ?></option><?php endforeach; ?>
        </select>
      </div>
      <button type="submit" class="fpcp-btn is-primary">Change</button>
    </form>
    <p class="fpcp-center" style="margin-top:22px"><a href="/preferences-overview" class="fpcp-back"><i data-lucide="circle-arrow-left" class="h-3.5 w-3.5"></i>Go Back</a></p>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
