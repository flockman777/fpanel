<?php
/**
 * Softaculous-style WordPress product header + tabs.
 * @var array $versions, string $latest
 * @var string $wpsTab active tab (install|overview|features|screenshots|demo|ratings|reviews|import)
 * @var string $wpsMode quick|custom
 */
$eWp = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$versions = $versions ?? [];
$latest   = (string)($latest ?? ($versions[0] ?? ''));
$wpsTab   = (string)($wpsTab ?? 'install');
$wpsMode  = (string)($wpsMode ?? 'quick');
$versLine = implode(', ', array_slice($versions, 0, 3));
$relDate  = \Fpanel\Service\Wp::releaseDate($latest);
$tabs = [
    'overview' => 'Overview', 'features' => 'Features', 'screenshots' => 'Screenshots',
    'demo' => 'Demo', 'ratings' => 'Ratings', 'reviews' => 'Reviews', 'import' => 'Import',
];
?>
<div class="wps-wphead">
  <span class="wps-wphead-logo"><img src="/assets/img/wordpress-standard.png" alt="WordPress" width="58" height="58"></span>
  <div style="flex:1;min-width:0">
    <div class="wps-wphead-name">WordPress
      <span class="wps-stars" aria-label="4.5 out of 5 stars">★★★★<span class="is-dim">★</span></span>
      <svg class="wps-comment" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M4 4h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H9l-5 4v-4H4a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2z"/></svg>
    </div>
    <div class="wps-wphead-meta">
      Version : <?= $eWp($versLine) ?> <a href="/wordpress/install?tab=install&amp;more=1" title="All available versions">(More versions)</a><br>
      Release Date : <?= $eWp($relDate !== '' ? $relDate : '—') ?>
    </div>
  </div>
</div>
<nav class="wps-tabs" aria-label="WordPress installer sections">
  <details class="wps-tab-install">
    <summary>Install</summary>
    <div class="wps-tab-menu">
      <a href="/wordpress/install" class="<?= $wpsMode === 'quick' ? 'is-current' : '' ?>">Quick Install</a>
      <a href="/wordpress/install?mode=custom" class="<?= $wpsMode === 'custom' ? 'is-current' : '' ?>">Custom Install</a>
      <a href="/wordpress">WordPress Management</a>
    </div>
  </details>
  <?php foreach ($tabs as $k => $label): ?>
    <a class="wps-tab<?= $wpsTab === $k ? ' is-active' : '' ?>" href="<?= $k === 'import' ? '/wordpress/remote-import' : '/wordpress/install?tab=' . $k ?>"><?= $eWp($label) ?></a>
  <?php endforeach; ?>
</nav>
