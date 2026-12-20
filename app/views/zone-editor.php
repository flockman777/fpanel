<?php
/**
 * Zone Editor — DNS records for the panel's authoritative zone(s).
 *
 * @var array $me, array $s, string $csrf
 * @var array $zones, array $records, array|null $zone
 * @var bool $available
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$ips = static fn (string $zoneIp): string => $zoneIp;
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>

<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">

    <div class="fp-fm-top">
      <h1 class="fp-fm-title">Zone Editor</h1>
      <?php if (count($zones) > 1): ?>
        <form method="get" action="/zone-editor" class="fp-fm-path">
          <label for="z">Zone</label>
          <select id="z" name="zone" class="input" onchange="this.form.submit()">
            <?php foreach ($zones as $z): ?>
              <option value="<?= (int)$z['id'] ?>" <?= $zone && (int)$zone['id'] === (int)$z['id'] ? 'selected' : '' ?>><?= $e((string)$z['name']) ?></option>
            <?php endforeach; ?>
          </select>
        </form>
      <?php elseif ($zone): ?>
        <span class="fp-du-total font-mono"><?= $e((string)$zone['name']) ?></span>
      <?php endif; ?>
      <a href="/zone-editor" class="fp-fm-btn ml-auto"><i data-lucide="refresh-cw" class="h-4 w-4"></i><span>Reload</span></a>
    </div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><a href="/domains">Domains</a>
      <span class="sep">›</span><span class="is-current">Zone Editor</span>
    </nav>

    <?php if (($error ?? '') !== ''): ?><p class="fp-fm-alert is-error"><?= $e($error) ?></p><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><p class="fp-fm-alert is-ok"><?= $e($ok) ?></p><?php endif; ?>
    <?php if (!$available): ?>
      <p class="fp-fm-alert is-error">The DNS server (NSD) is not installed on this server.</p>
    <?php endif; ?>

    <?php if (!$zone): ?>
      <section class="fp-fm-pane p-6 text-sm text-slate-500">
        No DNS zone yet. Add a domain first; a zone is created automatically for the server's primary domain.
      </section>
    <?php else: ?>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Add a record — <?= $e((string)$zone['name']) ?></b></div>
      <form method="post" action="/zone-editor/record" class="grid gap-3 p-4 sm:grid-cols-6">
        <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
        <input type="hidden" name="zone_id" value="<?= (int)$zone['id'] ?>">
        <label class="block sm:col-span-1">
          <span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Name</span>
          <input name="name" class="input w-full font-mono" placeholder="@ or www" required>
        </label>
        <label class="block">
          <span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Type</span>
          <select name="type" class="input w-full">
            <option>A</option><option>AAAA</option><option>CNAME</option><option>TXT</option><option>MX</option>
          </select>
        </label>
        <label class="block sm:col-span-2">
          <span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Content</span>
          <input name="content" class="input w-full font-mono" placeholder="62.212.79.179" required>
        </label>
        <label class="block">
          <span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">TTL</span>
          <input name="ttl" class="input w-full" type="number" min="60" max="86400" value="300">
        </label>
        <label class="block">
          <span class="mb-1 block text-[10.5px] font-bold uppercase tracking-wide text-slate-500">Priority (MX)</span>
          <input name="priority" class="input w-full" type="number" min="0" max="65535" placeholder="10">
        </label>
        <div class="sm:col-span-6">
          <button class="btn-primary h-8 px-3 text-xs" <?= $available ? '' : 'disabled' ?>><i data-lucide="plus" class="h-3.5 w-3.5"></i>Add Record</button>
        </div>
      </form>
    </section>

    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Records</b><span class="ml-auto text-[11.5px] text-slate-500">Serial <?= (int)$zone['serial'] ?></span></div>
      <table class="fp-fm-table">
        <thead><tr><th>Name</th><th>Type</th><th>Content</th><th class="c-size">TTL</th><th class="c-act"></th></tr></thead>
        <tbody>
          <?php foreach ($records as $r): ?>
            <tr class="fm-item">
              <td class="c-name"><i data-lucide="list" class="fp-fm-icon"></i><?= $e((string)$r['name']) ?></td>
              <td><b><?= $e((string)$r['type']) ?></b></td>
              <td style="font-family:ui-monospace,Menlo,monospace;font-size:12px">
                <?= $r['priority'] !== null ? (int)$r['priority'] . ' ' : '' ?><?= $e((string)$r['content']) ?>
              </td>
              <td class="c-size"><?= (int)$r['ttl'] ?></td>
              <td class="c-act">
                <?php if (!in_array((string)$r['type'], ['NS', 'SOA'], true)): ?>
                  <form method="post" action="/zone-editor/delete"
                        data-confirm="Delete <?= $e(addslashes((string)$r['type'])) ?> record <?= $e(addslashes((string)$r['name'])) ?>?" data-confirm-ok="Delete" data-confirm-danger="1">
                    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
                    <input type="hidden" name="zone_id" value="<?= (int)$zone['id'] ?>">
                    <input type="hidden" name="record_id" value="<?= (int)$r['id'] ?>">
                    <button class="fp-fm-dots" title="Delete">×</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>
    <?php endif; ?>
  </div>
</main>
</body>
