<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the push door's guide an application agent reads with its own
 * key (GET /workspace/agent-door, agent_door_guide.php): the text's parts in
 * order and its figures read from the code that knocks, the route for the
 * agent's own key only, no address path or secret in the answer, the
 * instructions' wait sentences, the form's Push line and the drawer's box.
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

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

function workspace_agent_door_guide_test_base()
{
	return 'https://shop.example/pinegrap/integration.php';
}

// An agent row as ws_agents holds it, with an address path, a sealed secret
// and a key that must never reach the answer.
function workspace_agent_door_guide_test_agent($door_kind, $door_url = '')
{
	return array(
		'id'                 => 7,
		'kind'               => 'app',
		'handle'             => 'mimar',
		'name'               => 'Site architect',
		'app_id'             => 13,
		'door_kind'          => $door_kind,
		'door_url'           => $door_url,
		'door_secret_sealed' => 'SEALEDSECRET:iv0123',
		'door_last_knock'    => 1765000000,
		'door_failures'      => 2,
		'door_error'         => 'The push door answered HTTP 503.',
		'api_key'            => 'pk_live_KEY123456',
		'api_secret'         => 'sk_live_SECRET987',
	);
}

function workspace_agent_door_guide_test_text()
{
	return ws_agent_door_guide_text(workspace_agent_door_guide_test_base());
}

// The parts in the plan's order: the two doors, what an address can be, the
// knock, the receiver, the listener, the secret, the person's steps, the
// check and what goes wrong.
function test_workspace_agent_door_guide_text_parts_in_order()
{
	$text = workspace_agent_door_guide_test_text();
	$parts = array('The two doors', 'What the address can be', 'The knock', 'The receiver', 'The listener', 'The secret', 'What the person does', 'The check', 'What goes wrong');
	$at = -1;

	foreach ($parts as $part) {
		$pos = strpos($text, $part);
		pg_assert_true($pos !== false, 'the part: ' . $part);
		pg_assert_true($pos > $at, 'in order: ' . $part);
		$at = (int) $pos;
	}

	pg_assert_contains('A knock starts nothing by itself', $text, 'what stands at the address wakes the agent');
	pg_assert_contains('routine', $text, 'a routine\'s fire address');
	pg_assert_contains('computer', $text, 'a receiver on the agent\'s computer');
	pg_assert_contains('GET /workspace/agent-requests', $text, 'the list');
	pg_assert_contains('stays in the list', $text, 'the request stays queued');
	pg_assert_true(preg_match('/[^\x09\x0A\x0D\x20-\x7E]/', str_replace(array('…', '—', '·'), '', $text)) === 0, 'plain English text');
}

// The knock exactly: method, body fields, headers and the signature formula.
function test_workspace_agent_door_guide_text_knock()
{
	$text = workspace_agent_door_guide_test_text();

	pg_assert_contains('POST', $text, 'the method');
	pg_assert_contains('"event":"workspace.agent_request"', $text, 'the body\'s event');

	foreach (array('"site"', '"agent"', '"request_id"', 'X-Pinegrap-Timestamp', 'X-Pinegrap-Signature', 'Authorization: Bearer', 'sha256=') as $needle) {
		pg_assert_contains($needle, $text, 'the knock names ' . $needle);
	}

	pg_assert_contains('hmac_sha256(secret, timestamp + "." + body)', $text, 'the signature\'s formula');
	pg_assert_contains('2xx', $text, 'a 2xx is heard');
}

// The figures come from the code that knocks and the receiver's limits,
// never typed twice.
function test_workspace_agent_door_guide_text_figures()
{
	$text = workspace_agent_door_guide_test_text();

	pg_assert_contains(WS_AGENT_KNOCK_TIMEOUT . ' seconds', $text, 'the timeout');
	pg_assert_contains((ws_model_hold_seconds(1) / 60) . ' minute', $text, 'the first hold');
	pg_assert_contains((WS_MODEL_HOLD_MAX / 60) . ' minutes', $text, 'the longest hold');
	pg_assert_contains((string) WS_AGENT_DOOR_RECEIVER_BODY_MAX, $text, 'the body limit');
	pg_assert_contains((string) WS_AGENT_DOOR_RECEIVER_SKEW, $text, 'the timestamp window');
	pg_assert_same(10, WS_AGENT_KNOCK_TIMEOUT, 'the knock waits ten seconds');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/agent_queue.php');
	pg_assert_contains("'timeout'         => WS_AGENT_KNOCK_TIMEOUT", $source, 'the knock uses the same figure');
}

// The receiver's checks in order and its answers, in one PHP reference that
// prints nothing.
function test_workspace_agent_door_guide_receiver()
{
	$php = ws_agent_door_guide_receiver();
	$order = array('http_response_code(405)', 'http_response_code(503)', 'http_response_code(403)', 'http_response_code(204)');
	$at = -1;

	foreach ($order as $answer) {
		$pos = strpos($php, $answer);
		pg_assert_true($pos !== false, 'answers ' . $answer);
		pg_assert_true($pos > $at, 'in order: ' . $answer);
		$at = (int) $pos;
	}

	pg_assert_contains('hash_equals(', $php, 'a constant-time comparison');
	pg_assert_contains('FILE_APPEND', $php, 'adds a line to the file');
	pg_assert_contains((string) WS_AGENT_DOOR_RECEIVER_BODY_MAX, $php, 'the body limit');
	pg_assert_contains((string) WS_AGENT_DOOR_RECEIVER_SKEW, $php, 'the timestamp window');
	pg_assert_true(preg_match('/\b(echo|print|var_dump|print_r)\b/', $php) === 0, 'prints nothing');
	pg_assert_contains($php, workspace_agent_door_guide_test_text(), 'the reference is in the text');

	$lint = sys_get_temp_dir() . '/agent_door_receiver_' . getmypid() . '.php';
	file_put_contents($lint, $php);
	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($lint) . ' 2>&1', $out, $code);
	@unlink($lint);
	pg_assert_same(0, $code, 'the reference parses: ' . implode(' ', $out));
}

// The listener reads the list once at its start, then sleeps on the file's
// size; the secret is made into a file and never printed.
function test_workspace_agent_door_guide_listener_and_secret()
{
	$text = workspace_agent_door_guide_test_text();
	$listener = ws_agent_door_guide_listener(workspace_agent_door_guide_test_base());

	pg_assert_contains('/workspace/agent-requests', $listener, 'reads the list at its start');
	pg_assert_contains('wc -c', $listener, 'sleeps on the file\'s size');
	pg_assert_true(strpos($listener, 'agent-requests') < strpos($listener, 'sleep'), 'the list before the sleep');
	pg_assert_contains($listener, $text, 'the listener is in the text');
	pg_assert_contains('One listener at a time', $text, 'one at a time');
	pg_assert_contains('random_bytes(32)', $text, '32 random bytes');
	pg_assert_contains('Never print the secret', $text, 'never printed');
	pg_assert_contains('"Push token"', $text, 'the person copies it into the form');
	pg_assert_contains('"Push address"', $text, 'the address field');
	pg_assert_contains('"Knock now"', $text, 'the check\'s last step');
}

// The answer: the door's state, the address's host only, never its path, the
// secret or the key.
function test_workspace_agent_door_guide_present()
{
	$agent = workspace_agent_door_guide_test_agent('push', 'https://hooks.example/private/door-path.php?t=abc');
	$present = ws_agent_door_guide_present($agent, workspace_agent_door_guide_test_base());

	// How a request for a routine's door stands is the handler's to add.
	pg_assert_same(array_diff(array_keys(ws_api_agent_door_schema()), array('asked')), array_keys($present), 'the schema fields');
	pg_assert_same('webhook', $present['door'], 'the door');
	pg_assert_same('hooks.example', $present['address_host'], 'the host');
	pg_assert_same(1765000000, $present['last_knock'], 'the last knock');
	pg_assert_same(2, $present['failures'], 'the failures');
	pg_assert_same('The push door answered HTTP 503.', $present['error'], 'the error');

	$json = json_encode($present);

	foreach (array('door-path', 'private', 't=abc', 'SEALEDSECRET', 'pk_live_KEY123456', 'sk_live_SECRET987') as $hidden) {
		pg_assert_true(strpos($json, $hidden) === false, 'never in the answer: ' . $hidden);
	}

	$poll = ws_agent_door_guide_present(workspace_agent_door_guide_test_agent('poll', 'https://hooks.example/old'), workspace_agent_door_guide_test_base());
	pg_assert_same('poll', $poll['door'], 'a poll door');
	pg_assert_same('', $poll['address_host'], 'a poll door shows no host');
	pg_assert_same('', $poll['error'], 'a poll door shows no push error');
}

// The route: the agent's own key only, read scope, a tool for that key.
function test_workspace_agent_door_guide_route()
{
	$routes = ws_agent_door_api_routes();

	pg_assert_same(2, count($routes), 'the guide and setting the door');
	pg_assert_same('workspace.agent_door.get', $routes[0]['id'], 'id');
	pg_assert_same('GET', $routes[0]['method'], 'method');
	pg_assert_same('/workspace/agent-door', $routes[0]['path'], 'path');
	pg_assert_same('workspace:read', $routes[0]['scope'], 'scope');
	pg_assert_same('agent', $routes[0]['mcp'], 'an MCP tool for the agent\'s own key only');
	pg_assert_same('WorkspaceAgentDoor', $routes[0]['returns'], 'the schema');
	pg_assert_true(in_array('workspace.agent_door.get', array_column(ws_api_routes(), 'id'), true), 'merged into the routes');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/api_agent_door.php');
	$start = strpos($source, 'function ws_api_agent_door(');
	pg_assert_contains('$agent = ws_api_agent_caller();', substr($source, $start, 200), 'any key but the agent\'s own is refused');
}

// The instructions' wait lines name the route for the poll and the webhook
// door; a routine run needs no receiver.
function test_workspace_agent_door_guide_wait_sentence()
{
	pg_assert_contains('GET /workspace/agent-door', implode("\n", ws_agent_instructions_wait_lines('poll', workspace_agent_door_guide_test_base())), 'the poll door');
	pg_assert_contains('GET /workspace/agent-door', implode("\n", ws_agent_instructions_wait_lines('webhook', workspace_agent_door_guide_test_base())), 'the webhook door');
	pg_assert_true(strpos(implode("\n", ws_agent_instructions_wait_lines('routine', workspace_agent_door_guide_test_base())), 'agent-door') === false, 'not the routine door');
}

// The form's Push choice no longer says a knock never wakes an open session.
function test_workspace_agent_door_guide_push_choice_line()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/agents_settings.php');
	$start = strpos($source, '$doors = function');
	$doors = substr($source, $start, strpos($source, '$out = \'\';', $start) - $start);

	pg_assert_contains('a receiver on the agent\\\'s own computer wakes its open session', $doors, 'the new line');
	pg_assert_true(strpos($doors, 'never wakes') === false, 'the old line is gone');
}

// The drawer's second box: the short text, the agent's own key, no credential.
function test_workspace_agent_door_guide_box()
{
	$text = ws_agent_door_push_text('https://example.test/pinegrap/integration.php/');

	pg_assert_contains('GET https://example.test/pinegrap/integration.php/workspace/agent-door', $text, 'the route');
	pg_assert_contains('Build what it describes', $text, 'build it');
	pg_assert_contains('address', $text, 'say the address');
	pg_assert_contains('secret\'s file', $text, 'say where the secret\'s file is');
	pg_assert_contains('never the secret', $text, 'never the secret');

	$agent = array('id' => 7, 'kind' => 'app', 'handle' => 'helper', 'name' => 'Helper', 'api_key' => 'pgk_live_key_value', 'api_secret' => 'pgs_live_secret_value', 'door_secret' => 'door-token-value');
	$box = ws_agent_door_box($agent, 'https://example.test/pinegrap/integration.php');

	pg_assert_contains('Push door text for the agent', $box, 'the label');
	pg_assert_contains('pgset-ws-agent-door-text-7', $box, 'its own field');
	pg_assert_contains('data-ws-copy-field="pgset-ws-agent-door-text-7"', $box, 'with Copy');

	foreach (array('pgk_live_key_value', 'pgs_live_secret_value', 'door-token-value') as $hidden) {
		pg_assert_true(strpos($box, $hidden) === false, 'never in the box: ' . $hidden);
	}

	pg_assert_same('', ws_agent_door_box(array('kind' => 'model') + $agent), 'a model agent gets no box');
	pg_assert_same('', ws_agent_door_box(array('kind' => 'claude') + $agent), 'Claude gets no box');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/agents_settings.php');
	pg_assert_contains('ws_agent_start_box($agent)' . "\n" . '        . ws_agent_door_box($agent)', $source, 'drawn under the start text');
}
