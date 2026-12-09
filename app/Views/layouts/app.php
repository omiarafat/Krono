<?php
// Signed-in shell (Design A). $content = the page, $nav = active menu key, $crumb = page name in the breadcrumb.
$nav = $nav ?? 'dashboard'; $crumb = $crumb ?? ($title ?? 'Dashboard');
$uname = (string)($user['name'] ?? ''); $uemail = (string)($user['email'] ?? '');
$initial = mb_strtoupper(mb_substr(trim($uname) !== '' ? trim($uname) : $uemail, 0, 1));
$items = [ // key => [label, icon, path]
    'dashboard' => ['Dashboard', 'dashboard', '/dashboard'], 'projects' => ['Projects', 'projects', '/projects'], 'tasks' => ['Tasks', 'tasks', '/tasks'], 'boards' => ['Boards', 'board', '/boards'],
    'time' => ['Time Tracking', 'time', '/time-tracking'], 'attendance' => ['Attendance', 'attendance', '/attendance'], 'reports' => ['Reports', 'reports', '/reports'],
    'calendar' => ['Calendar', 'calendar', '/calendar'], 'team' => ['Teams', 'team', '/teams'], 'settings' => ['Settings', 'settings', '/settings'],
];
$needs = ['projects' => 'projects.view', 'tasks' => 'tasks.view', 'boards' => 'board.view', 'time' => 'time.view', 'attendance' => 'attendance.view', 'reports' => 'reports.view', 'team' => 'team.view'];   // links the person may not use are not shown at all
foreach ($needs as $k => $perm) if (!Perm::me($perm)) unset($items[$k]);
$tip = 'pointer-events-none absolute left-full top-1/2 z-50 ml-3 hidden -translate-y-1/2 whitespace-nowrap rounded-lg bg-ink px-2.5 py-1.5 text-tiny font-semibold text-page opacity-0 shadow-card transition-opacity collapsed:block';
?><!doctype html>
<html lang="en"<?= in_array($user['theme'] ?? '', ['light', 'dark'], true) ? ' data-theme="' . e($user['theme']) . '"' : '' ?>>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? 'Krono') ?> · Krono</title>
<script>try{var d=document.documentElement;var s=localStorage.getItem('krono-sidebar');d.dataset.sidebar=(s==='collapsed'||s==='expanded')?s:(matchMedia('(max-width:1000px)').matches?'collapsed':'expanded')}catch(e){document.documentElement.dataset.sidebar='expanded'}</script>
<link rel="icon" href="<?= asset('brand/Krono_Mark.svg') ?>">
<link rel="stylesheet" href="<?= asset('css/site.css') ?>">
</head>
<body>
<div class="flex min-h-screen">
  <aside class="sticky top-0 z-40 flex h-screen w-55 min-w-55 border-r border-line bg-side px-3.75 pt-5.5 pb-4 collapsed:w-19.5 collapsed:min-w-19.5 collapsed:px-3">
    <div class="relative shrink-0 flex-col self-start h-full w-full flex">
      <button type="button" data-sidebar-toggle class="icon-button absolute -right-6 top-9.5 z-1" aria-label="Toggle sidebar">
        <span class="inline-flex transition-transform collapsed:rotate-180"><?= icon('chevron-left', 18) ?></span>
      </button>
      <div class="mb-5.5 border-b border-line px-1.75 pb-6 collapsed:hidden">
        <a href="<?= url('/dashboard') ?>" aria-label="Krono dashboard">
          <img class="logo-light block h-auto w-44" src="<?= asset('brand/Krono_Logo_Light.svg') ?>" alt="Krono">
          <img class="logo-dark block h-auto w-44" src="<?= asset('brand/Krono_Logo_Dark.svg') ?>" alt="Krono">
        </a>
        <span class="mt-2.5 ml-2 block text-nano font-bold tracking-caption text-side-muted">
          WORK MANAGEMENT
        </span>
      </div>
      <button type="button" data-sidebar-toggle class="group/nav relative mx-auto mb-5.5 hidden h-11 w-11 cursor-pointer items-center justify-center rounded-xl border-0 bg-transparent p-0 collapsed:flex" aria-label="Open sidebar">
        <img class="h-9 w-9" src="<?= asset('brand/Krono_Mark.svg') ?>" alt="">
        <span role="tooltip" class="<?= $tip ?> group-hover/nav:opacity-100 group-focus-visible/nav:opacity-100">
          Open sidebar
        </span>
      </button>
      <nav aria-label="Main">
        <div class="px-2.5 pb-2.5 text-micro font-bold tracking-label text-side-muted collapsed:hidden">WORKSPACE</div>
        <?php foreach ($items as $k => [$label, $ic, $path]): ?>
          <a class="nav-link group/nav" href="<?= url($path) ?>"<?= $k === $nav ? ' aria-current="page"' : '' ?>>
            <?= icon($ic, 18) ?><span class="collapsed:hidden"><?= e($label) ?></span>
            <span role="tooltip" class="<?= $tip ?> group-hover/nav:opacity-100 group-focus-visible/nav:opacity-100"><?= e($label) ?></span>
          </a>
        <?php endforeach; ?>
      </nav>
      <div class="mt-auto flex items-center gap-2.25 border-t border-line px-0.75 pt-4 collapsed:justify-center">
        <?= Avatar::html((int)($user['id'] ?? 0), $uname !== '' ? $uname : $uemail, $user['avatar'] ?? null) ?>
        <div class="flex min-w-0 flex-1 flex-col gap-0.5 collapsed:hidden"><strong class="truncate text-xs"><?= e($uname) ?></strong><span class="truncate text-micro text-side-muted"><?= e($uemail) ?></span></div>
      </div>
    </div>
  </aside>

  <main class="min-w-0 flex-1">
    <header class="sticky top-0 z-30 border-b border-line bg-page/90 px-8 backdrop-blur max-sm:px-4">
      <div class="mx-auto flex h-18.5 items-center justify-between gap-3">
        <div class="flex min-w-0 items-center gap-3.5">
          <div class="truncate text-xs text-muted">Workspace <span class="mx-2 text-side-muted">›</span> <?php if (!empty($crumb2)): ?><a href="<?= url($crumburl ?? '/projects') ?>" class="text-muted no-underline hover:text-brand"><?= e($crumb) ?></a> <span class="mx-2 text-side-muted">›</span> <?php if (!empty($crumb3)): ?><a href="<?= e($crumb2url) ?>" class="text-muted no-underline hover:text-brand"><?= e($crumb2) ?></a> <span class="mx-2 text-side-muted">›</span> <strong class="font-bold text-ink"><?= e($crumb3) ?></strong><?php else: ?><strong class="font-bold text-ink"><?= e($crumb2) ?></strong><?php endif; ?><?php else: ?><strong class="font-bold text-ink"><?= e($crumb) ?></strong><?php endif; ?></div>
        </div>
        <div class="flex items-center gap-3">
          <?php $wsList = []; try { $wsList = Workspace::mine((int)($user['id'] ?? 0)); } catch (Throwable $e) { error_log((string)$e); } $wsNow = Workspace::current(); $wsMany = count($wsList) > 1; ?>
          <?php if ($wsMany && $wsNow): ?>
          <details class="relative max-sm:hidden" data-account-menu>
            <summary class="ws-switch" aria-label="Switch workspace"><?= icon('switch', 15) ?><span class="max-w-44 truncate"><?= e((string)$wsNow['name']) ?></span><?= icon('chevron-down', 14) ?></summary>
            <div class="absolute right-0 top-full mt-2 z-50 min-w-64 max-w-80 rounded-xl border border-line bg-surface p-1.5 shadow-card">
              <div class="px-2.5 pt-1.5 pb-1 text-micro font-bold tracking-label text-muted">SWITCH WORKSPACE</div>
              <?php foreach ($wsList as $w): $on = (int)$w['id'] === (int)$wsNow['id']; ?>
                <form method="post" action="<?= url('/workspaces/switch') ?>" class="m-0"><?= csrf_field() ?><input type="hidden" name="workspace_id" value="<?= (int)$w['id'] ?>">
                  <button type="submit" class="menu-item"<?= $on ? ' aria-current="true"' : '' ?>><?= icon($w['type'] === 'company' ? 'team' : 'user', 16) ?><span class="min-w-0 flex-1 text-left"><span class="block truncate"><?= e($w['name']) ?></span><span class="block text-micro font-normal text-muted"><?= $w['type'] === 'company' ? 'Company' : 'Personal' ?> · <?= e(ucfirst($w['role'])) ?></span></span><?= $on ? icon('check', 15) : '' ?></button></form>
              <?php endforeach; ?>
              <a class="menu-item mt-1 border-t border-line no-underline" href="<?= url('/workspaces') ?>"><?= icon('plus', 16) ?>Manage workspaces</a>
            </div>
          </details>
          <?php endif; ?>
          <button class="icon-button size-8.5" type="button" aria-label="Search" title="Search (coming soon)"><?= icon('search', 16) ?></button>
          <button class="icon-button size-8.5" type="button" aria-label="Notifications" title="Notifications (coming soon)"><?= icon('bell', 16) ?></button>
          <span class="mx-0.75 h-6 w-px bg-line"></span>
          <details class="relative" data-account-menu>
            <summary class="flex cursor-pointer list-none items-center gap-2.5 rounded-xl p-0.5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand [&::-webkit-details-marker]:hidden" aria-label="Account menu">
              <?= Avatar::html((int)($user['id'] ?? 0), $uname !== '' ? $uname : $uemail, $user['avatar'] ?? null) ?>
              <span class="flex flex-col gap-0.5 text-tiny max-sm:hidden"><strong><?= e($uname) ?></strong><span class="max-w-40 truncate text-micro text-muted"><?= e((string)(Workspace::current()['name'] ?? 'Workspace')) ?></span></span>
            </summary>
            <div class="absolute right-0 top-full mt-2 z-50 min-w-50 rounded-xl border border-line bg-surface p-1.5 shadow-card">
              <?php if ($wsMany): ?><a class="menu-item no-underline" href="<?= url('/workspaces') ?>"><?= icon('switch', 16) ?>Switch workspace</a><?php endif; ?>
              <a class="menu-item no-underline" href="<?= url('/workspaces/new') ?>"><?= icon('plus', 16) ?>Create or upgrade</a>
              <form method="post" action="<?= url('/open-app') ?>"><?= csrf_field() ?><button class="menu-item" type="submit"><?= icon('desktop', 16) ?>Open Krono Desktop</button></form>
              <form method="post" action="<?= url('/logout') ?>"><?= csrf_field() ?><button class="menu-item" type="submit"><?= icon('logout', 16) ?>Log out</button></form>
            </div>
          </details>
        </div>
      </div>
    </header>
    <div class="mx-auto px-8 max-sm:px-4">
      <?= $content ?? '' ?>
      <footer class="border-t border-line py-4.5 text-micro text-muted">Krono <span class="mx-1.25">·</span> Track time. Manage work.</footer>
    </div>
  </main>
</div>
<script>
(function(){var r=document.documentElement;
document.addEventListener('click',function(e){
  var b=e.target.closest('[data-sidebar-toggle]');
  if(b){var next=r.dataset.sidebar==='collapsed'?'expanded':'collapsed';r.dataset.sidebar=next;try{localStorage.setItem('krono-sidebar',next)}catch(x){}return}
  document.querySelectorAll('[data-account-menu][open]').forEach(function(d){if(!d.contains(e.target))d.removeAttribute('open')});
});})();
</script>
<script src="<?= asset('js/krono-ui.js') ?>" defer></script>
<script src="<?= asset('js/krono-auth.js') ?>" defer></script>
<script src="<?= asset('js/krono-live.js') ?>" defer></script>
</body>
</html>
