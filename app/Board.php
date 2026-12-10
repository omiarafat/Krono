<?php
/**
 * Team Board data (Boards page). One board per company workspace, a VIEW over the same task records used everywhere else.
 *  - Only team tasks (origin = board) of non-archived projects; personal tasks never appear.
 *  - Scope follows the person's data scope: whole workspace = every board task; team = tasks whose primary assignee is the person or a direct report; own = only their own tasks.
 *  - Cards, summary cards, column counts, limit badges and the workload table all come from the SAME filtered list, so they always agree.
 *  - Column limits ("WIP") are a recommendation only: going over shows a warning, nothing is ever blocked.
 */
final class Board {
    const COLUMNS = ['todo' => 'To Do', 'in_progress' => 'In Progress', 'in_review' => 'In Review', 'changes_requested' => 'Changes Requested', 'completed' => 'Completed'];
    const DEFAULT_LIMITS = ['in_progress' => 4, 'in_review' => 3];
    const MAX_CARDS = 600;
    const CHIPS = ['overdue' => 'Overdue only', 'in_review' => 'In Review only', 'changes' => 'Changes Requested only'];

    /** A personal workspace has no board; everywhere else the person needs board.view. */
    static function allowed(array $ws): bool { return ($ws['type'] ?? '') !== 'personal' && Perm::can($ws, 'board.view'); }

    /** Column a status is shown in (the old "On Hold" status stays visible in To Do). */
    static function column(string $status): string { return $status === 'on_hold' ? 'todo' : (isset(self::COLUMNS[$status]) ? $status : 'todo'); }

    static function scopeLabel(array $ws): string { return ['all' => 'Whole workspace', 'team' => 'You and your direct reports', 'own' => 'Only you'][Perm::scope($ws)] ?? 'Only you'; }

    /** Cleans the filters from the address bar. @return array{q:string,project:int,assignee:int,priority:string,chip:string} */
    static function cleanFilters(array $q, array $people = [], array $projects = []): array {
        $project = (int)($q['project'] ?? 0); $assignee = (int)($q['assignee'] ?? 0); $pr = (string)($q['priority'] ?? ''); $chip = (string)($q['chip'] ?? '');
        return ['q' => mb_substr(trim((string)($q['q'] ?? '')), 0, 100), 'project' => ($projects === [] || isset($projects[$project])) ? max(0, $project) : 0,
                'assignee' => ($people === [] || isset($people[$assignee])) ? max(0, $assignee) : 0, 'priority' => isset(Project::PRIORITY[$pr]) ? $pr : '', 'chip' => isset(self::CHIPS[$chip]) ? $chip : ''];
    }

    static function filtered(array $f): bool { return $f['q'] !== '' || $f['project'] || $f['assignee'] || $f['priority'] !== '' || $f['chip'] !== ''; }

    /** "/boards?…" with only the filters that are set. */
    static function path(array $f, array $over = []): string {
        $f = array_merge($f, $over); $q = [];
        foreach (['q', 'project', 'assignee', 'priority', 'chip'] as $k) if ($f[$k] !== '' && $f[$k] !== 0) $q[$k] = $f[$k];
        return '/boards' . ($q ? '?' . http_build_query($q) : '');
    }

    // ---------- column limits ----------

    /** @return array{in_progress:int,in_review:int} */
    static function limits(int $wid): array {
        try { $r = Db::q('SELECT wip_in_progress, wip_in_review FROM board_settings WHERE workspace_id = ?', [$wid])->fetch(); } catch (Throwable $e) { $r = false; }
        return $r ? ['in_progress' => (int)$r['wip_in_progress'], 'in_review' => (int)$r['wip_in_review']] : self::DEFAULT_LIMITS;
    }

    /** Needs board.limits. 0 = no limit for that column. @return string '' on success, else a message */
    static function setLimits(array $ws, int $uid, $inProgress, $inReview): string {
        if (!self::allowed($ws) || !Perm::can($ws, 'board.limits')) return 'You do not have permission to change column limits.';
        foreach ([$inProgress, $inReview] as $v) if (!is_numeric($v) || (int)$v != $v || (int)$v < 0 || (int)$v > 99) return 'Enter a whole number from 0 to 99 (0 means no limit).';
        $wid = (int)$ws['id']; $a = (int)$inProgress; $b = (int)$inReview;
        if (Db::q('SELECT 1 FROM board_settings WHERE workspace_id = ?', [$wid])->fetchColumn()) Db::q('UPDATE board_settings SET wip_in_progress = ?, wip_in_review = ? WHERE workspace_id = ?', [$a, $b, $wid]);
        else Db::q('INSERT INTO board_settings (workspace_id, wip_in_progress, wip_in_review) VALUES (?,?,?)', [$wid, $a, $b]);
        Team::audit($wid, $uid, null, 'board_limits', "In Progress $a · In Review $b");
        return '';
    }

    /** After a move: a warning (never a block) when the column the task landed in is over its limit. '' when fine. */
    static function limitWarning(int $uid, array $ws, string $status): string {
        $col = self::column($status); $limit = self::limits((int)$ws['id'])[$col] ?? 0; if ($limit < 1) return '';
        $n = self::load($uid, $ws, self::cleanFilters([]))['cols'][$col]['count'] ?? 0;
        return $n > $limit ? self::COLUMNS[$col] . " is over its limit ($n/$limit) — warning only, the move was allowed." : '';
    }

    // ---------- the board ----------

    /** People and projects the filters may choose from: [people (id => name) in scope, projects (id => name) of the workspace]. */
    static function options(int $uid, array $ws): array {
        $projects = [];
        foreach (Db::q('SELECT id, name FROM projects WHERE workspace_id = ? AND archived_at IS NULL ORDER BY name, id', [(int)$ws['id']])->fetchAll() as $r) $projects[(int)$r['id']] = $r['name'];
        return [TimeLog::people($uid, $ws), $projects];
    }

    /**
     * Everything the page shows for one filter set.
     * @return array{cols:array,summary:array,workload:array,total:int,truncated:bool,limits:array}
     */
    static function load(int $uid, array $ws, array $f, ?DateTimeImmutable $now = null): array {
        $wid = (int)$ws['id']; $tz = Workspace::tz($ws); $today = ($now ?? new DateTimeImmutable('now', new DateTimeZone('UTC')))->setTimezone($tz)->format('Y-m-d');
        $where = "t.origin = 'board' AND COALESCE(t.workspace_id, p.workspace_id) = ? AND p.archived_at IS NULL"; $args = [$wid];
        if (Perm::scope($ws) !== 'all') { $ids = array_map('intval', array_keys(TimeLog::people($uid, $ws))); $where .= ' AND t.assignee_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')'; $args = array_merge($args, $ids); }
        if ($f['project']) { $where .= ' AND t.project_id = ?'; $args[] = $f['project']; }
        if ($f['assignee']) { $where .= ' AND t.assignee_id = ?'; $args[] = $f['assignee']; }
        if ($f['priority'] !== '') { $where .= ' AND t.priority = ?'; $args[] = $f['priority']; }
        if ($f['q'] !== '') {
            $like = '%' . strtr($f['q'], ['!' => '!!', '%' => '!%', '_' => '!_']) . '%'; $where .= " AND (t.title LIKE ? ESCAPE '!'"; $args[] = $like;
            if (preg_match('/^(?:[A-Za-z]{1,4}-)?0*(\d{1,9})$/', $f['q'], $m)) { $where .= ' OR t.id = ?'; $args[] = (int)$m[1]; }
            $where .= ')';
        }
        if ($f['chip'] === 'overdue') { $where .= " AND t.status <> 'completed' AND t.due_date IS NOT NULL AND t.due_date < ?"; $args[] = $today; }
        elseif ($f['chip'] === 'in_review') $where .= " AND t.status = 'in_review'";
        elseif ($f['chip'] === 'changes') $where .= " AND t.status = 'changes_requested'";

        $rows = Db::q("SELECT t.id, t.title, t.status, t.priority, t.assignee_id, t.due_date, t.review_round, t.project_id, t.created_by, t.workspace_id, t.origin, p.name project_name, u.name assignee,
                (SELECT COUNT(*) FROM task_collaborators c WHERE c.task_id = t.id) collabs,
                (SELECT m.body FROM task_messages m WHERE m.task_id = t.id ORDER BY m.id DESC LIMIT 1) last_note
            FROM tasks t JOIN projects p ON p.id = t.project_id LEFT JOIN users u ON u.id = t.assignee_id WHERE $where
            ORDER BY (t.due_date IS NULL), t.due_date, t.id LIMIT " . (self::MAX_CARDS + 1), $args)->fetchAll();
        $truncated = count($rows) > self::MAX_CARDS; if ($truncated) array_pop($rows);

        $limits = self::limits($wid); $cols = [];
        foreach (self::COLUMNS as $k => $label) $cols[$k] = ['key' => $k, 'label' => $label, 'cards' => [], 'count' => 0, 'limit' => $limits[$k] ?? null, 'over' => false];
        $sum = ['total' => 0, 'in_progress' => 0, 'in_review' => 0, 'overdue' => 0]; $load = [];
        foreach ($rows as $r) {
            $st = (string)$r['status']; $col = self::column($st); $done = $st === 'completed';
            $late = !$done && $r['due_date'] && $r['due_date'] < $today;
            $note = trim((string)preg_replace('/\s+/', ' ', (string)$r['last_note']));
            $card = ['id' => (int)$r['id'], 'code' => TaskPage::code($r), 'title' => $r['title'], 'status' => $st, 'priority' => $r['priority'], 'project' => $r['project_name'], 'project_id' => (int)$r['project_id'],
                'assignee' => (string)$r['assignee'], 'assignee_id' => (int)$r['assignee_id'], 'collabs' => (int)$r['collabs'], 'due' => $r['due_date'], 'late' => $late, 'round' => (int)$r['review_round'],
                'note' => mb_strlen($note) > 70 ? mb_substr($note, 0, 69) . '…' : $note, 'timer' => Task::timerActive((int)$r['id'], (int)$r['assignee_id']),
                'moves' => Workflow::targets($ws, $uid, $r)];
            $cols[$col]['cards'][] = $card; $cols[$col]['count']++;
            $sum['total']++; if ($col === 'in_progress') $sum['in_progress']++; if ($col === 'in_review') $sum['in_review']++; if ($late) $sum['overdue']++;
            $a = (int)$r['assignee_id'];
            if ($a) { $w = &$load[$a]; $w ??= ['id' => $a, 'name' => (string)$r['assignee'], 'open' => 0, 'in_progress' => 0, 'in_review' => 0, 'changes' => 0, 'overdue' => 0];
                if (!$done) $w['open']++; if ($col === 'in_progress') $w['in_progress']++; if ($col === 'in_review') $w['in_review']++; if ($col === 'changes_requested') $w['changes']++; if ($late) $w['overdue']++; unset($w); }
        }
        foreach ($cols as $k => &$c) $c['over'] = $c['limit'] !== null && (int)$c['limit'] > 0 && $c['count'] > (int)$c['limit']; unset($c);
        uasort($load, fn($x, $y) => [$y['open'], $x['name']] <=> [$x['open'], $y['name']]);
        return ['cols' => $cols, 'summary' => $sum, 'workload' => array_values($load), 'total' => $sum['total'], 'truncated' => $truncated, 'limits' => $limits];
    }
}
