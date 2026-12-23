<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Claude's halves of the talk tools
 * (includes/workspace/api_claude_talk.php): the document and work routes,
 * a work row as Pinegrap AI's tool calls leave it, a report's link button
 * only for a report the asker may open, the brief's line and the register.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_claude_talk.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_parity.php');

function claude_talk_tools_test_route($id)
{
	foreach (ws_claude_api_routes() as $route) {
		if ($route['id'] === $id) {
			return $route;
		}
	}

	return null;
}

// Both routes: written, dry-run, off MCP, open to the asker's own session,
// their schema registered.
function test_claude_talk_tools_routes()
{
	$paths = array(
		'workspace.claude.requests.document' => array('/workspace/claude/requests/{id}/document', 'ws_api_claude_document', 'WorkspaceClaudeDocument'),
		'workspace.claude.requests.work'     => array('/workspace/claude/requests/{id}/work', 'ws_api_claude_work', 'WorkspaceClaudeWork'),
		'workspace.claude.requests.feedback' => array('/workspace/claude/requests/{id}/feedback', 'ws_api_claude_feedback', 'WorkspaceClaudeFeedback'),
	);
	$schemas = ws_openapi_objects();

	foreach ($paths as $id => $want) {
		$route = claude_talk_tools_test_route($id);

		pg_assert_true(is_array($route), $id . ' is a route');
		pg_assert_same($want[0], $route['path']);
		pg_assert_same('POST', $route['method']);
		pg_assert_same('workspace:write', $route['scope']);
		pg_assert_same($want[1], $route['handler']);
		pg_assert_true(function_exists($route['handler']), $id . ': its handler exists');
		pg_assert_true(!empty($route['dry_run']), $id . ' takes dry_run');
		pg_assert_false($route['mcp'], $id . ' is no MCP tool');
		pg_assert_contains($id, ws_api_claude_session_routes(), $id . ' answers the asker\'s session too');
		pg_assert_true(isset($schemas[$want[2]]), $want[2] . ' is a schema');
	}
}

// The document route keeps the limits of write_document.
function test_claude_talk_tools_document_limits()
{
	$route = claude_talk_tools_test_route('workspace.claude.requests.document');
	$params = array();

	foreach ($route['params'] as $param) {
		$params[$param['name']] = $param;
	}

	pg_assert_same(WS_TALK_DOCUMENT_MAX, $params['text']['max_length']);
	pg_assert_same(WS_TALK_DOCUMENT_TITLE_MAX, $params['title']['max_length']);
	pg_assert_true(!empty($params['text']['required']));
	pg_assert_same(WS_CLAUDE_TALK_WORK_STEPS, claude_talk_tools_test_route('workspace.claude.requests.work')['params'][1]['max_items']);
}

// Each kind is a tool whose row the list draws, with its own words.
function test_claude_talk_tools_kinds_read_as_pinegrap_ai()
{
	$names = ws_ai_tool_names();

	foreach (ws_claude_talk_work_kinds() as $kind => $tool) {
		pg_assert_contains($tool, $names, $kind);
		pg_assert_true(ws_talk_work_label($tool) !== lang('Used a tool'), $kind . ' has words of its own');
	}
}

// A step as the work list keeps it; an unknown kind is none.
function test_claude_talk_tools_work_line()
{
	$line = ws_claude_talk_work_line(array('kind' => 'read'), array(), 100);

	pg_assert_same(array('tool' => 'read_record', 'ok' => true, 'report' => '', 'at' => 100), $line);
	pg_assert_same(false, ws_claude_talk_work_line(array('kind' => 'search', 'ok' => false), array(), 100)['ok']);
	pg_assert_same(null, ws_claude_talk_work_line(array('kind' => 'delete'), array(), 100));
	pg_assert_same(null, ws_claude_talk_work_line(array(), array(), 100));
}

// A report keeps its key only when read and open to the asker, so the
// button opens only a screen read for them.
function test_claude_talk_tools_report_button()
{
	$sales = ws_claude_talk_work_line(array('kind' => 'report', 'report' => 'sales'), array('sales'), 1);

	pg_assert_same('read_report', $sales['tool']);
	pg_assert_same('sales', $sales['report']);
	pg_assert_same('', ws_claude_talk_work_line(array('kind' => 'report', 'report' => 'sales'), array('visitors'), 1)['report'], 'not open to the asker');
	pg_assert_same('', ws_claude_talk_work_line(array('kind' => 'report', 'report' => 'sales', 'ok' => false), array('sales'), 1)['report'], 'refused');

	$page = ws_claude_talk_work_line(array('kind' => 'report', 'report' => 'page', 'page_id' => 7, 'from' => '2026-12-01', 'to' => '2026-12-20'), array('page'), 1);

	pg_assert_same(7, $page['page']);
	pg_assert_same('2026-12-01', $page['from']);

	// The same buttons code draws them.
	$buttons = ws_talk_link_buttons(array($sales, $page), array(), array(), ws_talk_report_screens(), 'https://site.test/pg/');

	pg_assert_same('https://site.test/pg/view_order_report.php', $buttons[0]['url']);
	pg_assert_contains('clicks_page=7', $buttons[1]['url']);
}

// The brief names both routes with the request's id.
function test_claude_talk_tools_told()
{
	$told = ws_claude_talk_tools_told(42);

	pg_assert_contains('POST /workspace/claude/requests/42/document', $told);
	pg_assert_contains('POST /workspace/claude/requests/42/work', $told);
	pg_assert_contains('ws_claude_talk_tools_told(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_told.php'));
	pg_assert_contains('/workspace/claude/requests/{id}/document', ws_claude_routine_text('https://site.test/api/v1', ''));
}

// The register holds the talk's routes in one family with read_card and
// write_document.
function test_claude_talk_tools_register()
{
	$families = ws_ai_parity();

	foreach (array('workspace.claude.requests.talk', 'workspace.claude.requests.talk.card', 'workspace.claude.requests.document', 'workspace.claude.requests.work') as $id) {
		pg_assert_same('talk', ws_ai_parity_family_of($id, $families), $id);
	}

	pg_assert_contains('read_card', $families['talk']['tools']);
	pg_assert_contains('write_document', $families['talk']['tools']);
	pg_assert_same('done', ws_ai_parity_state($families['talk']));
}
