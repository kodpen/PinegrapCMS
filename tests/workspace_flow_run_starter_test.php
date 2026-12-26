<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for who a flow run says started it (ws_flow_run_starter(),
 * workspace/workspace-flows-run-starter.md) and for the filled title of the
 * task its box opened (ws_api_flow_run_titled_tasks()).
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_flows.php');

// A run as each start writes it; the owner is 2.
function ws_flow_run_starter_test_run($context, $start_key, $started_by = 2)
{
	return array('id' => '9', 'flow_id' => '3', 'version_id' => '21', 'status' => 'running', 'access' => 'read', 'started_by' => (string) $started_by, 'actor_id' => '2',
		'start_key' => $start_key, 'subject_type' => '', 'subject_id' => 0, 'boxes_run' => 1, 'started_at' => 1767225600, 'updated_at' => 1767225600, 'finished_at' => 0,
		'context' => json_encode($context + array('node' => 'start', 'channel_id' => 0, 'flow_name' => 'Welcome')));
}

// Nobody started a run an event, a time, a web address or another flow
// began, though the column holds the flow's owner.
function test_workspace_flow_run_starter_nobody()
{
	foreach (array(
		'an event'           => array(array('trigger' => 'event', 'sched_run' => 5, 'event' => 'contact.joined_group'), 'event:12-1767225600'),
		'a time'             => array(array('trigger' => 'schedule', 'sched_run' => 5), 'at:4:1767225600'),
		'a join'             => array(array('trigger' => 'join', 'sched_run' => 5, 'newcomer' => 8), 'sched:5'),
		'a web address'      => array(array('trigger' => 'web'), 'web:0011'),
		'a customer'         => array(array('trigger' => 'no_order', 'sched_run' => 5), 'noorder:4:9'),
		'another flow'       => array(array('trigger' => 'chain', 'source' => 'Orders'), 'chain:8:box'),
		'another action'     => array(array('trigger' => 'manual', 'sched_run' => 5, 'source' => 'Morning list'), 'sched:5'),
	) as $what => $start) {
		$run = ws_flow_run_starter_test_run($start[0], $start[1]);

		pg_assert_same(0, ws_flow_run_starter($run), $what);
		pg_assert_same(lang('Started on its own.'), ws_flow_run_starter_said($run), $what . ' in words');
	}
}

function test_workspace_flow_run_starter_a_person()
{
	pg_assert_same(5, ws_flow_run_starter(ws_flow_run_starter_test_run(array('trigger' => 'manual'), 'manual:ab', 5)), 'by hand');
	pg_assert_same(5, ws_flow_run_starter(ws_flow_run_starter_test_run(array('trigger' => 'manual'), 'contact:44:0', 5)), 'by hand, about a customer');
	pg_assert_same(7, ws_flow_run_starter(ws_flow_run_starter_test_run(array('trigger' => 'schedule', 'sched_run' => 5, 'by_hand' => 7), 'manual:ab')), 'Run now: who pressed, not the owner');
	pg_assert_same(2, ws_flow_run_starter(ws_flow_run_starter_test_run(array('trigger' => 'schedule', 'sched_run' => 5), 'manual:ab')), 'Run now of a run that kept no name');
	pg_assert_same(5, ws_flow_run_starter(array('started_by' => '5')), 'a run with no context');
}

// Run now writes who pressed into the run's context; a start on its own
// writes nobody, and a flow started further down carries nobody on.
function test_workspace_flow_run_starter_kept_by_run_now()
{
	$flow = array('id' => 3, 'name' => 'Digest', 'channel_id' => 0);
	$trigger = array('id' => 'start', 'kind' => 'schedule');

	pg_assert_same(7, ws_flow_anchor_context($flow, $trigger, array('run_id' => 5, 'by_hand' => true, 'by_user' => 7))['by_hand'] ?? null);
	pg_assert_false(isset(ws_flow_anchor_context($flow, $trigger, array('run_id' => 5, 'by_hand' => false, 'by_user' => 0))['by_hand']), 'on its time');
	pg_assert_false(isset(ws_flow_chain_context($flow, array('id' => 'start', 'kind' => 'manual'), array('by_hand' => 7, 'trigger' => 'schedule'), 'Digest', '')['by_hand']), 'the next flow');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
	pg_assert_contains("ws_scheduled_execute(\$scheduled['id'], true, array('by_user' => (int) \$viewer['id']))", $source, 'a converted action\'s card');
}

// The runs list, the run's panel and the API read one presenter, the
// webhooks the same answer; the right to cancel stays with the column.
function test_workspace_flow_run_starter_one_answer()
{
	$run = ws_flow_run_starter_test_run(array('trigger' => 'event', 'sched_run' => 5), 'event:12-1767225600');

	pg_assert_same(0, ws_api_flow_run_present(array('id' => 2), $run, 1)['started_by'], 'the API and the screens');
	pg_assert_same(2, ws_api_flow_run_present(array('id' => 2), $run, 1)['actor_id'], 'the owner, whose rights the boxes use');
	pg_assert_same(ws_api_flow_run_present(array('id' => 2), array('access' => 'edit') + $run, 1)['can_cancel'], true);
	pg_assert_same(0, ws_flow_run_event_run($run, 1)['started_by'], 'the webhooks');

	$hand = ws_flow_run_starter_test_run(array('trigger' => 'manual'), 'manual:ab', 5);
	pg_assert_same(5, ws_api_flow_run_present(array('id' => 5), $hand, 1)['started_by']);
	pg_assert_same(5, ws_flow_run_event_run($hand, 1)['started_by']);

	$script = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow.js');
	pg_assert_same(1, substr_count($script, "t('fl_run_by'"), 'one place names the starter');
	pg_assert_same(3, substr_count($script, 'startedBy(run)'), 'the list and the panel ask it');
	pg_assert_contains("'fl_run_alone'", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/flows.php'), 'its words are sent');
}

// The boxes named by the task they opened: a title written with values, one
// task, one pass.
function test_workspace_flow_run_titled_tasks()
{
	$box = function ($id, $title, $kind = 'task') {
		return array('id' => $id, 'kind' => $kind, 'label' => '', 'config' => array('title' => $title));
	};
	$graph = array('nodes' => array(
		$box('call', 'Call {{record_title}}'), $box('plain', 'Call them'), $box('wait', 'Mail {{node.call.task_id}}'),
		$box('each', 'Pack {{node.loop.item}}'), $box('ask', '{{record_title}}?', 'approval'),
	), 'edges' => array());
	$step = function ($node_id, $effect, $pass = 0) {
		return array('node_id' => $node_id, 'pass' => $pass, 'effect' => $effect);
	};

	pg_assert_same(array('call' => 31), ws_api_flow_run_titled_tasks(array(
		$step('start', ''), $step('call', 'task:31'), $step('plain', 'task:32'), $step('wait', ''),
		$step('each', 'task:33', 1), $step('each', 'task:34', 2), $step('ask', 'approval:7'), $step('gone', 'task:35'),
	), $graph));

	$shown = ws_api_flow_run_step_present(array('node_id' => 'call', 'status' => 'waiting', 'outcome' => '', 'effect' => 'task:31', 'attempt' => 1, 'ready_at' => 0,
		'claimed_at' => 0, 'finished_at' => 0, 'result' => ''), $graph, false, array(), array(), array('call' => 'Call Ali'));
	pg_assert_same('Call Ali', $shown['title']);
	pg_assert_same('string?', ws_api_flow_run_step_schema()['title']);

	// Only where the reader sees the task.
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/api_flows.php');
	pg_assert_contains('ws_can_see_task($viewer, $task, ', $source);
}

// A start box whose event is still to be picked is no event taken away.
function test_workspace_flow_event_not_chosen_yet()
{
	$viewer = array('id' => 2);

	pg_assert_same(lang('When something happens: not chosen yet'), ws_scheduled_rule_text($viewer, array('type' => 'event', 'event' => '')));
	pg_assert_same(lang('When something happens: not chosen yet'), ws_scheduled_rule_text($viewer, array('type' => 'event')));
	pg_assert_same(lang('When something happens that this site no longer tells'), ws_scheduled_rule_text($viewer, array('type' => 'event', 'event' => 'gone.event')), 'one taken away');
}

// The kinds a person picks from are told apart by their names.
function test_workspace_flow_review_date_kinds_have_two_names()
{
	$types = ws_assist_rd_types();

	pg_assert_same(array(lang('Review date of a page'), lang('Review date of a record')), array_column($types, 'label'));
	pg_assert_same($types['review_date']['fields'], $types['record_review_date']['fields'], 'the field is the same');
}
