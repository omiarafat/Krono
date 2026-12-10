<?php
/** Boards page: the Team Board (read side). Moves, creating tasks and column limits are added in later steps. */
final class BoardController {
    static function index(): void {
        $u = Auth::user(); if (!$u) redirect('/login');
        $uid = (int)$u['id']; $ws = Workspace::ensureFor($uid);
        // No permission (or a personal workspace) = the page does not exist for this person: same "not found" as every other hidden page.
        if (!Board::allowed($ws)) { http_response_code(404); render('errors/404', ['title' => 'Page not found', 'user' => $u, 'nav' => 'boards', 'crumb' => 'Boards'], 'app'); exit; }
        $f = Board::cleanFilters([]); $b = null; $people = $projects = []; $failed = false;
        try {
            [$people, $projects] = Board::options($uid, $ws); $f = Board::cleanFilters($_GET, $people, $projects); $b = Board::load($uid, $ws, $f);
        } catch (Throwable $e) { error_log((string)$e); $failed = true; }
        render('boards/index', ['title' => 'Boards', 'user' => $u, 'nav' => 'boards', 'crumb' => 'Boards', 'ws' => $ws, 'tz' => Workspace::tz($ws), 'f' => $f, 'b' => $b, 'people' => $people, 'projects' => $projects, 'failed' => $failed], 'app');
    }

    /** POST /boards/move: one workflow step from a drag-and-drop (to = target status) or the Actions menu (action). Answers JSON; the server decides, the page only asks. */
    static function move(): void {
        header('Content-Type: application/json; charset=utf-8');
        $out = function (int $code, array $body) { http_response_code($code); echo json_encode($body, JSON_UNESCAPED_UNICODE); exit; };
        $u = Auth::user(); if (!$u) $out(401, ['ok' => false, 'msg' => 'Please sign in again.']);
        $uid = (int)$u['id']; $ws = Workspace::ensureFor($uid);
        if (!Board::allowed($ws)) $out(404, ['ok' => false, 'msg' => 'That page is not available.']);
        $t = TaskPage::load((int)($_POST['id'] ?? 0), $uid, $ws);
        if (!$t || TaskPage::isPersonal($t)) $out(404, ['ok' => false, 'msg' => 'That task is not available.']);
        $action = (string)($_POST['action'] ?? ''); $to = (string)($_POST['to'] ?? '');
        if ($action === '') {
            $action = (string)Workflow::actionFor($t, $to);
            if ($action === '') $out(422, ['ok' => false, 'code' => 422, 'msg' => 'Not allowed: ' . (Task::STATUS[$t['status']] ?? $t['status']) . ' → ' . (Task::STATUS[$to] ?? $to) . ' is not a workflow step. Use the task actions.']);
        }
        try { $r = Workflow::apply($ws, $uid, $t, $action, ['message' => (string)($_POST['message'] ?? '')]); }
        catch (Throwable $e) { error_log((string)$e); $r = ['ok' => false, 'code' => 500, 'msg' => 'Could not save the change. Try again.', 'to' => '']; }
        if (!$r['ok']) $out((int)$r['code'] ?: 422, ['ok' => false, 'code' => $r['code'], 'msg' => $r['code'] . ' · ' . $r['msg']]);
        $warn = ''; try { $warn = Board::limitWarning($uid, $ws, (string)$r['to']); } catch (Throwable $e) { error_log((string)$e); }
        $out(200, ['ok' => true, 'code' => 200, 'msg' => ($t['title'] ?? 'Task') . ' — ' . $r['msg'], 'to' => $r['to'], 'warn' => $warn]);
    }
}
