<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the tasks the List view of a channel's Board tab reads, and the
 * Tasks tab of a room without a board (ws_channel_board_list(),
 * includes/workspace/channel_board.php): as many as the Board, with "Who",
 * "Only mine" and "Label" narrowing the read itself.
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

// Reads the list for each set of options in a PHP process of its own, on a
// fake db layer holding a channel of $count open tasks in the list's order:
// the last 40 are given to person 7, the last 20 to person 5 (the reader)
// too, the last 30 carry label 9; the others are nobody's, unlabelled.
// Gives [ids, number of queries] a set, or null when PHP cannot be started.
function workspace_channel_board_list_read_test_run($count, $sets)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgcblist');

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
define('COUNT', (int) $argv[2]);
$GLOBALS['asked'] = 0;

function lang($text) { return is_array($text) ? ($text['string'] ?? 'en') : $text; }
function e($text) { return addslashes((string) $text); }
function pg_schema_has($table, $column = '') { return in_array($table, array('ws_labels', 'ws_task_labels'), true); }

function people_of($id) { return ($id > COUNT - 20) ? array(7, 5) : (($id > COUNT - 40) ? array(7) : array()); }
function labels_of($id) { return ($id > COUNT - 30) ? array(9) : array(); }

function db_items($sql)
{
	$GLOBALS['asked']++;
	$sql = preg_replace('/\s+/', ' ', $sql);
	$ids = preg_match('/ IN \(([0-9,]+)\)/', $sql, $match) ? array_map('intval', explode(',', $match[1])) : array();
	$rows = array();

	if (strpos($sql, 'SELECT DISTINCT t.* FROM ws_tasks t') === 0) {
		preg_match('/ LIMIT (\d+)/', $sql, $limit);
		preg_match_all("/(NOT )?EXISTS \(SELECT 1 FROM (ws_task_assignees|ws_task_labels) \w+ WHERE \w+\.task_id = t\.id(?: AND \w+\.\w+ = '(\d+)')?\)/", $sql, $wanted, PREG_SET_ORDER);

		for ($id = 1; ($id <= COUNT) && (count($rows) < (int) $limit[1]); $id++) {
			foreach ($wanted as $one) {
				$held = ($one[2] === 'ws_task_labels') ? labels_of($id) : people_of($id);

				if (($one[1] !== '') ? !empty($held) : !in_array((int) $one[3], $held, true)) {
					continue 2;
				}
			}

			$rows[] = array('id' => $id, 'title' => 'Task ' . $id, 'status' => 'todo', 'priority' => 'normal', 'start_date' => null,
				'due_date' => null, 'estimate_minutes' => 0, 'department_id' => 0, 'channel_id' => 4, 'creator_id' => 5, 'updated_at' => 0);
		}
	} elseif (strpos($sql, 'FROM ws_task_assignees') !== false) {
		foreach ($ids as $id) {
			foreach (people_of($id) as $user_id) {
				$rows[] = array('task_id' => $id, 'user_id' => $user_id);
			}
		}
	} elseif (strpos($sql, 'FROM ws_task_labels') !== false) {
		foreach ($ids as $id) {
			foreach (labels_of($id) as $label_id) {
				$rows[] = array('task_id' => $id, 'id' => $label_id, 'channel_id' => 0, 'name' => 'Label', 'tone' => 'blue', 'position' => 1, 'archived_at' => 0);
			}
		}
	}

	return $rows;
}
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $GLOBALS['asked']++; return ''; }
function db_values($sql) { $GLOBALS['asked']++; return array(); }

require PG_FUNCTIONS_DIR . '/includes/fn/list_period.php';
require PG_FUNCTIONS_DIR . '/includes/fn/software_languages.php';
require PG_FUNCTIONS_DIR . '/includes/fn/ws_task_bin.php';
require PG_FUNCTIONS_DIR . '/includes/fn/ws_task_files.php';
require PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php';

$viewer = array('id' => 5, 'role' => 3, 'member' => true, 'board' => false);
$out = array();

foreach (json_decode($argv[3], true) as $options) {
	$GLOBALS['asked'] = 0;
	$tasks = ws_channel_board_list($viewer, array('id' => 4, 'kind' => 'public'), $options)['tasks'];
	$out[] = array(array_column($tasks, 'id'), $GLOBALS['asked']);
}

echo json_encode($out);
PHP;

	file_put_contents($file, "<?php\n" . $script);
	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' ' . (int) $count . ' ' . escapeshellarg(json_encode($sets)) . ' 2>&1', $output);
	@unlink($file);

	$result = json_decode(implode("\n", $output), true);
	pg_assert_true(is_array($result), 'the list is read: ' . substr(implode("\n", $output), 0, 600));

	return is_array($result) ? $result : null;
}

// The list ended at 200 tasks without a word, while the Board beside it
// reads WS_CHANNEL_BOARD_READ_LIMIT.
function test_workspace_channel_board_list_read_holds_as_many_as_the_board()
{
	$long = workspace_channel_board_list_read_test_run(300, array(array('status' => 'open')));
	$full = workspace_channel_board_list_read_test_run(WS_CHANNEL_BOARD_READ_LIMIT + 60, array(array('status' => 'open')));

	if (($long === null) || ($full === null)) {
		return;
	}

	pg_assert_same(range(1, 300), $long[0][0], 'every task, in the order read');
	pg_assert_same(range(1, WS_CHANNEL_BOARD_READ_LIMIT), $full[0][0], 'as many as the Board reads');
}

// "Who", "Only mine" and "Label" were picked out of the rows read, so the
// tasks past them were missing though the filter named them.
function test_workspace_channel_board_list_read_filters_look_at_every_task()
{
	$count = WS_CHANNEL_BOARD_READ_LIMIT + 60;
	$read = workspace_channel_board_list_read_test_run($count, array(
		array('status' => 'open', 'person' => 7),
		array('status' => 'open', 'mine' => 1),
		array('status' => 'open', 'person' => 7, 'mine' => 1),
		array('status' => 'open', 'label' => 9),
		array('status' => 'open', 'person' => 7, 'label' => -1),
		array('status' => 'open', 'person' => -1, 'mine' => 1),
		array('status' => 'open', 'person' => 7, 'figure' => 'open'),
		array('status' => 'open', 'person' => -1),
	));

	if ($read === null) {
		return;
	}

	pg_assert_same(range($count - 39, $count), $read[0][0], 'a person');
	pg_assert_same(range($count - 19, $count), $read[1][0], 'the reader alone');
	pg_assert_same(range($count - 19, $count), $read[2][0], 'the tasks both are on');
	pg_assert_same(range($count - 29, $count), $read[3][0], 'a label');
	pg_assert_same(range($count - 39, $count - 30), $read[4][0], 'a person\'s tasks with no label');
	pg_assert_same(array(), $read[5][0], 'nobody\'s tasks are not the reader\'s');
	pg_assert_same(range($count - 39, $count), $read[6][0], 'under a figure too');
	pg_assert_same(range(1, WS_CHANNEL_BOARD_READ_LIMIT), $read[7][0], 'nobody on it');
}

function test_workspace_channel_board_list_read_asks_no_query_a_task()
{
	$sets = array(array('status' => 'open'), array('status' => 'open', 'person' => 7, 'label' => 9));
	$few = workspace_channel_board_list_read_test_run(40, $sets);
	$many = workspace_channel_board_list_read_test_run(400, $sets);

	if (($few === null) || ($many === null)) {
		return;
	}

	pg_assert_same($few[0][1], $many[0][1], 'the whole list');
	pg_assert_same($few[1][1], $many[1][1], 'narrowed');
}

function test_workspace_channel_board_list_read_person_sql()
{
	pg_assert_same("EXISTS (SELECT 1 FROM ws_task_assignees ta WHERE ta.task_id = t.id AND ta.user_id = '7')", ws_tasks_person_sql(7));
	pg_assert_same('NOT EXISTS (SELECT 1 FROM ws_task_assignees ta WHERE ta.task_id = t.id)', ws_tasks_person_sql(-1));

	pg_assert_same(array(ws_tasks_person_sql(7), ws_tasks_person_sql(5)), ws_tasks_filters_sql(array('status' => 'all', 'people' => array(7, 5)))['where'], 'a person and the reader: both on it');
	pg_assert_same(array(), ws_tasks_filters_sql(array('status' => 'all', 'people' => array(0, 0)))['where'], '0 is everybody');
	pg_assert_same(array(), ws_tasks_filters_sql(array('status' => 'all'))['where']);
}

function test_workspace_channel_board_list_read_is_the_action()
{
	$php = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$case = preg_match("/case 'ws_channel_tasks':(.*?)case 'ws_search':/s", $php, $match) ? $match[1] : '';

	pg_assert_contains('ws_channel_board_list($viewer, $channel, array(', $case);
	pg_assert_contains("'person'   => (int) (\$request['person'] ?? 0),", $case);
	pg_assert_contains("'mine'     => !empty(\$request['mine']),", $case);
	pg_assert_contains("'label'    => (int) (\$request['label'] ?? 0),", $case);
	pg_assert_true(strpos($case, 'ws_tasks_for_') === false, 'nothing is picked out of the rows read');
}
