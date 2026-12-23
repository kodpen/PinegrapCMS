<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the tasks a channel's Board and the four figures above it read
 * (ws_channel_board(), includes/workspace/channel_board.php): "Who", "Only
 * mine" and "Label" narrow the read itself, so a channel with more tasks
 * than the board reads loses none of the tasks they name.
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

// Reads the board for each set of options in a PHP process of its own, on a
// fake db layer holding a channel of $count tasks in the list's order: the
// last 10 are done today, the others to do; the last 40 are given to person
// 7, the last 20 to person 5 (the reader) too, the last 30 carry label 9;
// the others are nobody's, unlabelled. Gives columns (key => ids), figures
// and asked (the number of queries) a set, or null when PHP cannot be
// started.
function workspace_channel_board_read_test_run($count, $sets)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgcbread');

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
function is_done($id) { return $id > COUNT - 10; }

function task_row($id)
{
	return array('id' => $id, 'title' => 'Task ' . $id, 'status' => is_done($id) ? 'done' : 'todo', 'priority' => 'normal', 'start_date' => null,
		'due_date' => null, 'estimate_minutes' => 0, 'department_id' => 0, 'channel_id' => 4, 'creator_id' => 5, 'updated_at' => time(),
		'completed_at' => is_done($id) ? time() : 0);
}

function db_items($sql)
{
	$GLOBALS['asked']++;
	$sql = preg_replace('/\s+/', ' ', $sql);
	$ids = preg_match('/ IN \(([0-9,]+)\)/', $sql, $match) ? array_map('intval', explode(',', $match[1])) : array();
	$rows = array();

	if (strpos($sql, 'SELECT DISTINCT t.* FROM ws_tasks t') === 0) {
		preg_match('/ LIMIT (\d+)/', $sql, $limit);
		preg_match_all("/(NOT )?EXISTS \(SELECT 1 FROM (ws_task_assignees|ws_task_labels) \w+ WHERE \w+\.task_id = t\.id(?: AND \w+\.\w+ = '(\d+)')?\)/", $sql, $wanted, PREG_SET_ORDER);
		$closed = (strpos($sql, "WHERE t.channel_id = '4' AND t.status IN ('done', 'cancelled')") !== false);

		for ($id = 1; ($id <= COUNT) && (count($rows) < (int) $limit[1]); $id++) {
			if ($closed && !is_done($id)) {
				continue;
			}

			foreach ($wanted as $one) {
				$held = ($one[2] === 'ws_task_labels') ? labels_of($id) : people_of($id);

				if (($one[1] !== '') ? !empty($held) : !in_array((int) $one[3], $held, true)) {
					continue 2;
				}
			}

			$rows[] = task_row($id);
		}
	} elseif (strpos($sql, 'SELECT * FROM ws_tasks WHERE id IN') === 0) {
		$rows = array_map('task_row', $ids);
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
$channel = array('id' => 4, 'kind' => 'channel', 'visibility' => 'open', 'owner_id' => 5, 'archived_at' => 0, 'updated_at' => 0);
$out = array();

// People are remembered for the request: known before the counting starts.
ws_people(array(5, 7));

foreach (json_decode($argv[3], true) as $options) {
	$GLOBALS['asked'] = 0;
	$board = ws_channel_board($viewer, $channel, $options);
	$columns = array();

	foreach ($board['columns'] ?? array() as $column) {
		$ids = array_column($column['items'], 'id');
		sort($ids);
		$columns[$column['key']] = $ids;
	}

	$out[] = array('columns' => $columns, 'figures' => $board['figures'], 'asked' => $GLOBALS['asked']);
}

echo json_encode($out);
PHP;

	file_put_contents($file, "<?php\n" . $script);
	$output = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' ' . (int) $count . ' ' . escapeshellarg(json_encode($sets)) . ' 2>&1', $output);
	@unlink($file);

	$result = json_decode(implode("\n", $output), true);
	pg_assert_true(is_array($result), 'the board is read: ' . substr(implode("\n", $output), 0, 600));

	return is_array($result) ? $result : null;
}

// The three filters were picked out of the first tasks read, so the tasks
// past them were missing from the columns and from the figures.
function test_workspace_channel_board_read_filters_look_at_every_task()
{
	// One channel the board reads whole, one longer than it reads.
	foreach (array(100, WS_CHANNEL_BOARD_READ_LIMIT + 60) as $count) {
		$read = workspace_channel_board_read_test_run($count, array(
			array('person' => 7),
			array('mine' => 1),
			array('person' => 7, 'mine' => 1),
			array('label' => 9),
			array('person' => 7, 'label' => -1),
			array('person' => -1, 'mine' => 1),
			array('person' => 7, 'figure' => 'done'),
			array('person' => 7, 'figures_only' => 1),
		));

		if ($read === null) {
			return;
		}

		$open = $count - 10;
		$done = range($open + 1, $count);
		$first = array(
			'a person'                       => array(0, $count - 39),
			'the reader alone'               => array(1, $count - 19),
			'the tasks both are on'          => array(2, $count - 19),
			'a label'                        => array(3, $count - 29),
		);

		foreach ($first as $name => $one) {
			$name .= ', ' . $count . ' tasks';
			pg_assert_same(range($one[1], $open), $read[$one[0]]['columns']['todo'], $name);
			pg_assert_same($done, $read[$one[0]]['columns']['done'], $name . ', done');
			pg_assert_same($open - $one[1] + 1, $read[$one[0]]['figures']['open'], $name . ', the open figure');
			pg_assert_same(10, $read[$one[0]]['figures']['done'], $name . ', the done figure');
		}

		pg_assert_same(range($count - 39, $count - 30), $read[4]['columns']['todo'], 'a person\'s tasks with no label');
		pg_assert_same(array(), $read[4]['columns']['done']);
		pg_assert_same(array(), $read[5]['columns']['todo'], 'nobody\'s tasks are not the reader\'s');
		pg_assert_same(0, $read[5]['figures']['open']);
		pg_assert_same(array(), $read[6]['columns']['todo'], 'the done figure pressed');
		pg_assert_same($done, $read[6]['columns']['done']);
		pg_assert_same(30, $read[6]['figures']['open'], 'the other figures keep their counts');
		pg_assert_same($read[0]['figures'], $read[7]['figures'], 'the figures read alone, for the List view');
	}
}

// With a filter that itself fills the read, the finished tasks read apart
// are narrowed by it as well.
function test_workspace_channel_board_read_full_read_narrows_the_finished_ones_too()
{
	$count = WS_CHANNEL_BOARD_READ_LIMIT + 60;
	$read = workspace_channel_board_read_test_run($count, array(array(), array('person' => -1), array('label' => -1)));

	if ($read === null) {
		return;
	}

	pg_assert_same(range(1, WS_CHANNEL_BOARD_READ_LIMIT), $read[0]['columns']['todo'], 'no filter');
	pg_assert_same(range($count - 9, $count), $read[0]['columns']['done'], 'no filter, the ones finished lately');
	pg_assert_same(range(1, WS_CHANNEL_BOARD_READ_LIMIT), $read[1]['columns']['todo'], 'nobody on it');
	pg_assert_same(array(), $read[1]['columns']['done'], 'the finished ones have people');
	pg_assert_same(range(1, WS_CHANNEL_BOARD_READ_LIMIT), $read[2]['columns']['todo'], 'no label');
	pg_assert_same(array(), $read[2]['columns']['done'], 'the finished ones carry a label');
}

function test_workspace_channel_board_read_asks_no_query_a_task()
{
	$sets = array(array(), array('person' => 7, 'label' => 9));
	$few = workspace_channel_board_read_test_run(60, $sets);
	$many = workspace_channel_board_read_test_run(400, $sets);

	if (($few === null) || ($many === null)) {
		return;
	}

	pg_assert_same($few[0]['asked'], $many[0]['asked'], 'the whole board');
	pg_assert_same($few[1]['asked'], $many[1]['asked'], 'narrowed');
}
