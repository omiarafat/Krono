<?php
/* Team Board. Vars: $ws $tz $f (filters) $b (Board::load or null) $people $projects $failed */
$heading = 'Team Board'; $sub = 'Plan, assign and review work. Scope: ' . Board::scopeLabel($ws);
include ROOT . '/app/Views/partials/page-heading.php';
$filtered = Board::filtered($f); $select = 'h-10 cursor-pointer rounded-control border border-line bg-surface px-3 text-tiny font-semibold text-muted hover:text-ink focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-brand';
$retry = Board::path($f); $tipLimit = 'Limit = the recommended maximum number of tasks in this column. If it is exceeded you only get a warning — nothing is blocked.';
?>
<div class="flex flex-col gap-4.5 pb-6.5" data-board data-move-url="<?= e(url('/boards/move')) ?>">
  <form hidden aria-hidden="true"><?= csrf_field() ?></form>
  <form method="get" action="<?= url('/boards') ?>" id="board-filters" role="search" data-live data-live-target="board-results" data-live-also="board-chips" class="flex flex-wrap items-center gap-2.5">
    <div class="flex h-10 min-w-48 max-w-75 flex-1 items-center gap-2 rounded-control border border-line bg-surface px-3 text-muted focus-within:outline-2 focus-within:outline-offset-1 focus-within:outline-brand">
      <?= icon('search', 16) ?><input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Search title or ID…" aria-label="Search tasks" maxlength="100" class="h-full min-w-0 flex-1 border-0 bg-transparent p-0 text-xs text-ink outline-none placeholder:text-muted">
    </div>
    <select name="project" aria-label="Project" data-kauto class="<?= $select ?>"><option value="">All projects</option><?php foreach ($projects as $id => $n): ?><option value="<?= (int)$id ?>"<?= $f['project'] === (int)$id ? ' selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select>
    <select name="assignee" aria-label="Assignee" data-kauto class="<?= $select ?>"><option value="">All assignees</option><?php foreach ($people as $id => $n): ?><option value="<?= (int)$id ?>"<?= $f['assignee'] === (int)$id ? ' selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?></select>
    <select name="priority" aria-label="Priority" data-kauto class="<?= $select ?>"><option value="">All priorities</option><?php foreach (Project::PRIORITY as $k => $l): ?><option value="<?= $k ?>" data-tag="<?= Ui::tone('priority', $k) ?>"<?= $f['priority'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select>
    <input type="hidden" name="chip" value="<?= e($f['chip']) ?>">
    <noscript><button class="btn" type="submit">Apply</button></noscript>
  </form>
  <div id="board-chips" class="flex flex-wrap items-center gap-2" data-live-for="board-results" role="group" aria-label="Quick filters">
    <?php foreach (Board::CHIPS as $k => $l): $on = $f['chip'] === $k; ?>
      <a data-live href="<?= e(url(Board::path($f, ['chip' => $on ? '' : $k]))) ?>" class="board-chip<?= $on ? ' is-on' : '' ?>"<?= $on ? ' aria-pressed="true"' : ' aria-pressed="false"' ?>><?= e($l) ?></a>
    <?php endforeach; ?>
    <?php if ($filtered): ?><a data-live class="btn h-8 px-3" href="<?= url('/boards') ?>">Clear filters</a><?php endif; ?>
  </div>

  <div id="board-results" data-live-area class="flex flex-col gap-4.5">
  <?php if ($failed): ?>
    <div class="panel-card flex flex-col items-center px-10 py-12 text-center" role="alert"><div class="mb-4 flex h-16 w-16 items-center justify-center rounded-icon bg-tag-amber/15 text-tag-amber"><?= icon('alert', 28) ?></div><h2 class="text-base">Connection interrupted</h2><p class="mt-1.5 mb-5 max-w-md text-xs leading-copy text-muted">We couldn't load the board. Please try again.</p><a class="btn btn-primary" href="<?= e(url($retry)) ?>">Try again</a></div>
  <?php else: $sm = $b['summary']; ?>
    <div class="grid grid-cols-4 gap-3.5 max-laptop:grid-cols-2 max-sm:grid-cols-1">
      <?php foreach ([['Total tasks', $sm['total'], 'in your scope & filters'], ['In Progress', $sm['in_progress'], 'being worked on'], ['In Review', $sm['in_review'], 'waiting for a reviewer'], ['Overdue', $sm['overdue'], 'needs attention']] as [$l, $v, $c]): ?>
        <div class="panel-card px-5 py-4"><div class="text-tiny text-muted"><?= e($l) ?></div><div class="mt-1 text-stat font-extrabold tracking-stat"><?= sprintf('%02d', $v) ?></div><div class="mt-0.5 text-micro text-muted"><?= e($c) ?></div></div>
      <?php endforeach; ?>
    </div>
    <?php if ($b['truncated']): ?><p class="m-0 rounded-xl border border-tag-amber/40 bg-tag-amber/10 px-3.5 py-2.5 text-tiny" role="status">The board shows the first <?= (int)Board::MAX_CARDS ?> tasks. Use the filters to narrow it down.</p><?php endif; ?>

    <?php if ($b['total'] === 0): ?>
      <div class="panel-card flex flex-col items-center px-6 py-14 text-center">
        <div class="mb-3.5 flex h-16 w-16 -rotate-6 items-center justify-center rounded-3xl bg-soft text-brand"><?= icon($filtered ? 'search' : 'board', 26) ?></div>
        <?php if ($filtered): ?><h3 class="m-0 text-sm">No results found</h3><p class="mt-1.5 mb-4 max-w-sm text-tiny leading-copy text-muted">Try changing the search terms or clearing one or more filters.</p><a class="btn btn-primary" data-live href="<?= url('/boards') ?>">Clear filters</a>
        <?php else: ?><h3 class="m-0 text-sm">The board is empty</h3><p class="mt-1.5 mb-0 max-w-sm text-tiny leading-copy text-muted">Team tasks you can see will appear here, one column per status.</p><?php endif; ?>
      </div>
    <?php else: ?>
    <div class="board-grid">
      <?php foreach ($b['cols'] as $c): ?>
        <section class="board-col" data-col="<?= e($c['key']) ?>" aria-label="<?= e($c['label']) ?>">
          <header class="flex items-center justify-between gap-2">
            <h2 class="m-0 flex min-w-0 items-center gap-2 text-xs"><i class="status-dot tag-<?= Ui::tone('task', $c['key']) ?>"></i><span class="truncate"><?= e($c['label']) ?></span>
              <?php if ($c['limit']): ?><span class="board-limit<?= $c['over'] ? ' is-over' : '' ?>" title="<?= e($tipLimit) ?>"><?= $c['over'] ? '⚠ ' : '' ?>Limit <?= (int)$c['count'] ?>/<?= (int)$c['limit'] ?></span><?php endif; ?></h2>
            <span class="rounded-full border border-line bg-surface px-2 py-0.5 text-micro font-bold"><?= (int)$c['count'] ?></span>
          </header>
          <div class="flex flex-col gap-2.5">
            <?php foreach ($c['cards'] as $card) include __DIR__ . '/_card.php'; ?>
            <?php if (!$c['cards']): ?><p class="m-0 rounded-xl border border-dashed border-line px-3 py-6 text-center text-micro text-muted">No tasks</p><?php endif; ?>
          </div>
        </section>
      <?php endforeach; ?>
    </div>

    <section class="panel-card px-5.5 py-5" aria-labelledby="bw-title">
      <h2 class="m-0 text-base" id="bw-title">Member workload</h2><p class="mt-1 mb-3 text-tiny text-muted">Task counts only — not a performance score. Follows your scope and the filters above.</p>
      <?php if (!$b['workload']): ?><p class="m-0 text-tiny text-muted">No assigned tasks in this view.</p><?php else: ?>
      <div class="w-full overflow-x-auto"><table class="min-w-135">
        <thead><tr><th>Member</th><th>Open</th><th>In Progress</th><th>In Review</th><th>Changes req.</th><th>Overdue</th></tr></thead>
        <tbody><?php foreach ($b['workload'] as $w): ?>
          <tr><td><div class="flex items-center gap-2.5"><?= Ui::avatar($w['name'], 'h-7 w-7') ?><span class="text-xs font-bold"><?= e($w['name']) ?></span></div></td><td><?= (int)$w['open'] ?></td><td><?= (int)$w['in_progress'] ?></td><td><?= (int)$w['in_review'] ?></td><td><?= (int)$w['changes'] ?></td>
            <td><?= $w['overdue'] ? '<span class="font-semibold text-danger">' . (int)$w['overdue'] . '</span>' : '0' ?></td></tr>
        <?php endforeach; ?></tbody>
      </table></div><?php endif; ?>
    </section>
    <?php endif; ?>
  <?php endif; ?>
  </div>
</div>
<?php include __DIR__ . '/_modals.php'; ?>
<script src="<?= asset('js/krono-board.js') ?>" defer></script>
