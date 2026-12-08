<?php
/** Tasks page and the task forms (used from the Tasks page and from Project Details). */
final class TaskController {
    private static function who(): array { $u = Auth::user(); if (!$u) redirect('/login'); return [$u, Workspace::ensureFor((int)$u['id'])]; }

    /** Where a form came from. Only our own pages are accepted. @return array{0:string,1:array} [redirect path, ['project', id] or ['task', id] or ['tasks', filters]] */
    private static function back(): array {
        $b = (string)($_POST['back'] ?? '');
        if (preg_match('/^\/project\?id=(\d+)$/', $b, $m)) return [$b, ['project', (int)$m[1]]];
        if (preg_match('/^\/task\?id=(\d+)(&tab=(logs|activity|conversation|rounds|notes))?$/', $b, $m)) return [$b, ['task', (int)$m[1]]];
        parse_str((string)parse_url($b, PHP_URL_QUERY), $q);
        $f = Task::cleanFilters(str_starts_with($b, '/tasks') ? $q : []);
        return [Task::path($f), ['tasks', $f]];
    }

    /** The tab a task form was sent from (its "back" address). */
    private static function tabOf(): string { return preg_match('/&tab=(logs|activity|conversation|rounds|notes)$/', (string)($_POST['back'] ?? ''), $m) ? $m[1] : 'overview'; }

    // ---------- list ----------

    /** $form = a task form that came back with errors (its modal reopens with the values kept). */
    private static function page(array $u, array $ws, array $f, ?array $form = null): void {
        $uid = (int)$u['id']; $list = null; $projects = []; $failed = false;
        try { $list = Task::listing($uid, $ws, $f); $projects = Task::projectNames($uid, $ws); }
        catch (Throwable $e) { error_log((string)$e); $failed = true; }
        render('tasks/index', ['title' => 'Tasks', 'user' => $u, 'nav' => 'tasks', 'crumb' => 'Tasks', 'ws' => $ws, 'tz' => Workspace::tz($ws), 'f' => $f, 'list' => $list,
            'projects' => $projects, 'failed' => $failed, 'personalForm' => $form && ($form['kind'] ?? '') === 'personal' ? $form : null, 'canPersonal' => TaskPage::canPersonal($ws),
            'solo' => ($ws['type'] ?? '') === 'personal', 'back' => Task::path($f)], 'app');
    }

    static function index(): void { [$u, $ws] = self::who(); if (EverywhereController::wants($u)) { EverywhereController::show('tasks', $u); return; } Perm::gate($ws, 'tasks.view', $u, 'tasks', 'Tasks'); self::page($u, $ws, Task::cleanFilters($_GET)); }

    /** Shows the page a form came from again, with the form (and its errors) reopened. */
    private static function rerender(array $u, array $ws, array $ctx, array $form): void {
        $uid = (int)$u['id'];
        if ($ctx[0] === 'project' && ($pr = Project::find($ctx[1], $uid, $ws))) ProjectController::details($u, $ws, $pr, 'all', 1, null, $form);
        elseif ($ctx[0] === 'task' && ($t = TaskPage::load($ctx[1], $uid, $ws))) self::details($u, $ws, $t, self::tabOf(), $form);
        else self::page($u, $ws, $ctx[0] === 'tasks' ? $ctx[1] : Task::cleanFilters([]), $form);
    }

    // ---------- create / edit ----------

    /** Create (no id) or edit (id). Owner / Admin / Manager, or the project's leader / creator. */
    static function save(): void {
        [$u, $ws] = self::who(); $uid = (int)$u['id']; [$back, $ctx] = self::back();
        $id = (int)($_POST['id'] ?? 0); $old = null;
        if ($id) { $old = Task::find($id, $uid, $ws); if ($old && (Db::q('SELECT origin FROM tasks WHERE id = ?', [$id])->fetchColumn() ?: 'board') !== 'board') $old = null; $p = $old ? Task::projectOf($old) : null; }
        elseif ((int)($_POST['project_id'] ?? 0)) $p = Project::find((int)$_POST['project_id'], $uid, $ws);
        else {   // a new task without a project: show the form again
            [$v, $err] = Task::validate($_POST, []); $err['project_id'] = 'This field is required.'; $v['assignee_id'] = 0; unset($err['assignee_id']);
            http_response_code(422); $form = ['id' => 0, 'values' => $v + ['project_id' => ''], 'errors' => $err];
            self::rerender($u, $ws, $ctx, $form); return;
        }
        if (!$p) self::denied($back, 'That task is not available.');
        if ($p['archived_at'] || !Task::canAdd($ws, $p, $uid)) self::denied($back);
        $pid = (int)$p['id'];
        [$v, $err] = Task::validate($_POST, array_keys(Project::people($pid)));
        if (!isset($err['assignee_id']) && (int)$v['assignee_id'] !== ($old ? (int)$old['assignee_id'] : 0) && (int)$v['assignee_id'] !== $uid && !Task::canAssign($ws, $p, $uid)) $err['assignee_id'] = 'You are not allowed to assign tasks to other people.';
        $v['status'] = $old ? (string)$old['status'] : 'todo';   // a status changes only through the workflow buttons (Workflow::apply)
        $fail = function (array $extra) use ($u, $ws, $ctx, $id, $pid, $v, $err) {
            self::rerender($u, $ws, $ctx, ['id' => $id, 'values' => $v + ['project_id' => $pid], 'errors' => $err] + $extra);
        };
        if ($err) { http_response_code(422); $fail([]); return; }
        try {
            if ($old) {
                Task::update($old, $v); Activity::log((int)$ws['id'], $pid, $uid, $v['status'] === 'completed' && $old['status'] !== 'completed' ? 'task_completed' : 'task_updated', $v['title']);
                foreach (Task::changes($old, $v, Project::people($pid)) as [$type, $from, $to]) Activity::logTask($id, $uid, $type, $from, $to);
            }
            else { Task::create($pid, $uid, $v); Activity::log((int)$ws['id'], $pid, $uid, 'task_created', $v['title']); }
        } catch (Throwable $e) { error_log((string)$e); http_response_code(500); $fail(['failed' => true]); return; }
        $old ? flash('ok', 'Changes to “' . $v['title'] . '” were saved.', 'Task updated') : flash('ok', '“' . $v['title'] . '” was added to ' . $p['name'] . '.', 'Task created successfully');
        redirect($back . ($ctx[0] === 'project' ? '#tasks' : ''));
    }

    // ---------- quick complete / delete ----------

    /** The round checkbox on a row. Team tasks follow the review workflow, so the box cannot complete them; personal tasks complete / reopen through the workflow. */
    static function toggle(): void {
        [$u, $ws] = self::who(); $uid = (int)$u['id']; [$back] = self::back();
        $t = TaskPage::load((int)($_POST['id'] ?? 0), $uid, $ws);
        if (!$t) self::denied($back, 'That task is not available.', 'Not available');
        if (!TaskPage::isPersonal($t)) { flash('error', 'Team tasks change status with the buttons on the task page (Submit for Review, Approve…).', 'Use the task actions'); redirect($back); }
        $r = Workflow::apply($ws, $uid, $t, $t['status'] === 'completed' ? 'reopen' : 'complete');
        flash($r['ok'] ? 'ok' : 'error', $r['ok'] ? '“' . $t['title'] . '” is now ' . (Task::STATUS[$r['to']] ?? $r['to']) . '.' : $r['msg'], $r['ok'] ? 'Task updated' : 'Could not change the task');
        redirect($back);
    }

    /** Delete is only for tasks without saved time logs. Tasks with logs keep their history. */
    static function delete(): void {
        [$u, $ws] = self::who(); $uid = (int)$u['id']; [$back] = self::back();
        $t = Task::find((int)($_POST['id'] ?? 0), $uid, $ws);
        if (!$t || $t['project_archived'] || !Task::canDelete($ws, Task::projectOf($t), $uid)) self::denied($back);
        if (Task::logs((int)$t['id'])[0] > 0) self::denied($back, 'This task has saved time logs, so it cannot be deleted. Saved history is never removed.', 'Task kept');
        try { Task::delete($t); Activity::log((int)$ws['id'], (int)$t['project_id'], $uid, 'task_deleted', $t['title']); }
        catch (Throwable $e) { error_log((string)$e); flash('error', 'Your changes were not saved. Check your connection and try again.', 'Could not delete task'); redirect($back); }
        flash('ok', '“' . $t['title'] . '” was deleted.', 'Task deleted'); redirect($back);   // from Task Details the form sends the project page as "back"
    }

    private static function denied(string $to, string $msg = "You don't have permission to manage this resource. Contact a workspace administrator if you think this is a mistake.", string $title = 'Permission denied'): never {
        flash('error', $msg, $title); redirect($to);
    }

    // ---------- Task Details (two pages: team task / personal task) ----------

    const TABS_TEAM = ['overview', 'conversation', 'rounds', 'logs', 'activity'], TABS_PERSONAL = ['overview', 'notes', 'logs', 'activity'];

    /** $form = a form that came back with errors: the edit-task form, the description form ('kind' => 'details') or the personal edit form ('kind' => 'personal'). */
    private static function details(array $u, array $ws, array $t, string $tab, ?array $form = null): void {
        $uid = (int)$u['id']; $tz = Workspace::tz($ws); $personal = TaskPage::isPersonal($t); $id = (int)$t['id'];
        $tab = in_array($tab, $personal ? self::TABS_PERSONAL : self::TABS_TEAM, true) ? $tab : 'overview';
        $canEdit = TaskPage::canEdit($ws, $uid, $t); $failed = false; $data = [];
        try {
            $data = ['logs' => Task::logsPage($id, $tab === 'logs' ? max(1, (int)($_GET['lpage'] ?? 1)) : 1, $tab === 'logs' ? 12 : 3),
                'feed' => $tab === 'activity' ? Activity::taskFeed($t, max(1, (int)($_GET['apage'] ?? 1)), 10) : null,
                'actions' => Workflow::available($ws, $uid, $t), 'locked' => Task::timerActive($id, $uid)];
            if (!$personal) {
                $pid = (int)$t['project_id']; $rounds = TaskPage::rounds($id);
                $data += ['people' => Project::people($pid), 'counts' => Task::counts($pid), 'collabs' => TaskPage::collaborators($id), 'rounds' => $rounds, 'feedback' => TaskPage::feedback($rounds),
                    'canAssign' => TaskPage::canAssign($ws, $uid, $t), 'canPost' => TaskPage::canPost($ws, $uid, $t), 'messages' => $tab === 'conversation' ? TaskPage::messages($id) : [],
                    'role' => $t['assignee_id'] ? (string)Db::q('SELECT role FROM workspace_members WHERE workspace_id = ? AND user_id = ?', [(int)$ws['id'], (int)$t['assignee_id']])->fetchColumn() : ''];
            } else {
                $data += ['messages' => $tab === 'notes' ? TaskPage::messages($id) : [], 'projects' => Task::projectNames($uid, $ws)];
            }
        } catch (Throwable $e) { error_log((string)$e); $failed = true; }
        $back = '/task?id=' . $id . ($tab === 'overview' ? '' : '&tab=' . $tab);
        $common = ['title' => $t['title'], 'user' => $u, 'nav' => 'tasks', 'ws' => $ws, 't' => $t, 'tz' => $tz, 'tab' => $tab, 'canEdit' => $canEdit, 'failed' => $failed, 'info' => $data, 'back' => $back,
            'detailForm' => $form && ($form['kind'] ?? '') === 'details' ? $form : null];
        if ($personal) {
            render('tasks/show-personal', $common + ['crumb' => 'Tasks', 'crumburl' => url('/tasks'), 'crumb2' => $t['title'], 'personalForm' => $form && ($form['kind'] ?? '') === 'personal' ? $form : null], 'app'); return;
        }
        render('tasks/show', $common + ['crumb' => 'Projects', 'crumb2' => $t['project_name'], 'crumb2url' => url('/project?id=' . (int)$t['project_id']), 'crumb3' => $t['title'],
            'canDelete' => $canEdit && Task::canDelete($ws, TaskPage::project($t), $uid), 'taskForm' => $form && !in_array($form['kind'] ?? '', ['details', 'personal'], true) ? $form : null], 'app');
    }

    /** Task Details. Unknown id, another workspace, someone else's personal task and "no access" all give the same not-found page. */
    static function show(): void {
        [$u, $ws] = self::who(); Perm::gate($ws, 'tasks.view', $u, 'tasks', 'Tasks');
        $t = TaskPage::load((int)($_GET['id'] ?? 0), (int)$u['id'], $ws);
        if (!$t) { http_response_code(404); render('tasks/not-found', ['title' => 'Task not found', 'user' => $u, 'nav' => 'tasks', 'crumb' => 'Tasks'], 'app'); return; }
        self::details($u, $ws, $t, (string)($_GET['tab'] ?? 'overview'));
    }

    /** "Edit description": description, notes and estimate (team) or the description of a personal task. */
    static function saveDetails(): void {
        [$u, $ws] = self::who(); $uid = (int)$u['id']; [$back, $ctx] = self::back();
        $t = TaskPage::load((int)($_POST['id'] ?? 0), $uid, $ws);
        if (!$t || $ctx[0] !== 'task') self::denied('/tasks', 'That task is not available.');
        if (!TaskPage::canEdit($ws, $uid, $t)) self::denied($back);
        [$v, $err] = Task::validateDetails($_POST);
        if ($err) { http_response_code(422); self::details($u, $ws, $t, self::tabOf(), ['kind' => 'details', 'values' => $v, 'errors' => $err]); return; }
        try {
            foreach (Task::saveDetails($t, $v, $uid) as $type) {
                if ($type === 'estimate') Activity::logTask((int)$t['id'], $uid, 'estimate', $t['estimate_minutes'] ? Ui::minutes((int)$t['estimate_minutes']) : '', $v['estimate'] ? Ui::minutes($v['estimate']) : '');
                else Activity::logTask((int)$t['id'], $uid, $type);
            }
            if ($t['project_id'] && !TaskPage::isPersonal($t)) Activity::log((int)$ws['id'], (int)$t['project_id'], $uid, 'task_updated', $t['title']);
        } catch (Throwable $e) {
            error_log((string)$e); http_response_code(500); self::details($u, $ws, $t, self::tabOf(), ['kind' => 'details', 'values' => $v, 'errors' => [], 'failed' => true]); return;
        }
        flash('ok', 'Details of “' . $t['title'] . '” were saved.', 'Task updated'); redirect($back);
    }

    // ---------- workflow, conversation, people ----------

    /** A workflow button: every change of status goes through Workflow::apply() (permission, scope, step, timer lock are checked there). */
    static function workflow(): void {
        [$u, $ws] = self::who(); $uid = (int)$u['id']; [$back] = self::back();
        $t = TaskPage::load((int)($_POST['id'] ?? 0), $uid, $ws);
        if (!$t) self::denied($back === '/tasks' ? '/tasks' : $back, 'That task is not available.', 'Not available');
        $action = (string)($_POST['action'] ?? '');
        try { $r = Workflow::apply($ws, $uid, $t, $action, ['message' => (string)($_POST['message'] ?? '')]); }
        catch (Throwable $e) { error_log((string)$e); $r = ['ok' => false, 'code' => 500, 'msg' => 'Could not save the change. Try again.']; }
        if ($r['ok']) flash('ok', $r['msg'], Workflow::LABEL[$action] ?? 'Task updated');
        else flash('error', $r['code'] . ' · ' . $r['msg'], 'Not allowed');
        redirect($back);
    }

    /** Add Update (team conversation) / Add note (personal). The status never changes. */
    static function message(): void {
        [$u, $ws] = self::who(); $uid = (int)$u['id']; [$back] = self::back();
        $t = TaskPage::load((int)($_POST['id'] ?? 0), $uid, $ws); if (!$t) self::denied($back, 'That task is not available.', 'Not available');
        try { $err = TaskPage::post($ws, $uid, $t, (string)($_POST['body'] ?? '')); } catch (Throwable $e) { error_log((string)$e); $err = 'Could not save. Try again.'; }
        if ($err !== '') flash('error', $err, 'Not saved'); else flash('ok', TaskPage::isPersonal($t) ? 'Your note was added.' : 'Your update was added. The status did not change.', 'Added');
        redirect($back);
    }

    /** Reassign the primary assignee, or add / remove a collaborator. */
    static function people(): void {
        [$u, $ws] = self::who(); $uid = (int)$u['id']; [$back] = self::back();
        $t = TaskPage::load((int)($_POST['id'] ?? 0), $uid, $ws); if (!$t) self::denied($back, 'That task is not available.', 'Not available');
        $do = (string)($_POST['do'] ?? ''); $who = (int)($_POST['user_id'] ?? 0);
        try {
            $err = match ($do) { 'reassign' => TaskPage::reassign($ws, $uid, $t, $who), 'add' => TaskPage::collaborate($ws, $uid, $t, $who, true), 'remove' => TaskPage::collaborate($ws, $uid, $t, $who, false), default => 'Choose an action.' };
        } catch (Throwable $e) { error_log((string)$e); $err = 'Could not save. Try again.'; }
        if ($err !== '') flash('error', $err, 'Not saved'); else flash('ok', $do === 'reassign' ? 'The task was reassigned.' : ($do === 'add' ? 'Collaborator added.' : 'Collaborator removed.'), 'People updated');
        redirect($back);
    }

    /** Create (no id) or edit (id) a PERSONAL task. Private to the person. */
    static function personalSave(): void {
        [$u, $ws] = self::who(); $uid = (int)$u['id']; [$back, $ctx] = self::back(); $id = (int)($_POST['id'] ?? 0); $old = null;
        if (!TaskPage::canPersonal($ws)) self::denied($back);
        if ($id) { $old = TaskPage::load($id, $uid, $ws); if (!$old || !TaskPage::isPersonal($old)) self::denied($back, 'That task is not available.', 'Not available'); }
        [$v, $err] = TaskPage::validatePersonal($_POST, array_keys(Task::projectNames($uid, $ws)));
        if ($err) { http_response_code(422); $form = ['kind' => 'personal', 'id' => $id, 'values' => $v, 'errors' => $err];
            if ($old) self::details($u, $ws, $old, self::tabOf(), $form); else self::rerender($u, $ws, $ctx, $form); return; }
        try {
            if ($old) { TaskPage::updatePersonal($old, $v); foreach (Task::changes($old, ['title' => $v['title'], 'status' => $old['status'], 'priority' => $v['priority'], 'due_date' => $v['due_date'], 'assignee_id' => (int)$old['assignee_id']], []) as [$type, $from, $to]) Activity::logTask($id, $uid, $type, $from, $to); }
            else $id = TaskPage::createPersonal($ws, $uid, $v);
        } catch (Throwable $e) { error_log((string)$e); flash('error', 'Your changes were not saved. Check your connection and try again.', 'Could not save changes'); redirect($back); }
        flash('ok', $old ? 'Changes to “' . $v['title'] . '” were saved.' : TaskPage::code(['id' => $id, 'origin' => 'personal']) . ' created as a personal task (private, not on any board).', $old ? 'Task updated' : 'Personal task created');
        redirect($old ? $back : '/task?id=' . $id);
    }
}
