<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a list of tasks read together (includes/workspace/tasks.php,
 * ws_tasks_ahead()): a task is seen, changed and drawn in a list as it is
 * when asked on its own, what the list costs does not grow with its tasks or
 * their channels, and nothing read for it is kept. The access functions
 * themselves run, on an SQLite database.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/php_run.php');
require_once(__DIR__ . '/helpers/source_reader.php');

/**
 * Runs $scenario in a process of its own over an SQLite database with the
 * product's access functions.
 *
 * People: 1 is in the team, 3 is an administrator, 4 has the board's right,
 * 5 leads department 6, 8 is outside the team. 2 writes everything.
 *
 * @param string $scenario
 * @return array|null null without SQLite
 */
function workspace_tasks_read_together_run($scenario)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$sources = '';

	foreach (array(
		'access.php'         => array('ws_person_key', 'ws_can_read_channel', 'ws_channel', 'ws_channel_rows_held', 'ws_rows_ahead_store', 'ws_row_ahead', 'ws_channels_by_ids', 'ws_channels_hold', 'ws_channel_membership', 'ws_channel_membership_rows', 'ws_can_see_task', 'ws_can_edit_task', 'ws_task_assignee_ids'),
		'frame.php'          => array('ws_thread_row_key', 'ws_thread_rows', 'ws_thread', 'ws_thread_parent_channel', 'ws_channel_is_thread'),
		'channel_stages.php' => array('ws_channel_stages', 'ws_channel_stages_read', 'ws_channel_stages_cache'),
		'task_fields.php'    => array('ws_task_fields', 'ws_task_fields_read', 'ws_task_fields_cache'),
		'tasks.php'          => array('ws_task_assignees_map', 'ws_tasks_ahead', 'ws_tasks_ahead_end', 'ws_tasks_list'),
	) as $file => $names) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);

		foreach ($names as $name) {
			pg_assert_same(1, preg_match('/^function &?' . $name . '\(.*?^\}/ms', $source, $match), $name . ' is in ' . $file);
			$sources .= ($match[0] ?? '') . "\n";
		}
	}

	$world = <<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
$sqlite = class_exists('Pdo\Sqlite') ? 'Pdo\Sqlite' : 'PDO';
$pdo = new $sqlite('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->{($sqlite === 'PDO') ? 'sqliteCreateFunction' : 'createFunction'}('FIELD', function ($value) { return (int) array_search($value, array_slice(func_get_args(), 1), true) + 1; });
$queries = 0;
function db_items($sql) { $GLOBALS['queries']++; return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_values($sql) { $GLOBALS['queries']++; return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function ws_threads_ready() { return true; }
function ws_channel_stages_ready() { return true; }
function ws_task_fields_ready() { return true; }
function ws_task_app_ready() { return false; }
function ws_task_made_by_sql() { return ''; }
function ws_direct_can_read($rights, $channel) { return (bool) ws_channel_membership($channel['id'], $rights['id']); }
function ws_talk_can_read($rights, $channel) { return (bool) ws_channel_membership($channel['id'], $rights['id']); }
function ws_audit_open($id) { return (int) $id === $GLOBALS['inspected']; }
function ws_task_live_sql($alias = '') { return ($alias ? $alias . '.' : '') . 'deleted_at = 0'; }
function ws_lead_task_departments($id) { return ($id === 5) ? array(6) : array(); }
function ws_tasks_filters_sql($filters) { return array('join' => '', 'where' => array()); }
function ws_tasks_place($row) { return $row['id']; }
function ws_tasks_with_parts($rows) { return $rows; }
function ws_task_can_delete($viewer, $task) { return ($task['channel_id'] > 0) && is_array(ws_channel($task['channel_id'])); }
function ws_people($ids) { static $kept = array(); $ids = array_map('intval', $ids); $new = array_diff($ids, $kept); if ($new) { db_items("SELECT " . implode(',', $new)); $kept = array_merge($kept, $new); } return $ids; }
function ws_task_brief($task, $assignees) { return array('id' => (int) $task['id'], 'people' => ws_people($assignees), 'stages' => ws_channel_stages($task['channel_id']), 'fields' => ws_task_fields($task['channel_id'])); }
$inspected = 0;
$viewers = array(1 => array(3, 1, 0), 3 => array(0, 1, 1), 4 => array(3, 1, 1), 5 => array(3, 1, 0), 8 => array(3, 0, 0));
foreach ($viewers as $id => $of) { $viewers[$id] = array('id' => $id, 'role' => $of[0], 'member' => (bool) $of[1], 'board' => (bool) $of[2], 'assign' => false); }
$pdo->exec("CREATE TABLE ws_channels (id INTEGER PRIMARY KEY, kind TEXT, archived_at INT DEFAULT 0);
CREATE TABLE ws_channel_members (channel_id INT, user_id INT);
CREATE TABLE ws_threads (channel_id INT, parent_channel_id INT);
CREATE TABLE ws_channel_stages (id INTEGER PRIMARY KEY, channel_id INT, name TEXT, status TEXT DEFAULT 'todo', position INT, tone TEXT DEFAULT '', work_limit INT DEFAULT 0);
CREATE TABLE ws_channel_task_fields (id INTEGER PRIMARY KEY, channel_id INT, name TEXT, options TEXT DEFAULT '[]', position INT);
CREATE TABLE ws_tasks (id INTEGER PRIMARY KEY, creator_id INT DEFAULT 2, channel_id INT DEFAULT 0, department_id INT DEFAULT 0, deleted_at INT DEFAULT 0, status TEXT DEFAULT 'todo', due_date TEXT, priority TEXT DEFAULT 'normal');
CREATE TABLE ws_task_assignees (task_id INT, user_id INT, assigned_at INT DEFAULT 0);");
function put($table, $values) { $GLOBALS['pdo']->exec("INSERT INTO $table (" . implode(', ', array_keys($values)) . ") VALUES ('" . implode("', '", $values) . "')"); return (int) $GLOBALS['pdo']->lastInsertId(); }
function channel($kind, $people, $parent = 0) {
	$id = put('ws_channels', array('kind' => $kind));
	foreach ($people as $person) { put('ws_channel_members', array('channel_id' => $id, 'user_id' => $person)); }
	if ($parent) { put('ws_threads', array('channel_id' => $id, 'parent_channel_id' => $parent)); }
	foreach (array(2, 1) as $place) { put('ws_channel_stages', array('channel_id' => $id, 'name' => "Stage $id $place", 'position' => $place)); put('ws_channel_task_fields', array('channel_id' => $id, 'name' => "Field $id $place", 'options' => '["' . $id . '"]', 'position' => $place)); }
	return $id;
}
// One task of each state, for person $me: name => id.
function tasks($me) {
	$open = channel('public', array(2)); $mine = channel('private', array(2, $me)); $left = channel('private', array(2)); $GLOBALS['last_left'] = $left;
	$in = function ($values, $person = 7) { $id = put('ws_tasks', $values + array('creator_id' => 2)); put('ws_task_assignees', array('task_id' => $id, 'user_id' => $person)); return $id; };
	return array(
		'public' => $in(array('channel_id' => $open)), 'private' => $in(array('channel_id' => $mine)), 'left' => $in(array('channel_id' => $left)), 'gone' => $in(array('channel_id' => 99999)),
		'left, on it' => $in(array('channel_id' => $left), $me), 'left, made it' => $in(array('channel_id' => $left, 'creator_id' => $me)),
		'discussion' => $in(array('channel_id' => channel('thread', array($me), $mine))), 'discussion not in' => $in(array('channel_id' => channel('thread', array(2), $open))),
		'discussion of left' => $in(array('channel_id' => channel('thread', array($me), $left))), 'discussion of gone' => $in(array('channel_id' => channel('thread', array($me), 99999))), 'discussion of none' => $in(array('channel_id' => channel('thread', array($me)))),
		'direct' => $in(array('channel_id' => channel('direct', array($me, 2)))), 'direct of others' => $in(array('channel_id' => channel('direct', array(2, 9)))), 'mailbox left' => $in(array('channel_id' => channel('mailbox', array(2)))),
		'no channel' => $in(array()), 'no channel, on it' => $in(array(), $me), 'department' => $in(array('department_id' => 6)), 'binned' => $in(array('channel_id' => $open, 'deleted_at' => 5)),
	);
}
PHP;

	$result = pg_test_php_run($world . "\neval(" . var_export($sources, true) . ");\n"
		. "require_once(PG_FUNCTIONS_DIR . '/includes/workspace/rows_ahead.php');\n" . $scenario);

	if (is_array($result) && isset($result['error'])) {
		pg_assert_same('', $result['error'], 'the scenario ran');
	}

	return $result;
}

// Each task asked on its own and the same tasks in a list, for each reader.
function test_workspace_tasks_read_together_answer_as_each_task_alone()
{
	$run = workspace_tasks_read_together_run(<<<'PHP'
$out = array();
foreach (array('1' => 1, '3' => 3, 'inspecting' => 3, '4' => 4, '5' => 5, '8' => 8) as $key => $me) {
	$pdo->exec("DELETE FROM ws_tasks");
	$names = tasks($me);
	$viewer = $viewers[$me];
	$inspected = ($key === 'inspecting') ? $last_left : 0;
	$alone = array();
	foreach ($names as $name => $id) {
		$row = db_item("SELECT * FROM ws_tasks WHERE deleted_at = 0 AND id = $id");
		if ($row && ws_can_see_task($viewer, $row)) {
			$own = db_values("SELECT name FROM ws_channel_stages WHERE channel_id = " . $row['channel_id'] . " ORDER BY position");
			$fields = db_items("SELECT * FROM ws_channel_task_fields WHERE channel_id = " . $row['channel_id'] . " ORDER BY position");
			foreach ($fields as $at => $field) { $fields[$at]['options'] = json_decode($field['options'], true); }
			$alone[$name] = array(ws_can_edit_task($viewer, $row), ws_task_can_delete($viewer, $row), $own, $fields);
		}
	}
	// The memberships asked above are kept a request long: forgotten here.
	$GLOBALS['ws_membership_generation'] = ($GLOBALS['ws_membership_generation'] ?? 0) + 1;
	$listed = array_fill_keys(array_keys($alone), null); $called = array_flip($names);
	foreach (ws_tasks_list($viewer, array('scope' => 'all')) as $brief) { $listed[$called[$brief['id']]] = array($brief['can_edit'], $brief['can_delete'], array_column($brief['stages'], 'name'), $brief['fields']); }
	$out[$key] = array('alone' => $alone, 'listed' => $listed, 'left' => count(ws_rows_ahead_store()) + count(ws_channel_rows_held()));
}
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	foreach ($run as $who => $one) {
		pg_assert_same($one['alone'], $one['listed'], 'the list of ' . $who);
		pg_assert_same(0, $one['left'], 'nothing read ahead is kept');
	}

	pg_assert_same(array('public', 'private', 'left, on it', 'left, made it', 'discussion', 'direct', 'no channel, on it'), array_keys($run[1]['listed']), 'a person of the team with no more rights');
	pg_assert_false(isset($run[3]['listed']['left']), 'an administrator reads no private channel in passing');
	pg_assert_true(isset($run['inspecting']['listed']['left']), 'but the one opened for inspection');
	pg_assert_true(isset($run[4]['listed']['no channel']), 'the board\'s right');
	pg_assert_true(isset($run[5]['listed']['department']), 'the department\'s lead');
	pg_assert_same(array(), $run[8]['listed'], 'outside the team no task is shown');
}

function test_workspace_tasks_read_together_cost_does_not_grow()
{
	$run = workspace_tasks_read_together_run(<<<'PHP'
$cost = function ($me, $each) {
	$GLOBALS['pdo']->exec("DELETE FROM ws_tasks");
	for ($i = 0; $i < $each; $i++) { tasks($me); }
	$GLOBALS['ws_membership_generation'] = $me;
	$GLOBALS['queries'] = 0;
	$listed = count(ws_tasks_list($GLOBALS['viewers'][$me], array('scope' => 'all')));
	return array($GLOBALS['queries'], $listed);
};
echo json_encode(array($cost(1, 1), $cost(4, 20)));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(7, 180), array($run[0][1], $run[1][1]), 'the tasks were listed');
	pg_assert_same($run[0][0], $run[1][0], 'as many queries for 340 tasks as for 17');
	pg_assert_true($run[1][0] <= 10, 'and few: ' . $run[1][0]);
}

// What a caller held before the list stays held, and a channel written after
// the list is read as it is then.
function test_workspace_tasks_read_together_leave_what_was_held()
{
	$run = workspace_tasks_read_together_run(<<<'PHP'
$names = tasks(1);
$channel = (int) db_item("SELECT channel_id FROM ws_tasks WHERE id = " . $names['public'])['channel_id'];
$rows = db_items("SELECT * FROM ws_tasks WHERE id = " . $names['public']);
ws_rows_ahead_keep('note', array(5), array(5 => array('id' => 5)));
$before = ws_tasks_ahead($viewers[1], $rows, array($names['public'] => array(7)));
$queries = 0;
$out = array('during' => ws_channel($channel)['kind'], 'people' => ws_task_assignee_ids($names['public']), 'asked' => $queries);
ws_tasks_ahead_end($before);
$pdo->exec("UPDATE ws_channels SET kind = 'private' WHERE id = $channel");
$out += array('after' => ws_channel($channel)['kind'], 'store' => ws_rows_ahead_store());
echo json_encode($out);
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_same(array('public', array(7), 0), array($run['during'], $run['people'], $run['asked']), 'answered from what was read');
	pg_assert_same('private', $run['after'], 'read again after the list');
	pg_assert_same(array('note' => array(5 => array('id' => 5))), $run['store'], 'the caller\'s own rows stay');
}
