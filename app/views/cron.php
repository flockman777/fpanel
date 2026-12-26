<?php
/**
 * Advanced › Cron Jobs.
 * @var array $me, string $csrf
 * @var array $jobs, $presets
 * @var array|null $edit
 * @var int $logJobId, string $logText
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$jobs = (array)($jobs ?? []);
$presets = (array)($presets ?? []);
$edit = (array)($edit ?? []);
$isEdit = !empty($edit['id']);
$sched = $isEdit ? (string)($edit['schedule'] ?? '* * * * *') : (string)($_GET['prefill'] ?? '* * * * *');
$parts = array_pad(preg_split('/\s+/', trim($sched)) ?: [], 5, '*');
$username = (string)$me['username'];
$formAction = $isEdit ? '/cron/update' : '/cron/create';
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/advanced-overview">Advanced</a>
      <span>›</span><span class="is-current">Cron Jobs</span>
    </nav>
    <h1 class="fpcp-h1">Cron Jobs</h1>
    <p class="fpcp-intro">
      Cron jobs allow you to automate certain commands or scripts on your site. You can set a command or script to run
      at a specific time every day, week, etc. For example, you could set a cron job to delete temporary files every
      week to free up disk space.
    </p>
    <div class="fpcp-alert is-warn" style="background:#fcf6df;border-color:#ecdaa3;color:#5e4c11;display:flex;gap:8px">
      <b>!</b><span><b>Warning:</b> You need to have a good knowledge of Linux commands before you can use cron jobs effectively. Check your script with your hosting administrator before adding a cron job.</span>
    </div>
    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="fpcp-alert is-ok" role="status"><?= $e($ok) ?></div><?php endif; ?>

    <h2 class="fpcp-h2">Cron Email</h2>
    <p class="fpcp-intro">Send an email with the output every time the cron job runs. <a href="/contact-information">more »</a></p>
    <h2 class="fpcp-h2"><?= $isEdit ? 'Edit Cron Job' : 'Add New Cron Job' ?></h2>
    <div class="fpcp-codebox">
      <b>PHP command examples:</b><br>
      <span class="fpcp-muted">General example:</span><br>
      <code style="color:#b23b3b;background:none">/usr/local/bin/php /var/www/<?= $e($username) ?>/public_html/path/to/cron/script</code>
    </div>
    <form method="post" action="<?= $e($formAction) ?>" class="fpcp-form" style="max-width:640px" data-cron-form>
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <?php if ($isEdit): ?><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>"><?php endif; ?>
      <input type="hidden" name="name" value="<?= $e((string)($edit['name'] ?? '')) ?>" data-cron-name>
      <input type="hidden" name="schedule" value="<?= $e($sched) ?>" data-cron-schedule>
      <div class="fpcp-field" style="max-width:520px">
        <label for="cron-common">Common Settings</label>
        <select id="cron-common" class="fpcp-input" data-cron-preset>
          <option value="">-- Common Settings --</option>
          <?php foreach ($presets as $label => $expr): ?><option value="<?= $e((string)$expr) ?>"><?= $e((string)$label) ?></option><?php endforeach; ?>
        </select>
      </div>
      <?php
      $fields = [
          'minute' => ['Minute:', 0, ['*' => '*', '0' => '0', '*/5' => '*/5', '*/15' => '*/15', '30' => '30']],
          'hour' => ['Hour:', 1, ['*' => '*', '0' => '0', '1' => '1', '3' => '3', '12' => '12']],
          'day' => ['Day:', 2, ['*' => '*', '1' => '1', '15' => '15']],
          'month' => ['Month:', 3, ['*' => '*', '1' => '1', '6' => '6', '12' => '12']],
          'weekday' => ['Weekday:', 4, ['*' => '*', '0' => '0 (Sun)', '1' => '1 (Mon)', '5' => '5 (Fri)']],
      ];
      foreach ($fields as $key => [$label, $idx, $opts]): ?>
      <div class="fpcp-field">
        <label><?= $e($label) ?></label>
        <div class="fpcp-cronrow">
          <input type="text" class="fpcp-input" value="<?= $e((string)($parts[$idx] ?? '*')) ?>" data-cron-part="<?= $idx ?>" aria-label="<?= $e($label) ?>" style="max-width:110px">
          <select class="fpcp-input" data-cron-part-select="<?= $idx ?>" style="max-width:280px">
            <option value="">-- Common Settings --</option>
            <?php foreach ($opts as $val => $lab): ?><option value="<?= $e((string)$val) ?>"><?= $e((string)$lab) ?></option><?php endforeach; ?>
          </select>
        </div>
      </div>
      <?php endforeach; ?>
      <div class="fpcp-field">
        <label for="cron-command">Command:</label>
        <input id="cron-command" type="text" name="command" class="fpcp-input" style="max-width:520px" required
               value="<?= $e((string)($edit['command'] ?? '')) ?>" placeholder="echo hello" data-cron-command>
      </div>
      <button type="submit" class="fpcp-btn is-primary"><?= $isEdit ? 'Save Changes' : 'Add New Cron Job' ?></button>
      <?php if ($isEdit): ?><a href="/cron" class="fpcp-back">Cancel</a><?php endif; ?>
    </form>

    <h2 class="fpcp-h2">Current Cron Jobs</h2>
    <table class="fpcp-table">
      <thead><tr><th>Minute</th><th>Hour</th><th>Day</th><th>Month</th><th>Weekday</th><th>Command</th><th>Actions</th></tr></thead>
      <tbody>
        <?php if ($jobs === []): ?><tr class="fpcp-emptyrow"><td colspan="7">No cron jobs are configured.</td></tr><?php endif; ?>
        <?php foreach ($jobs as $j):
          $sp = array_pad(preg_split('/\s+/', (string)$j['schedule']) ?: [], 5, '*');
        ?>
        <tr>
          <td><code><?= $e((string)$sp[0]) ?></code></td>
          <td><code><?= $e((string)$sp[1]) ?></code></td>
          <td><code><?= $e((string)$sp[2]) ?></code></td>
          <td><code><?= $e((string)$sp[3]) ?></code></td>
          <td><code><?= $e((string)$sp[4]) ?></code></td>
          <td><code style="color:#b23b3b;background:none"><?= $e((string)$j['command']) ?></code></td>
          <td class="fpcp-actions-cell">
            <a href="/cron?edit=<?= (int)$j['id'] ?>" class="fpcp-action"><i data-lucide="pencil" class="h-3.5 w-3.5"></i>Edit</a>
            <form method="post" action="/cron/delete" class="fpcp-inlineform"
                  data-confirm="Delete cron job <?= $e(addslashes((string)$j['name'])) ?>?" data-confirm-title="Delete cron job" data-confirm-ok="Delete" data-confirm-danger="1">
              <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
              <input type="hidden" name="id" value="<?= (int)$j['id'] ?>">
              <button type="submit" class="fpcp-action is-danger"><i data-lucide="trash-2" class="h-3.5 w-3.5"></i>Delete</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <?php if ((int)($logJobId ?? 0) > 0): ?>
      <h3 class="fpcp-h3">Log — job #<?= (int)$logJobId ?></h3>
      <pre class="fpcp-pre"><?= $e((string)($logText ?? '')) ?></pre>
    <?php endif; ?>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
<script>
(function(){
  var form=document.querySelector('[data-cron-form]'); if(!form) return;
  var sched=form.querySelector('[data-cron-schedule]');
  var parts=Array.prototype.slice.call(form.querySelectorAll('[data-cron-part]'));
  var name=form.querySelector('[data-cron-name]');
  var cmd=form.querySelector('[data-cron-command]');
  function sync(){
    sched.value=parts.map(function(p){return (p.value||'*').trim()||'*';}).join(' ');
    if(name && !name.dataset.keep && cmd && cmd.value.trim()){
      name.value=cmd.value.trim().split(/\s+/).slice(0,3).join(' ').slice(0,60);
    }
  }
  parts.forEach(function(p){p.addEventListener('input',sync);});
  form.querySelectorAll('[data-cron-part-select]').forEach(function(sel){
    sel.addEventListener('change',function(){
      if(!sel.value) return;
      var idx=sel.getAttribute('data-cron-part-select');
      var inp=form.querySelector('[data-cron-part="'+idx+'"]'); if(inp){inp.value=sel.value; sync();}
    });
  });
  var preset=form.querySelector('[data-cron-preset]');
  if(preset) preset.addEventListener('change',function(){
    if(!preset.value) return;
    var ps=preset.value.split(/\s+/);
    parts.forEach(function(p,i){p.value=ps[i]||'*';});
    sync();
  });
  form.addEventListener('submit',function(){
    sync();
    if(!name.value.trim() && cmd.value.trim()) name.value=('cron-'+cmd.value.trim()).slice(0,60);
  });
  if(name){name.dataset.keep='1';}
  sync();
})();
</script>
</body>
</html>
