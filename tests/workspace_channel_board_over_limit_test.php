<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a channel that holds more tasks than its Board and List views
 * read at once (ws_channel_board(), ws_channel_board_list(),
 * includes/workspace/channel_board.php): the figures and the column counts
 * count every task, a column and the list say how many they leave out, and
 * "Show more" reaches each of them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(__DIR__ . '/helpers/clock_turn.php');

// Runs $body in a PHP process of its own, over an in-memory SQLite copy of
// the tables holding a channel of 1,460 live tasks and one in the bin:
//   1-960      to do; 1-20 overdue, 21-30 due today, the others no date; 150
//              urgent; 800-900 on person 7, 890-900 on person 8 too (no
//              member), 700-760 with label 9
//   31-90 of them are waiting instead, no date: in no list's first 500
//   961-1360   done long ago
//   1361-1460  done today, 1361-1370 of them on person 7
//   1461       to do, in the bin
//   2000-2004  another channel's
// $body fills $out, which is given back; null when PHP cannot be started.
function workspace_channel_board_over_limit_test_run($body, $stages = false)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '') || !extension_loaded('pdo_sqlite')) {
		pg_assert_true(true, 'no SQLite here');
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgcbover');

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
define('STAGES', $argv[2] === '1');
$GLOBALS['asked'] = 0;

function lang($text) { return is_array($text) ? ($text['string'] ?? 'en') : $text; }
function escape_like($text) { return addcslashes($text, "%_"); }
function pg_short_time_text($timestamp) { return date('H:i', (int) $timestamp); }
function e($text) { return str_replace("'", "''", (string) $text); }

function pg_schema_has($table, $column = '')
{
	if ($table === 'ws_channel_stages') {
		return STAGES;
	}

	return in_array($table, array('ws_labels', 'ws_task_labels', 'ws_channel_task_fields'), true) || (($table === 'ws_tasks') && in_array($column, array('deleted_at', 'stage_id', 'board_position', 'fields'), true));
}

require PG_FUNCTIONS_DIR . '/../tests/helpers/sqlite.php';
$pdo = pg_test_sqlite();
pg_test_sqlite_function($pdo, 'FIELD', function ($value) {
	$at = array_search($value, array_slice(func_get_args(), 1), true);

	return ($at === false) ? 0 : $at + 1;
}, -1);
pg_test_sqlite_function($pdo, 'SUBSTRING_INDEX', function ($text, $mark, $count) {
	return ($text === null) ? null : implode($mark, array_slice(explode($mark, $text), min(0, $count), abs($count)));
}, 3);
$pdo->exec("CREATE TABLE ws_tasks (id INTEGER PRIMARY KEY, title TEXT, status TEXT, priority TEXT, start_date TEXT, due_date TEXT, estimate_minutes INTEGER DEFAULT 0,
	department_id INTEGER DEFAULT 0, channel_id INTEGER, creator_id INTEGER DEFAULT 1, updated_at INTEGER, completed_at INTEGER DEFAULT 0, deleted_at INTEGER DEFAULT 0,
	stage_id INTEGER DEFAULT 0, board_position INTEGER DEFAULT 0, fields TEXT)");
$pdo->exec('CREATE TABLE ws_channel_task_fields (id INTEGER, channel_id INTEGER, name TEXT, type TEXT, options TEXT, position INTEGER)');
$pdo->exec('CREATE TABLE ws_channels (id INTEGER, name TEXT, kind TEXT, owner_user_id INTEGER, archived_at INTEGER, updated_at INTEGER)');
$pdo->exec("INSERT INTO ws_channels VALUES (4, 'Room', 'private', 5, 0, 0), (6, 'Other', 'private', 5, 0, 0)");
$pdo->exec('CREATE TABLE ws_task_assignees (task_id INTEGER, user_id INTEGER, assigned_at INTEGER DEFAULT 0)');
$pdo->exec('CREATE INDEX one ON ws_task_assignees (task_id)');
$pdo->exec('CREATE TABLE ws_labels (id INTEGER, channel_id INTEGER, name TEXT, tone TEXT, position INTEGER, archived_at INTEGER)');
$pdo->exec('CREATE TABLE ws_task_labels (task_id INTEGER, label_id INTEGER)');
$pdo->exec('CREATE INDEX two ON ws_task_labels (task_id)');
$pdo->exec('CREATE TABLE ws_channel_members (channel_id INTEGER, user_id INTEGER, role TEXT, joined_at INTEGER)');
$pdo->exec('CREATE TABLE ws_channel_stages (id INTEGER, channel_id INTEGER, name TEXT, status TEXT, position INTEGER, tone TEXT, work_limit INTEGER, updated_at INTEGER)');
$pdo->exec("INSERT INTO ws_labels VALUES (9, 4, 'Label', 'blue', 1, 0)");
$pdo->exec("INSERT INTO ws_channel_members VALUES (4, 5, 'owner', 1), (4, 7, 'member', 2)");

if (STAGES) {
	$pdo->exec("INSERT INTO ws_channel_stages VALUES (1, 4, 'To do', 'todo', 1, 'gray', 0, 0), (2, 4, 'Ready', 'todo', 2, 'blue', 800, 0), (3, 4, 'Doing', 'doing', 3, 'blue', 0, 0),
		(4, 4, 'Waiting', 'waiting', 4, 'amber', 0, 0), (5, 4, 'Done', 'done', 5, 'green', 0, 0), (6, 4, 'Cancelled', 'cancelled', 6, 'gray', 0, 0)");
}

$add = $pdo->prepare("INSERT INTO ws_tasks (id, title, status, priority, due_date, channel_id, updated_at, completed_at, deleted_at, stage_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
$give = $pdo->prepare('INSERT INTO ws_task_assignees (task_id, user_id) VALUES (?, ?)');
$label = $pdo->prepare('INSERT INTO ws_task_labels (task_id, label_id) VALUES (?, 9)');
$now = time();
$pdo->beginTransaction();

foreach (array_merge(range(1, 1461), range(2000, 2004)) as $id) {
	$status = (($id >= 31) && ($id <= 90)) ? 'waiting' : ((($id <= 960) || ($id > 1460)) ? 'todo' : 'done');
	$finished = ($status !== 'done') ? 0 : (($id <= 1360) ? $now - (100 * 86400) : $now);
	$due = ($id <= 20) ? date('Y-m-d', strtotime('-3 days')) : (($id <= 30) ? date('Y-m-d') : null);
	$add->execute(array($id, 'Task ' . $id, $status, ($id === 150) ? 'urgent' : 'normal', $due, ($id >= 2000) ? 6 : 4, $finished ?: $now, $finished, ($id === 1461) ? $now : 0,
		(STAGES && ($id > 100) && ($id <= 900)) ? 2 : 0));

	if ((($id >= 800) && ($id <= 900)) || (($id >= 1361) && ($id <= 1370))) {
		$give->execute(array($id, 7));
	}

	if (($id >= 890) && ($id <= 900)) {
		$give->execute(array($id, 8));
	}

	if (($id >= 700) && ($id <= 760)) {
		$label->execute(array($id));
	}
}

$pdo->commit();

// A table this copy does not hold answers empty, as an instance without it
// does; any other failure of a query is a failure of the test.
function db_items($sql)
{
	$GLOBALS['asked']++;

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

require PG_FUNCTIONS_DIR . '/includes/fn/list_paging.php';
require PG_FUNCTIONS_DIR . '/includes/fn/list_period.php';
require PG_FUNCTIONS_DIR . '/includes/fn/software_languages.php';
require PG_FUNCTIONS_DIR . '/includes/fn/ws_task_bin.php';
require PG_FUNCTIONS_DIR . '/includes/fn/ws_task_files.php';
require PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php';

$viewer = array('id' => 5, 'role' => 3, 'member' => true, 'board' => false, 'assign' => false);
$channel = ws_channel(4);
$out = array();

// The board as [figures, counts, columns (key => [ids, total, more])].
function board($options)
{
	$board = ws_channel_board($GLOBALS['viewer'], $GLOBALS['channel'], $options);
	$columns = array();

	foreach ($board['columns'] as $column) {
		$columns[$column['key']] = array(array_map('intval', array_column($column['items'], 'id')), $column['total'], $column['more']);
	}

	return array('figures' => $board['figures'], 'counts' => $board['counts'], 'columns' => $columns);
}

// The whole list, batch by batch: [ids, the sizes, the totals said].
function walk($options)
{
	$ids = array();
	$sizes = array();
	$totals = array();
	$after = '';

	do {
		$page = ws_channel_board_list($GLOBALS['viewer'], $GLOBALS['channel'], $options + array('after' => $after));
		$ids = array_merge($ids, array_map('intval', array_column($page['tasks'], 'id')));
		$sizes[] = count($page['tasks']);
		$totals[] = $page['total'];
		$after = $page['after'];
	} while (($after !== '') && (count($sizes) < 20));

	return array($ids, $sizes, $totals);
}

PHP;

	file_put_contents($file, "<?php\n" . $script . $body . "\necho json_encode(\$out);\n");
	// The due dates are laid out from today, and the views read it again.
	$output = pg_test_in_one(PG_TEST_ONE_DAY, function () use ($file, $stages) {
		$lines = array();
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' ' . ($stages ? '1' : '0') . ' 2>&1', $lines);

		return $lines;
	});
	@unlink($file);

	$result = json_decode(implode("\n", $output), true);
	pg_assert_true(is_array($result), 'the views are read: ' . substr(implode("\n", $output), 0, 900));

	return is_array($result) ? $result : null;
}

function test_workspace_channel_board_over_limit_counts_every_task()
{
	$read = workspace_channel_board_over_limit_test_run('$out = array(board(array()), board(array("done_all" => 1)), ws_channel_board($viewer, $channel, array("figures_only" => 1))["figures"]);');

	if ($read === null) {
		return;
	}

	// Today and this week run together on a Sunday, never past it.
	$figures = array('open' => 960, 'week' => 10, 'overdue' => 20, 'done' => 100);
	pg_assert_same($figures, $read[0]['figures'], 'the figures');
	pg_assert_same($figures, $read[2], 'the figures over the List view');
	pg_assert_same(960, $read[0]['counts']['tasks'], 'the open tasks');
	pg_assert_same(900, $read[0]['counts']['todo']);
	pg_assert_same(60, $read[0]['counts']['waiting']);
	pg_assert_same(100, $read[0]['counts']['done'], 'the ones finished lately');
	pg_assert_same(400, $read[0]['counts']['done_hidden'], 'finished earlier');
	pg_assert_same(400, $read[0]['columns']['done'][2], 'the column says so');
	pg_assert_same(500, $read[1]['columns']['done'][1], 'every finished task');
	pg_assert_same(0, $read[1]['columns']['done'][2]);
}

function test_workspace_channel_board_over_limit_every_card_is_reached()
{
	$read = workspace_channel_board_over_limit_test_run('$out = array(
		board(array()),
		board(array("rows" => array("todo" => 700))),
		board(array("rows" => array("todo" => 900, "waiting" => 60))),
		board(array("done_all" => 1, "rows" => array("done" => 500))),
	);');

	if ($read === null) {
		return;
	}

	pg_assert_true(count($read[0]['columns']['waiting'][0]) === 50, 'a column none of whose tasks were read shows its first ones');
	pg_assert_same(60, $read[0]['columns']['waiting'][1], 'and says how many it holds');
	pg_assert_same(150, $read[0]['columns']['todo'][0][0], 'an urgent task past the read stands first');
	pg_assert_true(count($read[1]['columns']['todo'][0]) >= 700, 'the next cards');
	pg_assert_same(900, $read[1]['columns']['todo'][1]);

	$todo = $read[2]['columns']['todo'][0];
	sort($todo);
	pg_assert_same(array_merge(range(1, 30), range(91, 960)), $todo, 'every card, each once');
	pg_assert_same(60, count($read[2]['columns']['waiting'][0]));

	$done = $read[3]['columns']['done'][0];
	sort($done);
	pg_assert_same(range(961, 1460), $done, 'every finished task');
}

function test_workspace_channel_board_over_limit_every_grouping_counts()
{
	$read = workspace_channel_board_over_limit_test_run('$out = array(
		board(array("group_by" => "person")),
		board(array("group_by" => "date")),
		board(array("group_by" => "label", "rows" => array("label:9" => 200))),
		board(array("group_by" => "person", "figure" => "done")),
		board(array("group_by" => "status", "figure" => "week")),
	);');

	if ($read === null) {
		return;
	}

	$totals = function ($board) {
		return array_map(function ($column) { return $column[1]; }, $board['columns']);
	};

	pg_assert_same(101, $totals($read[0])['person:7']);
	pg_assert_same(0, $totals($read[0])['person:5']);
	pg_assert_same(859, $totals($read[0])['person:0'], 'nobody on it');
	pg_assert_same(array('date:overdue' => 20, 'date:today' => 10, 'date:week' => 0, 'date:later' => 0, 'date:none' => 930), $totals($read[1]));
	pg_assert_same(array('label:9' => 61, 'label:0' => 899), $totals($read[2]));
	pg_assert_same(61, count($read[2]['columns']['label:9'][0]), 'a label\'s column read to its end');
	pg_assert_same(10, $totals($read[3])['person:7'], 'the done figure, on a person');
	pg_assert_same(90, $totals($read[3])['person:0']);
	pg_assert_same(array('todo' => 10, 'doing' => 0, 'waiting' => 0, 'done' => 0), $totals($read[4]), 'a figure narrows the counts');
	pg_assert_same(960, $read[4]['figures']['open'], 'and leaves the other figures');
}

function test_workspace_channel_board_over_limit_own_columns()
{
	$read = workspace_channel_board_over_limit_test_run('$out = array(board(array()), board(array("rows" => array("stage:2" => 800))));', true);

	if ($read === null) {
		return;
	}

	pg_assert_same(100, $read[0]['columns']['stage:1'][1], 'a task that names no column stands in the first of its status');
	pg_assert_same(800, $read[0]['columns']['stage:2'][1], 'over the work limit or not, the whole count');
	pg_assert_same(60, $read[0]['columns']['stage:4'][1]);
	pg_assert_same(400, $read[0]['columns']['stage:5'][2], 'finished earlier');
	pg_assert_same(800, count($read[1]['columns']['stage:2'][0]));
}

function test_workspace_channel_board_over_limit_the_list_goes_on()
{
	$read = workspace_channel_board_over_limit_test_run('$out = array(
		walk(array("status" => "open")),
		walk(array("status" => "closed")),
		walk(array("status" => "all")),
		walk(array("status" => "open", "figure" => "overdue")),
		walk(array("status" => "open", "person" => 7)),
		walk(array("status" => "open", "figure" => "open")),
	);');

	if ($read === null) {
		return;
	}

	$ids = $read[0][0];
	sort($ids);
	pg_assert_same(range(1, 960), $ids, 'every open task, each once');
	pg_assert_same(array(500, 460), $read[0][1]);
	pg_assert_same(array(960, 960), $read[0][2], 'each batch says how many there are');
	pg_assert_same(array(500, 500), array($read[1][1][0], $read[1][2][0]), 'the closed ones fill one batch');
	pg_assert_same(array(1460, 1460, 1460), $read[2][2]);
	pg_assert_same(1460, count(array_unique($read[2][0])));
	pg_assert_same(array(20, array(20), array(20)), array(count($read[3][0]), $read[3][1], $read[3][2]), 'a figure is read alone');
	pg_assert_same(array(101), $read[4][2]);
	pg_assert_same(array(960, 960), $read[5][2]);
}

// The reader's rights hold on every batch, and on the counts.
function test_workspace_channel_board_over_limit_only_what_the_reader_may_see()
{
	$read = workspace_channel_board_over_limit_test_run('
		$other = array("id" => 6, "role" => 3, "member" => true, "board" => false, "assign" => false);
		$place = ws_tasks_cursor_encode(array("c" => 0, "n" => 1, "d" => "", "p" => 3, "i" => 500));
		$list = ws_channel_board_list($other, $channel, array("status" => "all", "after" => $place));
		$board = ws_channel_board($other, $channel, array("rows" => array("todo" => 900)));
		$out = array($list["tasks"], $list["total"], $board["figures"], array_sum(array_map(function ($column) { return count($column["items"]) + $column["total"]; }, $board["columns"])),
			count(ws_channel_board_tasks_by_id($viewer, $channel, array(1, 2, 1461, 2000))));');

	if ($read === null) {
		return;
	}

	pg_assert_same(array(), $read[0]);
	pg_assert_same(0, $read[1]);
	pg_assert_same(array('open' => 0, 'week' => 0, 'overdue' => 0, 'done' => 0), $read[2]);
	pg_assert_same(0, $read[3]);
	pg_assert_same(2, $read[4], 'a card asked for by id is one of the channel\'s own live tasks');
}

function test_workspace_channel_board_over_limit_the_screens_say_it()
{
	$php = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/channel_board.php');
	$actions = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$board = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_channel.js');
	$list = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains("ws_js_template('{var:1} of {var:2} task{suffix:2}', 2)", $php);
	pg_assert_contains("'after'    => (string) (\$request['after'] ?? ''),", $actions);
	pg_assert_contains("'rows'      => is_array(\$request['rows'] ?? null) ? \$request['rows'] : array(),", $actions);
	pg_assert_contains('return column.items.length + (column.unread || 0);', $board, 'a column\'s count is its tasks, not its cards');
	pg_assert_contains("partNode(self, self.data.columns || [], 'timeline')", $board, 'the Timeline says it too');
	pg_assert_contains("t('cb_part', tasks.length, Math.max(data.total, tasks.length))", $list);
}

// A field of the channel is a condition of the read as the label is: the
// counts, the figures and the batches of the list hold the same tasks, and
// one that is not there any more narrows nothing.
function test_workspace_channel_board_over_limit_a_task_field()
{
	$read = workspace_channel_board_over_limit_test_run('
$pdo->exec("INSERT INTO ws_channel_task_fields VALUES (3, 4, \'Stage\', \'status\', \'{\"choices\":[{\"key\":\"s1\",\"label\":\"One\"},{\"key\":\"s2\",\"label\":\"Two\"}]}\', 1), (4, 4, \'Signed\', \'checkbox\', \'{}\', 2), (5, 4, \'Note\', \'text\', \'{}\', 3)");
$pdo->exec("UPDATE ws_tasks SET fields = \'{\"3\":\"s1\",\"4\":true}\' WHERE id BETWEEN 601 AND 1200 OR id >= 1461");
$ask = function ($field, $value, $more = array()) { return $more + array("field" => $field, "field_value" => $value); };
$whole = ws_channel_board($viewer, $channel, $ask(3, "s1"));
$out = array(
	board($ask(3, "s1")),
	walk($ask(3, "s1")),
	board($ask(4, "0")),
	board($ask(3, "s1", array("label" => 9, "person" => 0))),
	walk($ask(3, "s2")),
	board($ask(3, "s9"))["figures"],
	board($ask(77, "s1"))["figures"],
	board(array())["figures"],
	array($whole["field_kept"], array_column($whole["filter_fields"], "id")),
	ws_channel_board($viewer, $channel, $ask(3, "s9", array("figures_only" => 1)))["field_kept"],
);');

	if ($read === null) {
		return;
	}

	pg_assert_same(360, $read[0]['counts']['todo'], 'the open ones holding the choice, past the first 500 too');
	pg_assert_same(240, $read[0]['counts']['done_hidden'], 'and the ones finished earlier');
	pg_assert_same(360, $read[0]['figures']['open']);
	pg_assert_same(600, count(array_unique($read[1][0])), 'the list reaches each of them');
	pg_assert_same(600, $read[1][2][0], 'and says how many they are');
	pg_assert_same(600, $read[2]['figures']['open'], 'not ticked: the ones that never held a value');
	pg_assert_same(61, $read[3]['figures']['open'], 'together with a label');
	pg_assert_same(array(array(), array(0), array(0)), $read[4], 'a choice no task holds finds none');
	pg_assert_same($read[7], $read[5], 'a choice that was deleted narrows nothing');
	pg_assert_same($read[7], $read[6], 'nor does a field that was');
	pg_assert_same(array(true, array(3, 4)), $read[8], 'the fields offered: no text');
	pg_assert_same(false, $read[9], 'and the screen is told, over the List view too');
}

// Today is the day the screen hands over, the reader's: ten tasks due on the
// site's day are late for a reader whose day is already the next one, on the
// cards, in the figures and their filters, in the date columns and in the
// List, whether the counts come from the cards read or from SQL.
function test_workspace_channel_board_over_limit_today_is_the_readers()
{
	$read = workspace_channel_board_over_limit_test_run('
$day = date("Y-m-d");
$next = date("Y-m-d", strtotime("+1 day", strtotime($day . " 12:00:00")));

foreach (array("" => "", "Task 25" => $next, "part" => $next) as $name => $today) {
	$q = array("q" => ($name === "part") ? "" : "Task 25") + (($today !== "") ? array("today" => $today) : array());
	$board = ws_channel_board($viewer, $channel, $q);
	$dates = ws_channel_board($viewer, $channel, array("group_by" => "date") + $q);
	$late = ws_channel_board($viewer, $channel, array("figure" => "overdue") + $q);
	$list = ws_channel_board_list($viewer, $channel, array("status" => "open", "figure" => "overdue") + $q);
	$open = ws_channel_board_list($viewer, $channel, array("status" => "open") + $q);
	$card = array();
	$row = array();
	$totals = array();
	$drops = array();

	foreach ($board["columns"] as $column) {
		foreach ($column["items"] as $item) {
			if ($item["id"] === 25) {
				$card = array($item["due_tone"], $item["due_late"], $item["overdue"]);
			}
		}
	}

	foreach ($open["tasks"] as $item) {
		if ((int) $item["id"] === 25) {
			$row = $item["overdue"];
		}
	}

	foreach ($dates["columns"] as $column) {
		$totals[$column["key"]] = $column["total"];
		$drops[$column["key"]] = $column["drop"];
	}

	$out[] = array("today" => $board["today"] === (($today !== "") ? $today : $day), "overdue" => $board["figures"]["overdue"], "week" => $board["figures"]["week"], "card" => $card,
		"row" => $row, "late" => $late["counts"]["tasks"], "list" => $list["total"], "column" => $totals["date:overdue"], "today_column" => $totals["date:today"],
		"drop" => $drops["date:today"] === $board["today"], "done" => $board["counts"]["done"]);
}
');

	if ($read === null) {
		return;
	}

	$same = array('today' => true, 'drop' => true);

	pg_assert_same(array('overdue' => 0, 'week' => 1, 'late' => 0, 'list' => 0, 'column' => 0, 'today_column' => 1), array_intersect_key($read[0], array_flip(array('overdue', 'week', 'late', 'list', 'column', 'today_column'))), 'no day handed over: the site\'s');
	pg_assert_same(array('soon', 0, false), $read[0]['card'], 'due today on the site\'s day');
	pg_assert_same(false, $read[0]['row']);

	pg_assert_same(array('overdue' => 1, 'week' => 0, 'late' => 1, 'list' => 1, 'column' => 1, 'today_column' => 0), array_intersect_key($read[1], array_flip(array('overdue', 'week', 'late', 'list', 'column', 'today_column'))), 'counted from the cards read');
	pg_assert_same(array('overdue' => 30, 'week' => 0, 'late' => 30, 'list' => 30, 'column' => 30, 'today_column' => 0), array_intersect_key($read[2], array_flip(array('overdue', 'week', 'late', 'list', 'column', 'today_column'))), 'counted in SQL');

	foreach (array(1, 2) as $at) {
		pg_assert_same(array('late', 1, true), $read[$at]['card'], 'a day late for the reader');
		pg_assert_same(true, $read[$at]['row'], 'the List\'s row too');
	}

	foreach ($read as $one) {
		pg_assert_same($same, array_intersect_key($one, $same), 'the answer\'s day, and the day a card dropped on Today gets');
	}

	pg_assert_same($read[0]['done'], $read[1]['done'], 'the finished tasks shown are the same for every reader');
}

function test_workspace_channel_board_over_limit_the_screen_hands_the_readers_day_over()
{
	$php = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');

	foreach (array('ws_channel_tasks' => 'ws_search', 'ws_channel_board' => 'ws_command_suggest') as $case => $next) {
		$body = preg_match("/case '" . $case . "':(.*?)case '" . $next . "':/s", $php, $match) ? $match[1] : '';
		pg_assert_true(preg_match("/'today' +=> ws_task_reader_today\(\),/", $body) === 1, $case);
	}

	$shared = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/share_links_board.php');
	pg_assert_contains("ws_channel_board(\$reader, \$channel, array('group_by' => 'status'))", $shared, 'a shared board is one page for everybody: the site\'s day');
}
