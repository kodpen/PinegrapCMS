<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what My Tasks keeps current on its own screen
 * (startTasks() in assets/js/workspace.js, assets/js/workspace_my_tasks.js):
 * the Workspace list's count of tasks due today or before follows every
 * reading of the list or the board, and a title cut at the row's end can
 * still be read whole.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The body of a top-level function of a Workspace script, or ''.
function workspace_my_tasks_screen_test_function($file, $signature)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/' . $file);

	if (!preg_match('/\n    function ' . preg_quote($signature, '/') . ' \{\n(.*?)\n    \}\n/s', $source, $match)) {
		return '';
	}

	return $match[1];
}

function test_workspace_my_tasks_screen_ws_tasks_answers_the_due_count()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');

	pg_assert_true((bool) preg_match("/case 'ws_tasks':(.*?)case 'ws_board':/s", $source, $match), 'the ws_tasks case is found');
	pg_assert_contains("'tasks_due'      => ws_tasks_due_counts((int) \$viewer['id'])['due']", $match[1], 'the count the side list and ws_sync use');
}

function test_workspace_my_tasks_screen_hands_the_count_to_the_side_list()
{
	$body = workspace_my_tasks_screen_test_function('workspace.js', 'startTasks(root)');

	pg_assert_true($body !== '', 'startTasks() is found');
	pg_assert_same(2, substr_count($body, 'sideDue(data);'), 'both the list and the board reading pass the count on');
	pg_assert_contains('window.PGWsSide.due(data.tasks_due)', $body);

	$side = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_side.js');

	pg_assert_true((bool) preg_match('/\n        due: function \(count\) \{\n(.*?)\n        \},\n/s', $side, $match), 'PGWsSide.due() is found');
	pg_assert_contains('state.data.tasks_due = count;', $match[1]);
	pg_assert_contains('draw();', $match[1], 'the list is drawn again when the count changed');
}

function test_workspace_my_tasks_screen_row_title_is_readable_whole()
{
	$body = workspace_my_tasks_screen_test_function('workspace_my_tasks.js', 'row(task, h, parts, onChange)');

	pg_assert_true($body !== '', 'row() is found');
	pg_assert_contains('name.title = task.title;', $body, 'the title cut by the ellipsis shows whole on hover');
}
