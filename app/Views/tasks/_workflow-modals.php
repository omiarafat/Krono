<?php
/* Popups for Request Changes and Reopen (team tasks). Vars: $t $back. Needs krono-modals.js. */
$wf = [
    'request_changes' => ['Request changes', 'Tell the assignee what should change. They will see this as reviewer feedback.', 'What should change?', 'Describe what is missing or wrong…', 'Send feedback', 'icon' => 'alert'],
    'reopen' => ['Reopen task', 'The task goes back to In Progress. Write why it is being reopened.', 'Reason for reopening', 'For example: the client found one more issue…', 'Reopen task', 'icon' => 'refresh'],
];
foreach ($wf as $action => [$title, $sub, $label, $ph, $btn]): $id = 'wf-' . $action; ?>
<dialog id="<?= $id ?>" class="modal-box" data-form-modal aria-labelledby="<?= $id ?>-t">
  <form method="post" action="<?= url('/tasks/workflow') ?>" novalidate data-required="message" data-defaults="<?= e(json_encode(['message' => ''])) ?>">
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><input type="hidden" name="action" value="<?= e($action) ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
    <div class="modal-head">
      <div class="flex h-10.5 w-10.5 shrink-0 items-center justify-center rounded-xl bg-soft text-brand"><?= icon($wf[$action]['icon'], 20) ?></div>
      <div class="flex-1"><h2 class="m-0 text-base" id="<?= $id ?>-t"><?= e($title) ?></h2><p class="mt-1 mb-0 text-xs leading-copy text-muted"><?= e($sub) ?></p></div>
      <button type="button" class="icon-button border-transparent bg-transparent" data-modal-close aria-label="Close"><?= icon('close', 16) ?></button>
    </div>
    <div class="modal-body flex flex-col gap-3.5">
      <div><label class="field-label" for="<?= $id ?>-m"><?= e($label) ?> <span class="text-danger">*</span></label><textarea class="field-input" id="<?= $id ?>-m" name="message" maxlength="4000" rows="5" placeholder="<?= e($ph) ?>"></textarea></div>
    </div>
    <div class="modal-foot"><button type="button" class="btn" data-modal-close>Cancel</button><button type="submit" class="btn btn-primary" data-m-submit><?= e($btn) ?></button></div>
  </form>
</dialog>
<?php endforeach; ?>
