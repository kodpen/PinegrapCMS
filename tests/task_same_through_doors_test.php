<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a task is the same whichever way it was made: one made as done
 * has its finish time, and one made in a column of the board stands there
 * before its event is told.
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

function test_a_task_made_as_done_is_finished_when_it_is_made()
{
	pg_assert_same(array('completed_at' => 1700000000, 'completed_by' => 7), ws_task_finished_fields('done', 7, 1700000000));

	foreach (array('todo', 'doing', 'waiting', 'cancelled') as $status) {
		pg_assert_same(array('completed_at' => 0, 'completed_by' => 0), ws_task_finished_fields($status, 7, 1700000000), $status);
	}

	// Both writers of a status take it from there.
	foreach (array('ws_task_create', 'ws_task_set_status') as $function) {
		$source = pg_test_function_source($function);

		pg_assert_contains('ws_task_finished_fields(', $source, $function);
		pg_assert_contains("\$finished['completed_at']", $source, $function);
		pg_assert_contains("\$finished['completed_by']", $source, $function);
	}
}

// The column is written before workspace.task.created is told, so every door
// that makes a task in a column gives it to ws_task_create().
function test_a_task_made_in_a_column_is_told_with_it()
{
	$create = pg_test_function_source('ws_task_create');

	pg_assert_true(strpos($create, 'SET stage_id') < strpos($create, "pg_announce('workspace.task.created'"));

	foreach (array('flow_runs.php' => "'stage_id'      => ", 'scheduled.php' => "\$data['stage_id'] = ", 'templates.php' => "\$data['stage_id'] = ") as $file => $given) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);

		pg_assert_contains($given, $source, $file);
		pg_assert_false((bool) preg_match('/UPDATE ws_tasks SET stage_id|ws_task_stage_place\(/', $source), $file . ' places no task after it was told');
	}
}
