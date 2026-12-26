<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Pinegrap AI's read_flow_runs and list_waiting
 * (includes/workspace/runs_ai.php): named, offered and handled; the gates
 * (a person, not an alias nor a job, workspace:read, flows for the person);
 * a flow found by id or whole name with view access; each run read with its
 * own access and passed over in a channel closed to whoever answers; the
 * failed box's sentence as the run screen shows it; what waits read from the
 * channels the asker reads and open to Pinegrap AI; nothing decided,
 * answered or marked read.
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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_tools.php');

function workspace_ai_runs_tools_source($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

	return preg_match('/\nfunction ' . preg_quote($function, '/') . '\(.*?\n\}\n/s', $source, $match) ? $match[0] : '';
}

// Both tools are Pinegrap AI's, offered by ws_ai_tools() behind their gates
// and handled by ws_ai_tool_run(), which asks the gate again.
function test_workspace_ai_runs_tools_named_offered_handled()
{
	$tools = workspace_ai_runs_tools_source('includes/workspace/ai.php', 'ws_ai_tools');
	$run = workspace_ai_runs_tools_source('includes/workspace/ai.php', 'ws_ai_tool_run');

	pg_assert_same(array('read_flow_runs', 'list_waiting'), ws_runs_ai_tool_names());

	foreach (ws_runs_ai_tool_names() as $name) {
		pg_assert_true(in_array($name, ws_ai_tool_names(), true), $name . ' is named');
		pg_assert_contains("case '" . $name . "':", $run, $name . ' is handled');
	}

	pg_assert_contains('ws_runs_ai_tools($tool, ws_runs_ai_flows_offered($row, $asker), ws_runs_ai_waiting_offered($row, $asker))', $tools, 'offered behind the gates');
	pg_assert_contains('ws_runs_ai_flows_offered($row, $asker) ? ws_runs_ai_read_flow_runs(', $run, 'read_flow_runs asks its gate at the call');
	pg_assert_contains('ws_runs_ai_waiting_offered($row, $asker) ? ws_runs_ai_list_waiting(', $run, 'list_waiting asks its gate at the call');

	$maker = function ($name, $description, $properties, $required) {
		return array('name' => $name, 'properties' => array_keys($properties), 'required' => $required);
	};
	$made = ws_runs_ai_tools($maker, true, true);

	pg_assert_same('read_flow_runs', $made[0]['name']);
	pg_assert_same(array('flow', 'limit'), $made[0]['properties']);
	pg_assert_same(array('flow'), $made[0]['required']);
	pg_assert_same('list_waiting', $made[1]['name']);
	pg_assert_same(array('limit'), $made[1]['properties']);
	pg_assert_same(array(), $made[1]['required']);

	pg_assert_same(array(), ws_runs_ai_tools($maker, false, false), 'none offered without the gates');
	pg_assert_same(array('list_waiting'), array_column(ws_runs_ai_tools($maker, false, true), 'name'));
}

// Never in a flow's assistant job or to an MCP server's alias; only with
// workspace:read, the scope of the run and inbox routes; flow runs only for
// a person who uses flows.
function test_workspace_ai_runs_tools_gate()
{
	foreach (array('ws_runs_ai_flows_offered', 'ws_runs_ai_waiting_offered', 'ws_runs_ai_base_offered') as $gate) {
		pg_assert_false($gate(array('assist_job_id' => 4), array('id' => 1)), $gate . ': not in a job');
		pg_assert_false($gate(array('mcp_server_id' => 2), array('id' => 1)), $gate . ': not to an alias');
		pg_assert_false($gate(array(), null), $gate . ': not without a person');
	}

	pg_assert_true(ws_runs_ai_scope_held(array('tasks:read', 'workspace:read')));
	pg_assert_false(ws_runs_ai_scope_held(array('tasks:read')));

	$flows = workspace_ai_runs_tools_source('includes/workspace/runs_ai.php', 'ws_runs_ai_flows_offered');

	pg_assert_contains('ws_runs_ai_base_offered($row, $asker)', $flows);
	pg_assert_contains('ws_flows_ready()', $flows);
	pg_assert_contains('ws_can_schedule($asker)', $flows, 'flows for the person, as read_flow asks');

	$routes = array();

	foreach (ws_api_routes() as $route) {
		$routes[$route['id']] = $route;
	}

	foreach (array('workspace.flow_runs.list', 'workspace.inbox.list', 'workspace.approvals.list') as $id) {
		pg_assert_same('workspace:read', $routes[$id]['scope'] ?? '', $id . ' reads under workspace:read');
	}
}

// A flow is found by id or by its whole name, with view access; a binned one
// is no flow; runs are read with their own access and passed over in a
// channel closed to whoever answers.
function test_workspace_ai_runs_tools_flow_reach()
{
	pg_assert_same(12, ws_runs_ai_flow_id_of('12'));
	pg_assert_same(12, ws_runs_ai_flow_id_of('#12'));
	pg_assert_same(12, ws_runs_ai_flow_id_of(12));
	pg_assert_same(0, ws_runs_ai_flow_id_of('Order follow-up'));
	pg_assert_same(0, ws_runs_ai_flow_id_of(array(12)));

	$flow = workspace_ai_runs_tools_source('includes/workspace/runs_ai.php', 'ws_runs_ai_flow');

	pg_assert_contains("ws_flow_for(\$asker, \$id, 'view')", $flow, 'by id with view access');
	pg_assert_contains("ws_flows_list(\$asker, 'all')", $flow, 'by name among the flows the person reaches');
	pg_assert_contains("!== 'binned'", $flow, 'a binned flow is no flow');

	$read = workspace_ai_runs_tools_source('includes/workspace/runs_ai.php', 'ws_runs_ai_read_flow_runs');

	pg_assert_contains('ws_flow_runs_list($asker, $flow,', $read, 'each run with its own access, as the API lists them');
	pg_assert_contains('ws_runs_ai_run_reached($run)', $read, 'a run of a closed channel is passed over');
	pg_assert_contains('ws_flow_runs_results($asker, $rows)', $read, 'the run\'s sentence as the list shows it');

	$reached = workspace_ai_runs_tools_source('includes/workspace/runs_ai.php', 'ws_runs_ai_run_reached');

	pg_assert_contains('ws_ai_channel_allowed($channel)', $reached);
	pg_assert_contains('ws_ai_loop_channel_allowed($channel)', $reached);

	pg_assert_same(10, ws_runs_ai_limit(null, WS_RUNS_AI_MAX));
	pg_assert_same(10, ws_runs_ai_limit(0, WS_RUNS_AI_MAX));
	pg_assert_same(10, ws_runs_ai_limit(-4, WS_RUNS_AI_MAX));
	pg_assert_same(30, ws_runs_ai_limit(500, WS_RUNS_AI_MAX));
	pg_assert_same(5, ws_runs_ai_limit('5', WS_RUNS_AI_MAX));
}

// The failed box is told by its name and its sentence as the run screen
// shows it to the person: who may not change the flow gets the plain word.
function test_workspace_ai_runs_tools_failed_box()
{
	$graph = array('nodes' => array(array('id' => 'n2', 'kind' => 'ai', 'label' => 'Summarise', 'config' => array())), 'edges' => array());
	$step = array('node_id' => 'n2', 'status' => 'failed', 'outcome' => 'failed', 'result' => 'The model said: secret customer words');

	$editor = ws_runs_ai_failed_box_present($step, $graph, true);
	$reader = ws_runs_ai_failed_box_present($step, $graph, false);

	pg_assert_same('ai', $editor['kind']);
	pg_assert_same('The model said: secret customer words', $editor['sentence'], 'an editor reads the sentence');
	pg_assert_same(ws_step_result_shown('ai', 'failed', 'x', false), $reader['sentence'], 'a reader gets the plain word');
	pg_assert_false(strpos($reader['sentence'], 'secret') !== false);

	$missing = ws_runs_ai_failed_box_present(array('node_id' => 'gone', 'status' => 'failed', 'outcome' => '', 'result' => ''), $graph, true);

	pg_assert_same('gone', $missing['box'], 'a box no longer in the graph is named by its id');

	$long = ws_runs_ai_cut(str_repeat('ğ', 400));

	pg_assert_same(WS_RUNS_AI_TEXT, mb_strlen($long));
	pg_assert_same('…', mb_substr($long, -1));
	pg_assert_same('a b', ws_runs_ai_cut("a \n  b"));
}

// What waits is read from the channels the asker reads, open to Pinegrap AI
// and to the answering model assistant; never a direct message's line nor a
// box's own room.
function test_workspace_ai_runs_tools_waiting_reach()
{
	$reached = workspace_ai_runs_tools_source('includes/workspace/runs_ai.php', 'ws_runs_ai_channel_reached');

	foreach (array("!== 'direct'", 'ws_channel_is_mailbox($channel)', 'ws_ai_channel_allowed($channel)', 'ws_ai_loop_channel_allowed($channel)', 'ws_can_read_channel($asker, $channel)') as $check) {
		pg_assert_contains($check, $reached, $check);
	}

	pg_assert_false(ws_runs_ai_channel_reached(array('id' => 1), null));
	pg_assert_false(ws_runs_ai_channel_reached(array('id' => 1), array('id' => 3, 'kind' => 'direct')), 'a direct message is never read');

	$waiting = workspace_ai_runs_tools_source('includes/workspace/runs_ai.php', 'ws_runs_ai_list_waiting');

	pg_assert_contains('ws_approvals_waiting($asker,', $waiting, 'the approvals waiting for the person\'s answer');
	pg_assert_contains('ws_agent_questions_for($asker,', $waiting, 'the questions asked of the person');
	pg_assert_contains('ws_runs_ai_inbox($asker, $limit)', $waiting, 'the unread inbox lines');

	$inbox = workspace_ai_runs_tools_source('includes/workspace/runs_ai.php', 'ws_runs_ai_inbox');

	pg_assert_contains("user_id = '\" . (int) \$asker['id'] . \"' AND read_at = 0", $inbox, 'the person\'s own unread lines');
	pg_assert_contains("ws_channels.kind IN ('direct', 'assistant')", $inbox, 'a direct message\'s and a talk\'s lines left out');
	pg_assert_contains('ws_inbox_visible_rows($asker, $rows)', $inbox, 'lines the person sees');
	pg_assert_contains('ws_runs_ai_inbox_reached($asker, $row)', $inbox, 'channel and task channel gated');
	pg_assert_contains("'plan_reminder'", $inbox, 'a plan reminder without the plan\'s words');
}

// Nothing is written: no decision, no answer, no read mark, no run retried,
// skipped or cancelled.
function test_workspace_ai_runs_tools_read_only()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/runs_ai.php');
	$code = preg_replace('#/\*.*?\*/#s', '', $source);
	$code = preg_replace('#//[^\n]*#', '', $code);

	foreach (array('db(', 'INSERT ', 'UPDATE ', 'DELETE ', 'ws_approval_decide', 'ws_inbox_mark', 'ws_inbox_read', 'ws_inbox_delete', 'ws_notice_flow_read', 'ws_poll_vote', 'ws_flow_run_cancel', 'ws_flow_step_retry', 'ws_flow_step_skip', 'ws_notify(') as $write) {
		pg_assert_false(strpos($code, $write) !== false, 'no ' . $write);
	}
}

// The channel tools list names what is made in a channel; reading tools are
// not among them.
function test_workspace_ai_runs_tools_not_channel_tools()
{
	foreach (ws_runs_ai_tool_names() as $name) {
		foreach (ws_channel_tools() as $key => $tool) {
			pg_assert_false(in_array($name, $tool['assistant_tools'], true), $key . ' does not name ' . $name);
		}
	}
}

// Each list of list_waiting is read wide enough for its limit (at most 30)
// after the ones in channels closed to whoever answers are dropped.
function test_workspace_ai_runs_tools_waiting_read_wide()
{
	$waiting = workspace_ai_runs_tools_source('includes/workspace/runs_ai.php', 'ws_runs_ai_list_waiting');

	pg_assert_contains('ws_agent_questions_for($asker, WS_RUNS_AI_WAITING_MAX * 2)', $waiting, 'questions read past the largest limit');
	pg_assert_contains('ws_approvals_waiting($asker, WS_RUNS_AI_WAITING_MAX * 2)', $waiting, 'requests read past the largest limit');
	pg_assert_true(WS_RUNS_AI_WAITING_MAX * 2 > WS_RUNS_AI_WAITING_MAX);
}
