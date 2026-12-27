<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the questions Claude asks a person in their own talk before a
 * job (POST /workspace/claude/requests/{id}/questions and its MCP tool):
 * the round is Pinegrap AI's, by the same functions; one Send wakes Claude
 * once; only Claude's own application asks, and only for the request it has
 * claimed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/agent_guide.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/missing_permission.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/protocol.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// What a case leaves, run over rows in memory.
function claude_job_questions_test_run($case)
{
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/assistant_job_questions_run.php') . ' ' . escapeshellarg($case) . ' 2>&1');
	$marker = strrpos($output, '@@RESULT@@');
	$result = ($marker === false) ? null : json_decode(substr($output, $marker + 10), true);
	pg_assert_true(is_array($result), $case . ' answers: ' . substr($output, 0, 800));

	return (array) $result;
}

function claude_job_questions_test_route()
{
	foreach (ws_api_routes() as $route) {
		if ($route['id'] === 'workspace.claude.requests.questions') {
			return $route;
		}
	}

	return array();
}

function test_claude_questions_are_answered_in_one_call_and_wake_claude_once()
{
	$run = claude_job_questions_test_run('claude_round');

	pg_assert_same(array('', 11, 0, true), array_slice($run['prepared'], 0, 3) + array(3 => empty($run['prepared'][3]['asked_round'])), 'read before it is asked: nothing is written');
	pg_assert_same(array('', ''), array($run['refused'], $run['code']));
	pg_assert_same('answered', $run['asker']['status'], 'the asking request ends with its questions');
	pg_assert_same(array(11, 11, 11), $run['apps'], 'written by Claude\'s application');
	pg_assert_same(array((int) $run['asker']['message_id']), $run['reacted']);
	pg_assert_same(array(0, 0), $run['woken_before'], 'asking wakes nobody');

	pg_assert_same(false, $run['other_person']['ok'], 'another person');
	pg_assert_same(true, $run['sent']['ok']);
	pg_assert_same(1, count($run['woken']));
	pg_assert_same(array('claude', 'queued'), array($run['woken'][0]['agent'], $run['woken'][0]['status']));
	pg_assert_same(array('First', 'First', ''), array_column($run['woken'][0]['round']['answers'], 'answer'), 'every question, the one passed over empty');
	pg_assert_same(false, $run['again']['ok'], 'a second Send of the round');
	pg_assert_same(array(1, 1), $run['woken_after'], 'one request, one run started');
	pg_assert_same(array(), $run['system']);
}

function test_claude_questions_go_once_a_job()
{
	$run = claude_job_questions_test_run('claude_round');

	pg_assert_same(array('asked', 'asked'), array($run['second_dry'], $run['second_code']));
	pg_assert_contains('already asked once', $run['second']);
	pg_assert_same(3, $run['polls_after'], 'no question is written');
}

function test_claude_questions_are_asked_in_the_own_talk_with_claude_alone()
{
	foreach (claude_job_questions_test_run('claude_where') as $where => $did) {
		if ($where === 'talk') {
			pg_assert_same(array('', 2, 'answered'), array($did['code'], $did['polls'], $did['status']));
			continue;
		}

		pg_assert_same(array('not_offered', 0, 'running'), array($did['code'], $did['polls'], $did['status']), $where);
	}
}

function test_claude_questions_come_before_the_job()
{
	foreach (claude_job_questions_test_run('claude_begun') as $made => $did) {
		pg_assert_same($did['expected'], $did['code'], $made);
		pg_assert_same(($did['expected'] === '') ? 2 : 0, $did['polls'], $made);
	}
}

function test_claude_questions_refusals_have_their_codes()
{
	$run = claude_job_questions_test_run('claude_refused');

	pg_assert_same('invalid', $run['invalid']);
	pg_assert_same(array('closed', 0), array($run['closed'], $run['closed_open']), 'stopped while they were written: taken back');
	pg_assert_same(array('', 'waiting'), array($run['first'], $run['waiting']));
	pg_assert_same(array(false, 2, true), array($run['off'], $run['off_open'], $run['on']), 'a Send that cannot wake Claude writes nothing');
}

// The route is Claude's application's own: the scope to write, no person's
// connection, and only the request it has claimed.
function test_claude_questions_route()
{
	$route = claude_job_questions_test_route();
	pg_assert_same(array('POST', 'workspace:write', 'claude', true), array($route['method'] ?? '', $route['scope'] ?? '', $route['mcp'] ?? null, $route['dry_run'] ?? null));
	pg_assert_true(!in_array('workspace.claude.requests.questions', ws_api_claude_session_routes(), true), 'no connection asks in Claude\'s name');

	$source = pg_test_function_source('ws_api_claude_questions');
	$places = array();

	foreach (array("ws_api_claude_guard('workspace.claude.requests.questions')", 'ws_api_claude_talk_request(', "'not_claimed'", 'ws_edit_hold_answer_guard(', 'ws_talk_questions_prepare(', 'api_dry_run_stop(', 'ws_talk_questions_ask(') as $step) {
		$places[] = strpos($source, $step);
		pg_assert_true(end($places) !== false, $step);
	}

	$sorted = $places;
	sort($sorted);
	pg_assert_same($sorted, $places, 'every refusal comes before the write');
}

// The question about the screen is asked by the same route: alone, before
// anything is written, and a second one of the conversation has its code.
function test_claude_questions_route_asks_for_the_screen()
{
	$params = array_column(claude_job_questions_test_route()['params'] ?? array(), null, 'name');
	pg_assert_same(array('bool', false), array($params['screen']['type'] ?? '', $params['screen']['required'] ?? null));
	pg_assert_same(false, $params['questions']['required'] ?? null, 'the screen is asked without questions');

	$source = pg_test_function_source('ws_api_claude_questions');
	$both = strpos($source, "if (!empty(\$params['screen']) && !empty(\$params['questions'])) {");
	pg_assert_true(($both !== false) && ($both < strpos($source, 'ws_talk_questions_prepare(')), 'both together are refused first');
	pg_assert_same(1, preg_match("/case 'screen_asked':\s+api_fail\(409, 'already_asked'/", pg_test_function_source('ws_api_claude_questions_fail')));
}

// The tool: in the list of Claude's own key holding the scope, in no other.
function test_claude_questions_tool_is_claudes_alone()
{
	$schema = ws_api_routes();
	$name = 'workspace_claude_requests_questions';
	$write = array('workspace:read', 'workspace:write');

	pg_assert_true(isset(pg_mcp_routes_for($schema, $write, 'claude')[$name]), 'Claude');
	pg_assert_true(!isset(pg_mcp_routes_for($schema, array('workspace:read'), 'claude')[$name]), 'Claude without the scope');
	pg_assert_true(!isset(pg_mcp_routes_for($schema, $write)[$name]), 'any other caller');
	pg_assert_true(!isset(pg_mcp_routes_for($schema, $write, true)[$name]), 'an application agent');
	pg_assert_true(!isset(pg_mcp_routes_for($schema, $write, 'claude')['workspace_agent_requests_list']), 'Claude gets no agent\'s tool');

	$map = api_missing_map($schema, array('workspace:read'), array('kind' => 'app', 'off' => array(), 'groups' => array()));
	pg_assert_true(!isset($map['workspace.claude.requests.questions']), 'nobody is told of a tool they could never have');
}

// The caller's kind: an agent's own key first, then Claude's.
function test_claude_questions_caller_kind()
{
	pg_assert_same(true, pg_mcp_caller_kind_of(true, false));
	pg_assert_same('claude', pg_mcp_caller_kind_of(false, true));
	pg_assert_same('both', pg_mcp_caller_kind_of(true, true));
	pg_assert_same(false, pg_mcp_caller_kind_of(false, false));

	$all = pg_mcp_routes_for(ws_api_routes(), array('workspace:read', 'workspace:write'), 'both');
	pg_assert_true(isset($all['workspace_claude_requests_questions'], $all['workspace_agent_requests_list']), 'an application that is both has both');
}
