<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for My Tasks' Board layout in startTasks() (assets/js/workspace.js):
 * a board reading writes the count line, the view's count, the side count
 * and the agents' count only while it answers the latest load(), as the
 * List layout does, so an earlier, slower answer never overwrites them.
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

// drawTaskBoard() of workspace.js up to the closing brace at its own indent;
// '' when it is not there.
function workspace_my_tasks_board_serial_test_function()
{
	$file = PG_FUNCTIONS_DIR . '/assets/js/workspace.js';
	$source = is_file($file) ? str_replace("\r\n", "\n", (string) file_get_contents($file)) : '';

	return preg_match('/\n        function drawTaskBoard\([^)]*\) \{\n.*?\n        \}\n/s', $source, $match) ? $match[0] : '';
}

function test_workspace_my_tasks_board_is_handed_the_serial_of_its_load()
{
	$file = PG_FUNCTIONS_DIR . '/assets/js/workspace.js';
	$source = (string) pg_test_read_source($file);

	pg_assert_true(strpos($source, "drawTaskBoard(mine);") !== false, 'load() hands its serial to the board');
	pg_assert_true(strpos(workspace_my_tasks_board_serial_test_function(), 'function drawTaskBoard(mine) {') !== false, 'drawTaskBoard() takes the serial');
}

function test_workspace_my_tasks_board_writes_the_counts_only_for_the_latest_answer()
{
	$body = workspace_my_tasks_board_serial_test_function();

	pg_assert_true($body !== '', 'drawTaskBoard() found');

	$guard = strpos($body, 'if (mine === serial) {');

	pg_assert_true($guard !== false, 'the reading checks the serial');

	foreach (array('taskCounts(data)', 'sideDue(data)', 'countLine.textContent') as $write) {
		$at = strpos($body, $write);

		pg_assert_true($at !== false && $at > $guard, $write . ' stands under the serial check');
	}

	pg_assert_true(strpos($body, 'return window.PGWsMyTasksBoard.withTasks(data.board, data.tasks);') > strrpos($body, 'countLine.textContent'), 'the board is still handed every answer');
}

function test_workspace_my_tasks_counts_write_every_view_and_the_agent_switch()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');
	$body = preg_match('/\n        function taskCounts\(data\) \{\n.*?\n        \}\n/s', $source, $match) ? $match[0] : '';

	pg_assert_true($body !== '', 'taskCounts() found');
	pg_assert_contains('views.counts(map);', $body, 'every view carries its count');
	pg_assert_contains('agents.count(data.agent_tasks || 0);', $body, 'the switch carries how many agent channels\' tasks the view holds');
	pg_assert_contains("agentsReadable = data.agent_channels || 0;\n            placeAgents();", $body, 'shown once an agent channel is readable');
}
