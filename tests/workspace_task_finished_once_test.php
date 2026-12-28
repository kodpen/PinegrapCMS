<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a task two people finish at the same moment: only the one who
 * moved it tells it (ws_task_set_status() in includes/workspace/tasks.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/workspace/tasks.php';

function test_a_task_already_brought_there_is_not_moved_again()
{
	pg_assert_false(ws_task_status_moved('todo', 'done', 'done'));
}

function test_a_task_moved_elsewhere_meanwhile_is_moved_from_there()
{
	pg_assert_true(ws_task_status_moved('todo', 'doing', 'done'));
}

function test_a_task_that_reads_as_before_is_not_tried_for_ever()
{
	pg_assert_false(ws_task_status_moved('todo', 'todo', 'done'));
}

function test_the_move_is_written_only_from_the_status_it_was_read_in()
{
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/tasks.php');
	$start = (int) strpos($code, 'function ws_task_set_status(');
	$body = substr($code, $start, (int) strpos($code, "\n}\n", $start) - $start);

	pg_assert_contains("AND status = '\" . e((string) \$task['status'])", $body);
	pg_assert_true(strpos($body, 'mysqli_affected_rows') < strpos($body, 'pg_announce('));
}
