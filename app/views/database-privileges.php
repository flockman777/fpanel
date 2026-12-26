<?php
/**
 * Databases › Manage User Privileges (cPanel-style checkbox grid).
 *
 * @var array  $me, string $csrf
 * @var array  $privDb    ['id','name']
 * @var array  $privUser  db_users row (id, name, privileges)
 * @var array  $privChecked  list of checked privilege names
 * @var string|null $error, string|null $ok
 */
use Fpanel\Service\MariaDb;

$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$username = (string)$me['username'];
$all = count($privChecked) === count(MariaDb::PRIV_LIST);
$order = ['ALTER', 'ALTER ROUTINE', 'CREATE', 'CREATE ROUTINE', 'CREATE TEMPORARY TABLES', 'CREATE VIEW',
          'DELETE', 'DROP', 'EVENT', 'EXECUTE', 'INDEX', 'INSERT', 'LOCK TABLES', 'REFERENCES',
          'SELECT', 'SHOW VIEW', 'TRIGGER', 'UPDATE'];
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/databases-overview">Databases</a>
      <span>›</span><a href="/databases">Manage My Databases</a>
      <span>›</span><span class="is-current">Manage User Privileges</span>
    </nav>

    <h1 class="fpcp-h1">Manage My Databases</h1>
    <h2 class="fpcp-h2">Manage User Privileges</h2>

    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="fpcp-alert is-ok" role="status"><?= $e($ok) ?></div><?php endif; ?>

    <p class="fpcp-tagline">
      User: <b><?= $e(MariaDb::physUser($username, (string)$privUser['name'])) ?></b><br>
      Database: <b><?= $e(MariaDb::physDb($username, (string)$privDb['name'])) ?></b>
    </p>

    <form method="post" action="/databases/privileges" class="fpcp-privform">
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <input type="hidden" name="db" value="<?= (int)$privDb['id'] ?>">
      <input type="hidden" name="user" value="<?= (int)$privUser['id'] ?>">

      <label class="fpcp-privrow fpcp-priv-allrow">
        <input type="checkbox" data-priv-all <?= $all ? 'checked' : '' ?>> ALL PRIVILEGES
      </label>
      <div class="fpcp-privgrid">
        <?php foreach ($order as $p): ?>
          <label class="fpcp-privrow">
            <input type="checkbox" name="privs[]" value="<?= $e($p) ?>" data-priv-check <?= in_array($p, $privChecked, true) ? 'checked' : '' ?>>
            <?= $e($p) ?>
          </label>
        <?php endforeach; ?>
      </div>

      <div class="fpcp-formactions">
        <button type="submit" class="fpcp-btn is-primary">Make Changes</button>
        <button type="reset" class="fpcp-btn is-soft" data-priv-reset>Reset</button>
        <a href="/databases#database-users" class="fpcp-back"><i data-lucide="circle-arrow-left" class="h-3.5 w-3.5"></i>Go Back</a>
      </div>
    </form>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
