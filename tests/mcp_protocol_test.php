<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the MCP server's transport rules that need no database
 * (includes/mcp/protocol.php): the cross-origin headers, the Origin check and
 * how a request body is read as one JSON-RPC message.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_MCP_ENTRY')) {
	define('PG_MCP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/manners.php');
require_once(PG_FUNCTIONS_DIR . '/includes/mcp/protocol.php');

// A browser-based client reads the rate limit, Retry-After and the request id
// like any other API caller: the MCP list of exposed headers names them too.
function test_mcp_cors_exposes_the_api_headers()
{
	$headers = pg_mcp_cors_headers();
	$exposed = array_map('trim', explode(',', $headers['Access-Control-Expose-Headers']));

	foreach (array('WWW-Authenticate', 'Mcp-Session-Id', 'Retry-After', 'X-RateLimit-Remaining', 'X-RateLimit-Reset', 'X-Request-Id') as $name) {
		pg_assert_true(in_array($name, $exposed, true), $name . ' is exposed');
	}

	pg_assert_same('*', $headers['Access-Control-Allow-Origin']);
}

// Any well-formed origin is let through, whatever its scheme: a client run as
// a browser extension or a desktop app sends its own (RFC 6454).
function test_mcp_origin_of_any_scheme()
{
	pg_assert_true(pg_mcp_origin_is_valid('chrome-extension://abcdefghijklmnopabcdefghijklmnop'), 'a Chrome extension');
	pg_assert_true(pg_mcp_origin_is_valid('moz-extension://0b4c5f7e-1d2a-4f3b-9c8d-7e6f5a4b3c2d'), 'a Firefox extension');
	pg_assert_true(pg_mcp_origin_is_valid('vscode-webview://1a2b3c'), 'an editor view');
	pg_assert_true(pg_mcp_origin_is_valid('https://[::1]:8443'), 'an IPv6 host');
	pg_assert_false(pg_mcp_origin_is_valid('javascript:alert(1)'), 'no host');
	pg_assert_false(pg_mcp_origin_is_valid('chrome-extension://abc/path'), 'a path');
	pg_assert_false(pg_mcp_origin_is_valid('1http://a.com'), 'a scheme starts with a letter');
	pg_assert_false(pg_mcp_origin_is_valid(''), 'empty');
}

// JSON that is not one request object is an invalid request, not a parse
// error, and a batch is told by the body being a JSON array, never by a key.
function test_mcp_read_message_tells_parse_errors_from_batches()
{
	foreach (array('', '{"jsonrpc":', 'not json') as $raw) {
		pg_assert_same(-32700, pg_mcp_read_message($raw)['error']['code'], var_export($raw, true) . ' is no JSON');
	}

	foreach (array('5', '"tools/list"', 'true', 'null') as $raw) {
		$read = pg_mcp_read_message($raw);
		pg_assert_same(-32600, $read['error']['code'], $raw . ' is JSON but no request object');
		pg_assert_same(null, $read['error']['id']);
	}

	foreach (array('[]', '[null]', ' [{"jsonrpc":"2.0","id":1,"method":"ping"}]') as $raw) {
		$read = pg_mcp_read_message($raw);
		pg_assert_same(-32600, $read['error']['code'], $raw);
		pg_assert_true(strpos($read['error']['message'], 'Batches') === 0, $raw . ' is a batch');
	}

	$read = pg_mcp_read_message('{"0":"x","jsonrpc":"2.0","id":3,"method":"ping"}');
	pg_assert_false(isset($read['error']), 'an object with a key "0" is no batch');
	pg_assert_same('ping', $read['method']);
	pg_assert_same(3, $read['id']);
}

function test_mcp_read_message()
{
	$read = pg_mcp_read_message('{"jsonrpc":"2.0","id":"a","method":"tools/call","params":{"name":"x"}}');
	pg_assert_same(array('id' => 'a', 'has_id' => true, 'method' => 'tools/call', 'params' => array('name' => 'x')), $read);

	$read = pg_mcp_read_message('{"jsonrpc":"2.0","method":"notifications/initialized"}');
	pg_assert_same(array('id' => null, 'has_id' => false, 'method' => 'notifications/initialized', 'params' => array()), $read, 'a notification');

	pg_assert_same(array('accepted' => true), pg_mcp_read_message('{"jsonrpc":"2.0","id":4,"result":{}}'), 'a response is accepted');
	pg_assert_same(array('accepted' => true), pg_mcp_read_message('{"jsonrpc":"2.0","id":4,"error":{"code":1,"message":"x"}}'), 'so is an error response');

	pg_assert_same(array('id' => 2, 'code' => -32600, 'message' => 'Invalid request: jsonrpc must be "2.0".'), pg_mcp_read_message('{"jsonrpc":"1.0","id":2,"method":"ping"}')['error']);
	pg_assert_same(array('id' => 2, 'code' => -32600, 'message' => 'Invalid request: no method.'), pg_mcp_read_message('{"jsonrpc":"2.0","id":2}')['error']);
	pg_assert_same(null, pg_mcp_read_message('{"jsonrpc":"2.0","id":1.5,"method":"ping"}')['error']['id'], 'an id that is no string or integer');
}

// An MCP request id is a string or an integer, never null: an answer under a
// null id cannot be told from the answer to a message that could not be read.
function test_mcp_read_message_refuses_a_null_request_id()
{
	pg_assert_same(array('id' => null, 'code' => -32600, 'message' => 'Invalid request: the id must be a string or a number.'), pg_mcp_read_message('{"jsonrpc":"2.0","id":null,"method":"tools/list"}')['error']);
	pg_assert_same(array('accepted' => true), pg_mcp_read_message('{"jsonrpc":"2.0","id":null,"error":{"code":-32700,"message":"Parse error"}}'), 'an error response under null is still accepted');
	pg_assert_same(0, pg_mcp_read_message('{"jsonrpc":"2.0","id":0,"method":"ping"}')['id'], 'the id 0 is a request');
}
