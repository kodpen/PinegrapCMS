<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found on My Tasks' list, Board, add line and noticed
 * tasks (assets/js/workspace_my_tasks.js and the ws_tasks action of
 * includes/workspace/actions.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/tasks.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/home.php');

// The body of a top-level function of workspace_my_tasks.js, or ''.
function workspace_my_tasks_views_hunt_test_function($name)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_my_tasks.js');

	return preg_match('/\n    function ' . preg_quote($name, '/') . '\([^)]*\) \{\n(.*?)\n    \}\n/s', $source, $match) ? $match[1] : '';
}

// The ws_tasks case of the panel's Workspace actions, or ''.
function workspace_my_tasks_views_hunt_test_ws_tasks()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');

	return preg_match("/case 'ws_tasks':(.*?)case 'ws_board':/s", $source, $match) ? $match[1] : '';
}

// "Label" was picked out of the first 200 tasks read, so a labelled task
// further down was missing while the view's count had it.
function test_workspace_my_tasks_views_hunt_label_is_read_with_the_list()
{
	$case = workspace_my_tasks_views_hunt_test_ws_tasks();

	pg_assert_true($case !== '', 'the ws_tasks case is found');
	pg_assert_contains("'label'          => (int) (\$request['label'] ?? 0),", $case, 'a filter of the list itself');
	pg_assert_true(strpos($case, 'ws_tasks_for_label(') === false, 'not picked out of the rows read');
	pg_assert_contains('ws_tasks_view_counts($viewer, $filters, ', $case, 'the counts read the same filters');
}
