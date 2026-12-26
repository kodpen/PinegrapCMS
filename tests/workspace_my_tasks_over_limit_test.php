<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for My Tasks of a person with more tasks than one reading holds
 * (includes/workspace/my_tasks_over_limit.php): the List goes on batch by
 * batch, each Board column counts every task and shows its first ones, and
 * neither holds or counts a task the reader may not see.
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
require_once(__DIR__ . '/helpers/clock_turn.php');

// Runs $body in a PHP process of its own, over an in-memory SQLite copy of
// the tables. Person 5 is on the tasks 1-900:
//   1-60     waiting, no date: past the first 500 of the list
//   61-900   to do; 61-80 overdue, 81-90 due today, 91 due in 40 days, the
//            others no date; 150 urgent; 70 placed by hand, 71 before it
//   901      to do, in the bin
//   902-906  done
// Of department 3, where 5 is a member and leads nothing, person 6 made
//   1000-1599  in channel 4, which 5 reads
//   1600-2199  in channel 6, which 5 does not read, due before the others
//   2200-2204  in no channel
// $body fills $out, which is given back; null when PHP cannot be started.
function workspace_my_tasks_over_limit_test_run($body)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '') || !extension_loaded('pdo_sqlite')) {
		pg_assert_true(true, 'no SQLite here');
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgmtover');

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

function pg_schema_has($table, $column = '')
{
	return (($table === 'ws_tasks') && ($column === 'deleted_at')) || (($table === 'ws_task_assignees') && ($column === 'position'));
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->sqliteCreateFunction('FIELD', function ($value) {
	$at = array_search($value, array_slice(func_get_args(), 1), true);

	return ($at === false) ? 0 : $at + 1;
}, -1);
$pdo->exec("CREATE TABLE ws_tasks (id INTEGER PRIMARY KEY, title TEXT, status TEXT, priority TEXT, start_date TEXT, due_date TEXT, estimate_minutes INTEGER DEFAULT 0,
	department_id INTEGER DEFAULT 0, channel_id INTEGER, creator_id INTEGER DEFAULT 6, updated_at INTEGER DEFAULT 0, completed_at INTEGER DEFAULT 0, deleted_at INTEGER DEFAULT 0)");
$pdo->exec('CREATE TABLE ws_channels (id INTEGER, name TEXT, kind TEXT, owner_user_id INTEGER, archived_at INTEGER, updated_at INTEGER)');
$pdo->exec("INSERT INTO ws_channels VALUES (4, 'Room', 'private', 6, 0, 0), (6, 'Other', 'private', 6, 0, 0)");
$pdo->exec('CREATE TABLE ws_task_assignees (task_id INTEGER, user_id INTEGER, assigned_at INTEGER DEFAULT 0, position INTEGER DEFAULT 0)');
$pdo->exec('CREATE INDEX one ON ws_task_assignees (task_id)');
$pdo->exec('CREATE TABLE ws_channel_members (channel_id INTEGER, user_id INTEGER, role TEXT, joined_at INTEGER)');
$pdo->exec("INSERT INTO ws_channel_members VALUES (4, 5, 'member', 1)");
$pdo->exec('CREATE TABLE ws_department_members (department_id INTEGER, user_id INTEGER, is_primary INTEGER DEFAULT 1, is_lead INTEGER DEFAULT 0)');
$pdo->exec("INSERT INTO ws_department_members VALUES (3, 5, 1, 0)");

$add = $pdo->prepare('INSERT INTO ws_tasks (id, title, status, priority, due_date, channel_id, department_id, deleted_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
$give = $pdo->prepare('INSERT INTO ws_task_assignees (task_id, user_id, position) VALUES (?, 5, ?)');
$pdo->beginTransaction();

foreach (range(1, 906) as $id) {
	$due = null;

	if (($id >= 61) && ($id <= 80)) {
		$due = date('Y-m-d', strtotime('-3 days'));
	} elseif (($id >= 81) && ($id <= 90)) {
		$due = date('Y-m-d');
	} elseif ($id === 91) {
		$due = date('Y-m-d', strtotime('+40 days'));
	}

	$add->execute(array($id, 'Task ' . $id, ($id <= 60) ? 'waiting' : (($id > 901) ? 'done' : 'todo'), ($id === 150) ? 'urgent' : 'normal', $due, 0, 0, ($id === 901) ? 1 : 0));
	$give->execute(array($id, ($id === 70) ? 2048 : (($id === 71) ? 1024 : 0)));
}

foreach (range(1000, 2204) as $id) {
	$add->execute(array($id, 'Task ' . $id, 'todo', 'normal', (($id >= 1600) && ($id < 2200)) ? date('Y-m-d', strtotime('-9 days')) : null, ($id < 1600) ? 4 : (($id < 2200) ? 6 : 0), 3, 0));
}

$pdo->commit();

// A table this copy does not hold answers empty, as an instance without it
// does; any other failure of a query is a failure of the test.
function db_items($sql)
{
	try {
		return $GLOBALS['pdo']->query($sql)->fetchAll(PDO::FETCH_ASSOC);
	} catch (PDOException $error) {
		if (preg_match('/no such (table|column)/', $error->getMessage()) && !preg_match('/FROM ws_tasks\b/', $sql)) {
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
require PG_FUNCTIONS_DIR . '/includes/workspace/my_tasks_over_limit.php';

$viewer = array('id' => 5, 'role' => 3, 'member' => true, 'board' => false, 'assign' => false);

function filters($more = array())
{
	return $more + array('scope' => 'mine', 'status' => 'open', 'agent_channels' => 'include', 'made_by' => '', 'today' => date('Y-m-d'), 'limit' => 500);
}

// The whole list, batch by batch: [ids, the sizes].
function walk($filters)
{
	$ids = array();
	$sizes = array();
	$after = '';

	do {
		$page = ws_my_tasks_page($GLOBALS['viewer'], $filters, $after);
		$ids = array_merge($ids, array_map('intval', array_column($page['tasks'], 'id')));
		$sizes[] = count($page['tasks']);
		$after = $page['after'];
	} while (($after !== '') && (count($sizes) < 20));

	return array($ids, $sizes);
}

// The board: column key => [ids, total].
function board($filters, $rows = array())
{
	$me = $GLOBALS['viewer'];
	$page = ws_my_tasks_page($me, $filters);
	$whole = ws_my_tasks_columns($me, $filters, $page, $rows);
	$places = ($filters['scope'] === 'mine') ? ws_board_mine_places($me['id'], array_column($whole['tasks'], 'id')) : null;
	$board = ws_my_tasks_board_totals(ws_tasks_status_board($whole['tasks'], $filters['status'], $filters['today'], array(), $places), $whole['totals']);
	$out = array();

	foreach ($board['columns'] as $column) {
		$out[$column['key']] = array(array_map('intval', array_column($column['items'], 'id')), $column['total']);
	}

	return $out;
}

PHP;

	file_put_contents($file, "<?php\n" . $script . $body . "\necho json_encode(\$out);\n");
	// The due dates are laid out from today, and the views read it again.
	$output = pg_test_in_one(PG_TEST_ONE_DAY, function () use ($file) {
		$lines = array();
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' 2>&1', $lines);

		return $lines;
	});
	@unlink($file);

	$result = json_decode(implode("\n", $output), true);
	pg_assert_true(is_array($result), 'the views are read: ' . substr(implode("\n", $output), 0, 900));

	return is_array($result) ? $result : null;
}

function test_workspace_my_tasks_over_limit_the_list_goes_on()
{
	$read = workspace_my_tasks_over_limit_test_run('$out = array(walk(filters()), walk(filters(array("soon" => 7))), ws_tasks_view_counts($viewer, filters(), array("mine", "department"))["views"]);');

	if ($read === null) {
		return;
	}

	$ids = $read[0][0];
	sort($ids);
	pg_assert_same(range(1, 900), $ids, 'every open task, each once');
	pg_assert_same(array(500, 400), $read[0][1]);
	pg_assert_same(array(30), $read[1][1], 'a short list ends at once');
	pg_assert_same(900, $read[2]['mine'], 'the total the list says');
}

function test_workspace_my_tasks_over_limit_every_column_counts_and_opens()
{
	$read = workspace_my_tasks_over_limit_test_run('$out = array(
		board(filters()),
		board(filters(), array("todo" => 840, "waiting" => 250)),
		board(filters(array("status" => "all"))),
		board(filters(array("soon" => 7))),
	);');

	if ($read === null) {
		return;
	}

	pg_assert_same(840, $read[0]['todo'][1]);
	pg_assert_same(60, $read[0]['waiting'][1], 'a column none of whose tasks were read');
	pg_assert_same(range(60, 11), $read[0]['waiting'][0], 'shows its first ones');
	pg_assert_same(150, $read[0]['todo'][0][0], 'an urgent task stands first');
	pg_assert_same(array(71, 70), array_slice($read[0]['todo'][0], -2), 'the ones placed by hand last, in the reader\'s order');
	pg_assert_same(array(array(), 0), $read[0]['done'], 'finished tasks are not asked for');

	$todo = $read[1]['todo'][0];
	sort($todo);
	pg_assert_same(range(61, 900), $todo, 'every card, each once');
	pg_assert_same(60, count($read[1]['waiting'][0]));

	pg_assert_same(5, $read[2]['done'][1], 'all tasks: the finished ones, last in the list');
	pg_assert_same(5, count($read[2]['done'][0]));
	pg_assert_same(30, $read[3]['todo'][1], 'a board read whole counts its cards');
}

function test_workspace_my_tasks_over_limit_the_date_groups_count_every_task()
{
	$read = workspace_my_tasks_over_limit_test_run('$out = array(ws_my_tasks_due_counts($viewer, filters(), 1), ws_my_tasks_week_end("2026-12-22", 1), ws_my_tasks_week_end("2026-12-22", 0), ws_my_tasks_week_end("2026-12-20", 1));');

	if ($read === null) {
		return;
	}

	pg_assert_same(array('overdue' => 20, 'today' => 10, 'week' => 0, 'later' => 1, 'none' => 869), $read[0]);
	pg_assert_same(array('2026-12-27', '2026-12-26', '2026-12-20'), array_slice($read, 1), 'the week ends as ws_task_due_group() ends it');
}

// The reader's rights hold on every batch, card and count.
function test_workspace_my_tasks_over_limit_only_what_the_reader_may_see()
{
	$read = workspace_my_tasks_over_limit_test_run('
		$department = filters(array("scope" => "department"));
		$out = array(walk($department), board($department, array("todo" => 900)), ws_tasks_view_counts($viewer, $department, array("department"))["views"]["department"], ws_my_tasks_due_counts($viewer, $department, 1));
		$viewer["board"] = true;
		$out[] = board(filters(array("scope" => "all")))["todo"][1];
		$out[] = ws_tasks_view_counts($viewer, filters(array("scope" => "all")), array("all"))["views"]["all"];
		$out[] = array_map(function ($column) { return $column[1]; }, board(filters(array("scope" => "all", "status" => "all"))));');

	if ($read === null) {
		return;
	}

	$ids = $read[0][0];
	sort($ids);
	pg_assert_same(range(1000, 1599), $ids, 'the list steps over the tasks of a room the reader is not in');
	pg_assert_true(!in_array(0, $read[0][1], true), 'and gives no empty batch');

	$cards = $read[1]['todo'][0];
	sort($cards);
	pg_assert_same(range(1000, 1599), $cards);
	pg_assert_same(600, $read[1]['todo'][1]);
	pg_assert_same(600, $read[2], 'the view\'s count is the same');
	pg_assert_same(array('overdue' => 0, 'today' => 0, 'week' => 0, 'later' => 0, 'none' => 600), $read[3]);
	pg_assert_same(840 + 600 + 5, $read[4], 'who holds the board sees tasks in no channel too');
	pg_assert_same(840 + 600 + 5 + 60, $read[5]);
	pg_assert_same(array('todo' => 840 + 600 + 5, 'doing' => 0, 'waiting' => 60, 'done' => 5, 'cancelled' => 0), $read[6], 'with no filter at all');
}

function test_workspace_my_tasks_over_limit_the_screen_says_it()
{
	$actions = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$mine = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_my_tasks_board.js');
	$board = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_channel.js');

	pg_assert_contains("ws_my_tasks_page(\$viewer, \$filters, (string) (\$request['after'] ?? ''))", $actions);
	pg_assert_contains("'total'          => ", $actions);
	pg_assert_contains("t('cb_part', tasks.length, total)", $screen, 'the list says how many it leaves out');
	pg_assert_contains("{ layout: 'board', rows: boardOpen.rows }", $screen, 'the board asks for the cards "Show more" opened');
	pg_assert_contains('rows: options.rows,', $mine);
	pg_assert_contains('board.rows = source.rows || {};', $board);
}
