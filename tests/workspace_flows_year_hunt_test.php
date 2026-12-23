<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for automation flows after a year in use: starts that did not
 * happen are told, the queue of starts is swept, a box's people who are
 * gone, the window of a flow that runs once a month.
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

function test_workspace_flow_missed_start_line_says_it_did_not_start()
{
	$line = ws_inbox_flow_missed_line('/pg/');

	pg_assert_same(lang('A flow of yours did not start'), $line['title'], 'not "a run ended"');
	pg_assert_same('/pg/workspace_flows.php', $line['url'], 'no run to open: the flow list');
	pg_assert_same('bi-exclamation-octagon', $line['icon'], 'it stands out as a failed run does');

	$describe = pg_test_function_source('ws_inbox_describe');
	pg_assert_contains('ws_inbox_flow_missed(', $describe, 'a line of no run is told apart');
	pg_assert_contains("ws_inbox_flow_missed((int) \$row['id'])) ? ''", pg_test_function_source('ws_bell_describe'), 'two flows that did not start are two lines');
}

function test_workspace_flow_missed_start_is_told_where_starts_are_lost()
{
	$start = pg_test_function_source('ws_events_start');
	$limit = strpos($start, '$recent >= WS_SCHEDULED_CHAIN_HOURLY');

	pg_assert_true($limit !== false, 'the hourly limit');
	pg_assert_true(strpos($start, 'ws_events_flow_missed(', $limit) !== false, 'an event over the limit is told');
	pg_assert_contains('ws_events_right_lost(', $start, 'and one whose records the owner no longer sees');

	$anchor = pg_test_function_source('ws_flow_anchor_start');
	pg_assert_contains('ws_flow_start_missed(', $anchor, 'and a start the flow refused');
	pg_assert_contains("empty(\$fill['by_hand'])", $anchor, 'but a start by hand is answered to who pressed it');
	pg_assert_contains('ws_scheduled_anchor_converted($row)', $anchor, 'and a converted action tells its own news');

	$missed = pg_test_function_source('ws_flow_start_missed');
	pg_assert_contains("=== 'never'", $missed, 'an owner who asked to be told nothing is told nothing');
	pg_assert_contains('WS_FLOW_MISSED_QUIET', $missed, 'the same sentence once a day');
}

function test_workspace_flow_event_right_lost()
{
	pg_assert_false(ws_events_right_lost(array('type' => 'event'), 'forms', array('forms' => true)), 'held');
	pg_assert_true(ws_events_right_lost(array('type' => 'event'), 'forms', array('forms' => false)), 'taken away');
	pg_assert_true(ws_events_right_lost(array('type' => 'event'), 'forms', array()), 'not there');
	pg_assert_true(ws_events_right_lost(array('type' => 'event'), 'forms', null), 'nobody holds it');
	pg_assert_false(ws_events_right_lost(array('type' => 'row'), '', array()), 'a table row is asked by its table');
}

function test_workspace_flow_approval_asks_the_others_when_one_account_is_deleted()
{
	$gone = pg_test_function_source('ws_step_approvers_gone');

	pg_assert_contains('ws_disabled_ids($ids)', $gone, 'a disabled account');
	pg_assert_contains('array_diff($ids, $there)', $gone, 'and one that is no longer there');
	pg_assert_contains("ws_step_approvers_gone(\$config['approvers'])", pg_test_function_source('ws_step_run'), 'the run leaves both out');
	pg_assert_contains("ws_step_approvers_gone(\$config['approvers'])", pg_test_function_source('ws_flow_box_try'), 'and so does Try');
}

function test_workspace_flow_open_task_says_nobody_is_on_it()
{
	pg_assert_true(ws_step_open_unassigned('task_open', array('assignees' => array(7)), array('assignees' => array())), 'its one person is gone');
	pg_assert_false(ws_step_open_unassigned('task_open', array('assignees' => array(7, 8)), array('assignees' => array(8))), 'one is left');
	pg_assert_false(ws_step_open_unassigned('task_open', array('assignees' => array()), array('assignees' => array())), 'it was meant for nobody');
	pg_assert_false(ws_step_open_unassigned('notify', array('assignees' => array(7)), array()), 'another box');
	pg_assert_contains('ws_step_open_unassigned($kind, $config, $check[\'action\'])', pg_test_function_source('ws_step_run'), 'the run says it');
}

function test_workspace_flow_starts_are_swept_as_the_runs_are()
{
	$sweep = pg_test_function_source('ws_flow_starts_sweep');

	pg_assert_contains('DELETE FROM ws_scheduled_queue', $sweep, 'the queue of starts');
	pg_assert_contains("status IN ('done', 'dropped')", $sweep, 'never one that waits or is being carried out');
	pg_assert_contains('WS_FLOW_RUNS_KEEP', $sweep, 'kept as long as a run');
	pg_assert_contains('ws_flow_starts_sweep()', (string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace_recurring_job.php'), 'the job sweeps them');
}
