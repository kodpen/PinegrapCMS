<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the figure "Done in the last 7 days" in every grouping of a
 * channel's board (ws_channel_board_grouped_cards(),
 * ws_channel_board_person_columns(), ws_channel_board_date_columns(),
 * includes/workspace/channel_board.php; ws_channel_board_label_columns(),
 * labels.php): its finished tasks stand in their person's and label's
 * columns, and "By date" draws one column "Done" in place of the date
 * columns.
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

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

// Wednesday 2026-11-25, noon.
function ws_board_done_test_now()
{
	return mktime(12, 0, 0, 11, 25, 2026);
}

function ws_board_done_test_card($id, $status, $assignees = array(), $labels = array(), $due = null, $completed_at = 0)
{
	return array('id' => $id, 'status' => $status, 'open' => ws_task_is_open($status), 'due_date' => $due,
		'completed_at' => $completed_at, 'labels' => $labels,
		'assignees' => array_map(function ($user_id) { return array('id' => $user_id, 'name' => 'Person ' . $user_id); }, $assignees));
}

// An open task, a task done yesterday on person 7 with label 3, one done
// yesterday on nobody without a label, one done long ago.
function ws_board_done_test_cards()
{
	$now = ws_board_done_test_now();

	return array(
		ws_board_done_test_card(1, 'todo', array(7), array(3), '2026-11-25'),
		ws_board_done_test_card(2, 'done', array(7), array(3), '2026-11-20', $now - 86400),
		ws_board_done_test_card(3, 'done', array(), array(), null, $now - 86400),
		ws_board_done_test_card(4, 'done', array(7), array(3), null, $now - (20 * 86400)),
	);
}

function ws_board_done_test_ids($column)
{
	return array_map(function ($card) { return (int) $card['id']; }, $column['items']);
}

function ws_board_done_test_column($columns, $key)
{
	foreach ($columns as $column) {
		if ($column['key'] === $key) {
			return $column;
		}
	}

	return null;
}

function ws_board_done_test_grouped($figure)
{
	return ws_channel_board_grouped_cards(ws_channel_board_figure_filter(ws_board_done_test_cards(), $figure, '2026-11-25', ws_board_done_test_now()), $figure);
}

function test_workspace_channel_board_done_figure_grouped_cards()
{
	pg_assert_same(array(1), array_map(function ($card) { return $card['id']; }, ws_board_done_test_grouped('')), 'without a figure only the open tasks are placed');
	pg_assert_same(array(2, 3), array_map(function ($card) { return $card['id']; }, ws_board_done_test_grouped('done')), 'with "done" the figure\'s finished tasks are placed');
	pg_assert_same(array(1), array_map(function ($card) { return $card['id']; }, ws_board_done_test_grouped('open')), 'an open figure places its open tasks');
}

function test_workspace_channel_board_done_figure_by_person()
{
	$members = array(array('id' => 7, 'name' => 'Person 7'), array('id' => 8, 'name' => 'Person 8'));
	$columns = ws_channel_board_person_columns($members, ws_board_done_test_grouped('done'));

	pg_assert_same(array('person:7', 'person:8', 'person:0'), array_column($columns, 'key'), 'the people columns stay');
	pg_assert_same(array(2), ws_board_done_test_ids(ws_board_done_test_column($columns, 'person:7')), 'a finished task stands in its person\'s column');
	pg_assert_same(array(3), ws_board_done_test_ids(ws_board_done_test_column($columns, 'person:0')), 'a finished task on nobody stands in "Nobody yet"');

	$plain = ws_channel_board_person_columns($members, ws_board_done_test_grouped(''));

	pg_assert_same(array(1), ws_board_done_test_ids(ws_board_done_test_column($plain, 'person:7')), 'without the figure only open tasks');
	pg_assert_same(array(), ws_board_done_test_ids(ws_board_done_test_column($plain, 'person:0')), 'and no finished one in "Nobody yet"');
}

function test_workspace_channel_board_done_figure_by_label()
{
	$labels = array(array('id' => 3, 'name' => 'Urgent', 'tone' => 'rose'));
	$columns = ws_channel_board_label_columns($labels, ws_board_done_test_grouped('done'));

	pg_assert_same(array(2), ws_board_done_test_ids(ws_board_done_test_column($columns, 'label:3')), 'a finished task stands in its label\'s column');
	pg_assert_same(array(3), ws_board_done_test_ids(ws_board_done_test_column($columns, 'label:0')), 'a finished task without a label stands in "No label"');
}

function test_workspace_channel_board_done_figure_by_date()
{
	$columns = ws_channel_board_date_columns(ws_board_done_test_grouped('done'), 'done', '2026-11-25');

	pg_assert_same(array('date:done'), array_column($columns, 'key'), 'with the figure one column "Done" replaces the date columns');
	pg_assert_same(array(2, 3), ws_board_done_test_ids($columns[0]), 'it holds the figure\'s tasks');
	pg_assert_same(null, $columns[0]['drop'], 'nothing is dropped on it');
	pg_assert_same(null, $columns[0]['add'], 'and no task is added there');

	$plain = ws_channel_board_date_columns(ws_board_done_test_grouped(''), '', '2026-11-25');

	pg_assert_same(array('date:overdue', 'date:today', 'date:week', 'date:later', 'date:none'), array_column($plain, 'key'), 'without the figure the date columns are back');
	pg_assert_same(array(1), ws_board_done_test_ids(ws_board_done_test_column($plain, 'date:today')), 'holding the open tasks only');
}
