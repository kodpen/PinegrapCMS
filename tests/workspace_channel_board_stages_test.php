<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a channel's own columns on the Board tab (includes/workspace/
 * channel_board.php, assets/js/workspace_board_channel.js): "By status"
 * draws them in the statuses' order, each "Done" column keeps its own
 * "n finished earlier", the facts the column menu reads, what
 * "Add a column" offers, and the script's writes.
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

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

function ws_board_stages_test_statuses()
{
	return array('todo' => 'To do', 'doing' => 'In progress', 'waiting' => 'Waiting', 'done' => 'Done', 'cancelled' => 'Cancelled');
}

// Stored out of the statuses' order: Review (doing) was moved last.
function ws_board_stages_test_board()
{
	$rows = array(
		array(11, 'To do', 'todo', 0, 'gray', 0),
		array(12, 'Building', 'doing', 1, 'blue', 3),
		array(14, 'Waiting', 'waiting', 2, 'amber', 0),
		array(15, 'Shipped', 'done', 3, 'teal', 0),
		array(16, 'Archived', 'done', 4, 'green', 0),
		array(17, 'Cancelled', 'cancelled', 5, 'rose', 0),
		array(13, 'Review', 'doing', 6, 'violet', 0),
	);
	$out = array();

	foreach ($rows as $row) {
		$out[] = array('id' => $row[0], 'name' => $row[1], 'status' => $row[2], 'position' => $row[3], 'tone' => $row[4], 'work_limit' => $row[5]);
	}

	return $out;
}

function ws_board_stages_test_task($id, $status, $stage_id, $completed_at = 0)
{
	return array('id' => $id, 'status' => $status, 'stage_id' => $stage_id, 'completed_at' => $completed_at, 'open' => in_array($status, array('todo', 'doing', 'waiting'), true));
}

function ws_board_stages_test_ids($columns)
{
	return array_map(function ($column) { return $column['stage']['id']; }, $columns);
}

function test_workspace_channel_board_stages_order()
{
	$order = ws_channel_board_stage_order(ws_board_stages_test_board(), ws_board_stages_test_statuses());

	pg_assert_same(array(11, 12, 13, 14, 15, 16, 17), array_map(function ($stage) { return $stage['id']; }, $order), 'the statuses in their order, inside one by place');
}

function test_workspace_channel_board_stages_columns()
{
	$tasks = array(
		ws_board_stages_test_task(1, 'doing', 13),
		ws_board_stages_test_task(2, 'doing', 0),
		ws_board_stages_test_task(3, 'doing', 15),
		ws_board_stages_test_task(4, 'done', 16, 1000),
		ws_board_stages_test_task(5, 'done', 16, 10),
		ws_board_stages_test_task(6, 'done', 0, 10),
		ws_board_stages_test_task(7, 'cancelled', 0),
	);
	$drawn = ws_channel_board_stage_columns(ws_board_stages_test_board(), $tasks, ws_board_stages_test_statuses(), array('cutoff' => 500, 'totals' => array(16 => 2)));
	$columns = $drawn['columns'];
	$by_id = array();

	foreach ($columns as $column) {
		$by_id[$column['stage']['id']] = $column;
	}

	pg_assert_same(array(11, 12, 13, 14, 15, 16), ws_board_stages_test_ids($columns), 'Cancelled stands only when shown');
	pg_assert_same(array(1), array_map(function ($task) { return $task['id']; }, $by_id[13]['items']), 'a task in its own column');
	pg_assert_same(array(2, 3), array_map(function ($task) { return $task['id']; }, $by_id[12]['items']), 'no column, or one of another status: the first of its status');
	pg_assert_same(array(4), array_map(function ($task) { return $task['id']; }, $by_id[16]['items']), 'a Done column shows what finished lately');
	pg_assert_same(1, $by_id[16]['more'], 'and keeps its own "finished earlier"');
	pg_assert_same(1, $by_id[15]['more'], 'as every Done column does');
	pg_assert_same(2, $drawn['done_hidden'], 'the hidden ones of every Done column');
	pg_assert_same(13, $by_id[13]['drop'], 'a drop names the column');
	pg_assert_same(array('status' => 'doing', 'stage' => 13, 'column' => array('name' => 'Review', 'tone' => 'violet')), $by_id[13]['add'], 'a new task goes to the column, which New task names');
	pg_assert_same(null, $by_id[15]['add'], 'none is made in a Done column');
	pg_assert_same('doing', $by_id[12]['rule_key'], 'the rule lines under the first column of a status');
	pg_assert_same('', $by_id[13]['rule_key'], 'not under the others');

	$stage = $by_id[13]['stage'];
	pg_assert_same(array(false, true, 'Building', 'violet'), array($stage['first'], $stage['last'], $stage['heir'], $stage['tone']), 'the menu reads its place and its heir');
	pg_assert_same(3, $by_id[12]['stage']['work_limit'], 'the work limit');
	pg_assert_true($by_id[12]['stage']['first'] && !$by_id[12]['stage']['last'], 'the first of two');
	pg_assert_true($by_id[11]['stage']['first'] && $by_id[11]['stage']['last'] && ($by_id[11]['stage']['heir'] === ''), 'the only column of a status has no heir');
	pg_assert_false($by_id[15]['stage']['takes_limit'], 'a Done column takes no limit');
	pg_assert_same(2, $by_id[16]['stage']['tasks'], 'the tasks the delete question names');

	$all = ws_channel_board_stage_columns(ws_board_stages_test_board(), $tasks, ws_board_stages_test_statuses(), array('cutoff' => 500, 'cancelled' => true, 'done_all' => true));
	$last = $all['columns'][count($all['columns']) - 1];

	pg_assert_same(17, $last['stage']['id'], 'Cancelled last when shown');
	pg_assert_true($last['stage']['single'], 'and single');
	pg_assert_same(0, $all['done_hidden'], 'every finished task when asked');
}

function test_workspace_channel_board_stages_default_and_options()
{
	$default = ws_channel_board_default_stage('waiting', 'Waiting');

	pg_assert_same(array(0, 'waiting', 'amber', true, true), array($default['id'], $default['ref'], $default['tone'], $default['first'], $default['last']), 'a board with no column of its own: named by the status, neither moves nor goes');

	$options = ws_channel_board_stage_options(true, 5);

	pg_assert_same(array('todo', 'doing', 'waiting', 'done'), array_map(function ($entry) { return $entry['key']; }, $options['statuses']), 'Add a column offers four statuses, not Cancelled');
	pg_assert_true($options['can_add'], 'one more fits');
	pg_assert_false(ws_channel_board_stage_options(true, WS_CHANNEL_STAGES_MAX)['can_add'], 'not at the most');
	pg_assert_false(ws_channel_board_stage_options(false, 5)['can_add'], 'nor for who may not change the settings');
	pg_assert_same(ws_channel_stage_tones(), $options['tones'], 'the eight tones');
}

function test_workspace_channel_board_stages_script()
{
	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_board_channel.js');

	foreach (array('ws_channel_stage_add', 'ws_channel_stage_change', 'ws_channel_stage_move', 'ws_channel_stage_delete', 'ws_task_stage') as $action) {
		pg_assert_true(strpos($js, "'" . $action . "'") !== false, $action . ' is written by the board');
	}

	pg_assert_contains("(column.stage.status === 'waiting') && column.stage.last", $js, '"Add a column" after the last column of Waiting');

	// A typed name and a stepped work limit are saved when the menu closes
	// by a press outside it or Esc: Firefox and Safari fire no blur on a
	// removed field.
	pg_assert_contains("open.flush = function () {\n            saveName();\n            saveLimit();", $js, 'the name and the limit hand the menu their save');
	$close = substr($js, strpos($js, 'function stageMenuClose('), 800);
	pg_assert_true(strpos($close, 'open.flush()') !== false && strpos($close, 'open.flush()') < strpos($close, 'open.layer.remove()'), 'the menu saves the limit before it goes');

	$actions = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');

	pg_assert_contains("'ws_channel_stage_add', 'ws_channel_stage_change', 'ws_channel_stage_move', 'ws_channel_stage_delete', 'ws_task_stage'", $actions, 'the panel routes them');
}
