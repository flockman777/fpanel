<?php
/**
 * Shared gradient hero for the Exclusive pages.
 * @var string $heroTitle, string $heroDesc, string $heroIcon
 * @var bool|null $heroCompact
 */
$eHero = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<header class="ex-hero<?= !empty($heroCompact) ? ' is-compact' : '' ?>">
  <span class="ex-hero-icon"><i data-lucide="<?= $eHero($heroIcon) ?>"></i></span>
  <div>
    <h1><?= $eHero($heroTitle) ?></h1>
    <p><?= $eHero($heroDesc) ?></p>
  </div>
</header>
