<?php
/**
 * Exclusive — cP Cleaner (scan the account for unused / forgotten files).
 *
 * @var int   $trashCount number of items in the account's File Manager Trash
 * @var int   $trashBytes bytes held by the Trash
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
    <?php $heroTitle = 'cP Cleaner'; $heroDesc = 'Scan your account for unused or forgotten files.'; $heroIcon = 'brush-cleaning'; require __DIR__ . '/partials/ex-hero.php'; ?>

    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><p class="fp-fm-alert is-ok"><?= $e($ok) ?></p><?php endif; ?>

    <section class="ex-card">
      <div class="ex-table-wrap">
        <table class="ex-table">
          <thead><tr><th style="width:60%">Directory</th><th>Action</th></tr></thead>
          <tbody>
            <tr>
              <td>
                <a class="ex-dom" href="/files?view=trash" target="_blank" rel="noopener" style="color:#2f8bd0;text-decoration:none">.trash</a>
                <span class="ex-muted" style="margin-left:8px"><?= (int)$trashCount ?> item<?= (int)$trashCount === 1 ? '' : 's' ?><?= (int)$trashBytes > 0 ? ' · ' . $e(\Fpanel\Service\Stats::bytes((int)$trashBytes)) : '' ?></span>
              </td>
              <td>
                <form method="post" action="/panel-cleaner" class="ex-inline-form">
                  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                  <input type="hidden" name="action" value="clean">
                  <button class="ex-btn is-red is-sm"><i data-lucide="trash"></i>Clean</button>
                </form>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </section>

    <p class="ex-help" style="text-align:center">Cleaning <code>.trash</code> permanently deletes the files you moved to the File Manager Trash. Other account files are never touched.</p>

    <div class="ex-return">
      <a href="/dashboard"><i data-lucide="house"></i>Return to Home</a>
    </div>
  </div>
</main>
<script src="/assets/js/exclusive.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
