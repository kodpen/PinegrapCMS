<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the one rule of handing a task to somebody who is away
 * (ws_task_handover(), includes/workspace/schedule.php): every place that
 * writes a task's people or days asks it, and none keeps a check of its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// The code of one action of ws_handle_action().
function workspace_task_handover_test_action($action)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	$start = strpos($source, "        case '" . $action . "':");

	pg_assert_true($start !== false, $action);

	return substr($source, $start, strpos($source, "\n        case '", $start + 10) - $start);
}

function test_workspace_task_handover_every_place_asks_the_one_rule()
{
	foreach (array('ws_task_check', 'ws_task_save', 'ws_task_move') as $action) {
		pg_assert_contains('ws_task_handover(', workspace_task_handover_test_action($action), $action);
	}

	foreach (array('ws_task_save', 'ws_task_move') as $action) {
		pg_assert_contains("return ws_action_error(\$check['refusal']);", workspace_task_handover_test_action($action), $action);
	}

	foreach (array('ws_api_task_check', 'ws_command_task', 'ws_subtask_check', 'ws_checklist_item_task_check') as $name) {
		pg_assert_contains('ws_task_handover(', pg_test_function_source($name), $name);
		pg_assert_contains("\$check['refusal']", pg_test_function_source($name), $name);
	}

	foreach (array('ws_task_whole_new', 'ws_task_whole_next', 'ws_claude_draft_accept', 'ws_command_run_assign', 'ws_command_run_postpone', 'ws_meeting_note_read') as $name) {
		pg_assert_contains('ws_task_handover_refusal(', pg_test_function_source($name), $name);
	}
}

function test_workspace_task_handover_no_place_keeps_a_check_of_its_own()
{
	foreach (glob(PG_FUNCTIONS_DIR . '/includes/workspace/*.php') as $path) {
		$source = (string) file_get_contents($path);
		$own = (basename($path) === 'schedule.php') ? 1 : 0;

		pg_assert_same($own, preg_match_all('/(?<!function )ws_assignment_check\(\$/', $source), basename($path) . ' asks through ws_task_handover()');
		pg_assert_same($own, preg_match_all('/(?<!function )ws_may_override\(\$/', $source), basename($path) . ' leaves who may to ws_task_handover()');
	}
}

function test_workspace_task_handover_answers_for_a_closed_task_and_for_nobody()
{
	$viewer = array('id' => 3, 'board' => false, 'role' => 3);
	$task = array('id' => 0, 'title' => 'Order tiles', 'due_date' => '2027-01-04', 'department_id' => 0);
	$none = array('hard' => false, 'items' => array(), 'suggestions' => array());

	pg_assert_same($none + array('may_override' => false, 'refusal' => ''), ws_task_handover($viewer, $task + array('status' => 'done'), array(5)), 'a closed task is handed to nobody');
	pg_assert_same($none + array('may_override' => true, 'refusal' => ''), ws_task_handover(array('board' => true) + $viewer, $task, array()), 'the team board may');
	pg_assert_same('', ws_task_handover_refusal($viewer, $task, array()));
}
