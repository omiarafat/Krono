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
}
