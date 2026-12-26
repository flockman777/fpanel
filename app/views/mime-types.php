<?php
/** Advanced › MIME Types. */
use Fpanel\Service\Advanced;
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$mimes = (array)($mimes ?? []);
$custom = [];
if (is_file(Advanced::MIME_CONF)) {
    foreach (file(Advanced::MIME_CONF, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $ln) {
        if (preg_match('/^(\S+)\s+(.+)$/', trim($ln), $m)) { $custom[$m[1]] = trim($m[2]); }
    }
}
$system = array_diff_key($mimes, $custom);
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/advanced-overview">Advanced</a>
      <span>›</span><span class="is-current">MIME Types</span>
    </nav>
    <h1 class="fpcp-h1">MIME Types</h1>
    <p class="fpcp-intro">
      MIME types tell browsers how to handle specific extensions. For example, the text/html MIME type equates to .htm, .html, and .shtml extensions on most servers, and this tells your browser to interpret all files with those extensions as HTML files. You can alter or add new MIME types specifically for your site (note that you can not alter the system defined MIME type values). MIME types are often used to handle new technologies as they appear. When WAP technology first appeared no one had these extensions set up on their server. With MIME types, however, you could have set it up yourself and begun serving WAP pages immediately.
    </p>
    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="fpcp-alert is-ok" role="status"><?= $e($ok) ?></div><?php endif; ?>

    <h2 class="fpcp-h2">Create A MIME Type</h2>
    <form method="post" action="/mime-types" class="fpcp-form" style="max-width:520px">
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <div class="fpcp-field">
        <label for="mt-type">MIME Type</label>
        <input id="mt-type" name="type" class="fpcp-input" placeholder="application/x-myapp" required>
      </div>
      <div class="fpcp-field">
        <label for="mt-ext">Extension(s)</label>
        <input id="mt-ext" name="ext" class="fpcp-input" placeholder="myapp myap" required>
        <span class="fpcp-hint">Tip: Separate multiple extension types with a space.</span>
      </div>
      <button type="submit" class="fpcp-btn is-primary">Add</button>
    </form>

    <h2 class="fpcp-h2">User Defined MIME Types</h2>
    <table class="fpcp-table">
      <thead><tr><th>MIME Type</th><th>Extension(s)</th><th>Actions</th></tr></thead>
      <tbody>
        <?php if ($custom === []): ?><tr class="fpcp-emptyrow"><td colspan="3">There are no user-configured MIME types.</td></tr><?php endif; ?>
        <?php foreach ($custom as $type => $ext): ?>
        <tr>
          <td><code><?= $e((string)$type) ?></code></td>
          <td><code><?= $e((string)$ext) ?></code></td>
          <td>
            <form method="post" action="/mime-types/delete" class="fpcp-inlineform"
                  data-confirm="Delete MIME type <?= $e(addslashes((string)$type)) ?>?" data-confirm-title="Delete MIME type" data-confirm-ok="Delete" data-confirm-danger="1">
              <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
              <input type="hidden" name="type" value="<?= $e((string)$type) ?>">
              <button type="submit" class="fpcp-action is-danger"><i data-lucide="trash-2" class="h-3.5 w-3.5"></i>Delete</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <h2 class="fpcp-h2">System MIME Types</h2>
    <table class="fpcp-table">
      <thead><tr><th>MIME Type</th><th>Extension(s)</th></tr></thead>
      <tbody>
        <?php foreach ($system as $type => $ext): ?>
          <tr><td><?= $e((string)$type) ?></td><td><?= $e((string)$ext) ?></td></tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
