<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Hand over the work" on Edit User (user_hand_over.php,
 * includes/fn/user_hand_over.php, includes/workspace/work_handed.php): what
 * of a person's open tasks and customer visits goes to a colleague, what
 * stays and why, how a long list goes on, and that the bell rings once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_hand_over.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/work_handed.php');

// Runs $body in a PHP process of its own over an in-memory SQLite copy of the
// tables. Person 5 leaves, 6 takes over, 1 (an administrator) hands over, 8 is
// on some of the records too. $body fills $out, which is given back; null
// when PHP cannot be started. ws_notify() cannot write here, so a task that
// rang the bell by itself ends the run.
function user_hand_over_test_run($body)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '') || !extension_loaded('pdo_sqlite')) {
		pg_assert_true(true, 'no SQLite here');
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgover');

	if ($file === false) {
		return null;
	}

	$script = <<<'PHP'
date_default_timezone_set('UTC');
define('PG_FUNCTIONS_DIR', $argv[1]);
define('PG_API_PANEL', true);
define('OUTPUT_PATH', '/');
define('PATH', '/');
define('OUTPUT_SOFTWARE_DIRECTORY', 'pinegrap');
define('SOFTWARE_DIRECTORY', 'pinegrap');
define('WORKSPACE_ENABLED', true);
define('WS_DAY_MINUTES', 480);
define('WS_WORKDAYS', 31);

class db { public static $con = true; }

$announced = array();

function lang($text) { return is_array($text) ? ($text['string'] ?? 'en') : $text; }
function e($text) { return str_replace("'", "''", (string) $text); }
function pg_geo_label_compare($a, $b) { return strcmp($a, $b); }
function pg_short_time_text($timestamp) { return date('H:i', (int) $timestamp); }
function pg_contact_owner_sql($user_id, $column) { return $column . " IN (SELECT contact_id FROM opened WHERE user_id = '" . (int) $user_id . "')"; }
function pg_announce($event, $payload) { $GLOBALS['announced'][] = $event . ':' . $payload['id']; }
function pg_schema_has($table, $column = '')
{
	$columns = array_column($GLOBALS['pdo']->query('PRAGMA table_info(' . $table . ')')->fetchAll(PDO::FETCH_ASSOC), 'name');

	return ($column === '') ? (bool) $columns : in_array($column, $columns, true);
}
function pg_schema_column_type() { return ''; }
function pg_user_has_ws_columns() { return true; }
function pg_user_has_disabled_at() { return true; }
function pg_initials_avatar_url() { return ''; }
function pg_initials($name) { return substr($name, 0, 1); }
function pg_initials_tone() { return 0; }
function pg_person_name($first, $last, $username = '') { return (string) ($first ?: $username); }

require_once PG_FUNCTIONS_DIR . '/../tests/helpers/sqlite.php';
$free = function () { return 1; };
$pdo = pg_test_sqlite(array('GET_LOCK' => $free, 'RELEASE_LOCK' => $free));
$pdo->exec("CREATE TABLE user (user_id INTEGER, user_role INTEGER, user_username TEXT, user_manage_contacts INTEGER DEFAULT 1, manage_workspace INTEGER DEFAULT 1, manage_workspace_assign INTEGER DEFAULT 0, manage_workspace_board INTEGER DEFAULT 0, manage_workspace_settings INTEGER DEFAULT 0, user_online_timestamp INTEGER DEFAULT 0, user_contact INTEGER DEFAULT 0, timezone TEXT DEFAULT '', user_disabled_at INTEGER DEFAULT 0)");
$pdo->exec("INSERT INTO user (user_id, user_role, user_username) VALUES (1, 0, 'ada'), (5, 3, 'ben'), (6, 3, 'cem'), (8, 3, 'eda')");
$pdo->exec("CREATE TABLE opened (user_id INTEGER, contact_id INTEGER)");
$pdo->exec("INSERT INTO opened VALUES (6, 70)");
$pdo->exec("CREATE TABLE contacts (id INTEGER, first_name TEXT, last_name TEXT, business_country TEXT, image TEXT, file_id INTEGER)");
$pdo->exec("INSERT INTO contacts (id) VALUES (70), (77)");
$pdo->exec("CREATE TABLE ws_profiles (user_id INTEGER, excluded INTEGER, day_minutes INTEGER, workdays INTEGER, title TEXT)");
$pdo->exec("CREATE TABLE files (id INTEGER, name TEXT, timestamp INTEGER)");
$pdo->exec("CREATE TABLE ws_departments (id INTEGER, name TEXT, archived INTEGER)");
$pdo->exec("CREATE TABLE ws_department_members (department_id INTEGER, user_id INTEGER, is_lead INTEGER, is_primary INTEGER)");
$pdo->exec("CREATE TABLE ws_tasks (id INTEGER PRIMARY KEY, title TEXT, description TEXT DEFAULT '', status TEXT DEFAULT 'todo', priority TEXT DEFAULT 'normal', start_date TEXT, due_date TEXT, estimate_minutes INTEGER DEFAULT 60, department_id INTEGER DEFAULT 0, channel_id INTEGER DEFAULT 0, creator_id INTEGER DEFAULT 8, updated_at INTEGER DEFAULT 0, deleted_at INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE ws_task_assignees (task_id INTEGER, user_id INTEGER, assigned_by INTEGER DEFAULT 0, assigned_at INTEGER DEFAULT 0, UNIQUE (task_id, user_id))");
$pdo->exec("CREATE TABLE ws_channels (id INTEGER, name TEXT, kind TEXT, owner_user_id INTEGER, archived_at INTEGER)");
$pdo->exec("INSERT INTO ws_channels VALUES (4, 'Room', 'public', 8, 0), (6, 'Closed', 'private', 8, 0), (7, 'Half', 'private', 1, 0)");
$pdo->exec("CREATE TABLE ws_channel_members (channel_id INTEGER, user_id INTEGER, role TEXT)");
$pdo->exec("INSERT INTO ws_channel_members VALUES (6, 5, ''), (7, 1, ''), (7, 5, '')");
$pdo->exec("CREATE TABLE ws_events (id INTEGER PRIMARY KEY, kind TEXT, scope TEXT DEFAULT 'people', department_id INTEGER DEFAULT 0, title TEXT, note TEXT DEFAULT 'n', starts_at INTEGER, ends_at INTEGER, all_day INTEGER DEFAULT 0, created_by INTEGER DEFAULT 8, contact_id INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE ws_event_people (event_id INTEGER, user_id INTEGER, UNIQUE (event_id, user_id))");
$pdo->exec("CREATE TABLE ws_messages (id INTEGER)");
$pdo->exec("CREATE TABLE ws_inbox (id INTEGER PRIMARY KEY, user_id INTEGER, kind TEXT, read_at INTEGER)");

$monday = strtotime('next monday', strtotime('today') + 7 * 86400);

function task($id, $people, $fields = array())
{
	$fields += array('id' => $id, 'title' => 'Task ' . $id);
	db("INSERT INTO ws_tasks (" . implode(', ', array_keys($fields)) . ") VALUES ('" . implode("', '", array_map('e', $fields)) . "')");

	foreach ($people as $user_id) {
		db("INSERT INTO ws_task_assignees (task_id, user_id) VALUES ($id, $user_id)");
	}
}
function plan($id, $kind, $people, $from, $hours, $fields = array())
{
	$fields += array('id' => $id, 'kind' => $kind, 'title' => 'Item ' . $id, 'starts_at' => $from, 'ends_at' => $from + (int) ($hours * 3600));
	db("INSERT INTO ws_events (" . implode(', ', array_keys($fields)) . ") VALUES ('" . implode("', '", array_map('e', $fields)) . "')");

	foreach ($people as $user_id) {
		db("INSERT INTO ws_event_people (event_id, user_id) VALUES ($id, $user_id)");
	}
}
function people($table, $column, $id) { return array_map('intval', db_values("SELECT user_id FROM $table WHERE $column = $id ORDER BY user_id")); }

function db($sql) { return $GLOBALS['pdo']->exec(str_replace('INSERT IGNORE', 'INSERT OR IGNORE', $sql)); }
function db_items($sql)
{
	try {
		return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC);
	} catch (PDOException $error) {
		if (preg_match('/no such (table|column)/', $error->getMessage()) && !preg_match('/FROM ws_(tasks|events|event_people|task_assignees)\b/', $sql)) {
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
require PG_FUNCTIONS_DIR . '/includes/fn/user_hand_over.php';

$viewer = ws_change_viewer_for_id(1);
$told = array();
$tell = function ($kind, $at) use (&$told) { $told[] = $kind; };
$run = function ($state, $seconds = 30) use ($viewer, $tell) {
	pg_user_hand_over_run($viewer, 5, $state, microtime(true) + $seconds, $tell);

	return $state;
};
$out = array();
PHP;

	file_put_contents($file, "<?php\n" . $script . "\n" . $body . "\necho 'OUT:', json_encode(\$out);\n");
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' 2>&1', $lines);
	unlink($file);
	$text = implode("\n", $lines);
	$at = strpos($text, 'OUT:');
	pg_assert_true($at !== false, 'the run answered: ' . substr($text, 0, 900));

	return ($at === false) ? null : json_decode(substr($text, $at + 4), true);
}

function test_hand_over_gives_each_task_that_can_go_and_counts_the_rest()
{
	$out = user_hand_over_test_run(<<<'PHP'
$day = date('Y-m-d', $monday);
task(1, array(5));
task(2, array(5, 8), array('channel_id' => 4));
task(3, array(5), array('channel_id' => 6));
task(4, array(5), array('channel_id' => 7));
task(5, array(5), array('due_date' => $day));
task(6, array(5, 6), array('channel_id' => 7));
task(7, array(5), array('due_date' => '2020-01-06'));
task(8, array(5), array('status' => 'done'));
task(9, array(8));
plan(90, 'leave', array(6), $monday, 24, array('ends_at' => $monday + 86399, 'all_day' => 1));
$state = $run(pg_user_hand_over_state(6, array('tasks')));
$out['state'] = $state;
$out['people'] = array_map(function ($id) { return people('ws_task_assignees', 'task_id', $id); }, range(1, 9));
$out['by'] = (int) db_value('SELECT assigned_by FROM ws_task_assignees WHERE task_id = 1 AND user_id = 6');
$out['announced'] = $announced;
$out['told'] = count($told);
$out['held'] = array(ws_task_given_hold(), ws_task_taken_hold());
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array('tasks' => 4, 'visits' => 0), $out['state']['done']);
	pg_assert_same(array('unseen' => 1, 'channel' => 1, 'away' => 1), $out['state']['stays']['tasks']);
	pg_assert_same(false, $out['state']['more']);
	pg_assert_same(array(array(6), array(6, 8), array(5), array(5), array(5), array(6), array(6), array(5), array(8)), $out['people'], 'others stay on a task, a finished one is not touched');
	pg_assert_same(1, $out['by'], 'who gave it');
	pg_assert_same(array('workspace.task.assigned:1', 'workspace.task.assigned:2', 'workspace.task.assigned:7'), $out['announced'], 'each new one starts its flows and webhooks');
	pg_assert_same(4, $out['told']);
	pg_assert_same(array(false, false), $out['held'], 'the bell rings again for the next change');
}

function test_hand_over_asks_the_colleagues_calendar_for_each_visit()
{
	$out = user_hand_over_test_run(<<<'PHP'
plan(1, 'visit', array(5, 8), $monday + 36000, 1, array('contact_id' => 70));
plan(2, 'visit', array(5), $monday + 50400, 1);
plan(3, 'meeting', array(6), $monday + 52200, 1);
plan(4, 'visit', array(5), $monday + 86400 + 36000, 1);
plan(5, 'leave', array(6), $monday + 86400, 24, array('ends_at' => $monday + 2 * 86400 - 1, 'all_day' => 1));
plan(6, 'visit', array(5), $monday + 5 * 86400 + 36000, 1);
plan(7, 'visit', array(5), $monday + 2 * 86400 + 36000, 1, array('contact_id' => 77));
plan(8, 'visit', array(5), $monday + 3 * 86400 + 22 * 3600, 8);
plan(9, 'visit', array(5), $monday - 21 * 86400, 1);
plan(10, 'meeting', array(5), $monday + 36000, 1);
$before = db_items('SELECT * FROM ws_events ORDER BY id');
$out['state'] = $run(pg_user_hand_over_state(6, array('visits')));
$out['kept'] = ($before == db_items('SELECT * FROM ws_events ORDER BY id'));
$out['people'] = array_map(function ($id) { return people('ws_event_people', 'event_id', $id); }, array(1, 2, 8, 9, 10));
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(2, $out['state']['done']['visits']);
	pg_assert_same(array('2' => 'clash', '4' => 'day_off', '6' => 'day_off', '7' => 'customer'), $out['state']['left']);
	pg_assert_same(true, $out['kept'], 'hours over midnight, customer and note stay as they were');
	pg_assert_same(array(array(6, 8), array(5), array(6), array(5), array(5)), $out['people'], 'neither a past visit nor a meeting goes');
}

function test_hand_over_goes_on_from_the_record_it_reached()
{
	$out = user_hand_over_test_run(<<<'PHP'
foreach (range(1, 4) as $id) { task($id, array(5)); }
task(5, array(5), array('channel_id' => 6));
$state = $run(pg_user_hand_over_state(6, array('tasks', 'visits')), -1);
$out['first'] = array($state['done']['tasks'], $state['more']);
db('DELETE FROM ws_task_assignees WHERE task_id = 2');
db("UPDATE ws_tasks SET status = 'done' WHERE id = 3");
$state = $run($state);
$out['second'] = array($state['done']['tasks'], $state['stays']['tasks'], $state['more']);
$out['three'] = people('ws_task_assignees', 'task_id', 3);
$again = $run(pg_user_hand_over_state(6, array('tasks')));
$out['again'] = $again['done']['tasks'];
PHP
	);

	if ($out === null) {
		return;
	}

	pg_assert_same(array(1, true), $out['first'], 'one record at least, then the time is up');
	pg_assert_same(array(2, array('unseen' => 1), false), $out['second'], 'given away and finished meanwhile are left out');
	pg_assert_same(array(5), $out['three']);
	pg_assert_same(0, $out['again'], 'a second press finds nothing left to give');
}

// An administrator's look into a private channel is theirs alone.
function test_hand_over_an_opened_private_channel_is_not_open_to_the_colleague()
{
	$out = user_hand_over_test_run(<<<'PHP'
$_SESSION['sessionuserid'] = 1;
$_SESSION['software']['ws_audit'][6] = 1;
db("UPDATE user SET user_role = 2 WHERE user_id = 6");
db("DELETE FROM ws_channel_members WHERE channel_id = 6 AND user_id = 5");
task(1, array(5), array('channel_id' => 6));
$out['stays'] = $run(pg_user_hand_over_state(6, array('tasks')))['stays']['tasks'];
PHP
	);

	if ($out !== null) {
		pg_assert_same(array('channel' => 1), $out['stays']);
	}
}

function test_hand_over_takes_only_a_colleague_of_the_team()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/user_hand_over.php');

	pg_assert_true(strpos($source, "validate_area_access(\$user, 'manager');") < strpos($source, 'pg_user_held_account('), 'the rights of Edit User');
	pg_assert_contains('} elseif (!$over_state[\'kinds\']) {', $source);
	pg_assert_contains('if (!isset($over_colleagues[$over_to])) {', $source, 'the person, somebody disabled and a guest are not among them');
	pg_assert_true(strpos($source, 'validate_token_field();') < strpos($source, 'pg_user_hand_over_run('), 'the form token first');
	pg_assert_same(array('tasks'), pg_user_hand_over_state(6, array('bookings', 'tasks'))['kinds'], 'bookings are given one by one');

	$out = user_hand_over_test_run(<<<'PHP'
db("INSERT INTO user (user_id, user_role, user_username, manage_workspace, user_disabled_at) VALUES (9, 3, 'fay', 1, 7), (10, 3, 'gus', 0, 0), (11, 2, 'han', 0, 0)");
db("INSERT INTO ws_profiles (user_id, excluded) VALUES (11, 1)");
$out['admin'] = array_keys(pg_user_hand_over_colleagues($viewer, 5));
$out['member'] = array_keys(pg_user_hand_over_colleagues(ws_change_viewer_for_id(8), 5));
PHP
	);

	if ($out !== null) {
		pg_assert_same(array(1, 6, 8), $out['admin'], 'neither the person, nor one disabled, outside the team or taken out of it');
		pg_assert_same(array(8), $out['member'], 'without the right to give work: themself alone');
	}
}

function test_hand_over_a_day_long_company_item_takes_nobodys_time()
{
	$monday = strtotime('next monday');
	$visit = array('id' => 1, 'starts_at' => $monday + 36000, 'ends_at' => $monday + 39600);
	$item = array('id' => 2, 'kind' => 'other', 'scope' => 'company', 'department_id' => 0, 'people' => array(), 'all_day' => 1, 'starts_at' => $monday, 'ends_at' => $monday + 86399);

	pg_assert_same('', pg_user_hand_over_clash($visit, 6, array($item), array(), 31, false));
	pg_assert_same('day_off', pg_user_hand_over_clash($visit, 6, array(array('kind' => 'holiday') + $item), array(), 31, false));
	pg_assert_same('clash', pg_user_hand_over_clash($visit, 6, array(array('scope' => 'people', 'people' => array(6)) + $item), array(), 31, false));
	pg_assert_same('clash', pg_user_hand_over_clash($visit, 6, array(), array(), 31, true), 'a customer booking');
	pg_assert_same('', pg_user_hand_over_clash($visit, 6, array(array('all_day' => 0, 'scope' => 'people', 'people' => array(6), 'starts_at' => $visit['ends_at'], 'ends_at' => $visit['ends_at'] + 60) + $item), array(), 31, false), 'one after the other');
}

function test_work_handed_counts_on_in_one_line()
{
	$of = ws_work_handed_read(json_encode(array('from' => 5, 'to' => 6)));

	foreach (array(array('tasks', 0), array('visits', 900), array('visits', 400), array('tasks', 0)) as $one) {
		$of = ws_work_handed_more($of, $one[0], $one[1]);
	}

	pg_assert_same(array('from' => 5, 'to' => 6, 'tasks' => 2, 'visits' => 2, 'at' => 400), ws_work_handed_read(json_encode($of)));
	pg_assert_same(array('from' => 0, 'to' => 0, 'tasks' => 0, 'visits' => 0, 'at' => 0), ws_work_handed_read(null));
	pg_assert_same('tasks', ws_notice_tool_kinds()['work_handed'] ?? null);
}

function test_hand_over_is_the_last_words_of_the_questions()
{
	pg_assert_same('', pg_user_hand_over_sentence(''));

	$sentence = pg_user_hand_over_sentence('user_hand_over.php?id=5');
	$words = lang('Hand over the work');
	pg_assert_same($words, substr($sentence, -strlen($words)));
	pg_assert_contains('user_hand_over.php?id=5', pg_user_left_behind_links(array('hand_over' => $words), array('hand_over' => 'user_hand_over.php?id=5')));
	pg_assert_same('', pg_user_hand_over_log('ben', 'cem', array('tasks' => 0, 'visits' => 0)));
}
