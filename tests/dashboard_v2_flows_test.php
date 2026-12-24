<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the new dashboard's Flows card
 * (includes/dashboard/v2/cards/flows.php): box states, the path of the run
 * going on now and the last runs' rows with their buttons.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_DASHBOARD_V2')) {
	define('PG_DASHBOARD_V2', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/flows.php');

function test_dashboard_v2_flow_node_states()
{
	pg_assert_same('todo', pg_dashboard_v2_flow_node_state(null), 'not reached');
	pg_assert_same('done', pg_dashboard_v2_flow_node_state('done'), 'done');
	pg_assert_same('done', pg_dashboard_v2_flow_node_state('skipped'), 'a skipped box is behind the run');
	pg_assert_same('failed', pg_dashboard_v2_flow_node_state('failed'), 'failed');
	pg_assert_same('waiting', pg_dashboard_v2_flow_node_state('ready'), 'ready waits');
	pg_assert_same('waiting', pg_dashboard_v2_flow_node_state('waiting'), 'waiting');
}

function test_dashboard_v2_flow_path_follows_the_arrow_taken()
{
	$graph = array(
		'nodes' => array(
			array('id' => 's', 'label' => 'Form arrived', 'kind' => 'form'),
			array('id' => 'c', 'label' => '', 'kind' => 'condition'),
			array('id' => 'x', 'label' => 'Other way', 'kind' => 'post'),
			array('id' => 'a', 'label' => 'Approval', 'kind' => 'approval'),
			array('id' => 't', 'label' => 'Open task', 'kind' => 'task'),
		),
		'edges' => array(
			array('from' => 's', 'to' => 'c'),
			array('from' => 'c', 'to' => 'x'),
			array('from' => 'c', 'to' => 'a'),
			array('from' => 'a', 'to' => 't'),
			array('from' => 't', 'to' => 's'),
		),
	);

	$path = pg_dashboard_v2_flow_path($graph, 's', array('s' => 'done', 'c' => 'done', 'a' => 'waiting'));

	pg_assert_same(array('s', 'c', 'a', 't'), array_column($path, 'id'), 'the taken arrow, a loop stops');
	pg_assert_same(array('done', 'done', 'waiting', 'todo'), array_column($path, 'state'), 'states');
	pg_assert_same('Condition', $path[1]['name'], 'a box without a label shows its kind');
	pg_assert_same('Form arrived', $path[0]['name'], 'a label stays');

	pg_assert_same(array('s', 'c', 'x'), array_column(pg_dashboard_v2_flow_path($graph, 's', array('s' => 'done')), 'id'), 'not reached: the first arrow drawn');
	pg_assert_same(array(), pg_dashboard_v2_flow_path($graph, 'missing', array()), 'no start box');
}

function test_dashboard_v2_flow_path_window_keeps_the_box_before()
{
	$nodes = array();
	$edges = array();
	$steps = array();
	for ($i = 1; $i <= 8; $i++) {
		$nodes[] = array('id' => 'n' . $i, 'label' => 'Box ' . $i, 'kind' => 'post');
		if ($i > 1) {
			$edges[] = array('from' => 'n' . ($i - 1), 'to' => 'n' . $i);
		}
		if ($i <= 5) {
			$steps['n' . $i] = ($i === 5) ? 'running' : 'done';
		}
	}

	$path = pg_dashboard_v2_flow_path(array('nodes' => $nodes, 'edges' => $edges), 'n1', $steps, 5);

	pg_assert_same(array('n4', 'n5', 'n6', 'n7', 'n8'), array_column($path, 'id'), 'five boxes from the one before the current');
}

function test_dashboard_v2_flow_run_rows_offer_one_button()
{
	$run = array('id' => 7, 'flow_id' => 3, 'status' => 'failed');

	$row = pg_dashboard_v2_flow_run_row($run, 'Stock alert', 0, array('node_id' => 'm1', 'name' => 'Linear'), true, '1 hour ago');
	pg_assert_same('bad', $row['tone'], 'failed is bad');
	pg_assert_same('Failed at Linear', $row['note'], 'where it failed');
	pg_assert_same(array('kind' => 'retry', 'label' => 'Try again', 'run_id' => 7, 'node_id' => 'm1'), $row['action'], 'the owner tries again');
	pg_assert_same('workspace_flows.php?flow=3&run=7', $row['url'], 'opens the run');

	pg_assert_same(null, pg_dashboard_v2_flow_run_row($run, 'Stock alert', 0, array('node_id' => 'm1', 'name' => 'Linear'), false, '')['action'], 'only the owner may try again');

	$waiting = pg_dashboard_v2_flow_run_row(array('id' => 8, 'flow_id' => 3, 'status' => 'waiting'), 'Newsletter', 12, array(), false, '');
	pg_assert_same(array('kind' => 'approve', 'label' => 'Approve', 'approval_id' => 12), $waiting['action'], 'an approval asked of the person');
	pg_assert_same('warn', $waiting['tone'], 'waiting on the person');

	pg_assert_same(null, pg_dashboard_v2_flow_run_row(array('id' => 9, 'flow_id' => 3, 'status' => 'waiting'), 'X', 0, array(), true, '')['action'], 'waiting on someone else');
	pg_assert_same('good', pg_dashboard_v2_flow_run_row(array('id' => 10, 'flow_id' => 3, 'status' => 'done'), 'X', 0, array(), true, '')['tone'], 'done');
}

function test_dashboard_v2_flow_approve_sends_a_decision_the_workspace_accepts()
{
	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_dash_cards_work.js');
	$check = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/approvals.php');

	pg_assert_true(preg_match('/request\.decision\s*=\s*"([a-z]+)"/', $script, $sent) === 1, 'the Approve button names its decision');
	pg_assert_true(preg_match("/function ws_approval_decide_check\\(.*?in_array\\(\\\$decision, array\\(([^)]*)\\)/s", $check, $accepted) === 1, 'the Workspace lists the decisions it takes');
	pg_assert_true(strpos($accepted[1], "'" . $sent[1] . "'") !== false, 'the dashboard sends "' . $sent[1] . '", which ws_approval_decide_check() accepts');
}

// "Today N runs, M failed" counts only the runs the person may open, as the
// card's rows do: a member who reaches none of a flow's runs sees no figure
// they cannot open.
function test_dashboard_v2_flow_today_counts_reached_runs()
{
	$runs = array(
		array('id' => 1, 'status' => 'done', 'reach' => true),
		array('id' => 2, 'status' => 'failed', 'reach' => false),
		array('id' => 3, 'status' => 'failed', 'reach' => true),
		array('id' => 4, 'status' => 'running', 'reach' => true),
	);
	$reach = function ($run) {
		return $run['reach'];
	};

	pg_assert_same(array('runs' => 3, 'failed' => 1), pg_dashboard_v2_flow_today($runs, $reach), 'the run out of reach is not counted');
	pg_assert_same(array('runs' => 0, 'failed' => 0), pg_dashboard_v2_flow_today(array(), $reach), 'no runs today');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/flows.php');
	pg_assert_same(0, preg_match('/SELECT COUNT\(\*\) AS runs/', $source), 'the figure is not counted over every run of the flows');
}

function test_dashboard_v2_flow_old_runs_still_ask()
{
	$card = pg_test_function_source('pg_dashboard_v2_card_flows');

	pg_assert_contains("status IN ('running', 'waiting') ORDER BY id DESC LIMIT 40", $card, 'the run going on now is looked for among the open ones');
	pg_assert_contains('pg_dashboard_v2_flow_approvals((int) $rights[\'id\'], $asked_ids)', $card, 'approvals from the runs that ask the person');

	$asked = pg_test_function_source('pg_dashboard_v2_flow_asked_runs');
	pg_assert_contains("p.decision = 'pending'", $asked, 'found from their own open requests');
	pg_assert_same(array(), pg_dashboard_v2_flow_asked_runs(3, array()), 'no flow, no read');
}
