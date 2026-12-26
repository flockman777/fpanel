<?php
/**
 * Sidebar — the reference layout: dark blue rail with icon + label,
 * nine entries only. Everything else lives in the Home tool groups.
 *
 * @var array $me
 * @var string $active
 */
$items = [
    ['/dashboard', 'Home',             'house'],
    ['/software',  'Services',         'server'],
    ['/apps',      'Apps',             'box', 'Node.js / Python App'],
    ['/domains',   'Domains',          'globe'],
    ['/files',     'File Manager',     'folder-open'],
    ['/databases', 'Database',         'database'],
    ['/email',     'Email',            'mail'],
    ['/wordpress', 'WP Manager',       'panels-top-left', 'WordPress Manager'],
];
$items = array_map(static fn (array $i): array => [$i[0], $i[1], $i[2], $i[3] ?? $i[1]], $items);
?>
<aside id="fp-nav"
       class="fp-nav fixed inset-y-0 left-0 z-40 w-[248px] -translate-x-full overflow-y-auto
              transition-transform duration-200 lg:translate-x-0">

  <div class="fp-nav-top">
    <a href="/dashboard" class="fp-logo" aria-label="FPanel">
      <img src="/assets/img/logo.svg" alt="FPanel" width="120" height="31" class="h-7 w-auto">
    </a>
    <button data-nav-close class="fp-nav-close" aria-label="Close menu">
      <i data-lucide="x" class="h-5 w-5"></i>
    </button>
  </div>

  <nav class="fp-nav-menu" aria-label="Main menu">
    <ul>
      <?php foreach ($items as [$href, $label, $icon, $full]):
        $on = $active === $href; ?>
        <li>
          <a href="<?= htmlspecialchars($href) ?>"
             <?= $href === '/files' ? 'target="_blank" rel="noopener"' : '' ?>
             class="fp-nav-item<?= $on ? ' is-active' : '' ?>"
             aria-label="<?= htmlspecialchars($full) ?>" title="<?= htmlspecialchars($full) ?>"
             <?= $on ? 'aria-current="page"' : '' ?>>
            <i data-lucide="<?= htmlspecialchars($icon) ?>" class="fp-nav-icon"></i>
            <span><?= htmlspecialchars($label) ?></span>
          </a>
        </li>
      <?php endforeach; ?>
    </ul>
  </nav>

  <div class="fp-nav-user">
    <p class="fp-nav-user-name"><?= htmlspecialchars($me['username']) ?></p>
    <p class="fp-nav-user-mail"><?= htmlspecialchars($me['email']) ?></p>
    <form method="post" action="/logout">
      <input type="hidden" name="_csrf" value="<?= htmlspecialchars($csrf ?? '') ?>">
      <button type="submit" class="fp-nav-logout">
        <i data-lucide="log-out" class="h-3.5 w-3.5"></i>Log out
      </button>
    </form>
  </div>
</aside>
<div data-nav-backdrop hidden class="fixed inset-0 z-30 bg-slate-900/50 lg:hidden"></div>
