<?php
/**
 * Security › IP Blocker (server-wide ufw deny list).
 *
 * @var array  $me, string $csrf
 * @var array  $ips
 * @var bool   $available
 * @var string|null $error, string|null $ok
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$assetV = trim((string)@file_get_contents(FPANEL_ROOT . '/app/public/assets/VERSION') ?: '') ?: '1';
$ips = (array)($ips ?? []);
$rangeOf = static function (string $cidr): array {
    if (!str_contains($cidr, '/')) {
        return [$cidr, $cidr];
    }
    [$net, $bits] = explode('/', $cidr, 2);
    $bits = (int)$bits;
    $long = ip2long($net);
    if ($long === false || $bits < 0 || $bits > 32) {
        return [$net, $net];
    }
    $mask = $bits === 0 ? 0 : (0xFFFFFFFF << (32 - $bits)) & 0xFFFFFFFF;
    $start = $long & $mask;
    $end = $start | (~$mask & 0xFFFFFFFF);
    return [long2ip($start), long2ip($end)];
};
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="fpcp-page">
    <nav class="fpcp-crumbs" aria-label="Breadcrumb">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span>›</span><a href="/security-overview">Security</a>
      <span>›</span><span class="is-current">IP Blocker</span>
    </nav>
    <h1 class="fpcp-h1">IP Blocker</h1>
    <p class="fpcp-intro">
      This feature will allow you to block a range of IP addresses to prevent them from accessing your site. You can
      also enter a fully qualified domain name, and the IP Deny Manager will attempt to resolve it to an IP address for you.
    </p>
    <?php if (($error ?? '') !== ''): ?><div class="fpcp-alert is-error" role="alert"><?= $e($error) ?></div><?php endif; ?>
    <?php if (($ok ?? '') !== ''): ?><div class="fpcp-alert is-ok" role="status"><?= $e($ok) ?></div><?php endif; ?>
    <?php if (!$available): ?><div class="fpcp-alert is-warn">The IP blocker helper is not installed on this server.</div><?php endif; ?>

    <h2 class="fpcp-h2">Add an IP or Range</h2>
    <form method="post" action="/ip-blocker" class="fpcp-form" style="max-width:520px">
      <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
      <div class="fpcp-field">
        <label for="ipblock-ip">IP Address or Domain</label>
        <input id="ipblock-ip" type="text" name="ip" class="fpcp-input" required maxlength="64" autocomplete="off"
               placeholder="203.0.113.7 or 203.0.113.0/24" <?= $available ? '' : 'disabled' ?>>
      </div>
      <button type="submit" class="fpcp-btn is-primary" style="<?= $available ? '' : 'pointer-events:none;opacity:.5' ?>">Add</button>
    </form>
    <div class="fpcp-ipnote">
      <p><b>Note:</b> You can specify denied IP addresses in the following formats:</p>
      <p><b>Single IP Address</b><br>192.168.0.1<br>2001:db8::1</p>
      <p><b>Range</b><br>192.168.0.1-192.168.0.40<br>2001:db8::1-2001:db8::3</p>
      <p><b>Implied Range</b><br>192.168.0.1-40</p>
      <p><b>CIDR Format</b><br>192.168.0.1/32<br>2001:db8::/32</p>
      <p><b>Implies 192.\*.\*.\*</b><br>192.</p>
    </div>

    <h2 class="fpcp-h2">Currently-Blocked IP Addresses:</h2>
    <div class="fpcp-searchrow">
      <input type="search" class="fpcp-input" placeholder="Search" data-table-filter="#ipblock-table" aria-label="Search blocked IPs">
      <button type="button" class="fpcp-btn is-primary" data-table-filter-go="#ipblock-table">Go</button>
      <label class="fpcp-pagesize">Page Size
        <select class="fpcp-input is-tiny" data-table-pagesize="#ipblock-table">
          <option value="10">10</option><option value="25">25</option><option value="50">50</option>
        </select>
      </label>
    </div>
    <table class="fpcp-table" id="ipblock-table">
      <thead><tr><th>Server Setting</th><th>Beginning IP</th><th>Ending IP</th><th>Actions</th></tr></thead>
      <tbody>
        <?php if ($ips === []): ?>
          <tr class="fpcp-emptyrow"><td colspan="4">No IPs are being blocked.</td></tr>
        <?php endif; ?>
        <?php foreach ($ips as $ip): [$begin, $end] = $rangeOf((string)$ip); ?>
        <tr data-search="<?= $e(strtolower((string)$ip)) ?>">
          <td>All Services</td>
          <td><code><?= $e($begin) ?></code><?= $begin !== (string)$ip ? ' <span class="fpcp-muted">(' . $e((string)$ip) . ')</span>' : '' ?></td>
          <td><code><?= $e($end) ?></code></td>
          <td>
            <form method="post" action="/ip-blocker/remove" class="fpcp-inlineform"
                  data-confirm="Unblock <?= $e(addslashes((string)$ip)) ?>?" data-confirm-title="Unblock IP" data-confirm-ok="Delete" data-confirm-danger="1">
              <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">
              <input type="hidden" name="ip" value="<?= $e((string)$ip) ?>">
              <button type="submit" class="fpcp-action is-danger"><i data-lucide="trash-2" class="h-3.5 w-3.5"></i>Delete</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</main>
<script src="/assets/js/files-db.js?v=<?= $e($assetV) ?>"></script>
</body>
</html>
