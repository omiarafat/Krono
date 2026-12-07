<?php
/* Create / edit a PERSONAL task (private to the person). Used by the Tasks page ("Add task") and the personal Task Details page ("Edit Task").
   Vars: $personalForm (form sent back with errors: kind, id, values, errors) | null, $personalProjects (id => name), $back */
$pv = $personalForm['values'] ?? ['title' => '', 'project_id' => '', 'priority' => 'normal', 'due_date' => '', 'description' => '']; $pe = $personalForm['errors'] ?? [];
$pEditing = !empty($personalForm['id']);
$pDefaults = ['id' => '', 'title' => '', 'project_id' => '', 'priority' => 'normal', 'due_date' => '', 'description' => ''];
$perr = fn(string $k) => isset($pe[$k]) ? '<p class="field-error">' . e($pe[$k]) . '</p>' : '';
$pbad = fn(string $k) => isset($pe[$k]) ? ' aria-invalid="true"' : '';
?>
<dialog id="personal-modal" class="modal-box" data-form-modal aria-labelledby="pm-title"<?= $personalForm ? ' data-autoopen' : '' ?>>
  <form method="post" action="<?= url('/tasks/personal') ?>" novalidate data-required="title" data-defaults="<?= e(json_encode($pDefaults)) ?>">
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= $pEditing ? (int)$personalForm['id'] : '' ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
    <div class="modal-head">
      <div class="flex h-10.5 w-10.5 shrink-0 items-center justify-center rounded-xl bg-soft text-brand"><?= icon('tasks', 20) ?></div>
      <div class="flex-1"><h2 class="m-0 text-base" id="pm-title" data-m-title data-new="Create task" data-edit="Edit task"><?= $pEditing ? 'Edit task' : 'Create task' ?></h2>
        <p class="mt-1 mb-0 text-xs leading-copy text-muted"><strong class="text-ink">Personal task</strong> — private to you. No assignee, no reviewer, never on the Team Board.</p></div>
      <button type="button" class="icon-button border-transparent bg-transparent" data-modal-close aria-label="Close"><?= icon('close', 16) ?></button>
    </div>
    <div class="modal-body flex flex-col gap-3.5">
      <div><label class="field-label" for="pm-name">Task title <span class="text-danger">*</span></label><input class="field-input" id="pm-name" name="title" maxlength="200" placeholder="e.g. Plan next week" value="<?= e($pv['title']) ?>"<?= $pbad('title') ?>><?= $perr('title') ?></div>
      <div class="grid grid-cols-2 gap-3 max-sm:grid-cols-1">
        <div><label class="field-label" for="pm-project">Project</label>
          <select class="field-input" id="pm-project" name="project_id"<?= $pbad('project_id') ?>><option value="">No project</option><?php foreach ($personalProjects as $pid => $pn): ?><option value="<?= (int)$pid ?>"<?= (int)$pv['project_id'] === (int)$pid ? ' selected' : '' ?>><?= e($pn) ?></option><?php endforeach; ?></select><?= $perr('project_id') ?></div>
        <div><label class="field-label" for="pm-priority">Priority</label>
          <select class="field-input" id="pm-priority" name="priority"<?= $pbad('priority') ?>><?php foreach (Project::PRIORITY as $k => $l): ?><option value="<?= $k ?>" data-tag="<?= Ui::tone('priority', $k) ?>"<?= $pv['priority'] === $k ? ' selected' : '' ?>><?= e($l) ?></option><?php endforeach; ?></select><?= $perr('priority') ?></div>
      </div>
      <div><label class="field-label" for="pm-due">Due date</label><input class="field-input" id="pm-due" type="date" name="due_date" value="<?= e($pv['due_date']) ?>"<?= $pbad('due_date') ?>><?= $perr('due_date') ?></div>
      <div><label class="field-label" for="pm-desc">Notes</label><textarea class="field-input" id="pm-desc" name="description" rows="4" maxlength="2000" placeholder="Notes or links for yourself…"<?= $pbad('description') ?>><?= e($pv['description']) ?></textarea><?= $perr('description') ?></div>
    </div>
    <div class="modal-foot"><button type="button" class="btn" data-modal-close>Cancel</button><button type="submit" class="btn btn-primary" data-m-submit>Create task</button></div>
  </form>
</dialog>
