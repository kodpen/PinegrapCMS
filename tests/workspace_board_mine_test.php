<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a person's own order of My Tasks' Board under "Mine"
 * (ws_task_assignees.position, includes/workspace/board_place.php): the
 * order, a drop between two, the first drop, the other views' order, a
 * person taken off the task; and the parent a card names while it is live
 * (includes/workspace/subtasks.php).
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

function board_mine_briefs()
{
	$briefs = array();

	foreach (array(1 => 'low', 2 => 'normal', 3 => 'high', 4 => 'urgent') as $id => $priority) {
		$briefs[] = array('id' => $id, 'number' => 'T-' . $id, 'title' => 'Task ' . $id, 'status' => 'todo', 'status_label' => 'To do', 'priority' => $priority, 'open' => true);
	}

	return $briefs;
}

function board_mine_ids($cards)
{
	return array_map(function ($card) { return $card['id']; }, $cards);
}

// The text of a function in a file of the module.
function board_mine_function($file, $name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
	$start = (int) strpos($source, 'function ' . $name . '(');

	return substr($source, $start, strpos($source, "\n}\n", $start) - $start);
}

function test_workspace_board_mine_order_is_the_readers()
{
	$board = ws_tasks_status_board(board_mine_briefs(), 'open', '2026-12-21', array(), array(1 => 1024, 4 => 2048, 2 => 0, 3 => 0));

	pg_assert_same(array(3, 2, 1, 4), board_mine_ids($board['columns'][0]['items']), 'never placed first in the board\'s order, then the reader\'s places');
	pg_assert_same(true, $board['can_place']);
	pg_assert_same(false, $board['ranked']);

	$other = ws_tasks_status_board(board_mine_briefs(), 'open', '2026-12-21', array(), array(4 => 1024, 3 => 2048, 2 => 3072, 1 => 512));
	pg_assert_same(array(1, 4, 3, 2), board_mine_ids($other['columns'][0]['items']), 'another person\'s places order that person\'s board alone');
}

function test_workspace_board_mine_leaves_the_other_views()
{
	$board = ws_tasks_status_board(board_mine_briefs(), 'open', '2026-12-21');

	pg_assert_same(array(4, 3, 2, 1), board_mine_ids($board['columns'][0]['items']), 'priority first, as ever');
	pg_assert_same(false, $board['can_place'], 'no drop between cards');
	pg_assert_same(true, $board['ranked'], 'the place that opens is where the order puts the card');
	pg_assert_same(array(0, 1, 2, 3), array_column($board['columns'][0]['items'], 'rank'));
	pg_assert_same(array(0, 0, 0, 0), array_column($board['columns'][0]['items'], 'board_position'), 'no place read');

	pg_assert_contains("(\$filters['scope'] === 'mine') && ws_board_mine_ready()", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php'));
}

function test_workspace_board_mine_drops()
{
	$row = function ($id, $place, $priority = 'normal', $due = '0000-00-00') {
		return array('id' => (string) $id, 'priority' => $priority, 'due_date' => $due, 'board_position' => (string) $place);
	};

	// The first drop: the whole column in the order shown, the card between.
	$column = ws_board_place_rows(array($row(1, 0, 'low'), $row(2, 0, 'normal', null), $row(3, 0, 'urgent'), $row(9, 0, 'normal', '2026-12-24')));
	pg_assert_same(array(3, 9, 2, 1), board_mine_ids($column));
	$writes = ws_board_place_drop_writes($column, 9, 2, 1);
	asort($writes);
	pg_assert_same(array(3 => 1024, 2 => 2048, 9 => 3072, 1 => 4096), $writes);

	// Between two placed ones: the dropped card alone.
	$column = ws_board_place_rows(array($row(1, 1024), $row(2, 2048), $row(9, 4096)));
	pg_assert_same(array(9 => 1536), ws_board_place_drop_writes($column, 9, 1, 2));

	// A column that is empty, and one whose cards the filter hides.
	pg_assert_same(array(9 => 1024), ws_board_place_drop_writes(ws_board_place_rows(array($row(9, 0))), 9, 0, 0));
	pg_assert_same(array(), ws_board_place_drop_writes(ws_board_place_rows(array($row(5, 0), $row(9, 0))), 9, 0, 0), 'hidden tasks are not numbered');
}

function test_workspace_board_mine_writes_the_readers_rows_alone()
{
	$mine = board_mine_function('board_place.php', 'ws_board_mine');

	pg_assert_contains("ws_board_place_save('ws_task_assignees', 'position', 'task_id',", $mine);
	pg_assert_contains("\"user_id = '\" . \$me . \"'\"", $mine);
	pg_assert_same(false, strpos($mine, 'UPDATE ws_tasks'), 'the channel\'s place is not touched');

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_my_tasks_board.js');
	pg_assert_contains("h.api('ws_task_place', { task_id: item.id, stage: drop, after: after, before: before, mine: 1 })", $js);
	pg_assert_contains('extra.concat(places || [])', $js, 'a phone\'s Move up and Move down');
}

function test_workspace_board_mine_person_taken_off()
{
	$mine = board_mine_function('board_place.php', 'ws_board_mine');
	$check = strpos($mine, 'ws_task_assignee_ids(');

	pg_assert_same(true, ($check !== false) && ($check < strpos($mine, 'ws_task_set_status(')), 'refused before anything is written');

	// The row goes, and with it the place; put on again it starts at 0.
	$people = board_mine_function('tasks.php', 'ws_task_set_assignees');
	pg_assert_contains('DELETE FROM ws_task_assignees WHERE task_id', $people);
	pg_assert_contains('(task_id, user_id, assigned_by, assigned_at)', $people);

	// Another status: the place in the column left goes for everyone.
	pg_assert_contains('UPDATE ws_task_assignees SET position = 0 WHERE task_id = ? AND position > 0', board_mine_function('tasks.php', 'ws_task_set_status'));
}

function test_workspace_subtask_parent_named_while_live()
{
	$task = array('id' => 9, 'parent_task_id' => '7');

	pg_assert_same(array('id' => 7, 'number' => ws_task_number(7)), ws_subtask_parent_brief($task, array(7 => true)));
	pg_assert_same(null, ws_subtask_parent_brief($task, array()), 'a parent in the bin is not named');
	pg_assert_same(null, ws_subtask_parent_brief(array('id' => 9, 'parent_task_id' => '0'), array(7 => true)));
	pg_assert_same(array(), ws_subtask_live_parents(array(array('id' => 9, 'parent_task_id' => '0'))), 'no parent, no read');

	pg_assert_contains('ws_task_live_sql()', board_mine_function('subtasks.php', 'ws_subtask_live_parents'));
	pg_assert_contains('ws_subtask_parent_brief(', board_mine_function('tasks.php', 'ws_task_brief'));
}
