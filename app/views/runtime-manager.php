<?php
/** Runtime Manager — which language runtimes are installed on this server. */
$e = static fn (mixed $v): string => htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$appKinds = (array)($appKinds ?? []);
?>
<?php require __DIR__ . '/layout/head.php'; ?>
<?php require __DIR__ . '/layout/topbar.php'; ?>
<?php require __DIR__ . '/layout/nav.php'; ?>
<main class="px-4 py-4 sm:px-6 lg:pl-[264px]">
  <div class="w-full space-y-3">
    <div class="fp-fm-top">
      <h1 class="fp-fm-title">Runtime Manager</h1>
      <a href="/runtime-manager" class="fp-fm-btn ml-auto"><i data-lucide="refresh-cw" class="h-4 w-4"></i><span>Reload</span></a>
    </div>
    <nav class="fp-fm-crumbs">
      <a href="/dashboard"><i data-lucide="house" class="h-3.5 w-3.5"></i>Home</a>
      <span class="sep">›</span><span class="is-current">Runtime Manager</span>
    </nav>
    <section class="fp-fm-pane">
      <div class="fp-fm-toolbar"><b style="font-size:12px;color:#40596b">Installed runtimes</b>
        <span class="ml-auto text-[11.5px] text-slate-500">Only what is actually present on this server is shown as installed.</span></div>
      <table class="fp-fm-table">
        <thead><tr><th>Runtime</th><th>Version</th><th>Path</th><th>Status</th><th class="c-act">Setup App</th></tr></thead>
        <tbody>
          <?php foreach ($runtimes as $key => $r): $appKind = !empty($appKinds[$key]['installed']) ? $key : ''; ?>
            <tr class="fm-item">
              <td class="c-name"><i data-lucide="hexagon" class="fp-fm-icon"></i><b><?= $e($r['name']) ?></b></td>
              <td style="font-family:ui-monospace,Menlo,monospace;font-size:12px"><?= $r['installed'] ? $e($r['version']) : '—' ?></td>
              <td style="font-family:ui-monospace,Menlo,monospace;font-size:12px;color:#5a6d7c"><?= $r['installed'] ? $e($r['path']) : '—' ?></td>
              <td><span class="fp-code <?= $r['installed'] ? '' : 'is-warn' ?>"><?= $r['installed'] ? 'installed' : 'not installed' ?></span></td>
              <td class="c-act">
                <?php if ($appKind !== ''): ?>
                  <a href="/apps?kind=<?= $e($key) ?>" class="fp-fm-btn"><i data-lucide="plus" class="h-3.5 w-3.5"></i><span>Setup App</span></a>
                <?php else: ?>
                  <span style="font-size:11px;color:#94a3b8">—</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </section>
    <p class="text-[11.5px] text-slate-500">
      App runtimes (Node.js, Python, Bun, Deno, Ruby, Go, Rust) are registered in
      <a href="/apps" class="font-medium text-brand-600 hover:underline">App Runtime</a>;
      PHP versions in <a href="/multiphp" class="font-medium text-brand-600 hover:underline">MultiPHP Manager</a>.
      Run <code>node tools/build-icons.mjs</code> only when adding new Lucide icon names.
    </p>
  </div>
</main>
</body>
