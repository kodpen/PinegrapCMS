<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the flow agent and AI box rules: a run value filled into a
 * message box mentions nobody, an assistant box that may publish or read
 * MCP tools needs tier 2 for an agent to start its flow, the Pinegrap AI
 * box answers in the site's language, a paused agent's key is refused on
 * every flow route it can reach, and an answer at the Ask an agent box's
 * deadline is treated alike by the settle path and the hourly look.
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
function workspace_flow_agent_box_decisions_test_source($function)
{
	return (string) preg_replace('~^\s*(//|\*|/\*\*).*$~m', '', pg_test_function_source($function));
}

// A typed @username in a run value stays text in a message box; the box's
// own typed text keeps its mentions. Before, the value became a mention
// and the person was notified by whatever a visitor or webhook wrote.
function test_workspace_flow_agent_box_decisions_value_mentions_nobody()
{
	$people = array(array('id' => 5, 'username' => 'ali', 'reads' => true));
	$filled = ws_step_fill_nodes('Hello @ali: {{trigger.text}}', array(WS_STEP_TRIGGER => array('text' => 'ping @ali and @everyone')), 'message');
	$tagged = ws_mentions_typed($filled, array(), $people);

	pg_assert_same(0, strpos($tagged, 'Hello <@user:5>:'), 'the author\'s mention stays');
	pg_assert_same(1, substr_count($tagged, '<@user:5>'), 'the value\'s mention is text');
	pg_assert_false(ws_message_everyone(ws_step_fill_value('@everyone', 'message')), 'no @everyone from a value');

	pg_assert_same('ali@example.com', ws_step_fill_value('ali@example.com', 'message'), 'an e-mail address is untouched');
	pg_assert_same('@ali', ws_step_fill_value('@ali', 'text'), 'a plain text keeps it');
	pg_assert_same('@ali', str_replace("\u{2060}", '', ws_step_fill_value('@ali', 'message')), 'it reads the same');
}

// "May publish" or MCP reading tools make an assistant box tier 2; the
// other rules stay and the highest counts.
function test_workspace_flow_agent_box_decisions_assist_tier()
{
	pg_assert_same(WS_TIER_READ, ws_flow_assist_box_tier(array('publish' => false, 'mcp' => array())));
	pg_assert_same(WS_TIER_REVERSIBLE, ws_flow_assist_box_tier(array('publish' => true)), 'may publish');
	pg_assert_same(WS_TIER_REVERSIBLE, ws_flow_assist_box_tier(array('publish' => '1')));
	pg_assert_same(WS_TIER_REVERSIBLE, ws_flow_assist_box_tier(array('mcp' => array(3))), 'MCP reading tools');
	pg_assert_same(WS_TIER_READ, ws_flow_assist_box_tier(array('mcp' => array(0, 'x'))), 'no real server');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_flow_assist_box_tier(array('publish' => true, 'areas' => array('records' => 'apply'), 'tier3' => true)), 'the highest');
	pg_assert_same(WS_TIER_REVERSIBLE, ws_flow_assist_box_tier(array('publish' => true, 'tier3' => true, 'areas' => array('records' => 'propose'))), 'tier 3 needs a change applied');
	pg_assert_same(WS_TIER_IRREVERSIBLE, ws_flow_assist_box_tier(array('outside_texts' => true, 'areas' => array('products' => 'apply'))), 'words from outside reach visitors with nobody reading them');
	pg_assert_same(WS_TIER_READ, ws_flow_assist_box_tier(array('outside_texts' => true, 'areas' => array('products' => 'propose'))));
}

// The Pinegrap AI box answers in the site's language, not the language of
// the request that ran the flow.
function test_workspace_flow_agent_box_decisions_ai_site_language()
{
	pg_assert_same('Turkish', ws_ai_language_name_of('tr'));
	pg_assert_same('German', ws_ai_language_name_of('de-DE'));
	pg_assert_same('English', ws_ai_language_name_of('xx'));
	pg_assert_same('tr', ws_ai_site_language_code('tr', 'en', 'de'), 'the pages\' language first');
	pg_assert_same('en', ws_ai_site_language_code('', 'en', 'de'), 'then the enforced one');
	pg_assert_same('de', ws_ai_site_language_code('', '', 'de'), 'then the default');
	pg_assert_same('en', ws_ai_site_language_code('', '', ''));

	$call = workspace_flow_agent_box_decisions_test_source('ws_step_ai_call');

	pg_assert_contains('ws_ai_site_language_name()', $call);
	pg_assert_false(strpos($call, 'ws_ai_language_name()') !== false, 'not the request\'s language');
	pg_assert_false(strpos(workspace_flow_agent_box_decisions_test_source('ws_ai_site_language_name'), 'lang(') !== false, 'never the request\'s lang()');
}

// A paused or switched-off agent's key is refused on every flow route it
// can reach, before the dry run stop, with the start route's words.
function test_workspace_flow_agent_box_decisions_stopped_agent_routes()
{
	$gate = workspace_flow_agent_box_decisions_test_source('ws_api_flow_agent_stopped_gate');

	pg_assert_contains('ws_flow_start_agent_stopped(ws_api_app_id())', $gate);
	pg_assert_contains('ws_flow_agent_stopped_refusal(', $gate);
	pg_assert_contains('403', $gate);

	foreach (array('ws_api_flow_runs_start', 'ws_api_flow_runs_cancel', 'ws_api_flow_runs_mend', 'ws_api_flows_box_try',
		'ws_api_flows_trial', 'ws_api_flow_shares_set', 'ws_api_flow_shares_delete', 'ws_api_flow_runs_now') as $route) {
		$source = workspace_flow_agent_box_decisions_test_source($route);
		$at = strpos($source, 'ws_api_flow_agent_stopped_gate(');

		pg_assert_true($at !== false, $route . ' refuses a stopped agent');

		$dry = strpos($source, 'api_dry_run_stop(');

		pg_assert_true(($dry === false) || ($at < $dry), $route . ': a dry run meets the refusal');
	}
}

// An answer at the deadline is in time in both the settle path and the
// hourly look; one second past it is late in both.
function test_workspace_flow_agent_box_decisions_deadline_edge()
{
	pg_assert_false(ws_step_agent_past_deadline(1000, 1000), 'at the deadline is in time');
	pg_assert_true(ws_step_agent_past_deadline(1001, 1000));
	pg_assert_false(ws_step_agent_late(array('status' => 'answered', 'answered_at' => 1000), 1000));
	pg_assert_true(ws_step_agent_late(array('status' => 'answered', 'answered_at' => 1001), 1000));

	$recheck = workspace_flow_agent_box_decisions_test_source('ws_step_agent_recheck');

	pg_assert_contains('ws_step_agent_past_deadline($now, $deadline)', $recheck);
	pg_assert_false(strpos($recheck, '$now >= $deadline') !== false);
	pg_assert_contains('ws_step_agent_past_deadline(', workspace_flow_agent_box_decisions_test_source('ws_step_agent_late'));
}
