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
