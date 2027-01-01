<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the one list of the channel's tools (channel_tools.php): its
 * routes and assistant tools exist, each tool is given to Claude, the
 * channel agents and the assistants or says why not, Claude's routine
 * instructions are read from it, and Claude's own writes are held to the
 * request it works on.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/claude.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/channel_tools.php');

// Every route a tool names is declared, and its guide is one of them.
function test_ws_channel_tool_list_routes_exist()
{
	$routes = array();

	foreach (ws_api_routes() as $route) {
		$routes[$route['id']] = $route;
	}

	foreach (ws_channel_tools() as $key => $tool) {
		pg_assert_true(!empty($tool['routes']), $key . ' names its routes');

		$paths = array();

		foreach ($tool['routes'] as $id) {
			pg_assert_true(isset($routes[$id]), $key . ': route ' . $id . ' is declared');

			if (isset($routes[$id])) {
				$paths[] = $routes[$id]['method'] . ' ' . $routes[$id]['path'];
			}
		}

		if ($tool['guide'] !== '') {
			pg_assert_true(in_array($tool['guide'], $paths, true), $key . ': its guide is one of its routes');
		}
	}
}

// A tool given to one of Claude, the channel agents and the assistants and
// left out for another says why; a reason is never given beside the tool.
function test_ws_channel_tool_list_given_or_said_why()
{
	$names = ws_ai_tool_names();

	foreach (ws_channel_tools() as $key => $tool) {
		$given = array(
			'claude'     => $tool['claude'] !== '',
			'agents'     => $tool['agents'] !== '',
			'assistants' => !empty($tool['assistant_tools']),
		);

		foreach ($given as $who => $has) {
			$why = trim((string) ($tool['not_for'][$who] ?? ''));

			pg_assert_true($has !== ($why !== ''), $key . ' for ' . $who . ': given, or left out with the reason');
		}

		foreach ($tool['assistant_tools'] as $name) {
			pg_assert_true(in_array($name, $names, true), $key . ': ' . $name . ' is a tool of ws_ai_tool_names()');
		}

		pg_assert_true(trim((string) $tool['name']) !== '', $key . ' has a name');
	}
}

// Claude's routine instructions carry every line the list gives Claude and
// name each such tool in the "write only through" rule.
function test_ws_channel_tool_list_in_claude_text()
{
	$text = ws_claude_routine_text('https://example.test/api', '');
	$flat = preg_replace('/\s+/', ' ', $text);

	foreach (ws_channel_tools_claude() as $key => $tool) {
		pg_assert_contains($tool['claude'], $text, 'Claude is given ' . $key);
		pg_assert_contains(preg_replace('/\s+/', ' ', $tool['name']), $flat, 'the rules name ' . $key);
	}

	pg_assert_contains('Write only through claim, answer and fail above and through what you make yourself under the message of the request you work on - ' . ws_channel_tools_claude_names(), $flat, 'the write rule names what Claude makes');
	pg_assert_contains('GET /workspace/canvas/guide', $text, 'Claude reads the drawing guide');
	pg_assert_contains('POST /workspace/channels/{channel.id}/canvases', $text, 'draws');
	pg_assert_contains('GET /workspace/messages/{id}/canvas', $text, 'reads');
	pg_assert_contains('"operations"', $text, 'and edits');
	pg_assert_contains('POST /workspace/channels/{channel.id}/pages', $text, 'makes a live page');
	pg_assert_contains('GET /workspace/messages/{id}/page', $text, 'reads it');
	pg_assert_contains('PATCH /workspace/messages/{id}/page', $text, 'and edits it');
	pg_assert_contains('POST /workspace/channels/{channel.id}/polls', $text, 'asks an agent question');
	pg_assert_same('a canvas, a live page, an agent question and a voice message', ws_channel_tools_claude_names());

	// The lines live in the list, not written again in Claude's text.
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/claude.php');
	pg_assert_true(strpos($source, 'POST /workspace/messages/voice') === false, 'the voice rule comes from the list');
	pg_assert_true(strpos($source, '/canvases') === false, 'the canvas rule comes from the list');
	pg_assert_true(strpos($source, '/workspace/channels/{channel.id}/pages') === false, 'the live page rule comes from the list');
	pg_assert_true(strpos($source, '/polls') === false, 'the agent question rule comes from the list');
}

// The agents' instructions carry every line the list gives them, in their
// "What you make in a channel" part, and the lines live only in the list.
function test_ws_channel_tool_list_in_agents_text()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_instructions.php');

	$agent = array('id' => 5, 'handle' => 'mimar', 'name' => 'Site architect', 'role' => '', 'door_kind' => 'poll', 'door_url' => '');
	$text = ws_agent_instructions_text($agent, array(), 'https://example.test/api');
	$make = implode("\n", ws_agent_instructions_make_lines());

	foreach (ws_channel_tools() as $key => $tool) {
		if ($tool['agents'] === '') {
			continue;
		}

		pg_assert_contains($tool['agents'], $make, 'the agents are given ' . $key);
		pg_assert_contains($tool['agents'], $text, 'their text carries ' . $key);
	}

	pg_assert_contains('What you make in a channel:', $text, 'the part is in the text');
	pg_assert_contains('GET /workspace/canvas/guide', $make, 'an agent reads the drawing guide');
	pg_assert_contains('POST /workspace/channels/{channel.id}/canvases', $make, 'draws');
	pg_assert_contains('POST /workspace/channels/{channel.id}/pages', $make, 'makes a live page');
	pg_assert_contains('POST /workspace/channels/{channel.id}/polls', $make, 'asks an agent question');
	pg_assert_contains('POST /workspace/messages/voice', $make, 'posts a voice message');
	pg_assert_contains('the request\'s channel only', $make, 'in the request\'s channel only');
	pg_assert_contains('message.id', $make, 'under the message that asked');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/agent_instructions.php');
	pg_assert_contains('ws_channel_tools_agents_lines()', $source, 'the agents\' text reads the list');
	pg_assert_true(strpos($source, '/canvases') === false, 'the canvas rule comes from the list');
	pg_assert_true(strpos($source, '/polls') === false, 'the agent question rule comes from the list');
	pg_assert_true(strpos($source, 'messages/voice') === false, 'the voice rule comes from the list');
}

// Every tool of the list is given to the channel agents.
function test_ws_channel_tool_list_agents_given_all()
{
	foreach (ws_channel_tools() as $key => $tool) {
		pg_assert_true($tool['agents'] !== '', 'the agents are given ' . $key);
	}
}

// Claude writes only where it holds a request, under that request's message.
function test_ws_claude_write_hold_rule()
{
	pg_assert_same('no_request', ws_claude_write_hold_rule(array(), 12));
	pg_assert_same('no_request', ws_claude_write_hold_rule(array(), null), 'an edit needs a request too');
	pg_assert_same('no_request', ws_claude_write_hold_rule(array(0), 0), 'a request asked by no message (the daily summary) holds nothing');
	pg_assert_same('', ws_claude_write_hold_rule(array(12), 12));
	pg_assert_same('', ws_claude_write_hold_rule(array('7', 12), 7), 'any request held there');
	pg_assert_same('', ws_claude_write_hold_rule(array(12), null), 'an edit in the channel');
	pg_assert_same('parent', ws_claude_write_hold_rule(array(12), 13));
	pg_assert_same('parent', ws_claude_write_hold_rule(array(12), 0), 'under the message, not loose in the channel');
}

// The canvas, live page, poll and voice routes hold Claude to its request.
function test_ws_claude_write_hold_is_wired()
{
	$body = function ($path, $name) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);
		$from = strpos($source, 'function ' . $name . '(');

		pg_assert_true($from !== false, $name . ' is there');

		return substr($source, $from, strpos($source, "\n}\n", $from) - $from);
	};

	pg_assert_contains('ws_api_claude_write_hold($channel)', $body('includes/workspace/api_canvas.php', 'ws_api_canvas_agent'), 'every canvas route of Claude needs a request in the channel');

	$create = $body('includes/workspace/api_canvas.php', 'ws_api_canvases_create');
	$hold = strpos($create, 'ws_api_claude_write_hold($channel, $parent_id)');
	pg_assert_true(($hold !== false) && ($hold < strpos($create, 'api_dry_run_stop(')), 'a canvas answers the request\'s message, checked in a dry run too');

	$voice = $body('includes/workspace/api_resources.php', 'ws_api_messages_voice');
	$hold = strpos($voice, "ws_api_claude_write_hold(\$channel, \$options['parent_id'], 'reply_to')");
	pg_assert_true(($hold !== false) && ($hold < strpos($voice, 'api_dry_run_stop(')), 'a voice message answers the request\'s message, checked in a dry run too');

	$page = $body('includes/workspace/api_page.php', 'ws_api_pages_create');
	$hold = strpos($page, 'ws_api_claude_write_hold($channel, $parent_id)');
	pg_assert_true(($hold !== false) && ($hold < strpos($page, 'api_dry_run_stop(')), 'a live page answers the request\'s message, checked in a dry run too');
	pg_assert_contains('ws_api_canvas_changer($viewer, $channel, $message, true)', $body('includes/workspace/api_page.php', 'ws_api_page_new_version'), 'a page edit is held as a canvas edit');
	pg_assert_contains('ws_api_canvas_maker($channel', $body('includes/workspace/api_canvas.php', 'ws_api_canvas_changer'), 'through the maker');
	pg_assert_contains('return ws_api_canvas_agent($channel', $body('includes/workspace/api_canvas.php', 'ws_api_canvas_maker'), 'to the agent\'s own check, which holds Claude');

	$poll = $body('includes/workspace/api_resources.php', 'ws_api_polls_create');
	$hold = strpos($poll, 'ws_api_claude_write_hold($channel)');
	pg_assert_true(($hold !== false) && ($hold < strpos($poll, 'api_dry_run_stop(')), 'an agent question is asked only in a request\'s channel, checked in a dry run too');

	foreach (array('ws_api_polls_withdraw', 'ws_api_polls_again') as $name) {
		$route = $body('includes/workspace/api_resources.php', $name);
		$hold = strpos($route, "ws_api_claude_write_hold(ws_channel(\$poll['channel_id']))");
		pg_assert_true(($hold !== false) && ($hold < strpos($route, 'api_dry_run_stop(')), $name . ' holds Claude to a request\'s channel');
	}

	$guard = $body('includes/workspace/api_claude.php', 'ws_api_claude_write_hold');
	pg_assert_contains('if (!ws_api_is_claude())', $guard, 'only Claude\'s own key is held');
	pg_assert_contains("status = 'running'", $body('includes/workspace/api_claude.php', 'ws_claude_running_message_ids'), 'a claimed request');
	pg_assert_contains('claimed_device_id = 0', $body('includes/workspace/api_claude.php', 'ws_claude_running_message_ids'), 'not one an asker\'s own session holds');
}

function test_ws_channel_tool_list_card_line()
{
	$keys = array();

	foreach (glob(PG_FUNCTIONS_DIR . '/includes/local/tr/*.json') as $shard) {
		$keys += (array) json_decode((string) pg_test_read_source($shard), true);
	}

	$line = ws_channel_tools_card_line();

	foreach (ws_channel_tools_claude() as $key => $tool) {
		pg_assert_true(isset($tool['label']) && $tool['label'] !== '', $key . ' has a label');
		pg_assert_true(array_key_exists($tool['label'], $keys), $key . '\'s label is a key of the language file');
		pg_assert_contains(mb_strtolower(lang($tool['label']), 'UTF-8'), $line, $key . ' is named on the card line');
	}

	pg_assert_true(mb_strlen($line) <= 110, 'one short line: ' . $line);
	pg_assert_contains(h($line), ws_claude_drawer_html(settings_claude_row_test_values_for_tools()), 'Claude\'s drawer draws the line');
}

/** The smallest set of values Claude's drawer is drawn from. */
function settings_claude_row_test_values_for_tools()
{
	return array(
		'form'     => 'pg-settings-form',
		'admin'    => true,
		'config'   => array('enabled' => true, 'app_id' => 4, 'routine_url' => '', 'token_set' => false),
		'missing'  => array(),
		'apps'     => array(array('id' => 4, 'name' => 'Claude', 'status' => 'active')),
		'app'      => array('name' => 'Claude', 'api_key' => 'pk_1', 'api_secret_hint' => 'a1b2', 'kind' => 'server', 'scopes' => array('workspace:read')),
		'scopes'   => array('workspace:read'),
		'notices'  => array(),
		'last'     => '',
		'fresh'    => false,
	);
}

// The agent a canvas or live page is made by is read from the rows that
// reach the channel: in a discussion with no row of its own, the row of the
// channel it is about (ws_agent_reach_rows()), as the request was made.
function test_ws_channel_tools_agent_of_reach_rows()
{
	$rows = array(
		array('id' => 4, 'kind' => 'model', 'app_id' => 0, 'handle' => 'gpt'),
		array('id' => 7, 'kind' => 'app', 'app_id' => 31, 'handle' => 'helper', 'reach_from' => 12),
	);

	pg_assert_same(array('id' => 7, 'kind' => 'app', 'handle' => 'helper'), ws_channel_tools_agent_of($rows, 31), 'an agent reached through the channel the discussion is about');
	pg_assert_same(null, ws_channel_tools_agent_of($rows, 32), 'another application');
	pg_assert_same(null, ws_channel_tools_agent_of($rows, 0), 'no application');
	pg_assert_same(null, ws_channel_tools_agent_of(array(), 31), 'no row reaches the channel');

	foreach (array('api_canvas.php' => array('ws_api_canvas_agent', 'ws_api_reaching_agent($channel)'), 'api_caller.php' => array('ws_api_reaching_agent', 'ws_channel_tools_agent_of(ws_agent_reach_rows($channel)')) as $file => $case) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/' . $file);
		$from = strpos($source, 'function ' . $case[0] . '(');
		pg_assert_contains($case[1], substr($source, $from, strpos($source, "\n}\n", $from) - $from), 'the canvas and live page routes read the reaching rows');
	}
}

// Pinegrap AI's mail tools read what Claude and the channel agents read over
// the mail routes, under the same scope; they make nothing in a channel, so
// the list of what is made there does not name them.
function test_ws_channel_tool_list_mail_reads()
{
	$routes = array();

	foreach (ws_api_routes() as $route) {
		$routes[$route['id']] = $route;
	}

	foreach (array('workspace.mail_conversations.list', 'workspace.mail_conversations.get') as $id) {
		pg_assert_true(isset($routes[$id]), $id . ' is declared');
		pg_assert_same('workspace:read', $routes[$id]['scope'] ?? '', $id . ' reads under workspace:read');
		pg_assert_true(($routes[$id]['mcp'] ?? true) !== false, $id . ' is an MCP tool');
	}

	foreach (array('list_mail', 'read_mail_conversation') as $name) {
		pg_assert_true(in_array($name, ws_ai_tool_names(), true), $name . ' is a tool of Pinegrap AI');

		foreach (ws_channel_tools() as $key => $tool) {
			pg_assert_false(in_array($name, $tool['assistant_tools'], true), $key . ' does not name ' . $name);
		}
	}
}

// Pinegrap AI's report tool reads the report routes Claude and the channel
// agents read over the API; it makes nothing in a channel, so the list of
// what is made there does not name it.
function test_ws_channel_tool_list_report_reads()
{
	pg_assert_true(in_array('read_report', ws_ai_tool_names(), true), 'read_report is a tool of Pinegrap AI');

	foreach (ws_channel_tools() as $key => $tool) {
		pg_assert_false(in_array('read_report', $tool['assistant_tools'], true), $key . ' does not name read_report');
	}
}
