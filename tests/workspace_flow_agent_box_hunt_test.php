<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults a hunt of the flows part of the agents' risk tiers
 * (includes/workspace/flow_agent_box.php) found: the tier of a "Complete
 * with an assistant" box that applies changes and of a summary mailed to
 * addresses, a paused agent's key starting a run unchecked, and an answer
 * that came after the Ask an agent box's deadline.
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

// A function's source without its comment lines.
function workspace_flow_agent_box_hunt_test_source($function)
{
	return (string) preg_replace('~^\s*(//|\*|/\*\*).*$~m', '', pg_test_function_source($function));
}

// An assistant box that writes changes with nobody deciding (an area at
// Applies, or "When the time ends" set to Apply) is a record change, tier 3
// with "Changes that cannot be undone" on; one that only proposes stays 1.
// Before, every assistant box read 1, so an agent allowed tier 1 started a
// flow whose assistant applied changes, deletions too.
function test_workspace_flow_agent_box_hunt_assist_tier()
{
	$box = function ($config) {
		return array('kind' => 'assist', 'config' => $config);
	};

	pg_assert_same(WS_TIER_READ, ws_flow_box_tier($box(array())), 'the default proposes');
	pg_assert_same(WS_TIER_READ, ws_flow_box_tier($box(array('areas' => array('records' => 'propose', 'page_text' => 'read')))));
	pg_assert_same(WS_TIER_READ, ws_flow_box_tier($box(array('tier3' => true, 'areas' => array('records' => 'propose')))), 'proposals a person decides');
	pg_assert_same(WS_TIER_REVERSIBLE, ws_flow_box_tier($box(array('areas' => array('records' => 'apply')))), 'applies at once');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_flow_box_tier($box(array('areas' => array('records' => 'apply'), 'tier3' => true))), 'deletions too');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_flow_box_tier($box(array('areas' => array('records' => 'apply'), 'tier3' => '1'))));
	pg_assert_same(WS_TIER_REVERSIBLE, ws_flow_box_tier($box(array('areas' => array('records' => 'propose'), 'on_close' => 'apply'))), 'applied when the time ends');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_flow_box_tier($box(array('areas' => array('records' => 'propose'), 'on_close' => 'apply', 'tier3' => true))));
	pg_assert_same(WS_TIER_READ, ws_flow_box_tier($box(array('areas' => array('records' => 'read'), 'on_close' => 'apply'))), 'nothing proposed, nothing applied');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_flow_graph_tier(array('nodes' => array(array('kind' => 'manual'), $box(array('areas' => array('records' => 'apply'), 'tier3' => true))))));
}

// A summary of counts mailed to addresses is an e-mail: tier 3. Before, the
// box read 1 whatever it sent to.
function test_workspace_flow_agent_box_hunt_report_tier()
{
	pg_assert_same(WS_TIER_READ, ws_flow_box_tier(array('kind' => 'report', 'config' => array('channel_id' => 4, 'to' => ''))), 'a channel post');
	pg_assert_same(WS_TIER_READ, ws_flow_box_tier(array('kind' => 'report', 'config' => array('channel_id' => 4, 'to' => '  '))));
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_flow_box_tier(array('kind' => 'report', 'config' => array('channel_id' => 4, 'to' => 'boss@example.com'))), 'an e-mail');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_flow_box_tier(array('kind' => 'report', 'config' => array('to' => array('a@example.com')))));
}

// A paused or switched-off application agent's key is no assistant any more
// (ws_assistants() lists active agents), so the start route took it as any
// application's key and started a flow of any tier. Now it is refused.
function test_workspace_flow_agent_box_hunt_stopped_agent()
{
	pg_assert_contains('@bot', ws_flow_agent_stopped_refusal('bot'));
	pg_assert_contains('› Assistants and agents, so', ws_flow_agent_stopped_refusal('bot'));

	$start = workspace_flow_agent_box_hunt_test_source('ws_api_flow_runs_start');

	pg_assert_contains('ws_api_flow_agent_stopped_gate()', $start);
	pg_assert_true(strpos($start, 'ws_api_flow_agent_stopped_gate(') < strpos($start, 'api_dry_run_stop('), 'a dry run meets the refusal');

	$stopped = workspace_flow_agent_box_hunt_test_source('ws_flow_start_agent_stopped');

	pg_assert_contains("kind = 'app'", $stopped);
	pg_assert_contains("status <> 'active'", $stopped);
	pg_assert_contains('api_current_device()', $stopped, 'a person\'s own session is no agent');
}

// An answer that came after the box's deadline is not taken: the box leaves
// on failed as at its deadline, whether the answer or the hourly look comes
// first.
function test_workspace_flow_agent_box_hunt_late_answer()
{
	pg_assert_true(ws_step_agent_late(array('status' => 'answered', 'answered_at' => 1001), 1000));
	pg_assert_false(ws_step_agent_late(array('status' => 'answered', 'answered_at' => 1000), 1000), 'at the deadline is in time');
	pg_assert_false(ws_step_agent_late(array('status' => 'answered', 'answered_at' => 0), 1000), 'no time kept: taken');
	pg_assert_false(ws_step_agent_late(array('status' => 'running', 'answered_at' => 0), 1000));
	pg_assert_true(ws_step_agent_late(array('status' => 'failed', 'answered_at' => 2000), 1000), 'a late failure reads as no answer');

	$settle = workspace_flow_agent_box_hunt_test_source('ws_step_agent_settle');

	pg_assert_contains('ws_step_agent_late($request,', $settle);
	pg_assert_true(strpos($settle, 'ws_step_agent_late(') < strpos($settle, 'ws_step_agent_settlement('), 'checked before the answer is taken');
}
