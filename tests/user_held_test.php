<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the way from Edit User's questions to what a person still holds:
 * the counts as links (includes/fn/user_held.php, backend.src.js), the flows
 * that name a person (includes/workspace/flow_people.php) and My Tasks by
 * person (includes/workspace/my_tasks_people.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_held.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/user_form.php');

// Runs $body in a PHP process of its own over an in-memory SQLite copy of the
// tables. Person 5 left (not in the team); 1 is an administrator who asks and
// 2 a colleague. $body fills $out, which is given back; null when PHP cannot
// be started.
function user_held_test_run($body)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '') || !extension_loaded('pdo_sqlite')) {
		pg_assert_true(true, 'no SQLite here');
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgheld');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
define('PG_FUNCTIONS_DIR', $argv[1]);
define('PG_API_PANEL', true);
define('OUTPUT_PATH', '/');
define('PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');
define('SOFTWARE_DIRECTORY', 'pinegrap');

function lang($text) { return is_array($text) ? ($text['string'] ?? 'en') : $text; }
function pg_short_time_text($timestamp) { return date('H:i', (int) $timestamp); }
function e($text) { return str_replace("'", "''", (string) $text); }
function pg_geo_label_compare($a, $b) { return strcmp($a, $b); }
function pg_schema_has($table, $column = '') { return !in_array($table . '.' . $column, array('ws_tasks.app_id', 'ws_tasks.parent_task_id', 'ws_tasks.stage_id'), true) && ($table !== 'ws_flow_shares'); }

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec("CREATE TABLE ws_tasks (id INTEGER PRIMARY KEY, title TEXT, status TEXT, priority TEXT, start_date TEXT, due_date TEXT, department_id INTEGER DEFAULT 0, channel_id INTEGER, creator_id INTEGER DEFAULT 2, deleted_at INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE ws_channels (id INTEGER, name TEXT, kind TEXT, owner_user_id INTEGER, archived_at INTEGER, updated_at INTEGER)");
$pdo->exec("INSERT INTO ws_channels VALUES (4, 'Room', 'public', 2, 0, 0), (6, 'Closed', 'private', 2, 0, 0)");
$pdo->exec("CREATE TABLE ws_task_assignees (task_id INTEGER, user_id INTEGER, assigned_at INTEGER DEFAULT 0, position INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE ws_channel_members (channel_id INTEGER, user_id INTEGER, role TEXT, joined_at INTEGER)");
$pdo->exec("INSERT INTO ws_channel_members VALUES (6, 2, 'owner', 1)");

// Person 5: in no channel, in one the administrator reads, in a private one
// they are not in, done, in the bin; and one of the colleague's alone.
foreach (array(array(1, 'todo', 0, 0, 5), array(2, 'waiting', 4, 0, 5), array(3, 'doing', 6, 0, 5), array(4, 'done', 0, 0, 5), array(5, 'todo', 0, 9, 5), array(6, 'todo', 0, 0, 2)) as $task) {
	$pdo->exec("INSERT INTO ws_tasks (id, title, status, priority, channel_id, deleted_at) VALUES ($task[0], 'Task $task[0]', '$task[1]', 'normal', $task[2], $task[3])");
	$pdo->exec("INSERT INTO ws_task_assignees (task_id, user_id) VALUES ($task[0], $task[4])");
}

$pdo->exec("CREATE TABLE ws_flows (id INTEGER, owner_id INTEGER, channel_id INTEGER DEFAULT 0, name TEXT, status TEXT, version_id INTEGER)");
$pdo->exec("CREATE TABLE ws_flow_versions (id INTEGER, graph TEXT)");
$graph = function ($kind, $config) { return json_encode(array('nodes' => array(array('id' => 'a', 'kind' => $kind, 'config' => $config)))); };

// Flow => owner, state, the graph of the version in use.
foreach (array(
	array(1, 2, 'live', $graph('task', array('assignees' => array(2, 5)))),
	array(2, 1, 'live', $graph('approval', array('approvers' => array(5)))),
	array(3, 2, 'paused', $graph('notify', array('user_ids' => array(5)))),
	array(4, 2, 'live', $graph('task', array('assign' => 'department', 'title' => 'Call 5', 'due_in' => 5))),
	array(5, 5, 'live', $graph('notify', array('user_ids' => array(5)))),
	array(6, 2, 'live', $graph('notify', array('user_ids' => array(15, 55)))),
) as $flow) {
	$pdo->exec("INSERT INTO ws_flows (id, owner_id, name, status, version_id) VALUES ($flow[0], $flow[1], 'Flow $flow[0]', '$flow[2]', " . (100 + $flow[0]) . ")");
	$pdo->exec("INSERT INTO ws_flow_versions VALUES (" . (100 + $flow[0]) . ", '" . e($flow[3]) . "')");
}

// The version flow 6 had before named the person.
$pdo->exec("INSERT INTO ws_flow_versions VALUES (90, '" . e($graph('notify', array('user_ids' => array(5)))) . "')");

function db_items($sql)
{
	try {
		return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC);
	} catch (PDOException $error) {
		if (preg_match('/no such (table|column)/', $error->getMessage()) && !preg_match('/FROM ws_(tasks|flows|task_assignees)\b/', $sql)) {
			return array();
		}

		echo $error->getMessage(), ' in ', $sql;
		exit;
	}
}
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_values($sql) { return array_map(function ($row) { return reset($row); }, db_items($sql)); }
function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : ''; }

require PG_FUNCTIONS_DIR . '/includes/fn/list_period.php';
require PG_FUNCTIONS_DIR . '/includes/fn/software_languages.php';
require PG_FUNCTIONS_DIR . '/includes/fn/ws_task_bin.php';
require PG_FUNCTIONS_DIR . '/includes/fn/ws_task_files.php';
require PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php';
require PG_FUNCTIONS_DIR . '/includes/workspace/my_tasks_people.php';
require PG_FUNCTIONS_DIR . '/includes/workspace/flow_people.php';

$viewer = array('id' => 1, 'role' => 0, 'member' => true, 'board' => true, 'assign' => true);
$out = array();
PHP;

	file_put_contents($file, "<?php\n" . $script . "\n" . $body . "\necho 'OUT:', json_encode(\$out);\n");
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' 2>&1', $lines);
	unlink($file);
	$text = implode("\n", $lines);
	$at = strpos($text, 'OUT:');
	pg_assert_true($at !== false, 'the run answered: ' . substr($text, 0, 600));

	return ($at === false) ? null : json_decode(substr($text, $at + 4), true);
}

// The count of the question reads every open task; My Tasks leaves out the
// one in a private channel, and the difference is what the question tells.
function test_my_tasks_by_person_counts_what_its_list_holds()
{
	$out = user_held_test_run(<<<'PHP'
$out['count'] = ws_my_tasks_person_count($viewer, 5);
$where = ws_my_tasks_where($viewer, ws_my_tasks_person_filters(5));
$out['listed'] = array_map('intval', db_values('SELECT t.id FROM ws_tasks t WHERE ' . $where . ' AND ' . ws_task_live_sql('t') . ' ORDER BY t.id'));
$out['inside'] = ws_my_tasks_person_count(array('id' => 2) + $viewer, 5);
$out['nobody'] = ws_my_tasks_person_count($viewer, 77);
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(1, 2), $out['listed'], 'neither done, binned, nor in a channel the reader is not in');
	pg_assert_same(2, $out['count']);
	pg_assert_same(3, $out['inside'], 'a member of the private channel sees all three');
	pg_assert_same(0, $out['nobody']);
}

function test_running_flows_of_others_that_name_a_person()
{
	$out = user_held_test_run(<<<'PHP'
$out['five'] = array_map('intval', array_column(ws_flows_naming(5), 'id'));
$out['nobody'] = ws_flows_naming(0);
$graph = function ($kind, $config) { return array('nodes' => array(array('kind' => $kind, 'config' => $config))); };
$out['fallback'] = ws_flow_graph_people($graph('task', array('assign' => 'event_person', 'fallback' => array(5))));
$out['rule'] = ws_flow_graph_people($graph('task', array('assign' => 'department', 'fallback' => array(5))));
$out['digest'] = ws_flow_graph_people($graph('task_digest', array('user_ids' => array('5', 5, 0))));
$out['broken'] = ws_flow_graph_people(null);
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(1, 2), $out['five'], 'not their own, paused, an older version, a department, nor a number inside another');
	pg_assert_same(array(), $out['nobody']);
	pg_assert_same(array(5), $out['fallback']);
	pg_assert_same(array(), $out['rule']);
	pg_assert_same(array(5), $out['digest']);
	pg_assert_same(array(), $out['broken']);
}

function test_user_left_phrases_say_what_the_reader_cannot_see()
{
	pg_assert_same(
		'What is left behind: running flows of other people that name this person: 2; open tasks given to the account: 3 (1 of them in channels you are not in).',
		pg_user_left_behind_text(array('tasks' => 3, 'named' => 2), array('tasks' => 1))
	);
	pg_assert_same(
		array('Open tasks given to this person, which stay as they are: 3 (1 of them in channels you are not in).', 'Running flows of other people that name this person: 2.'),
		pg_user_disabled_sentences(array('tasks' => 3, 'named' => 2), array('tasks' => 1))
	);

	$phrases = pg_user_left_behind_phrases(array('tasks' => 3, 'notes' => 4), 'delete');
	pg_assert_same('[["open tasks given to the account: 3","workspace_tasks.php?person=5"]]', pg_user_left_behind_links($phrases, array('tasks' => 'workspace_tasks.php?person=5', 'visits' => 'x')), 'only a kind that is named and leads somewhere');
	pg_assert_same('', pg_user_left_behind_links($phrases, array()));
	pg_assert_contains('data-confirm-links="[[&quot;a: 1&quot;,&quot;b.php&quot;]]"', pg_user_delete_question_button(pg_user_form_delete_button(true), 'a: 1', array(), '[["a: 1","b.php"]]'));
}

function test_user_held_kinds_open_by_right()
{
	foreach (array('bookings', 'campaigns', 'keys') as $kind) {
		pg_assert_true(pg_user_held_open($kind, false, false), $kind . ' without the Workspace');
	}

	foreach (array('visits', 'waiting', 'tasks') as $kind) {
		pg_assert_false(pg_user_held_open($kind, false, true), $kind . ' outside the team');
		pg_assert_false(pg_user_held_open($kind, true, false), $kind . ' while the Workspace is off');
		pg_assert_true(pg_user_held_open($kind, true, true));
	}

	pg_assert_true(pg_user_held_open('named', true, false), 'flows run without the Workspace');
	pg_assert_false(pg_user_held_open('named', false, true));
	pg_assert_false(pg_user_held_open('notes', true, true), 'only the person opens their notes');
}

// The screen asks what Edit User asks: the manager area and the role.
function test_user_held_screen_keeps_the_roles_of_edit_user()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/user_held.php');

	pg_assert_contains("validate_area_access(\$user, 'manager');", $source);
	pg_assert_contains('pg_user_held_account(', $source);
	pg_assert_true(strpos($source, 'pg_user_held_account(') < strpos($source, 'pg_user_held_rows('), 'refused before anything is read');

	$rule = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/user_held.php');
	$rule = substr($rule, strpos($rule, 'function pg_user_held_account('));
	$rule = substr($rule, 0, strpos($rule, "\n}"));
	pg_assert_contains("((int) \$user['role'] > 0) && ((int) \$user['role'] >= (int) \$person['user_role'])", $rule);
	pg_assert_true(strpos($rule, "output_error(lang('Access denied')") < strpos($rule, 'return $person;'));
}

function test_confirm_message_links_its_words()
{
	if (!function_exists('exec') || (trim((string) @shell_exec('command -v node')) === '')) {
		pg_assert_true(true, 'no node here');
		return;
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	pg_assert_same(1, preg_match('/^function pgConfirmLinked\(.*?^}$/ms', $source, $match));

	$file = tempnam(sys_get_temp_dir(), 'pgconf');
	file_put_contents($file, $match[0] . '
var esc = function (s) { return String(s).replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/"/g, "&quot;"); };
console.log(JSON.stringify([
	pgConfirmLinked("Left <b>: a: 1; b: 2.", [["b: 2", "y?a=1&b=2"], ["a: 1", "x"], ["gone", "z"]], esc),
	pgConfirmLinked("Plain & simple", null, esc)
]));');
	$answer = json_decode((string) shell_exec('node ' . escapeshellarg($file)), true);
	unlink($file);

	pg_assert_same('Left &lt;b>: <a href="x" target="_blank" rel="noopener">a: 1</a>; <a href="y?a=1&amp;b=2" target="_blank" rel="noopener">b: 2</a>.', $answer[0]);
	pg_assert_same('Plain &amp; simple', $answer[1]);
}
