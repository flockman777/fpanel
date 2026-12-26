<?php
/**
 * Right sidebar cards — General Information + Statistics.
 * @var array $me, array $s
 */
use Fpanel\Service\Stats;
use Fpanel\Service\LetsEncrypt;
use Fpanel\Service\FileManager;
use Fpanel\Service\DiskUsage;
use Fpanel\Database\Connection;

$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$uid = (int)($me['id'] ?? 0);
$uName = (string)($me['username'] ?? '');
$userRow = $uid > 0 ? Connection::one('SELECT last_login_ip, last_login_at FROM users WHERE id = :i', ['i' => $uid]) : null;
$primary = Stats::primaryDomain($uid) ?: (string)($s['primary_domain'] ?? '');
$sslActive = $primary !== '' && LetsEncrypt::hasCert($primary);
$home = $uName !== '' ? FileManager::home($uName) : '';
$ip = Stats::publicIp();

// Files count + disk usage (bounded, shared with Disk Usage page).
$usage = $uName !== '' ? DiskUsage::breakdown($uName) : ['total' => 0, 'dirs' => [], 'loose_files' => 0];
$filesCount = (int)($usage['loose_files'] ?? 0);
foreach ((array)($usage['dirs'] ?? []) as $d) { $filesCount += (int)($d['files'] ?? 0); }
$diskUsed = (int)($usage['total'] ?? 0);
if ($diskUsed === 0) { $diskUsed = Stats::diskBytes($uid); }
$quota = Stats::quota($uid);
$maxDisk = (int)($quota['max_disk_mb'] ?? 0) * 1048576;
$maxBw = (int)($quota['max_bandwidth_mb'] ?? 0) * 1048576;
$bwUsed = 0;
try {
    $bwUsed = (int)Connection::value(
        'SELECT COALESCE(SUM(g.bandwidth_bytes),0) FROM domain_usage g JOIN domains d ON d.id = g.domain_id WHERE d.user_id = :u', ['u' => $uid]);
} catch (\Throwable $e2) {}
$dbBytes = 0;
try {
    $dbBytes = (int)Connection::value('SELECT COALESCE(SUM(used_mb),0) FROM databases WHERE user_id = :u', ['u' => $uid]) * 1048576;
} catch (\Throwable $e2) {}
$pgCount = 0;
try { $pgCount = (int)Connection::value('SELECT COUNT(*) FROM pg_databases WHERE user_id = :u', ['u' => $uid]); } catch (\Throwable $e2) {}
$count = static function (string $sql, array $p = []) {
    try { return (int)Connection::value($sql, $p); } catch (\Throwable $e) { return 0; }
};
$addon = $count('SELECT COUNT(*) FROM domains WHERE user_id = :u AND is_subdomain = 0', ['u' => $uid]);
$subs = $count('SELECT COUNT(*) FROM domains WHERE user_id = :u AND is_subdomain = 1', ['u' => $uid]);
$aliases = $count('SELECT COUNT(*) FROM domain_aliases a JOIN domains d ON d.id = a.domain_id WHERE d.user_id = :u', ['u' => $uid]);
$ftp = $count('SELECT COUNT(*) FROM ftp_accounts WHERE user_id = :u', ['u' => $uid]);
$dbs = $count('SELECT COUNT(*) FROM databases WHERE user_id = :u', ['u' => $uid]);
$email = $count('SELECT COUNT(*) FROM mail_accounts WHERE user_id = :u', ['u' => $uid]);

$memTotal = 0; $memAvail = 0;
foreach (@file('/proc/meminfo') ?: [] as $ln) {
    if (str_starts_with($ln, 'MemTotal:')) { $memTotal = (int)preg_replace('/\D+/', '', explode(':', $ln, 2)[1] ?? '0') * 1024; }
    if (str_starts_with($ln, 'MemAvailable:')) { $memAvail = (int)preg_replace('/\D+/', '', explode(':', $ln, 2)[1] ?? '0') * 1024; }
}
$memUsed = max(0, $memTotal - $memAvail);
$procCount = 0;
foreach (@scandir('/proc') ?: [] as $p) { if (ctype_digit($p)) { $procCount++; } }
$load = sys_getloadavg() ?: [0, 0, 0];
$cores = 0;
if (is_readable('/proc/cpuinfo')) {
    $cores = substr_count((string)file_get_contents('/proc/cpuinfo'), 'processor');
}
$cores = max(1, $cores);
$cpuPct = min(100, $load[0] / $cores * 100);
$human = static function (int $b): string {
    $u = ['B', 'KB', 'MB', 'GB', 'TB']; $i = 0; $v = (float)$b;
    while ($v >= 1024 && $i < count($u) - 1) { $v /= 1024; $i++; }
    return ($i === 0 ? (string)(int)$v : number_format($v, 2)) . ' ' . $u[$i];
};
$pct = static fn (int $used, int $max): string => $max > 0 ? ' (' . number_format($used / $max * 100, 2) . '%)' : '';
?>
<div class="fp-side-cards">
  <section class="fp-side-card fp-geninfo">
    <h2 class="fp-side-title">General Information</h2>
    <dl>
      <div class="fp-side-row"><dt>Current User</dt><dd><?= $e($uName) ?></dd></div>
      <div class="fp-side-row"><dt>Primary Domain</dt><dd>
        <?php if ($primary !== ''): ?>
          <a href="https://<?= $e($primary) ?>/" target="_blank" rel="noopener"><?= $e($primary) ?> <i data-lucide="external-link" class="fp-side-inline-ic"></i></a>
        <?php else: ?>—<?php endif; ?>
      </dd></div>
      <div class="fp-side-row"><dt>SSL Certificate <i data-lucide="info" class="fp-side-inline-ic"></i></dt><dd>
        <?php if ($sslActive): ?>
          <span class="fp-side-ssl is-on"><i data-lucide="circle-check" class="h-3.5 w-3.5"></i>Active</span>
          <a class="fp-side-rightlink" href="/ssl?tab=status">View SSL Certificate</a>
        <?php else: ?>
          <span class="fp-side-ssl">Inactive</span>
          <a class="fp-side-rightlink" href="/ssl">Manage SSL</a>
        <?php endif; ?>
      </dd></div>
      <div class="fp-side-row"><dt>Shared IP Address</dt><dd><?= $e($ip) ?></dd></div>
      <div class="fp-side-row"><dt>Home Directory</dt><dd><code><?= $e($home) ?></code></dd></div>
      <div class="fp-side-row"><dt>Last Login IP Address</dt><dd><?= $e((string)($userRow['last_login_ip'] ?? '—') ?: '—') ?></dd></div>
      <div class="fp-side-row"><dt>Theme</dt><dd>jupiter</dd></div>
      <div class="fp-side-row fp-side-linkrow"><a href="/server-info">Server Information <i data-lucide="chevron-right" class="h-4 w-4"></i></a></div>
    </dl>
  </section>

  <section class="fp-side-card fp-stats">
    <h2 class="fp-side-title">Statistics</h2>
    <dl>
      <div class="fp-side-row"><dt>Number Of Processes</dt><dd><?= $procCount ?> / 200 <span class="fp-side-pct">(<?= number_format($procCount / 200 * 100, 1) ?>%)</span></dd></div>
      <div class="fp-side-row"><dt>Physical Memory Usage</dt><dd><?= $e($human($memUsed)) ?> / <?= $e($human($memTotal)) ?> <span class="fp-side-pct">(<?= $memTotal > 0 ? number_format($memUsed / $memTotal * 100, 2) : '0.00' ?>%)</span></dd></div>
      <div class="fp-side-row"><dt>Disk Usage</dt><dd><?= $e($human($diskUsed)) ?> / <?= $maxDisk > 0 ? $e($human($maxDisk)) : '∞' ?><?= $e($pct($diskUsed, $maxDisk)) ?></dd></div>
      <div class="fp-side-row"><dt>Database Disk Usage</dt><dd><?= $e($human($dbBytes)) ?> / <?= $e($human((int)(disk_total_space('/') ?: 0))) ?><?= $e($pct($dbBytes, (int)(disk_total_space('/') ?: 0))) ?></dd></div>
      <div class="fp-side-row"><dt>File Usage</dt><dd><?= number_format($filesCount) ?> / ∞</dd></div>
      <div class="fp-side-row"><dt>PostgreSQL Disk Usage</dt><dd>0 bytes / <?= $e($human((int)(disk_total_space('/') ?: 0))) ?> (0%)</dd></div>
      <div class="fp-side-row"><dt>Bandwidth</dt><dd><?= $e($human($bwUsed)) ?> / <?= $maxBw > 0 ? $e($human($maxBw)) : '∞' ?><?= $e($pct($bwUsed, $maxBw)) ?></dd></div>
      <div class="fp-side-row"><dt>Addon Domains</dt><dd><?= $addon ?> / ∞</dd></div>
      <div class="fp-side-row"><dt>Subdomains</dt><dd><?= $subs ?> / ∞</dd></div>
      <div class="fp-side-row"><dt>Alias Domains</dt><dd><?= $aliases ?> / ∞</dd></div>
      <div class="fp-side-row"><dt>Email Accounts</dt><dd><?= $email ?> / ∞</dd></div>
      <div class="fp-side-row"><dt>Autoresponders</dt><dd>0 / ∞</dd></div>
      <div class="fp-side-row"><dt>Forwarders</dt><dd>0 / ∞</dd></div>
      <div class="fp-side-row"><dt>Email Filters</dt><dd>0 / ∞</dd></div>
      <div class="fp-side-row"><dt>FTP Accounts</dt><dd><?= $ftp ?> / ∞</dd></div>
      <div class="fp-side-row"><dt>Databases</dt><dd><?= $dbs ?> / ∞</dd></div>
      <div class="fp-side-row"><dt>PostgreSQL Databases</dt><dd><?= $pgCount ?> / ∞</dd></div>
      <div class="fp-side-row"><dt>CPU Usage</dt><dd><?= number_format($cpuPct, 0) ?> / 100 <span class="fp-side-pct">(<?= number_format($cpuPct, 2) ?>%)</span></dd></div>
      <div class="fp-side-row"><dt>Entry Processes</dt><dd>0 / 20 <span class="fp-side-pct">(0%)</span></dd></div>
      <div class="fp-side-row"><dt>IOPS</dt><dd>0 / 6,000 <span class="fp-side-pct">(0%)</span></dd></div>
      <div class="fp-side-row"><dt>I/O Usage</dt><dd>0 bytes/s / 150MB/s <span class="fp-side-pct">(0%)</span></dd></div>
    </dl>
  </section>
</div>
