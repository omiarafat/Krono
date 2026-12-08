<?php
/**
 * Task Details page logic (plan: Task-Details + Personal-Task-Details).
 *  - A TEAM task (origin = board) is seen by people whose data scope covers its project, and always by its primary assignee and collaborators.
 *  - A PERSONAL task (origin = personal) is seen ONLY by its creator. Everyone else gets "not found" - checked in the query, not only in the page.
 *  - Status changes only through Workflow::apply(); nothing here changes a status.
 *  - Messages (conversation / notes) are plain text; only validated http(s) links become anchors.
 */
final class TaskPage {
    const MESSAGE_MAX = 4000, MAX_COLLABORATORS = 10;

    /** Personal tasks are for everyone who can work in the workspace except Viewers (read-only). */
    static function canPersonal(array $ws): bool { return ($ws['role'] ?? '') !== 'viewer' && Perm::can($ws, 'tasks.view'); }

    static function code(array $t): string { return (($t['origin'] ?? 'board') === 'personal' ? 'PT-' : 'KR-') . str_pad((string)(int)$t['id'], 3, '0', STR_PAD_LEFT); }
    static function isPersonal(array $t): bool { return ($t['origin'] ?? 'board') === 'personal'; }

    /** One task the person may open, or null (unknown id, another workspace, someone else's personal task, no access: all look the same). */
    static function load(int $id, int $uid, array $ws): ?array {
        if ($id <= 0) return null;
        $t = Db::q("SELECT t.*, p.name project_name, p.status project_status, p.leader_id, p.created_by project_creator, p.archived_at project_archived, c.name creator, a.name assignee, n.body notes
            FROM tasks t LEFT JOIN projects p ON p.id = t.project_id LEFT JOIN users c ON c.id = t.created_by LEFT JOIN users a ON a.id = t.assignee_id LEFT JOIN task_notes n ON n.task_id = t.id
            WHERE t.id = ? AND COALESCE(t.workspace_id, p.workspace_id) = ?", [$id, (int)$ws['id']])->fetch();
        if (!$t) return null;
        $t['origin'] = $t['origin'] ?: 'board';
        if ($t['origin'] === 'personal') return (int)$t['created_by'] === $uid ? $t : null;
        if (!Perm::can($ws, 'tasks.view')) return null;
        if ((int)$t['assignee_id'] === $uid) return $t;
        if (Db::q('SELECT 1 FROM task_collaborators WHERE task_id = ? AND user_id = ?', [$id, $uid])->fetchColumn()) return $t;
        if (!$t['project_id']) return null;
        [$vis, $v] = Project::visible($uid, $ws);
        return Db::q("SELECT 1 FROM projects p WHERE p.id = ? AND $vis", array_merge([(int)$t['project_id']], $v))->fetchColumn() ? $t : null;
    }

    /** The task's project in the shape Task::canAdd() reads. */
    static function project(array $t): array {
        return ['id' => $t['project_id'], 'name' => $t['project_name'], 'leader_id' => $t['leader_id'], 'created_by' => $t['project_creator'] ?? $t['created_by'], 'archived_at' => $t['project_archived']];
    }

    /** May the person edit the task (title, priority, due date, description)? Team: project rules. Personal: the owner. */
    static function canEdit(array $ws, int $uid, array $t): bool {
        if (self::isPersonal($t)) return (int)$t['created_by'] === $uid;
        return !$t['project_archived'] && Task::canAdd($ws, self::project($t), $uid);
    }
    /** Reassign or change collaborators. */
    static function canAssign(array $ws, int $uid, array $t): bool {
        return !self::isPersonal($t) && !$t['project_archived'] && $t['status'] !== 'completed' && Task::canAssign($ws, self::project($t), $uid);
    }
    /** May the person write in the conversation? The people who work on it, its managers and reviewers. */
    static function canPost(array $ws, int $uid, array $t): bool {
        if (self::isPersonal($t)) return (int)$t['created_by'] === $uid;
        if ((int)$t['assignee_id'] === $uid || array_key_exists($uid, self::collaborators((int)$t['id']))) return true;
        return Perm::can($ws, 'tasks.edit') || Perm::can($ws, 'board.review') || (int)$t['leader_id'] === $uid || (int)$t['project_creator'] === $uid;
    }

    /** Collaborators: user id => name. */
    static function collaborators(int $taskId): array {
        $o = []; foreach (Db::q('SELECT u.id, u.name FROM task_collaborators c JOIN users u ON u.id = c.user_id WHERE c.task_id = ? ORDER BY u.name, u.id', [$taskId])->fetchAll() as $r) $o[(int)$r['id']] = $r['name'];
        return $o;
    }

    /** The conversation (or notes), oldest first, the latest 100. */
    static function messages(int $taskId): array {
        $rows = Db::q('SELECT m.id, m.kind, m.body, m.created_at, m.user_id, u.name FROM task_messages m JOIN users u ON u.id = m.user_id WHERE m.task_id = ? ORDER BY m.id DESC LIMIT 100', [$taskId])->fetchAll();
        return array_reverse($rows);
    }

    /** Review rounds, newest first, each with who submitted, the decision, the reviewer and the feedback text. */
    static function rounds(int $taskId): array {
        return Db::q('SELECT r.round_no, r.submitted_at, r.decision, r.decided_at, s.name submitter, v.name reviewer, m.body feedback FROM task_review_rounds r JOIN users s ON s.id = r.submitted_by
            LEFT JOIN users v ON v.id = r.reviewer_id LEFT JOIN task_messages m ON m.id = r.feedback_message_id WHERE r.task_id = ? ORDER BY r.round_no DESC', [$taskId])->fetchAll();
    }

    /** The reviewer feedback to show while changes are requested: the newest round that asked for changes. */
    static function feedback(array $rounds): ?array {
        foreach ($rounds as $r) if ($r['decision'] === 'changes') return $r;
        return null;
    }

    /** Adds a line to the conversation (team) or the notes (personal). Does NOT change the status. @return string '' or an error message */
    static function post(array $ws, int $uid, array $t, string $body): string {
        if (!self::canPost($ws, $uid, $t)) return 'You do not have permission to write here.';
        $body = trim(str_replace("\r\n", "\n", $body));
        if ($body === '') return 'Write a message first.';
        if (mb_strlen($body) > self::MESSAGE_MAX) return 'Keep the message under ' . self::MESSAGE_MAX . ' characters.';
        Workflow::message((int)$t['id'], $uid, self::isPersonal($t) ? 'note' : 'update', $body);
        Db::q('UPDATE tasks SET updated_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s'), (int)$t['id']]);
        return '';
    }

    /** Changes the primary assignee. @return string '' or an error message */
    static function reassign(array $ws, int $uid, array $t, int $to): string {
        if (!self::canAssign($ws, $uid, $t)) return 'You do not have permission to reassign this task.';
        $people = Project::people((int)$t['project_id']);
        if (!isset($people[$to])) return 'Choose a member of this project.';
        if ($to === (int)$t['assignee_id']) return 'That person already has this task.';
        Db::q('UPDATE tasks SET assignee_id = ?, updated_at = ? WHERE id = ?', [$to, gmdate('Y-m-d H:i:s'), (int)$t['id']]);
        Db::q('DELETE FROM task_collaborators WHERE task_id = ? AND user_id = ?', [(int)$t['id'], $to]);   // the new assignee is not also a collaborator
        Activity::logTask((int)$t['id'], $uid, 'assignee', (string)($t['assignee'] ?? ''), $people[$to]);
        if (class_exists('Notify')) { try { Notify::assigned($ws, $uid, $t, $to, !empty($t['assignee_id'])); } catch (Throwable $e) { error_log((string)$e); } }
        return '';
    }

    /** Adds or removes a collaborator. @return string '' or an error message */
    static function collaborate(array $ws, int $uid, array $t, int $target, bool $add): string {
        if (!self::canAssign($ws, $uid, $t)) return 'You do not have permission to change the people on this task.';
        $id = (int)$t['id']; $people = Project::people((int)$t['project_id']); $have = self::collaborators($id);
        if ($add) {
            if (!isset($people[$target])) return 'Choose a member of this project.';
            if ($target === (int)$t['assignee_id']) return 'The primary assignee is already on this task.';
            if (isset($have[$target])) return 'That person is already a collaborator.';
            if (count($have) >= self::MAX_COLLABORATORS) return 'A task can have up to ' . self::MAX_COLLABORATORS . ' collaborators.';
            Db::q('INSERT INTO task_collaborators (task_id, user_id) VALUES (?, ?)', [$id, $target]);
            Activity::logTask($id, $uid, 'collaborator', '', $people[$target]);
        } else {
            if (!isset($have[$target])) return 'That person is not a collaborator.';
            Db::q('DELETE FROM task_collaborators WHERE task_id = ? AND user_id = ?', [$id, $target]);
            Activity::logTask($id, $uid, 'collaborator', $have[$target], '');
        }
        return '';
    }

    // ---------- personal tasks ----------

    /** Checks the personal task form. $projects = ids of projects the person can see (a project is optional). @return array{0:array,1:array} */
    static function validatePersonal(array $in, array $projects): array {
        $v = ['title' => trim((string)($in['title'] ?? '')), 'priority' => (string)($in['priority'] ?? 'normal'), 'due_date' => trim((string)($in['due_date'] ?? '')),
              'project_id' => (int)($in['project_id'] ?? 0), 'description' => trim((string)($in['description'] ?? ''))];
        $err = [];
        if ($v['title'] === '') $err['title'] = 'Title is required.'; elseif (mb_strlen($v['title']) > 200) $err['title'] = 'Use 200 characters or fewer.';
        if (!isset(Project::PRIORITY[$v['priority']])) $err['priority'] = 'Choose a priority.';
        if ($v['due_date'] !== '' && !(preg_match('/^\d{4}-\d{2}-\d{2}$/', $v['due_date']) && checkdate((int)substr($v['due_date'], 5, 2), (int)substr($v['due_date'], 8, 2), (int)substr($v['due_date'], 0, 4)))) $err['due_date'] = 'Enter a valid date.';
        if ($v['project_id'] && !in_array($v['project_id'], $projects, true)) $err['project_id'] = 'Choose one of your projects, or "No project".';
        if (mb_strlen($v['description']) > 2000) $err['description'] = 'Use 2000 characters or fewer.';
        return [$v, $err];
    }

    /** Creates a private personal task for the person (assigned to themselves, so time can be saved on it). @return int the new id */
    static function createPersonal(array $ws, int $uid, array $v): int {
        $now = gmdate('Y-m-d H:i:s');
        Db::q("INSERT INTO tasks (project_id, workspace_id, origin, title, description, status, priority, assignee_id, due_date, created_by, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)",
            [$v['project_id'] ?: null, (int)$ws['id'], 'personal', $v['title'], $v['description'] !== '' ? $v['description'] : null, 'todo', $v['priority'], $uid, $v['due_date'] ?: null, $uid, $now, $now]);
        return (int)Db::pdo()->lastInsertId();
    }

    /** Saves the edited fields of a personal task. */
    static function updatePersonal(array $old, array $v): void {
        Db::q('UPDATE tasks SET title = ?, description = ?, priority = ?, due_date = ?, project_id = ?, updated_at = ? WHERE id = ? AND origin = ?',
            [$v['title'], $v['description'] !== '' ? $v['description'] : null, $v['priority'], $v['due_date'] ?: null, $v['project_id'] ?: null, gmdate('Y-m-d H:i:s'), (int)$old['id'], 'personal']);
    }

    // ---------- text ----------

    /** Message text as safe HTML: escaped, line breaks kept, and only valid http(s) links become anchors (rel noopener noreferrer). */
    static function html(string $text): string {
        $out = ''; $pos = 0;
        if (preg_match_all('~https?://[^\s<>"\']+~i', $text, $m, PREG_OFFSET_CAPTURE)) {
            foreach ($m[0] as [$url, $at]) {
                $trail = ''; while ($url !== '' && strpos('.,;:!?)]}', substr($url, -1)) !== false) { $trail = substr($url, -1) . $trail; $url = substr($url, 0, -1); }
                $out .= htmlspecialchars(substr($text, $pos, $at - $pos), ENT_QUOTES, 'UTF-8');
                $ok = filter_var($url, FILTER_VALIDATE_URL) && in_array(strtolower((string)parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);
                $out .= $ok ? '<a href="' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener noreferrer" class="font-bold text-brand underline">' . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '</a>' : htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
                $out .= htmlspecialchars($trail, ENT_QUOTES, 'UTF-8'); $pos = $at + strlen($url) + strlen($trail);
            }
        }
        return nl2br($out . htmlspecialchars(substr($text, $pos), ENT_QUOTES, 'UTF-8'), false);
    }
}
