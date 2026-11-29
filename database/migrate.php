<?php
// Usage (Laragon terminal, inside website/):  php database/migrate.php
// Runs database/schema.sql. Tables that already exist are kept as they are (no data is touched); only missing tables are created.
require __DIR__ . '/../app/bootstrap.php';
if (PHP_SAPI !== 'cli') exit('CLI only.');
$db = (string)env('DB_NAME', 'krono');
if (env('APP_ENV') === 'local') {
    Db::pdo(true)->exec("CREATE DATABASE IF NOT EXISTS `$db` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
}
$pdo = Db::pdo();
$sql = preg_replace('/--[^\n]*/', '', (string)file_get_contents(__DIR__ . '/schema.sql'));
foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
    if (!preg_match('/^CREATE TABLE IF NOT EXISTS `?(\w+)`?/i', $stmt, $m)) { $pdo->exec($stmt); continue; }
    $had = Db::q('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?', [$m[1]])->fetchColumn() > 0;
    $pdo->exec($stmt);
    echo str_pad($m[1], 28), $had ? "exists (kept, data untouched)\n" : "created\n";
}
// Upgrades for tables that already exist (CREATE TABLE IF NOT EXISTS cannot add columns). Each step runs only when needed; no data is removed.
$has = fn(string $t, string $c) => (int)Db::q('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?', [$t, $c])->fetchColumn() > 0;
if (!$has('projects', 'workspace_id')) {
    $pdo->exec('ALTER TABLE projects ADD COLUMN workspace_id BIGINT UNSIGNED NULL AFTER id, ADD KEY idx_projects_ws (workspace_id), ADD CONSTRAINT fk_projects_ws FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE');
    echo str_pad('projects.workspace_id', 28), "added\n";
}
// The workspace a person is currently working in (set when they accept an invitation). NULL = their first workspace.
if (!$has('users', 'current_workspace_id')) {
    $pdo->exec('ALTER TABLE users ADD COLUMN current_workspace_id BIGINT UNSIGNED NULL');
    echo str_pad('users.current_workspace_id', 28), "added\n";
}
// Profile settings: the person's own timezone and date format (NULL / default = follow the workspace and the old look).
if (!$has('users', 'timezone')) {
    $pdo->exec('ALTER TABLE users ADD COLUMN timezone VARCHAR(64) NULL');
    echo str_pad('users.timezone', 28), "added\n";
}
if (!$has('users', 'date_format')) {
    $pdo->exec("ALTER TABLE users ADD COLUMN date_format VARCHAR(20) NOT NULL DEFAULT ''");
    echo str_pad('users.date_format', 28), "added\n";
}
// New accounts follow the workspace date format until they choose their own (the column default only; existing rows are not touched).
$pdo->exec("ALTER TABLE users ALTER COLUMN date_format SET DEFAULT ''");
// Settings: profile photo, theme and notification choices (per person).
$add = [
    ['users', 'avatar', "VARCHAR(80) NULL"], ['users', 'theme', "VARCHAR(6) NOT NULL DEFAULT 'system'"], ['users', 'notify_email', 'TINYINT(1) NOT NULL DEFAULT 1'],
    ['users', 'notify_weekly', 'TINYINT(1) NOT NULL DEFAULT 1'], ['users', 'notify_tips', 'TINYINT(1) NOT NULL DEFAULT 0'],
    // Workspace defaults (Settings > Workspace > General)
    ['workspaces', 'week_start', "VARCHAR(3) NOT NULL DEFAULT 'mon'"], ['workspaces', 'date_format', "VARCHAR(20) NOT NULL DEFAULT 'DD MMM YYYY'"],
    ['workspaces', 'time_format', "VARCHAR(2) NOT NULL DEFAULT '12'"], ['workspaces', 'language', "VARCHAR(8) NOT NULL DEFAULT 'en'"],
    // Audit Log shows whether an action worked
    ['audit_log', 'result', "VARCHAR(8) NOT NULL DEFAULT 'success'"],
    // Custom roles: which custom role a member / invitation has (their built-in 'role' column then holds the base role of the custom role's data scope)
    ['workspace_members', 'custom_role_id', 'BIGINT UNSIGNED NULL'], ['workspace_invitations', 'custom_role_id', 'BIGINT UNSIGNED NULL'],
    // Where the person worked on that sign-in (chosen in Krono Desktop at Sign In; a day with both kinds is shown as Hybrid)
    ['attendance_sessions', 'work_location', "VARCHAR(10) NOT NULL DEFAULT 'office'"],
    // Weekly days off: the workspace default (Friday) and a person's own (NULL = follow the workspace)
    ['workspace_invitations', 'team_id', 'BIGINT UNSIGNED NULL'], ['tasks', 'origin', "VARCHAR(8) NOT NULL DEFAULT 'board'"], ['tasks', 'workspace_id', 'BIGINT UNSIGNED NULL'], ['tasks', 'review_round', 'INT UNSIGNED NOT NULL DEFAULT 0'], ['workspaces', 'plan', "VARCHAR(20) NOT NULL DEFAULT 'free'"], ['workspaces', 'type', "VARCHAR(10) NOT NULL DEFAULT 'personal'"], ['workspaces', 'country', 'VARCHAR(2) NULL'], ['workspaces', 'company_name', 'VARCHAR(160) NULL'], ['workspaces', 'industry', 'VARCHAR(30) NULL'], ['workspaces', 'days_off', "VARCHAR(30) NOT NULL DEFAULT 'fri'"], ['workspace_members', 'days_off', 'VARCHAR(30) NULL'],
];
foreach ($add as [$t, $c, $def]) if (!$has($t, $c)) { $pdo->exec("ALTER TABLE `$t` ADD COLUMN `$c` $def"); echo str_pad("$t.$c", 28), "added\n"; }
// New accounts create their first workspace on the setup page. Only an old account that already owns projects but has no workspace yet gets one here, so those projects are not left without a home.
foreach (Db::q('SELECT DISTINCT u.id, u.name FROM users u JOIN projects p ON p.created_by = u.id WHERE p.workspace_id IS NULL') ->fetchAll() as $u) {
    if (Workspace::forUser((int)$u['id'])) continue;
    $first = trim((string)strtok((string)$u['name'], ' '));
    Workspace::create((int)$u['id'], ($first !== '' ? $first : 'My') . "'s Workspace", (string)env('APP_TIMEZONE', 'Asia/Dhaka'));
    echo "workspace created for old account #{$u['id']}\n";
}
// Existing projects join the workspace of the user who created them.
$n = Db::q('UPDATE projects p SET p.workspace_id = (SELECT m.workspace_id FROM workspace_members m WHERE m.user_id = p.created_by ORDER BY m.created_at LIMIT 1) WHERE p.workspace_id IS NULL')->rowCount();
if ($n) echo "projects linked to a workspace: $n\n";
// Boards & review: statuses become plain text (so In Review / Changes Requested fit), a task may have no project (personal tasks), and old rows are tidied. Nothing is deleted.
$colType = fn(string $t, string $c) => (string)Db::q('SELECT column_type FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?', [$t, $c])->fetchColumn();
if (stripos($colType('tasks', 'status'), 'enum') === 0) { $pdo->exec("ALTER TABLE tasks MODIFY status VARCHAR(20) NOT NULL DEFAULT 'todo'"); echo str_pad('tasks.status', 28), "now plain text\n"; }
if (Db::q("SELECT is_nullable FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'tasks' AND column_name = 'project_id'")->fetchColumn() === 'NO') { $pdo->exec('ALTER TABLE tasks MODIFY project_id BIGINT UNSIGNED NULL'); echo str_pad('tasks.project_id', 28), "may be empty\n"; }
$n = Db::q("UPDATE tasks SET status = 'in_review' WHERE status = 'review'")->rowCount(); if ($n) echo "tasks moved from Review to In Review: $n\n";
$n = Db::q('UPDATE tasks t JOIN projects p ON p.id = t.project_id SET t.workspace_id = p.workspace_id WHERE t.workspace_id IS NULL')->rowCount(); if ($n) echo "tasks linked to a workspace: $n\n";
$n = Db::q("UPDATE tasks t JOIN workspaces w ON w.id = t.workspace_id SET t.origin = 'personal' WHERE w.type = 'personal' AND t.origin = 'board'")->rowCount(); if ($n) echo "tasks of personal workspaces marked personal: $n\n";
if ((int)Db::q("SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'tasks' AND index_name = 'idx_tasks_ws'")->fetchColumn() === 0) { $pdo->exec('ALTER TABLE tasks ADD KEY idx_tasks_ws (workspace_id, origin)'); echo str_pad('tasks index', 28), "added\n"; }
if ((int)Db::q("SELECT COUNT(*) FROM information_schema.table_constraints WHERE table_schema = DATABASE() AND table_name = 'tasks' AND constraint_name = 'fk_tasks_ws'")->fetchColumn() === 0) { try { $pdo->exec('ALTER TABLE tasks ADD CONSTRAINT fk_tasks_ws FOREIGN KEY (workspace_id) REFERENCES workspaces(id) ON DELETE CASCADE'); } catch (Throwable $e) { echo "tasks.workspace_id key skipped: ", $e->getMessage(), "\n"; } }
echo "Done.\n";
