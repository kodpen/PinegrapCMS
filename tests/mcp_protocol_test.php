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
