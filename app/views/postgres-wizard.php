<?php
/**
 * Databases › PostgreSQL Database Wizard.
 *
 * @var array $me, string $csrf
 * @var int $step
 * @var string $prefix, $oldName, $oldUser
 * @var array|null $newDb, $done
 * @var bool $active_service
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$step = (int)($step ?? 1);
$prefix = (string)($prefix ?? '');
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/databases-overview">Databases</a>
      <span>›</span><span class="is-current">PostgreSQL Database Wizard</span>
    </nav>

    <h1 class="fpcp-h1">PostgreSQL Database Wizard</h1>
    <p class="fpcp-intro">
      PostgreSQL Databases allow you to store a large amount of information in an easy to access manner. The databases
      themselves are not easily read by humans. PostgreSQL databases are required by many web applications including
      some bulletin boards, content management systems, and others. To use a database, you'll need to create it. Only
      PostgreSQL Users (different than mail or other users) that have privileges to access a database can read from or
      write to that database.
    </p>

    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="fpcp-alert is-ok" role="status"><?= $e($ok) ?></div><?php endif; ?>
    <?php if (empty($active_service)): ?>
      <div class="fpcp-alert is-warn">PostgreSQL is stopped. Start it from the <a href="/postgres">PostgreSQL Databases</a> page first.</div>
    <?php endif; ?>

    <?php if ($step === 1): ?>
      <h2 class="fpcp-h2">Step 1: Create A Database</h2>
      <form method="post" action="/postgres-wizard" class="fpcp-form" style="max-width:520px">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <input type="hidden" name="step" value="1">
        <div class="fpcp-field">
          <label for="pgw-db">New Database:</label>
          <div class="fpcp-dirinput">
            <span><?= $e($prefix) ?></span>
            <input id="pgw-db" type="text" name="name" class="fpcp-input" required pattern="[a-z][a-z0-9_]{2,31}"
                   maxlength="32" autocomplete="off" value="<?= $e((string)($oldName ?? '')) ?>" <?= empty($active_service) ? 'disabled' : 'autofocus' ?>>
          </div>
        </div>
        <p class="fpcp-hint"><b>Note:</b> 54 characters max.</p>
        <button type="submit" class="fpcp-btn is-primary" <?= empty($active_service) ? 'disabled' : '' ?>>Create Database</button>
      </form>

    <?php elseif ($step === 2 && !empty($newDb)): ?>
      <h2 class="fpcp-h2">Step 2: Create A PostgreSQL User</h2>
      <p class="fpcp-tagline">Database created: <b><?= $e((string)$newDb['db']) ?></b>. Create a user and grant it access.</p>
      <form method="post" action="/postgres-wizard" class="fpcp-form" data-pw style="max-width:520px">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <input type="hidden" name="step" value="2">
        <input type="hidden" name="db_name" value="<?= $e((string)$newDb['name']) ?>">
        <div class="fpcp-field">
          <label for="pgw-user">Username</label>
          <div class="fpcp-dirinput">
            <span><?= $e($prefix) ?></span>
            <input id="pgw-user" type="text" name="user" class="fpcp-input" required pattern="[a-z][a-z0-9_]{1,31}"
                   maxlength="32" autocomplete="off" value="<?= $e((string)($oldUser ?? '')) ?>">
          </div>
        </div>
        <div class="fpcp-field">
          <label for="pgw-pass">Password</label>
          <input id="pgw-pass" type="password" name="pass" class="fpcp-input" required minlength="8" autocomplete="new-password" data-pw-input>
        </div>
        <div class="fpcp-field">
          <label for="pgw-pass2">Password (Again)</label>
          <input id="pgw-pass2" type="password" name="pass2" class="fpcp-input" required minlength="8" autocomplete="new-password" data-pw-again>
        </div>
        <div class="fpcp-strengthrow">
          <div class="fpcp-meter"><span data-pw-meter></span></div>
          <div class="fpcp-metertext" data-pw-text>Very Weak (0/100)</div>
          <button type="button" class="fpcp-btn is-soft" data-pw-btn>Password Generator</button>
        </div>
        <div class="fpcp-formactions">
          <button type="submit" class="fpcp-btn is-primary">Create User</button>
          <a href="/postgres-wizard" class="fpcp-back"><i data-lucide="circle-arrow-left" class="h-3.5 w-3.5"></i>Back</a>
        </div>
      </form>

    <?php else: ?>
      <h2 class="fpcp-h2">Step 3: Finished</h2>
      <?php if (!empty($done)): ?>
        <div class="fpcp-alert is-ok">
          PostgreSQL database <b><?= $e((string)$done['db']) ?></b> and user <b><?= $e((string)$done['user']) ?></b> created.<?= $e((string)($done['note'] ?? '')) ?>
        </div>
        <table class="fpcp-table" style="max-width:620px">
          <tbody>
            <tr><td><b>Database</b></td><td><code><?= $e((string)$done['db']) ?></code></td></tr>
            <tr><td><b>User</b></td><td><code><?= $e((string)$done['user']) ?></code></td></tr>
            <tr><td><b>Host</b></td><td><code>localhost</code></td></tr>
            <tr><td><b>Port</b></td><td><code>5432</code></td></tr>
          </tbody>
        </table>
      <?php endif; ?>
      <p><a href="/postgres" class="fpcp-btn is-primary">Go to PostgreSQL Databases</a></p>
    <?php endif; ?>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
