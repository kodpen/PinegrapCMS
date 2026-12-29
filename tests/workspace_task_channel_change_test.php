<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a Workspace task whose channel is changed: it is changed by
 * somebody who can read the channel the task is in, a save that names the
 * same channel is no change, every door writes through that one check, the
 * channel left says where the task went, and whoever goes out of a private
 * channel is told of the open tasks they stay assigned to there.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/task_channel.php');

// Runs a script against a small Workspace on SQLite and gives back what it
// leaves in $out; null when PHP or SQLite is not there. The channels:
//   2 public, 4 private (5 and 6 are in), 6 private (6 is in),
//   7 public and archived, 8 a discussion of 4 (5 is in),
//   9 private and archived (5 is in)
// The people: 5 a member, 6 the owner, 7 on the tasks and in no private
// channel, 1 an administrator in none.
function workspace_task_channel_change_test_run($body)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '') || !extension_loaded('pdo_sqlite')) {
		pg_assert_true(true, 'no SQLite here');
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $argv[1]);
define('PG_API_PANEL', true);
define('OUTPUT_PATH', '/');
define('PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');
define('SOFTWARE_DIRECTORY', 'pinegrap');

function lang($text)
{
	if (!is_array($text)) {
		return $text;
	}

	foreach (array_values((array) $text['vars']) as $index => $value) {
		$text['string'] = str_replace('{var:' . ($index + 1) . '}', $value, $text['string']);
	}

	return $text['string'];
}
function e($text) { return str_replace("'", "''", (string) $text); }
function pg_schema_has($table, $column = '') { return in_array($table, array('ws_threads', 'ws_thread_copies'), true) || (($table === 'ws_tasks') && ($column === 'deleted_at')); }
function pg_schema_column_type() { return "enum('public','private','thread')"; }
function pg_announce($event, $payload) { $GLOBALS['announced'][] = $event; }

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE ws_tasks (id INTEGER PRIMARY KEY, title TEXT, description TEXT DEFAULT '', status TEXT, priority TEXT DEFAULT 'normal', start_date TEXT, due_date TEXT, estimate_minutes INTEGER DEFAULT 0,
	department_id INTEGER DEFAULT 0, channel_id INTEGER, creator_id INTEGER DEFAULT 6, updated_at INTEGER DEFAULT 0, deleted_at INTEGER DEFAULT 0)");
$pdo->exec('CREATE TABLE ws_channels (id INTEGER, name TEXT, kind TEXT, owner_user_id INTEGER, archived_at INTEGER, last_message_id INTEGER, last_message_at INTEGER)');
$pdo->exec("INSERT INTO ws_channels VALUES (2, 'sales', 'public', 6, 0, 0, 0), (4, 'matter', 'private', 6, 0, 0, 0), (6, 'board', 'private', 6, 0, 0, 0),
	(7, 'old', 'public', 6, 99, 0, 0), (8, 'talk', 'thread', 5, 0, 0, 0), (9, 'closed', 'private', 6, 99, 0, 0)");
$pdo->exec('CREATE TABLE ws_threads (channel_id INTEGER, parent_id INTEGER, parent_channel_id INTEGER, message_id INTEGER, closed_at INTEGER)');
$pdo->exec('INSERT INTO ws_threads VALUES (8, 4, 4, 1, 0)');
$pdo->exec('CREATE TABLE ws_channel_members (channel_id INTEGER, user_id INTEGER, role TEXT, joined_at INTEGER)');
$pdo->exec("INSERT INTO ws_channel_members VALUES (4, 5, 'member', 1), (4, 6, 'owner', 1), (6, 6, 'owner', 1), (8, 5, 'member', 1), (9, 5, 'member', 1)");
$pdo->exec('CREATE TABLE ws_task_assignees (task_id INTEGER, user_id INTEGER, assigned_at INTEGER DEFAULT 0)');
$pdo->exec('CREATE TABLE user (user_id INTEGER, user_role INTEGER)');
$pdo->exec('INSERT INTO user VALUES (1, 0), (5, 3), (6, 3), (7, 3)');
$pdo->exec("CREATE TABLE ws_messages (id INTEGER PRIMARY KEY, channel_id INTEGER, sender_kind TEXT, sender_id INTEGER, kind TEXT, body TEXT, task_id INTEGER, created_at INTEGER)");
$pdo->exec("INSERT INTO ws_tasks (id, title, status, channel_id) VALUES (10, 'Draft', 'todo', 4), (11, 'Filing', 'doing', 4), (12, 'Done one', 'done', 4),
	(13, 'Elsewhere', 'todo', 2), (14, 'Loose', 'todo', 0), (15, 'Kept', 'todo', 9), (16, 'Lost', 'todo', 99)");
$pdo->exec("INSERT INTO ws_tasks (id, title, status, channel_id, deleted_at) VALUES (17, 'Binned', 'todo', 4, 50)");
$pdo->exec('INSERT INTO ws_task_assignees (task_id, user_id) VALUES (10, 7), (11, 7), (12, 7), (13, 7), (14, 7), (15, 7), (16, 7), (17, 7), (10, 5), (10, 1)');

// A table this copy does not hold answers empty, as an instance without it
// does; any other failure of a query is a failure of the test.
function db_items($sql)
{
	try {
		return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC);
	} catch (PDOException $error) {
		if (preg_match('/no such (table|column)/', $error->getMessage()) && !preg_match('/(FROM|UPDATE) ws_(tasks|messages|channels|channel_members|task_assignees)\b/', $sql)) {
			return array();
		}

		echo $error->getMessage(), ' in ', $sql;
		exit;
	}
}
// A line ends the call here: its id is read from the connection, and there is
// none.
function db($sql)
{
	db_items($sql);

	if (strpos($sql, 'INSERT INTO ws_messages') === 0) {
		throw new RuntimeException('written');
	}
}
function say($person, $task_id, $from, $to)
{
	try {
		ws_task_channel_left_say(person($person), $task_id, $from, $to);
	} catch (RuntimeException $written) {
	}
}
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_values($sql) { return array_map(function ($row) { return reset($row); }, db_items($sql)); }
function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : ''; }

function person($id) { return array('id' => $id, 'member' => true, 'role' => ($id === 1) ? 0 : 3, 'assign' => false, 'board' => false); }
function answer($person, $task_id, $data)
{
	$check = ws_task_validate(person($person), $data, ws_task($task_id));

	return $check['ok'] ? (array_key_exists('channel_id', $check['clean']) ? (int) $check['clean']['channel_id'] : 'none') : $check['field'];
}

require PG_FUNCTIONS_DIR . '/includes/fn/ws_task_bin.php';
require PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php';
require PG_FUNCTIONS_DIR . '/includes/workspace/task_channel.php';
$out = array();
PHP;

	$file = @tempnam(sys_get_temp_dir(), 'pgtaskch');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, "<?php\n" . $script . "\n" . $body . "\necho json_encode(\$out);");
	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' 2>&1', $output);
	@unlink($file);
	$result = json_decode(implode("\n", $output), true);

	return is_array($result) ? $result : array('output' => implode("\n", $output));
}

function test_workspace_task_channel_is_changed_by_a_reader_of_it()
{
	$run = workspace_task_channel_change_test_run('$out = array(
		"reader to a public one"      => answer(5, 10, array("channel_id" => 2)),
		"reader to none"              => answer(5, 10, array("channel_id" => 0)),
		"on the task, not a reader"   => answer(7, 10, array("channel_id" => 2)),
		"not a reader, to none"       => answer(7, 10, array("channel_id" => 0)),
		"not a reader, among others"  => answer(7, 10, array("title" => "A", "status" => "done", "channel_id" => "2")),
		"administrator outside"       => answer(1, 10, array("channel_id" => 2)),
		"archived, reader"            => answer(5, 15, array("channel_id" => 2)),
		"archived, not a reader"      => answer(7, 15, array("channel_id" => 2)),
		"channel gone"                => answer(7, 16, array("channel_id" => 2)),
		"public to none"              => answer(7, 13, array("channel_id" => 0)),
		"none to public"              => answer(7, 14, array("channel_id" => 2)),
		"into one not read"           => answer(7, 13, array("channel_id" => 6)),
		"into an archived one"        => answer(5, 10, array("channel_id" => 7)),
	);');

	if ($run !== null) {
		pg_assert_same(array(
			'reader to a public one'     => 2,
			'reader to none'             => 0,
			'on the task, not a reader'  => 'channel_id',
			'not a reader, to none'      => 'channel_id',
			'not a reader, among others' => 'channel_id',
			'administrator outside'      => 'channel_id',
			'archived, reader'           => 2,
			'archived, not a reader'     => 'channel_id',
			'channel gone'               => 'channel_id',
			'public to none'             => 0,
			'none to public'             => 2,
			'into one not read'          => 'channel_id',
			'into an archived one'       => 'channel_id',
		), $run, json_encode($run));
	}
}

function test_workspace_task_save_naming_the_same_channel_is_no_change()
{
	$run = workspace_task_channel_change_test_run('$out = array(
		answer(7, 10, array("status" => "done", "channel_id" => "4")),
		answer(7, 10, array("status" => "done")),
		answer(7, 15, array("status" => "done", "channel_id" => 9)),
		answer(7, 16, array("status" => "done", "channel_id" => 99)),
		answer(7, 14, array("status" => "done", "channel_id" => 0)),
		answer(5, 10, array("channel_id" => 8)),
	);');

	if ($run !== null) {
		pg_assert_same(array(4, 'none', 9, 99, 0, 4), $run, json_encode($run));
	}
}

// Each door writes through ws_task_update(), whose check is
// ws_task_update_check(); a new task has no channel to leave.
function test_workspace_task_every_door_meets_the_check()
{
	pg_assert_contains('ws_task_validate($viewer, $data, $task)', pg_test_function_source('ws_task_update_check'));
	pg_assert_contains('ws_task_update_check($viewer, $task, $data)', pg_test_function_source('ws_task_update'));
	pg_assert_contains('ws_task_validate($viewer, $data)', pg_test_function_source('ws_task_create_check'));

	$actions = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$save = substr($actions, strpos($actions, "case 'ws_task_save':"), 9000);
	pg_assert_contains('ws_task_update($viewer, $current, $fields)', $save, 'the panel');

	$api = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/api_resources.php');
	$patch = substr($api, strpos($api, 'function ws_api_tasks_update('), 3500);
	pg_assert_true((strpos($patch, 'ws_task_update_check(') !== false) && (strpos($patch, 'ws_task_update_check(') < strpos($patch, 'api_dry_run_stop(')), 'the API, a dry run too');

	pg_assert_contains('ws_task_update_check($viewer, $task, $data)', pg_test_function_source('ws_task_whole_next'), 'a proposed change, a bulk row and a flow\'s step');
	pg_assert_contains('ws_task_update($viewer, ws_task($task_id), $data)', pg_test_function_source('ws_task_whole_put'));

	// Nobody else writes the column.
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/{workspace,fn}/*.php', GLOB_BRACE) as $file) {
		pg_assert_same(0, preg_match('/UPDATE\s+`?ws_tasks`?\s+SET[^"]*\bchannel_id\s*=[^"]*\bWHERE\b/i', (string) file_get_contents($file)), basename($file));
	}
}

// A proposed change, a bulk change and a flow's step on a task that is
// there have no channel field: only a new task is given one.
function test_workspace_task_proposals_do_not_change_the_channel()
{
	$task = ws_change_types()['task'];

	pg_assert_false(isset($task['fields']['channel_id']));
	pg_assert_true(isset($task['create']['channel_id']));

	// Nor does the API's change of a task, which the MCP tool is made of.
	require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
	$takes = array();

	foreach (ws_api_routes() as $route) {
		if (in_array($route['id'], array('workspace.tasks.create', 'workspace.tasks.update'), true)) {
			$takes[$route['id']] = in_array('channel_id', array_column($route['params'], 'name'), true);
		}
	}

	pg_assert_same(array('workspace.tasks.create' => true, 'workspace.tasks.update' => false), $takes);
}

function test_workspace_task_channel_left_line()
{
	pg_assert_same('<@user:5> moved <#task:10> to another channel: <#channel:6>', ws_task_channel_left_line(5, 10, 6), 'tags, so each reader sees the name by their own rights');
	pg_assert_same('<@user:5> took <#task:10> out of this channel. It is in no channel now.', ws_task_channel_left_line(5, 10, 0));

	$run = workspace_task_channel_change_test_run('
		say(5, 10, 4, 2);
		say(5, 15, 9, 2);
		say(5, 14, 0, 2);
		say(5, 10, 4, 4);
		$out = array_map(function ($row) { return array_map("strval", $row); }, db_items("SELECT channel_id, body, task_id FROM ws_messages"));');

	if ($run !== null) {
		pg_assert_same(array(array('channel_id' => '4', 'body' => '<@user:5> moved <#task:10> to another channel: <#channel:2>', 'task_id' => '0')), $run, json_encode($run));
	}

	$update = pg_test_function_source('ws_task_update');
	pg_assert_true(strpos($update, 'ws_task_channel_left_say(') > strpos($update, 'db("UPDATE ws_tasks SET " . implode('), 'written once the task moved');
}

function test_workspace_task_channel_names_the_open_tasks_left()
{
	$run = workspace_task_channel_change_test_run('$out = array(
		ws_channel_left_task_ids(ws_channel(4), 7),
		ws_channel_left_task_ids(ws_channel(4), 6),
		ws_channel_left_task_ids(ws_channel(2), 7),
		ws_channel_left_task_ids(ws_channel(8), 5),
	);');

	if ($run !== null) {
		pg_assert_same(array(array(10, 11), array(), array(), array()), $run, json_encode($run));
	}
}

function test_workspace_task_channel_left_sentence()
{
	pg_assert_same('', ws_channel_left_tasks_text('', array()));
	pg_assert_same('You stay assigned to an open task of this channel: T-10.', ws_channel_left_tasks_text('', array(10)));
	pg_assert_same('You stay assigned to 2 open tasks of this channel: T-10, T-11.', ws_channel_left_tasks_text('', array(10, 11)));
	pg_assert_same('Ada stays assigned to an open task of this channel: T-10.', ws_channel_left_tasks_text('Ada', array(10)));
	pg_assert_same('Ada stays assigned to 7 open tasks of this channel: T-1, T-2, T-3, T-4, T-5, 2 more.', ws_channel_left_tasks_text('Ada', array(1, 2, 3, 4, 5, 6, 7)));
}

function test_workspace_task_channel_sentence_at_every_way_out()
{
	$actions = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');

	foreach (array('ws_channel_member_remove', 'ws_channel_leave') as $action) {
		$case = substr($actions, strpos($actions, "case '" . $action . "':"), 900);
		pg_assert_contains('ws_channel_left_tasks(', $case, $action);
	}

	pg_assert_contains('ws_channel_left_tasks(', pg_test_function_source('ws_command_run_leave'));

	$script = pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	pg_assert_same(5, substr_count($script, 'staysOn('), 'the helper, Remove from the channel, the two menus and /leave');

	// Left, the channel is asked for no more: the next look at it would say
	// that it is no longer open to the reader.
	pg_assert_same(1, preg_match_all('/self\.channel = null;\s+self\.reloadChannels\(0\);\s+self\.drawEmptyCenter\(\);\s+staysOn\(/', $script), '/leave');
	// The menu's Leave, whose answer may find another channel open.
	pg_assert_same(1, preg_match_all('/if \(self\.channel && \(?self\.channel\.id === channel\.id\)?\) \{\s+self\.channel = null;\s+self\.drawEmptyCenter\(\);\s+\}\s+self\.reloadChannels\(0\);\s+staysOn\(/', $script), 'Leave of the menu');
}
