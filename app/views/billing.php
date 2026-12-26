<?php
/**
 * Billing — current plan, real resource allowances, and billing requests.
 *
 * @var array $me, array $package, array $allowances, array $requests
 * @var string $csrf
 * @var string|null $error, string|null $ok
 */
use Fpanel\Service\Billing;

$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$package = $package ?? null;
$allowances = (array)($allowances ?? []);
$requests = (array)($requests ?? []);
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">

    <div class="fp-fm-top">
      <h1 class="fp-fm-title">Billing</h1>
      <span class="fp-du-total"><?= $package !== null ? 'Plan: ' . $e((string)$package['name']) : 'No package assigned' ?></span>
    </div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><span class="is-current">Billing</span>
    </nav>

    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><p class="fp-fm-alert is-ok"><?= $e($ok) ?></p><?php endif; ?>

    <div class="grid gap-3 lg:grid-cols-2">
      <section class="fp-fm-pane">
        <div class="fp-fm-toolbar"><b class="fp-tb">Current plan &amp; account</b></div>
        <div class="p-4 space-y-2 text-[12.5px] text-slate-700 dark:text-slate-300">
          <?php if ($package !== null): ?>
            <p><strong><?= $e((string)$package['name']) ?></strong> is attached to this account. Allowances below are enforced from this package.</p>
          <?php else: ?>
            <p>No hosting package is assigned to this account yet. Resource limits are not enforced until an administrator attaches a plan.</p>
          <?php endif; ?>
          <dl class="grid gap-1.5" style="grid-template-columns:max-content 1fr">
            <dt class="text-slate-500">Username</dt><dd><code><?= $e((string)$me['username']) ?></code></dd>
            <dt class="text-slate-500">Email</dt><dd><?= $e((string)$me['email']) ?></dd>
            <dt class="text-slate-500">Status</dt><dd><?= $e(ucfirst((string)$me['status'])) ?></dd>
            <dt class="text-slate-500">Member since</dt><dd><?= $e((string)($me['created_at'] ?? '—')) ?> UTC</dd>
          </dl>
          <p class="text-[11.5px] text-slate-500">Payments and invoices are handled by your hosting provider. Use the form to ask about your plan or invoice.</p>
        </div>
      </section>

      <section class="fp-fm-pane">
        <div class="fp-fm-toolbar"><b class="fp-tb">Send a billing request</b></div>
        <form method="post" action="/billing/request" class="p-4 space-y-2.5">
          <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
          <label class="block">
            <span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Request type</span>
            <select name="kind" class="input w-full" required>
              <?php foreach (Billing::KINDS as $k => $label): ?>
                <option value="<?= $e($k) ?>"><?= $e($label) ?></option>
              <?php endforeach; ?>
            </select>
          </label>
          <label class="block">
            <span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Message</span>
            <textarea name="message" class="input w-full" rows="4" required minlength="5" maxlength="2000" placeholder="Tell us which plan you need or what your billing question is."></textarea>
          </label>
          <button class="btn-primary h-9"><i data-lucide="scroll-text" class="h-3.5 w-3.5"></i>Send request</button>
        </form>
      </section>
    </div>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b class="fp-tb">Plan allowances &amp; usage</b></div>
      <table class="fp-fm-table">
        <thead><tr><th>Resource</th><th>Used</th><th>Limit</th><th>Usage</th></tr></thead>
        <tbody>
          <?php foreach ($allowances as $row): ?>
            <tr>
              <td class="c-name"><?= $e($row['label']) ?></td>
              <td class="fp-dim fp-sm"><?= $e($row['used']) ?></td>
              <td class="fp-dim fp-sm"><?= $e($row['max']) ?></td>
              <td class="fp-dim fp-sm">
                <?php if ($row['pct'] !== null): ?>
                  <div class="flex items-center gap-2">
                    <div class="h-1.5 w-28 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700">
                      <div class="h-full rounded-full <?= $row['pct'] >= 90 ? 'bg-rose-500' : ($row['pct'] >= 75 ? 'bg-amber-500' : 'bg-brand-500') ?>" style="width:<?= (int)$row['pct'] ?>%"></div>
                    </div>
                    <span><?= (int)$row['pct'] ?>%</span>
                  </div>
                <?php else: ?>
                  —
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b class="fp-tb">Your billing requests</b></div>
      <table class="fp-fm-table">
        <thead><tr><th>Created (UTC)</th><th>Type</th><th>Message</th><th>Status</th></tr></thead>
        <tbody>
          <?php if ($requests === []): ?>
            <tr><td colspan="4" class="is-empty">No billing request yet.</td></tr>
          <?php endif; ?>
          <?php foreach ($requests as $r): ?>
            <tr>
              <td class="fp-dim fp-sm"><?= $e((string)$r['created_at']) ?></td>
              <td><?= $e(Billing::KINDS[(string)$r['kind']] ?? (string)$r['kind']) ?></td>
              <td><?= nl2br($e((string)$r['message'])) ?></td>
              <td><?= $e(ucfirst(str_replace('_', ' ', (string)$r['status']))) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>

  </div>
</main>
</body>
</html>
