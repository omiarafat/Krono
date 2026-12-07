<?php
/* Conversation (team task) or Notes (personal task): messages + composer. Vars: $t $tz $info (messages, canPost) $back $personal.
   Messages are plain text; TaskPage::html() makes only valid http(s) links clickable. Adding a message never changes the status. */
$personal = TaskPage::isPersonal($t); $msgs = $info['messages'] ?? []; $canPost = $personal ? $canEdit : !empty($info['canPost']);
$kinds = ['changes_requested' => ['Changes requested', 'violet'], 'reopened' => ['Reopened', 'blue']];
$hint = $personal ? 'Notes are private to you.' : ($t['status'] === 'in_review' ? 'Status stays In Review — use Resume Work to continue working.' : 'Status does not change.');
?>
<section class="panel-card p-5.5" id="conversation">
  <h2><?= $personal ? 'Notes' : 'Conversation' ?></h2>
  <p class="mt-1 mb-4 text-tiny text-muted"><?= $personal ? 'Your own notes for this task.' : 'Updates from everyone working on this task.' ?></p>
  <?php if (!$msgs): ?>
    <div class="flex flex-col items-center rounded-xl border border-dashed border-line px-6 py-10 text-center">
      <div class="mb-3.5 flex h-16 w-16 -rotate-6 items-center justify-center rounded-3xl bg-soft text-brand"><?= icon('file', 26) ?></div>
      <h3 class="m-0 text-sm"><?= $personal ? 'No notes yet' : 'No messages yet' ?></h3>
      <p class="mt-1.5 mb-0 max-w-sm text-tiny leading-copy text-muted"><?= $personal ? 'Write a note to remember something about this task.' : 'Post an update to share progress or ask a question.' ?></p>
    </div>
  <?php else: foreach ($msgs as $m): ?>
    <article class="flex gap-3 border-b border-line py-3.5 first:pt-0 last:border-b-0">
      <?= Ui::avatar((string)$m['name'], 'h-8 w-8') ?>
      <div class="min-w-0 flex-1">
        <div class="flex flex-wrap items-center gap-2"><strong class="text-xs"><?= e($m['name']) ?></strong><span class="text-micro text-muted"><?= e(Ui::when($m['created_at'], $tz)) ?></span>
          <?php if (isset($kinds[$m['kind']])): ?><span class="tag tag-<?= $kinds[$m['kind']][1] ?>"><?= e($kinds[$m['kind']][0]) ?></span><?php endif; ?></div>
        <?php if ((string)$m['body'] !== ''): ?><div class="mt-1.5 text-xs leading-copy break-words"><?= TaskPage::html((string)$m['body']) ?></div><?php endif; ?>
      </div>
    </article>
  <?php endforeach; endif; ?>
  <?php if ($canPost): ?>
  <form method="post" action="<?= url('/tasks/message') ?>" class="mt-4 flex flex-col gap-2.5" novalidate>
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><input type="hidden" name="back" value="<?= e($back) ?>">
    <label class="field-label" for="msg-body"><?= $personal ? 'Add note' : 'Add update' ?></label>
    <textarea class="field-input" id="msg-body" name="body" rows="3" maxlength="<?= TaskPage::MESSAGE_MAX ?>" placeholder="<?= $personal ? 'Write a note…' : 'Write an update, a question or paste a link…' ?>"></textarea>
    <div class="flex flex-wrap items-center justify-between gap-3"><span class="text-micro text-muted"><?= e($hint) ?></span><button type="submit" class="btn btn-primary"><?= $personal ? 'Add note' : 'Add update' ?></button></div>
  </form>
  <?php endif; ?>
</section>
