<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how the registry's agents show (includes/workspace/agent_shown.php)
 * that need no database: the request value read back, the line under a
 * message, the @ picker's entries, the agent's tag, its own messages, and
 * and that an agent stays out of the task drawer's list.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('SOFTWARE_DIRECTORY')) {
	define('SOFTWARE_DIRECTORY', 'pinegrap');
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

function test_workspace_agent_request_parse()
{
	pg_assert_same(array('kind' => 'app', 'id' => 4), ws_agent_request_parse('agent:4'));
	pg_assert_same(null, ws_agent_request_parse('app:4'), 'app:<n> is also a proposal\'s key; the line under a message reads the old agent shape on its own');
	pg_assert_same(array('kind' => 'model', 'id' => 12), ws_agent_request_parse('model:12'));
	pg_assert_same(null, ws_agent_request_parse('claude'));
	pg_assert_same(null, ws_agent_request_parse('mcp:3'), 'an MCP server is not a registry agent');
	pg_assert_same(null, ws_agent_request_parse('agent:0'));
	pg_assert_same(null, ws_agent_request_parse('agent:4x'));
}

function test_workspace_agent_request_label()
{
	$now = 1700000000;

	pg_assert_same('bi-hourglass-split', ws_agent_request_label('queued', '@mimar', '', 0, $now)['icon']);
	pg_assert_contains('@mimar', ws_agent_request_label('queued', '@mimar', '', 0, $now)['label']);
	pg_assert_contains(date('H:i', $now + 120), ws_agent_request_label('queued', '@mimar', '', $now + 120, $now)['label'], 'a held door says the next try');
	pg_assert_same(ws_agent_request_label('queued', '@mimar', '', 0, $now)['label'], ws_agent_request_label('queued', '@mimar', '', $now - 5, $now)['label'], 'a hold gone by is plain waiting');
	pg_assert_same('bi-robot', ws_agent_request_label('running', '@mimar', '', 0, $now)['icon']);
	pg_assert_same('bi-robot', ws_agent_request_label('sent', '@mimar', '', 0, $now)['icon']);
	pg_assert_same('bi-check2-circle', ws_agent_request_label('answered', '@mimar', '', 0, $now)['icon']);
	pg_assert_contains('timeout', ws_agent_request_label('failed', '@mimar', 'timeout', 0, $now)['label'], 'a failure carries its reason');
	pg_assert_same('bi-x-circle', ws_agent_request_label('cancelled', '@mimar', '', 0, $now)['icon']);
}

// A request closed without text keeps the eye and says so; the tick and
// "answered" only with a reply.
function test_workspace_agent_request_label_no_answer()
{
	$now = 1700000000;
	$seen = ws_agent_request_label('answered', '@mimar', '', 0, $now, false);

	pg_assert_same('bi-eye', $seen['icon']);
	pg_assert_contains('@mimar', $seen['label']);
	pg_assert_true($seen['label'] !== ws_agent_request_label('answered', '@mimar', '', 0, $now)['label'], 'not "answered"');
	pg_assert_same('bi-check2-circle', ws_agent_request_label('answered', '@mimar', '', 0, $now, true)['icon']);
	pg_assert_same('bi-robot', ws_agent_request_label('running', '@mimar', '', 0, $now, false)['icon'], 'only a closed request reads as seen');
}

function test_workspace_agent_request_replied()
{
	pg_assert_true(ws_agent_request_replied(array('reply_message_id' => 12)));
	pg_assert_true(ws_agent_request_replied(array('reply_message_id' => 0, 'note_reply' => 'Done.')), 'an answer written in a note');
	pg_assert_false(ws_agent_request_replied(array('reply_message_id' => 0, 'note_reply' => '')));
	pg_assert_false(ws_agent_request_replied(array('reply_message_id' => '0')));
	pg_assert_true(ws_agent_request_no_answer(array('status' => 'answered', 'reply_message_id' => 0)));
	pg_assert_false(ws_agent_request_no_answer(array('status' => 'answered', 'reply_message_id' => 5)));
	pg_assert_false(ws_agent_request_no_answer(array('status' => 'running', 'reply_message_id' => 0)), 'still open');
}

// The route closing a request without text leaves the eye and adds no tick.
function test_workspace_agent_answer_route_keeps_eye()
{
	$reflection = new ReflectionFunction('ws_api_agent_request_answer');
	$source = implode('', array_slice(file($reflection->getFileName()), $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1));
	$eye = strpos($source, "'👀', true");

	pg_assert_true(($eye !== false) && (strpos(substr($source, 0, $eye), 'if ($reply_id <= 0)') !== false), 'the eye stays without a reply');
	pg_assert_true(strpos($source, "'✅', true") === false, 'the tick only with a reply, where its agents are woken (ws_answer_wake())');
	pg_assert_contains('ws_agent_request_label((string) $row[\'status\'], $handle, (string) $row[\'error\'], $next_try, time(), ws_agent_request_replied($row))', (function () {
		$r = new ReflectionFunction('ws_agent_request_state');

		return implode('', array_slice(file($r->getFileName()), $r->getStartLine() - 1, $r->getEndLine() - $r->getStartLine() + 1));
	})());
}

function test_workspace_agent_picker_entries()
{
	$entries = ws_agent_picker_entries(array(
		array('handle' => 'zeta', 'name' => 'Zeta', 'app_id' => 9),
		array('handle' => 'mimar', 'name' => 'ADNAN Mimar', 'app_id' => 7),
		array('handle' => 'twin', 'name' => 'Same app', 'app_id' => 7),
		array('handle' => 'noapp', 'name' => 'No app', 'app_id' => 0),
	));

	pg_assert_same(2, count($entries), 'one entry per application, none without one');
	pg_assert_same('@mimar', $entries[0]['label'], 'sorted by handle');
	pg_assert_same('<@app:7>', $entries[0]['token'], 'the tag wakes it under any rule');
	pg_assert_same('@mimar', $entries[0]['shown']);
	pg_assert_same('ADNAN Mimar', $entries[0]['meta']);
	pg_assert_same(array(), ws_agent_picker_entries(array()));
	pg_assert_false(isset($entries[0]['state']), 'no brief: the entry stays as it was');
}

// The @ menu draws an agent's role, state dot and usage mark from the
// brief of its member row (agent_card.php ws_agent_card_brief()).
function test_workspace_agent_picker_entries_brief()
{
	$briefs = array(7 => array('role' => 'Developer', 'role_key' => 'developer', 'state' => 'late', 'state_words' => 'Not seen', 'waiting' => 2, 'usage_high' => true));
	$entries = ws_agent_picker_entries(array(
		array('handle' => 'mimar', 'name' => 'ADNAN Mimar', 'app_id' => 7),
		array('handle' => 'zeta', 'name' => 'Zeta', 'app_id' => 9),
	), $briefs);

	pg_assert_same('ADNAN Mimar', $entries[0]['meta'], 'the name stays the meta');
	pg_assert_same('Developer', $entries[0]['role'], 'the role is drawn after it');
	pg_assert_same('late', $entries[0]['state']);
	pg_assert_same('Not seen', $entries[0]['state_words']);
	pg_assert_true($entries[0]['usage_high']);
	pg_assert_contains('90', $entries[0]['usage_words'], 'the mark names the limit');
	pg_assert_contains('reported', $entries[0]['usage_title'], 'the figure is the agent\'s own report');
	pg_assert_false(isset($entries[0]['waiting']), 'only what the menu draws');
	pg_assert_same('Zeta', $entries[1]['meta'], 'an agent with no brief stays as it was');
	pg_assert_false(isset($entries[1]['state']));

	$plain = ws_agent_picker_entries(array(array('handle' => 'zeta', 'name' => 'Zeta', 'app_id' => 9)), array(9 => array('role' => '', 'state' => 'idle', 'state_words' => 'Ready', 'usage_high' => false)));
	pg_assert_same('', $plain[0]['role'], 'no role: the name alone');
	pg_assert_false($plain[0]['usage_high']);
	pg_assert_false(isset($plain[0]['usage_words']), 'no mark, no words');
}

function test_workspace_agent_tag()
{
	$agents = array(7 => array('handle' => 'mimar', 'name' => 'ADNAN Mimar'));

	$tag = ws_app_tag(7, array('id' => 7, 'name' => 'Architect key'), 9, 5, array(), $agents);
	pg_assert_same('@mimar', $tag['label'], 'an agent\'s application reads as the agent');
	pg_assert_same('ADNAN Mimar', $tag['meta']);
	pg_assert_same('@mimar', ws_app_tag(7, null, 9, 5, array(), $agents)['label'], 'also once the application row is not read');
	pg_assert_same('@Claude', ws_app_tag(9, null, 9, 5, array(), array(9 => array('handle' => 'x', 'name' => '')))['label'], 'Claude\'s application stays Claude');
	pg_assert_same('@architect-key', ws_app_tag(7, array('id' => 7, 'name' => 'Architect key'), 9, 5)['label'], 'no agent: the application\'s own handle');
}

function test_workspace_message_is_own()
{
	$person = array('sender_kind' => 'user', 'sender_id' => 3);
	$app = array('sender_kind' => 'app', 'sender_id' => 7);

	pg_assert_true(ws_message_is_own($person, 3));
	pg_assert_false(ws_message_is_own($person, 4));
	pg_assert_false(ws_message_is_own($app, 7), 'a person never owns an application\'s message');
	pg_assert_true(ws_message_is_own($app, 3, 7), 'the agent\'s application its own');
	pg_assert_false(ws_message_is_own($app, 3, 8), 'another application\'s');
	pg_assert_false(ws_message_is_own($person, 3, 7), 'an agent never its owner\'s words');
}

function test_workspace_agent_takes_no_tasks()
{
	pg_assert_true(ws_assistant_takes_tasks(array('key' => 'claude')));
	pg_assert_false(ws_assistant_takes_tasks(array('key' => 'app:4', 'delegate' => false)));
	pg_assert_false(ws_assistant_takes_tasks(null));
}

function test_workspace_agent_shown_wiring()
{
	$dir = PG_FUNCTIONS_DIR . '/includes/workspace/';
	$api = (string) file_get_contents($dir . 'api_resources.php');

	pg_assert_contains('ws_api_agent_own_app()', (string) file_get_contents($dir . 'api_assistant_tools.php'));
	pg_assert_true(substr_count($api, '$as_app = ws_api_message_own_writer(') === 2, 'the edit and the delete routes let an agent\'s key at its own messages');
	pg_assert_contains('ws_agent_request_state($row)', (string) file_get_contents($dir . 'claude.php'), 'the line under a message names the agent');
	pg_assert_contains('ws_agent_assistants()', (string) file_get_contents($dir . 'delegation.php'));
	pg_assert_contains('ws_agent_picker_entries(', (string) file_get_contents($dir . 'app_handles.php'));
	pg_assert_contains('ws_agent_tags_drawn(', (string) file_get_contents($dir . 'refs.php'));
}

// A message that woke two agents carries both, in the order they were
// asked; an agent asked twice on it shows its newest request only.
function test_workspace_agent_requests_by_message()
{
	$rows = array(
		array('id' => 10, 'message_id' => 5, 'agent' => 'agent:4', 'mcp_server_id' => 0, 'status' => 'answered'),
		array('id' => 11, 'message_id' => 5, 'agent' => 'agent:9', 'mcp_server_id' => 0, 'status' => 'queued'),
		array('id' => 12, 'message_id' => 6, 'agent' => 'claude', 'mcp_server_id' => 0, 'status' => 'running'),
		array('id' => 14, 'message_id' => 5, 'agent' => 'agent:4', 'mcp_server_id' => 0, 'status' => 'queued'),
		array('id' => 13, 'message_id' => 7, 'agent' => 'mcp', 'mcp_server_id' => 2, 'status' => 'answered'),
		array('id' => 15, 'message_id' => 7, 'agent' => 'mcp', 'mcp_server_id' => 3, 'status' => 'queued'),
	);

	$map = ws_agent_requests_by_message($rows);

	pg_assert_same(array(14, 11), array_map(function ($row) { return (int) $row['id']; }, $map[5]), 'both agents, the first asked first, each its newest');
	pg_assert_same(array(12), array_map(function ($row) { return (int) $row['id']; }, $map[6]), 'one agent, one line as before');
	pg_assert_same(array(13, 15), array_map(function ($row) { return (int) $row['id']; }, $map[7]), 'two MCP servers are two agents');
	pg_assert_same(array(), ws_agent_requests_by_message(array()));

	$shuffled = array_reverse($rows);
	pg_assert_same($map, ws_agent_requests_by_message($shuffled), 'the rows\' order does not matter');
}

// A registry agent's request written before agent:<id> carries app:<id>; the
// line under its message reads it as the agent's, while the parser keeps
// app:<n> out (a proposal's key, edit_hold.php's knock and name).
function test_workspace_agent_request_line_value()
{
	pg_assert_same('agent:4', ws_agent_request_line_value('app:4'));
	pg_assert_same('agent:4', ws_agent_request_line_value('agent:4'));
	pg_assert_same('model:12', ws_agent_request_line_value('model:12'));
	pg_assert_same('claude', ws_agent_request_line_value('claude'));
	pg_assert_same('app:0', ws_agent_request_line_value('app:0'));
	pg_assert_same('app:4x', ws_agent_request_line_value('app:4x'));
	pg_assert_same(null, ws_agent_request_parse('app:4'), 'the parser is unchanged');
}

// Only Claude's own request reads in Claude's words.
function test_workspace_request_is_claudes()
{
	pg_assert_true(ws_claude_request_is_claudes('claude'));
	pg_assert_true(ws_claude_request_is_claudes(''), 'a row from before the column');

	foreach (array('app:4', 'app:0', 'agent:4', 'model:12', 'oauth:3', 'designer') as $value) {
		pg_assert_false(ws_claude_request_is_claudes($value), $value);
	}
}

// A failed request whose value is not claude never reads "Claude could not
// do it". app:0 and oauth:3 name no registry agent, so no table is read.
function test_workspace_failed_request_of_another_agent_is_not_claudes()
{
	$viewer = array('id' => 1, 'role' => 0);

	foreach (array('app:0', 'oauth:3') as $value) {
		$state = ws_claude_request_state_own($viewer, array('id' => 7, 'agent' => $value, 'status' => 'failed', 'error' => 'timeout', 'session_url' => ''));

		pg_assert_same(lang(array('string' => '{var:1} could not do it', 'vars' => lang('The agent'))) . ': timeout', $state['label'], $value);
		pg_assert_true(strpos($state['label'], lang('Claude could not do it')) === false, $value);
		pg_assert_true($state['agent'] !== 'claude', $value);
	}
}

// An app agent's request written before agent:<id> (app:<id>) and a newer
// one on the same message are one agent's: one line, the newest request.
function test_workspace_agent_requests_by_message_older_shape()
{
	$rows = array(
		array('id' => 20, 'message_id' => 8, 'agent' => 'app:4', 'mcp_server_id' => 0, 'status' => 'failed'),
		array('id' => 21, 'message_id' => 8, 'agent' => 'agent:9', 'mcp_server_id' => 0, 'status' => 'answered'),
		array('id' => 22, 'message_id' => 8, 'agent' => 'agent:4', 'mcp_server_id' => 0, 'status' => 'queued'),
	);

	$map = ws_agent_requests_by_message($rows);

	pg_assert_same(array(22, 21), array_map(function ($row) { return (int) $row['id']; }, $map[8]), 'app:4 and agent:4 are one agent, kept at its first spot');
}

// The tag of an application two agents work through reads as the agent its
// key resolves to: the app agent, the first in id order; a model agent on
// the same application only when no app agent is on it.
function test_workspace_agent_tags_of_shared_application()
{
	$rows = array(
		array('id' => 9, 'kind' => 'model', 'app_id' => 7, 'handle' => 'asistan', 'name' => 'Asistan'),
		array('id' => 5, 'kind' => 'app', 'app_id' => 7, 'handle' => 'zed', 'name' => 'Zed'),
		array('id' => 3, 'kind' => 'app', 'app_id' => 7, 'handle' => 'yan', 'name' => 'Yan'),
		array('id' => 2, 'kind' => 'model', 'app_id' => 8, 'handle' => 'beta', 'name' => 'Beta'),
		array('id' => 1, 'kind' => 'model', 'app_id' => 8, 'handle' => 'gamma', 'name' => ''),
	);

	$tags = ws_agent_tags_of($rows);

	pg_assert_same(array('handle' => 'yan', 'name' => 'Yan', 'face' => ws_agent_face($rows[2])), $tags[7], 'the app agent whose key it is, not the first handle');
	pg_assert_same(array('handle' => 'gamma', 'name' => '', 'face' => ws_agent_face($rows[4])), $tags[8], 'two model agents: the first in id order');
	pg_assert_same(array(), ws_agent_tags_of(array()));
}

// The Activity list reads an open app:<id> request of an app agent as the
// agent's, as the line under its message does; a row on no message keeps
// its value (a proposal's key).
function test_workspace_agent_request_state_value()
{
	pg_assert_same('agent:4', ws_agent_request_state_value(array('agent' => 'app:4', 'message_id' => 31)));
	pg_assert_same('app:4', ws_agent_request_state_value(array('agent' => 'app:4', 'message_id' => 0)), 'a proposal is no agent\'s request');
	pg_assert_same('agent:4', ws_agent_request_state_value(array('agent' => 'agent:4', 'message_id' => 0)));
	pg_assert_same('model:2', ws_agent_request_state_value(array('agent' => 'model:2')));
	pg_assert_contains('ws_agent_request_state_value($row)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/agent_shown.php'), 'the state reads the agent through it');
}
