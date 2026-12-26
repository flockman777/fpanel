<?php
/**
 * Reusable cPanel-style category box for the Files / Databases / Security /
 * Metrics / Preferences tabs.
 *
 * @var string $tabTitle, $tabIcon
 * @var array  $tabTools  list of ['label','icon','href','target'=>bool,'disabled'=>bool,'note'=>string]
 */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
?>
<section class="fpcp-tabbox">
  <div class="fpcp-tabhead">
    <span class="fpcp-tabicon"><i data-lucide="<?= $e($tabIcon) ?>" class="h-5 w-5"></i></span>
    <h2><?= $e($tabTitle) ?></h2>
    <i data-lucide="chevron-up" class="fpcp-tabchev h-4 w-4"></i>
  </div>
  <div class="fpcp-tabgrid">
    <?php foreach ($tabTools as $t):
      $disabled = !empty($t['disabled']);
      $tag = $disabled ? 'span' : 'a';
      $attrs = $disabled ? ' class="fpcp-tool is-disabled" title="' . $e((string)($t['note'] ?? 'Not available')) . '"'
                         : ' href="' . $e((string)$t['href']) . '" class="fpcp-tool"'
                           . (!empty($t['target']) ? ' target="_blank" rel="noopener"' : '');
    ?>
      <<?= $tag ?><?= $attrs ?>>
        <span class="fpcp-toolicon"><i data-lucide="<?= $e((string)$t['icon']) ?>" class="h-6 w-6"></i></span>
        <span class="fpcp-toollabel"><?= $e((string)$t['label']) ?><?= $disabled ? ' <small>(not installed)</small>' : '' ?></span>
      </<?= $tag ?>>
    <?php endforeach; ?>
  </div>
</section>
