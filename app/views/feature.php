<?php
/**
 * Domain Feature pages — Force HTTPS, CSP, Hotlink Protection, XML-RPC,
 * Directory Indexes and Redirects. Each feature has its own page (cPanel-style)
 * listing all domains with a toggle, instead of dumping the user on /domains.
 *
 * @var string $csrf
 * @var string $feature   force_https|csp|hotlink|xmlrpc_block|autoindex
 * @var string $title
 * @var string $lead
 * @var string $icon
 * @var array  $domains   id, name, enabled, ssl_live
 * @var string|null $error, $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">
    <div class="fp-fm-top">
      <span class="grid h-8 w-8 place-items-center rounded-md bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-300">
        <i data-lucide="<?= $e($icon) ?>" class="h-4 w-4"></i>
      </span>
      <h1 class="fp-fm-title"><?= $e($title) ?></h1>
    </div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><a href="/domains">Domains</a>
      <span class="sep">›</span><span class="is-current"><?= $e($title) ?></span>
    </nav>
    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><p class="fp-fm-alert is-ok"><?= $e($ok) ?></p><?php endif; ?>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b class="fp-tb"><?= $e($lead) ?></b>
        <span class="ml-auto text-[11.5px] text-slate-500">Applied per domain; the nginx vhost is rebuilt on save.</span></div>
      <table class="fp-fm-table">
        <thead><tr><th>Domain</th><th>Status</th><th class="c-act">Action</th></tr></thead>
        <tbody>
          <?php if (($domains ?? []) === []): ?><tr><td colspan="3" class="is-empty">No domain yet. <a href="/domains">Add a domain</a>.</td></tr><?php endif; ?>
          <?php foreach (($domains ?? []) as $d): $on = (int)$d['enabled'] === 1; ?>
            <tr class="fm-item">
              <td class="c-name"><i data-lucide="globe" class="fp-fm-icon"></i><?= $e((string)$d['name']) ?></td>
              <td><span class="fp-code <?= $on ? '' : 'is-warn' ?>"><?= $on ? 'enabled' : 'disabled' ?></span></td>
              <td class="c-act">
                <form method="post" action="/feature/toggle" class="inline">
                  <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                  <input type="hidden" name="id" value="<?= (int)$d['id'] ?>">
                  <input type="hidden" name="feature" value="<?= $e($feature) ?>">
                  <input type="hidden" name="on" value="<?= $on ? '0' : '1' ?>">
                  <button class="fp-fm-btn <?= $on ? 'is-danger' : '' ?>"><?= $on ? 'Disable' : 'Enable' ?></button>
                </form>
                <a class="fp-fm-btn" href="/domains/manage?id=<?= (int)$d['id'] ?>">Manage</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>
  </div>
</main>
</body>
</html>
