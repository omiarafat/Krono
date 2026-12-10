<?php
/**
 * Task workflow (plan §6). EVERY status change of a team or personal task goes through Workflow::apply(), so the website buttons,
 * the Boards drag-and-drop and (later) the desktop app all follow the same rules, checked on the server.
 *
 * Result codes: 200 ok · 403 no permission / outside your data scope · 409 task is completed · 422 step not allowed · 423 a timer is running.
 * A team task changes status only by its PRIMARY assignee (work steps) or by a reviewer (approve / request changes / reopen).
 * Nobody reviews or approves work they are the assignee of. Personal tasks (origin = personal) belong to their creator only.
 */
final class Workflow {
    const LABEL = ['start' => 'Start Work', 'submit' => 'Submit for Review', 'approve' => 'Approve', 'request_changes' => 'Request Changes', 'resume' => 'Resume Work',
        'start_changes' => 'Start Changes', 'resubmit' => 'Resubmit', 'reopen' => 'Reopen', 'complete' => 'Mark Completed'];

    /** [from statuses] => [action, to status, kind] for team tasks. kind: work (assignee), review, approve, reopen. */
    const TEAM = [
        ['start', ['todo', 'on_hold'], 'in_progress', 'work'],
        ['submit', ['in_progress'], 'in_review', 'work'],
        ['approve', ['in_review'], 'completed', 'approve'],
        ['request_changes', ['in_review'], 'changes_requested', 'review'],
        ['resume', ['in_review'], 'in_progress', 'work'],
        ['start_changes', ['changes_requested'], 'in_progress', 'work'],
        ['resubmit', ['changes_requested'], 'in_review', 'work'],
        ['reopen', ['completed'], 'in_progress', 'reopen'],
    ];
    const PERSONAL = [
        ['start', ['todo', 'on_hold'], 'in_progress', 'owner'],
        ['complete', ['todo', 'on_hold', 'in_progress'], 'completed', 'owner'],
        ['reopen', ['completed'], 'in_progress', 'owner'],
    ];

    private static function res(bool $ok, int $code, string $msg, string $to = ''): array { return ['ok' => $ok, 'code' => $code, 'msg' => $msg, 'to' => $to]; }
    private static function now(): string { return gmdate('Y-m-d H:i:s'); }
    private static function isPersonal(array $t): bool { return ($t['origin'] ?? 'board') === 'personal'; }

    /** Is the task's primary assignee inside the person's data scope (everyone for "whole workspace", self + direct reports for "team")? */
    static function inScope(array $ws, int $uid, array $t): bool {
        $scope = Perm::scope($ws); $a = (int)($t['assignee_id'] ?? 0);
        if ($scope === 'all') return true;
        if (!$a) return false;
        return in_array($a, array_keys(TimeLog::people($uid, $ws)), true);
    }

    /** The step an action takes on this task, or null. @return array|null [action, from list, to, kind] */
    private static function step(array $t, string $action): ?array {
        foreach (self::isPersonal($t) ? self::PERSONAL : self::TEAM as $s) if ($s[0] === $action && in_array((string)$t['status'], $s[1], true)) return $s;
        return null;
    }

    /** May this person do the step? @return array|null null = yes, else a failed result */
    private static function allowed(array $ws, int $uid, array $t, array $s): ?array {
        [$action, , , $kind] = $s; $assignee = (int)($t['assignee_id'] ?? 0);
        if ($kind === 'owner') return (int)$t['created_by'] === $uid ? null : self::res(false, 403, 'This is a personal task of someone else.');
        if ($kind === 'work') return $assignee === $uid ? null : self::res(false, 403, 'Only the primary assignee can do this.');
        $perm = ['review' => 'board.review', 'approve' => 'board.approve', 'reopen' => 'board.reopen'][$kind];
        if (!Perm::can($ws, $perm)) return self::res(false, 403, 'You do not have permission to do this.');
        if ($kind !== 'reopen' && $assignee === $uid) return self::res(false, 403, 'You cannot review or approve your own work.');
        if (!self::inScope($ws, $uid, $t)) return self::res(false, 403, 'This task is outside your data scope.');
        return null;
    }

    /** Actions the person may take now, for buttons and menus: [action => label]. Inputs (reason, feedback) are still checked in apply(). */
    static function available(array $ws, int $uid, array $t): array {
        if (($t['workspace_id'] ?? $ws['id']) != $ws['id']) return [];
        $out = [];
        foreach (self::isPersonal($t) ? self::PERSONAL : self::TEAM as $s) {
            if (!in_array((string)$t['status'], $s[1], true) || self::allowed($ws, $uid, $t, $s) !== null) continue;
            $out[$s[0]] = self::LABEL[$s[0]];
        }
        return $out;
    }

    /**
     * Every step that fits the task's CURRENT status, with whether this person may do it now and, when not, why (shown on hover).
     * @return array<int,array{action:string,label:string,ok:bool,why:string,kind:string}>
     */
    static function explain(array $ws, int $uid, array $t, bool $timerRunning = false): array {
        $out = [];
        foreach (self::isPersonal($t) ? self::PERSONAL : self::TEAM as $s) {
            if (!in_array((string)$t['status'], $s[1], true)) continue;
            $d = self::allowed($ws, $uid, $t, $s); $why = $d['msg'] ?? '';
            if ($why === '' && $timerRunning && in_array($s[0], ['submit', 'resubmit'], true)) $why = 'Stop your timer in Krono Desktop before submitting this task.';
            $out[] = ['action' => $s[0], 'label' => self::LABEL[$s[0]], 'ok' => $why === '', 'why' => $why, 'kind' => $s[3]];
        }
        return $out;
    }

    /** For the board: [action => [label, to, needs]] the person may take now. needs = 'feedback' (request changes), 'reason' (reopen) or ''. */
    static function targets(array $ws, int $uid, array $t): array {
        $o = [];
        foreach (self::available($ws, $uid, $t) as $action => $label) {
            $s = self::step($t, $action); if (!$s) continue;
            $o[$action] = ['label' => $label, 'to' => $s[2], 'needs' => $action === 'request_changes' ? 'feedback' : ($action === 'reopen' ? 'reason' : '')];
        }
        return $o;
    }

    /** The action that moves the task to $to (used by drag-and-drop), or null. */
    static function actionFor(array $t, string $to): ?string {
        foreach (self::isPersonal($t) ? self::PERSONAL : self::TEAM as $s) if ($s[2] === $to && in_array((string)$t['status'], $s[1], true)) return $s[0];
        return null;
    }

    /**
     * Does one step. $in: 'message' (feedback for request_changes, reason for reopen), 'attachments' (number of files already stored for the message).
     * @return array{ok:bool,code:int,msg:string,to:string}
     */
    static function apply(array $ws, int $uid, array $t, string $action, array $in = []): array {
        if ((int)($t['workspace_id'] ?? $ws['id']) !== (int)$ws['id']) return self::res(false, 403, 'This task belongs to another workspace.');
        $personal = self::isPersonal($t);
        if (!$personal && !Perm::can($ws, 'tasks.view')) return self::res(false, 403, 'You do not have permission to do this.');
        if ($t['status'] === 'completed' && $action !== 'reopen') return self::res(false, 409, 'This task is completed. A reviewer can reopen it.');
        $s = self::step($t, $action);
        if (!$s) return self::res(false, 422, 'That step is not allowed for a task that is ' . (Task::STATUS[$t['status']] ?? $t['status']) . '.');
        if (($d = self::allowed($ws, $uid, $t, $s)) !== null) return $d;
        $msg = trim((string)($in['message'] ?? '')); $files = (int)($in['attachments'] ?? 0);
        if ($action === 'request_changes' && $msg === '' && $files < 1) return self::res(false, 422, 'Write what should change, or attach a file.');
        if ($action === 'reopen' && !$personal && $msg === '') return self::res(false, 422, 'Write a reason for reopening this task.');
        if (mb_strlen($msg) > 4000) return self::res(false, 422, 'Keep the message under 4000 characters.');
        if (in_array($action, ['submit', 'resubmit'], true) && Task::timerActive((int)$t['id'], $uid)) return self::res(false, 423, 'Stop your timer in Krono Desktop before submitting this task.');

        [, , $to] = $s; $id = (int)$t['id']; $now = self::now(); $from = (string)$t['status'];
        $pdo = Db::pdo(); $pdo->beginTransaction();
        try {
            $n = Db::q('UPDATE tasks SET status = ?, completed_at = ?, updated_at = ? WHERE id = ? AND status = ?', [$to, $to === 'completed' ? $now : null, $now, $id, $from])->rowCount();
            if (!$n) { $pdo->rollBack(); return self::res(false, 422, 'This task was just changed by someone else. Reload and try again.'); }
            if (!$personal) self::rounds($id, $uid, $action, $now, $msg, (int)($t['review_round'] ?? 0));
            $pdo->commit();
        } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); error_log((string)$e); return self::res(false, 500, 'Could not save the change. Try again.'); }

        Activity::logTask($id, $uid, 'status', Task::STATUS[$from] ?? $from, Task::STATUS[$to] ?? $to);
        if (!$personal && $t['project_id']) Activity::log((int)$ws['id'], (int)$t['project_id'], $uid, $to === 'completed' ? 'task_completed' : 'task_updated', (string)$t['title']);
        if (!$personal) { try { if (class_exists('Notify')) Notify::workflow($ws, $uid, $t, $action, $to); } catch (Throwable $e) { error_log((string)$e); } }
        return self::res(true, 200, self::LABEL[$action] . ' — the task is now ' . (Task::STATUS[$to] ?? $to) . '.', $to);
    }

    /** Review rounds and conversation lines that belong to a step (inside the transaction). */
    private static function rounds(int $id, int $uid, string $action, string $now, string $msg, int $round): void {
        if ($action === 'submit' || $action === 'resubmit') {
            $round++; Db::q('UPDATE tasks SET review_round = ? WHERE id = ?', [$round, $id]);
            Db::q('INSERT INTO task_review_rounds (task_id, round_no, submitted_by, submitted_at) VALUES (?,?,?,?)', [$id, $round, $uid, $now]);
            return;
        }
        $open = "task_id = ? AND decision IS NULL";
        if ($action === 'approve') Db::q("UPDATE task_review_rounds SET decision = 'approved', reviewer_id = ?, decided_at = ? WHERE $open", [$uid, $now, $id]);
        elseif ($action === 'resume') Db::q("UPDATE task_review_rounds SET decision = 'withdrawn', decided_at = ? WHERE $open", [$now, $id]);
        elseif ($action === 'request_changes') {
            $m = self::message($id, $uid, 'changes_requested', $msg, $now);
            Db::q("UPDATE task_review_rounds SET decision = 'changes', reviewer_id = ?, decided_at = ?, feedback_message_id = ? WHERE $open", [$uid, $now, $m, $id]);
        } elseif ($action === 'reopen') self::message($id, $uid, 'reopened', $msg, $now);
    }

    /** Adds a conversation line. @return int its id */
    static function message(int $taskId, int $uid, string $kind, string $body, ?string $now = null): int {
        Db::q('INSERT INTO task_messages (task_id, user_id, kind, body, created_at) VALUES (?,?,?,?,?)', [$taskId, $uid, $kind, $body !== '' ? $body : null, $now ?? self::now()]);
        return (int)Db::pdo()->lastInsertId();
    }
}
