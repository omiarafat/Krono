<?php
/* Workflow buttons for one task + the two small popups they need (Request changes, Reopen).
   Vars: $t $ws $user $back $info. Only steps that fit the current status are listed; the ones the person cannot do are disabled and say why on hover.
   The server decides again on every click (Workflow::apply) - this is only the display. */
$uid = (int)$user['id']; $steps = Workflow::explain($ws, $uid, $t, !empty($info['locked']));
$involved = (int)$t['assignee_id'] === $uid || Perm::can($ws, 'board.review') || Perm::can($ws, 'board.approve') || Perm::can($ws, 'board.reopen') || TaskPage::isPersonal($t);
$main = ['start', 'submit', 'approve', 'start_changes', 'resubmit', 'complete'];
$post = fn(string $action, string $label, string $cls) => '<form method="post" action="' . url('/tasks/workflow') . '" class="m-0">' . csrf_field() . '<input type="hidden" name="id" value="' . (int)$t['id'] . '"><input type="hidden" name="action" value="' . e($action) . '"><input type="hidden" name="back" value="' . e($back) . '"><button type="submit" class="' . $cls . '">' . e($label) . '</button></form>';
$shown = false;
foreach ($steps as $s) {
    if (!$s['ok'] && !$involved) continue; $shown = true;
    $cls = 'btn' . ($s['ok'] && in_array($s['action'], $main, true) ? ' btn-primary' : '');
    if (!$s['ok']) echo '<span title="' . e($s['why']) . '"><button type="button" class="btn" disabled aria-disabled="true">' . e($s['label']) . '</button></span>';
    elseif (in_array($s['action'], ['request_changes', 'reopen'], true) && !TaskPage::isPersonal($t)) echo '<button type="button" class="' . $cls . '" data-modal-open="wf-' . e($s['action']) . '">' . e($s['label']) . '</button>';
    else echo $post($s['action'], $s['label'], $cls);
}
?>
