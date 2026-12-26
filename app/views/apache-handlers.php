<?php
/** Advanced › Apache Handlers (documentation mapping on nginx). */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$handlers = [
    ['cgi-script', '.cgi .pl .plx .ppl .perl'],
    ['server-parsed', '.shtml'],
];
$custom = (array)($custom ?? []);
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/advanced-overview">Advanced</a>
      <span>›</span><span class="is-current">Apache Handlers</span>
    </nav>
    <h1 class="fpcp-h1">Apache Handlers</h1>
    <p class="fpcp-intro">
      Apache handlers control how the Apache web server software manages certain file types and extensions for your site.
      Apache comes configured to handle CGI scripts and server-parsed files. You can configure Apache to handle a new file
      type with an existing handler by manually adding the handler and extension below. For example, to have the server
      treat files with the extension .example as CGI files, you would type “cgi-script” under Handler and “.example”
      under Extension(s).
    </p>
    <p class="fpcp-hint">FPanel runs nginx + PHP-FPM, not Apache. Custom handler entries are stored as reference mappings; PHP runs through PHP-FPM and CGI scripts are not executed.</p>
    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="fpcp-alert is-ok" role="status"><?= $e($ok) ?></div><?php endif; ?>

    <h2 class="fpcp-h2">Create an Apache Handler</h2>
    <form method="post" action="/apache-handlers" class="fpcp-form" style="max-width:520px">
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <div class="fpcp-field">
        <label for="ah-handler">Handler</label>
        <input id="ah-handler" name="handler" class="fpcp-input" placeholder="cgi-script" required>
      </div>
      <div class="fpcp-field">
        <label for="ah-ext">Extension(s)</label>
        <input id="ah-ext" name="ext" class="fpcp-input" placeholder=".example .sample" required>
        <span class="fpcp-hint">Tip: Separate multiple extension types with a space.</span>
      </div>
      <button type="submit" class="fpcp-btn is-primary">Add</button>
    </form>

    <h2 class="fpcp-h2">Apache Handlers</h2>
    <h3 class="fpcp-h3">User Defined Apache Handlers</h3>
    <table class="fpcp-table">
      <thead><tr><th>Handler</th><th>Extension(s)</th><th>Actions</th></tr></thead>
      <tbody>
        <?php if ($custom === []): ?><tr class="fpcp-emptyrow"><td colspan="3">There are no user-configured Apache Handlers.</td></tr><?php endif; ?>
        <?php foreach ($custom as $h => $ext): ?>
        <tr>
          <td><?= $e((string)$h) ?></td><td><?= $e((string)$ext) ?></td>
          <td>
            <form method="post" action="/apache-handlers/delete" class="fpcp-inlineform"
                  data-confirm="Delete handler <?= $e(addslashes((string)$h)) ?>?" data-confirm-title="Delete handler" data-confirm-ok="Delete" data-confirm-danger="1">
              <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
              <input type="hidden" name="handler" value="<?= $e((string)$h) ?>">
              <button type="submit" class="fpcp-action is-danger"><i data-lucide="trash-2" class="h-3.5 w-3.5"></i>Delete</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>

    <h3 class="fpcp-h3">System Apache Handlers</h3>
    <table class="fpcp-table">
      <thead><tr><th>Handler</th><th>Extension(s)</th></tr></thead>
      <tbody>
        <?php foreach ($handlers as [$h, $ext]): ?><tr><td><?= $e($h) ?></td><td><?= $e($ext) ?></td></tr><?php endforeach; ?>
      </tbody>
    </table>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
