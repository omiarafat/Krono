<?php
/* Task Details - PERSONAL task (origin = personal). Private to its creator; nothing about teams or review is shown.
   Vars: $t $tz $tab $canEdit $failed $info (logs, feed, messages, projects, actions, locked) $personalForm $detailForm $back $user $ws */
$id = (int)$t['id']; $done = $t['status'] === 'completed'; $locked = !empty($info['locked']);
$self = fn(array $q = []) => url('/task?' . http_build_query(['id' => $id] + $q));
$muted = 'text-tiny text-muted'; $label = 'text-micro text-muted'; $linkBtn = 'cursor-pointer border-0 bg-transparent p-0 text-tiny font-bold text-brand hover:underline';
$logged = $info['logs']['seconds'] ?? 0; [$dueText, $late] = Ui::dueIn($t['due_date'], $tz);
$tabs = ['overview' => 'Overview', 'notes' => 'Notes & files', 'logs' => 'Time Logs', 'activity' => 'Activity'];
$editFill = ['id' => $id, 'title' => $t['title'], 'project_id' => (int)$t['project_id'] ?: '', 'priority' => $t['priority'], 'due_date' => (string)$t['due_date'], 'description' => (string)$t['description']];
$personalProjects = $info['projects'] ?? [];
?>
<div class="flex flex-col gap-4.5 pb-6.5">
  <a class="inline-flex w-fit items-center gap-1.5 pt-4 text-tiny font-bold text-brand no-underline hover:underline" href="<?= url('/tasks') ?>">← Back to Tasks</a>
  <div class="flex items-start justify-between gap-6 max-laptop:flex-col max-laptop:gap-4">
    <div class="min-w-0">
      <div class="mb-1.5 text-nano font-extrabold tracking-eyebrow text-brand"><?= e(mb_strtoupper((string)$ws['name'])) ?> / TASKS</div>
      <div class="flex flex-wrap items-center gap-3"><h1 class="m-0 min-w-0 break-words"><?= e($t['title']) ?></h1><?= Ui::tag('task', $t['status']) ?><?= Ui::tag('priority', $t['priority']) ?></div>
      <p class="mt-2 mb-0 text-ui text-muted">Task ID <?= e(TaskPage::code($t)) ?> <span class="mx-1.5">·</span> <strong class="text-ink">Personal</strong> · private to you</p>
    </div>
    <div class="flex shrink-0 flex-wrap items-center justify-end gap-2.5 max-laptop:justify-start">
      <?php include __DIR__ . '/_workflow.php'; ?>
      <?php if ($canEdit): ?><button type="button" class="btn" data-modal-open="personal-modal" data-fill="<?= e(json_encode($editFill)) ?>"><?= icon('settings', 16) ?> Edit Task</button><?php endif; ?>
    </div>
  </div>
  <?php if ($locked): ?><p class="m-0 rounded-xl border border-brand/40 bg-soft px-3.5 py-2.5 text-tiny text-ink"><strong>Your timer is running on this task.</strong> Stop it in Krono Desktop before changing the status.</p><?php endif; ?>

  <nav class="flex gap-6 border-b border-line" aria-label="Task sections">
    <?php foreach ($tabs as $k => $l): ?>
      <a class="-mb-px border-b-2 pt-1 pb-2.5 text-xs font-bold no-underline <?= $tab === $k ? 'border-brand text-brand' : 'border-transparent text-muted hover:text-ink' ?>" href="<?= e($self($k === 'overview' ? [] : ['tab' => $k])) ?>"<?= $tab === $k ? ' aria-current="page"' : '' ?>><?= e($l) ?></a>
    <?php endforeach; ?>
  </nav>

  <?php if ($failed): ?>
    <div class="panel-card flex flex-col items-center px-10 py-12 text-center" role="alert"><div class="mb-4 flex h-16 w-16 items-center justify-center rounded-icon bg-tag-amber/15 text-tag-amber"><?= icon('alert', 28) ?></div><h2 class="text-base">Connection interrupted</h2><p class="mt-1.5 mb-5 max-w-md text-xs leading-copy text-muted">We couldn't load the latest data. Please try again in a moment.</p><a class="btn btn-primary" href="<?= e($self($tab === 'overview' ? [] : ['tab' => $tab])) ?>">Try again</a></div>
  <?php else:
    $cards = [['user', 'Owner', 'You', 'Only you can see this', false], ['calendar', 'Due Date', Ui::date($t['due_date']), $done ? 'Completed' : $dueText, !$done && $late],
              ['calendar', 'Created', Ui::day($t['created_at'], $tz), 'By you', false], ['projects', 'Project', $t['project_name'] ?: 'No project', $t['project_name'] ? 'Linked project' : 'Optional for personal tasks', false]]; ?>
  <div class="grid grid-cols-4 gap-3.5 max-laptop:grid-cols-2 max-sm:grid-cols-1">
    <?php foreach ($cards as [$ic, $lab, $val, $meta, $warn]): ?>
      <div class="panel-card flex min-h-21 items-center gap-3 px-4.25 py-3.5"><div class="flex h-10.75 w-10.75 shrink-0 items-center justify-center rounded-icon bg-soft text-brand"><?= icon($ic) ?></div>
        <div class="min-w-0"><div class="<?= $label ?>"><?= e($lab) ?></div><div class="mt-0.5 truncate text-xs font-extrabold"><?= e($val) ?></div><div class="mt-0.5 text-micro <?= $warn ? 'font-bold text-danger' : 'text-muted' ?>"><?= e($meta) ?></div></div></div>
    <?php endforeach; ?>
  </div>

  <div class="detail-grid">
    <div class="flex min-w-0 flex-col gap-4.5">
    <?php if ($tab === 'overview'): ?>
      <section class="panel-card p-5.5" id="description">
        <div class="flex items-start justify-between gap-3"><h2>Description</h2><?php if ($canEdit): ?><button type="button" class="<?= $linkBtn ?>" data-modal-open="personal-modal" data-fill="<?= e(json_encode($editFill)) ?>">Edit description</button><?php endif; ?></div>
        <?php if ((string)$t['description'] !== ''): ?><div class="mt-3 text-xs leading-copy break-words"><?= TaskPage::html((string)$t['description']) ?></div>
        <?php else: ?><p class="mt-3 mb-0 text-xs text-muted">No notes yet. Use “Edit description” to add some.</p><?php endif; ?>
      </section>
    <?php endif; ?>
    <?php if ($tab === 'notes') include __DIR__ . '/_messages.php'; ?>

    <?php if ($tab === 'overview' || $tab === 'logs'): $lg = $info['logs']; ?>
      <section class="panel-card p-5.5" id="logs">
        <div class="flex items-start justify-between gap-3"><div><h2>Time Logs</h2><p class="mt-1 mb-0 <?= $muted ?>">Saved time entries linked to this task</p></div>
          <?php if ($tab === 'overview' && $lg['total'] > count($lg['items'])): ?><a class="text-tiny font-bold text-brand no-underline hover:underline" href="<?= e($self(['tab' => 'logs'])) ?>">View all logs →</a><?php endif; ?></div>
        <?php if (!$lg['items']): ?>
          <div class="mt-4 flex flex-col items-center rounded-xl border border-dashed border-line px-6 py-10 text-center"><div class="mb-3.5 flex h-16 w-16 -rotate-6 items-center justify-center rounded-3xl bg-soft text-brand"><?= icon('time', 26) ?></div><h3 class="m-0 text-sm">No time saved yet</h3><p class="mt-1.5 mb-0 max-w-sm text-tiny leading-copy text-muted">Start a timer in Krono Desktop.</p></div>
        <?php else: ?>
          <div class="relative mt-4 overflow-x-auto"><table class="min-w-120"><thead><tr><th>Date</th><th>Duration</th><th>Description</th></tr></thead><tbody>
            <?php foreach ($lg['items'] as $l): ?><tr><td class="whitespace-nowrap"><?= e(Ui::day($l['started_at'], $tz)) ?></td><td class="whitespace-nowrap font-bold"><?= e(fmt_hm((int)$l['duration_seconds'])) ?></td><td class="max-w-64"><?= e($l['work_description']) ?></td></tr><?php endforeach; ?>
          </tbody></table></div>
          <?php if ($tab === 'logs' && $lg['pages'] > 1): ?><div class="mt-3 flex items-center justify-between text-tiny text-muted"><span>Page <?= $lg['page'] ?> of <?= $lg['pages'] ?></span><span class="flex gap-2">
            <?php if ($lg['page'] > 1): ?><a class="btn h-8" href="<?= e($self(['tab' => 'logs', 'lpage' => $lg['page'] - 1])) ?>">← Newer</a><?php endif; ?><?php if ($lg['page'] < $lg['pages']): ?><a class="btn h-8" href="<?= e($self(['tab' => 'logs', 'lpage' => $lg['page'] + 1])) ?>">Older →</a><?php endif; ?></span></div><?php endif; ?>
          <div class="mt-3 border-t border-line pt-3 text-tiny text-muted">Total logged <strong class="text-ink"><?= e(fmt_hm($lg['seconds'])) ?></strong></div>
        <?php endif; ?>
      </section>
    <?php endif; ?>

    <?php if ($tab === 'activity'): $fd = $info['feed']; ?>
      <section class="panel-card p-5.5" id="activity"><h2>Task Activity</h2><p class="mt-1 mb-3 <?= $muted ?>">Changes to this task and the time saved on it</p>
        <?php foreach ($fd['items'] as $a): ?><div class="flex gap-3 py-2.5"><i class="mt-1.25 h-2 w-2 shrink-0 rounded-full bg-brand"></i><div class="min-w-0 text-tiny leading-copy"><strong><?= e($a['name']) ?></strong> <?= e($a['text']) ?><?php if ($a['note'] !== ''): ?><span class="block text-muted">“<?= e($a['note']) ?>”</span><?php endif; ?><span class="block text-micro text-muted"><?= e(Ui::when($a['utc'], $tz)) ?></span></div></div><?php endforeach; ?>
        <?php if ($fd['pages'] > 1): ?><div class="mt-2 flex items-center justify-between border-t border-line pt-3 text-tiny text-muted"><span>Page <?= $fd['page'] ?> of <?= $fd['pages'] ?></span><span class="flex gap-2">
          <?php if ($fd['page'] > 1): ?><a class="btn h-8" href="<?= e($self(['tab' => 'activity', 'apage' => $fd['page'] - 1])) ?>">← Newer</a><?php endif; ?><?php if ($fd['page'] < $fd['pages']): ?><a class="btn h-8" href="<?= e($self(['tab' => 'activity', 'apage' => $fd['page'] + 1])) ?>">Older →</a><?php endif; ?></span></div><?php endif; ?>
      </section>
    <?php endif; ?>
    </div>

    <aside class="flex flex-col gap-4.5">
      <section class="panel-card p-5.5">
        <h2 class="mb-3.5">Task Status</h2>
        <div class="flex flex-col gap-3.5">
          <div><div class="field-label">Current status</div><?= Ui::tag('task', $t['status']) ?></div>
          <p class="m-0 flex items-start gap-2 rounded-lg bg-soft px-3 py-2.5 text-micro leading-copy text-muted"><span class="mt-0.5 text-brand"><?= icon('shield', 14) ?></span>Simple flow: To Do → In Progress → Completed. No reviewer. It can't be changed while this task's timer is active.</p>
          <div><div class="field-label">Priority</div><?= Ui::tag('priority', $t['priority']) ?></div>
          <div><div class="field-label">Project</div><div class="text-xs"><?= e($t['project_name'] ?: 'No project') ?></div></div>
        </div>
      </section>
      <section class="panel-card p-5.5">
        <h2 class="mb-2.5">Privacy</h2>
        <p class="m-0 flex items-start gap-2.5 text-tiny leading-copy text-muted"><span class="mt-0.5 text-brand"><?= icon('shield', 16) ?></span>Only you can see this task. It never appears on the Team Board, in Project Details or in anyone else's lists.</p>
      </section>
    </aside>
  </div>
  <?php endif; ?>
</div>
<?php
if (!$failed && $canEdit) { include __DIR__ . '/_personal-modal.php'; include ROOT . '/app/Views/projects/_discard.php'; }
include ROOT . '/app/Views/partials/toast.php';
?>
<script src="<?= asset('js/krono-modals.js') ?>" defer></script>
