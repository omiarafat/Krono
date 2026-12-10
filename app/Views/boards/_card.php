<?php
/* One board card. Vars: $card (from Board::load), $tz. The whole card opens the Task Details page; moves / Actions come in a later step. */
$pt = Ui::tone('priority', $card['priority']); $pl = Project::PRIORITY[$card['priority']] ?? ucfirst((string)$card['priority']);
[$due, $late] = $card['due'] ? Ui::due($card['due'], $tz, $card['status'] === 'completed') : ['', false];
$meta = $card['code'] . ($card['round'] ? ' · Round ' . $card['round'] : '') . ($card['note'] !== '' ? ' · ' . $card['note'] : '');
?>
<?php $moves = $card['moves']; $byTo = []; foreach ($moves as $a => $m) $byTo[$m['to']] = [$a, $m['needs']]; ?>
<article class="board-card" data-task="<?= (int)$card['id'] ?>" data-status="<?= e($card['status']) ?>" data-title="<?= e($card['title']) ?>" data-moves="<?= e(json_encode($byTo)) ?>"<?= $moves ? ' draggable="true"' : '' ?>>
  <div class="flex items-center justify-between gap-2">
    <span class="max-w-32 truncate rounded-md bg-soft px-2 py-0.5 text-micro font-bold text-brand" title="<?= e($card['project']) ?>"><?= e($card['project']) ?></span>
    <span class="inline-flex items-center gap-1.5 text-micro font-bold text-ink"><i class="status-dot tag-<?= $pt ?>"></i><?= e($pl) ?></span>
  </div>
  <h3 class="m-0 mt-2 text-xs leading-snug"><a class="board-card-link" href="<?= url('/task?id=' . (int)$card['id']) ?>"><?= e($card['title']) ?></a></h3>
  <p class="m-0 mt-1 line-clamp-2 text-micro text-muted"><?= e($meta) ?></p>
  <div class="mt-2.5 flex flex-wrap items-center justify-between gap-x-2 gap-y-1">
    <span class="flex min-w-0 max-w-full items-center gap-2 text-micro text-muted"><?php if ($card['assignee'] !== ''): ?><?= Ui::avatar($card['assignee'], 'h-6 w-6') ?><span class="truncate"><?= e($card['assignee']) ?><?= $card['collabs'] ? ' +' . (int)$card['collabs'] : '' ?></span><?php else: ?>Unassigned<?php endif; ?></span>
    <?php if ($card['status'] === 'completed'): ?><span class="shrink-0 text-micro text-muted">Done</span>
    <?php elseif ($due !== ''): ?><span class="shrink-0 whitespace-nowrap text-micro <?= $late ? 'font-bold text-danger' : 'text-muted' ?>"><?= $late ? 'Overdue · ' : '' ?><?= e($due) ?></span><?php endif; ?>
  </div>
  <?php if ($moves): ?>
  <div class="board-actions relative z-10 mt-2.5">
    <button type="button" class="btn h-8 px-3 text-tiny" data-board-menu aria-haspopup="true" aria-expanded="false">Actions (<?= count($moves) ?>)</button>
    <div class="board-menu" role="menu" hidden>
      <?php foreach ($moves as $a => $m): ?><button type="button" role="menuitem" class="board-menu-item" data-act="<?= e($a) ?>" data-needs="<?= e($m['needs']) ?>"><?= e($m['label']) ?><span class="text-muted"> → <?= e(Task::STATUS[$m['to']] ?? $m['to']) ?></span></button><?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>
  <?php if ($card['timer']): ?><p class="m-0 mt-2 text-micro text-muted">⏱ Desktop timer running</p><?php endif; ?>
</article>
