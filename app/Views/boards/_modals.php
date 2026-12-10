<?php /* Shared popup for the two steps that need words: Request Changes (feedback) and Reopen (reason). Filled and submitted by krono-board.js. */ ?>
<dialog id="board-modal" class="modal-box" aria-labelledby="board-modal-t">
  <form method="dialog" novalidate data-board-form>
    <div class="modal-head">
      <div class="flex h-10.5 w-10.5 shrink-0 items-center justify-center rounded-xl bg-soft text-brand"><?= icon('alert', 20) ?></div>
      <div class="flex-1"><h2 class="m-0 text-base" id="board-modal-t" data-m-title>Request changes</h2><p class="mt-1 mb-0 text-xs leading-copy text-muted" data-m-sub></p></div>
      <button type="button" class="icon-button border-transparent bg-transparent" data-board-cancel aria-label="Close"><?= icon('close', 16) ?></button>
    </div>
    <div class="modal-body flex flex-col gap-3.5">
      <div><label class="field-label" for="board-modal-m"><span data-m-label>What should change?</span> <span class="text-danger">*</span></label><textarea class="field-input" id="board-modal-m" name="message" maxlength="4000" rows="5"></textarea><p class="field-error" data-m-error hidden></p></div>
    </div>
    <div class="modal-foot"><button type="button" class="btn" data-board-cancel>Cancel</button><button type="submit" class="btn btn-primary" data-m-submit>Send feedback</button></div>
  </form>
</dialog>
