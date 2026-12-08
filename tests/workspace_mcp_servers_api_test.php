<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults found in other services' MCP servers in the external
 * API (includes/workspace/api_mcp.php) and the checks it shares with the
 * settings card (includes/workspace/mcp.php): a tool asked to wait for
 * approval where no call can wait, and a server added with OAuth whose
 * sign-in could not be set up.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mcp.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_mcp.php');

// A tool as the client keeps it.
function workspace_mcp_servers_api_test_tool($name, $annotations = array())
{
	return pg_mcp_client_tool_normalise(array('name' => $name, 'description' => 'About ' . $name, 'annotations' => $annotations), '{"type":"object","properties":{}}');
}

// A server row with these tools and rules.
function workspace_mcp_servers_api_test_server($tools, $rules, $auth_kind = 'none')
{
	return array(
		'id'         => 1,
		'alias'      => 'docs',
		'status'     => 'active',
		'auth_kind'  => $auth_kind,
		'tools'      => json_encode(array_values($tools)),
		'tool_rules' => json_encode((object) $rules),
	);
}

// POST /workspace/mcp-servers/{id}/tools with rule approve on a tool the
// server says nothing about, on a server without OAuth, turned it on as
// auto_declared: declared to read only and run with no approval at all,
// the opposite of what was asked. Nobody can approve a call there, so the
// tool is refused.
function test_workspace_mcp_servers_api_approve_never_runs_unasked()
{
	$tools = array(
		workspace_mcp_servers_api_test_tool('reads', array('readOnlyHint' => true)),
		workspace_mcp_servers_api_test_tool('unsaid'),
	);
	$shared = workspace_mcp_servers_api_test_server($tools, array());

	$check = ws_mcp_tools_check($shared, array('unsaid' => 'approve'), false, array());
	pg_assert_same(array(), $check['rules'], 'approve asked where nobody can approve turns nothing on');
	pg_assert_same(array('unsaid'), $check['refused']);

	$on = ws_mcp_tools_check($shared, array('unsaid' => '1', 'reads' => '1'), false, array());
	pg_assert_same(array('unsaid' => 'auto_declared', 'reads' => 'auto'), $on['rules'], 'on still declares the unsaid tool');
	pg_assert_same(array(), $on['refused']);

	$oauth = workspace_mcp_servers_api_test_server($tools, array(), 'oauth');
	$asks = ws_mcp_tools_check($oauth, array('unsaid' => 'approve'), false, array());
	pg_assert_same(array('unsaid' => 'approve'), $asks['rules'], 'on a server people sign in to it asks first');
}

// POST /workspace/mcp-servers with auth oauth answered 201 with read null
// whatever ws_mcp_oauth_setup() met (no encryption key, a service that does
// not register the site): the caller was never told the sign-in could not
// be set up, and the Connect button then failed. read now carries it.
function test_workspace_mcp_servers_api_oauth_setup_failure_is_told()
{
	$failed = ws_api_mcp_oauth_read(array('ok' => false, 'error' => 'No key.'));
	pg_assert_same(array('ok' => false, 'error' => 'No key.', 'count' => 0, 'turned_on' => 0), $failed);

	pg_assert_same(null, ws_api_mcp_oauth_read(array('ok' => true, 'error' => '')), 'a sign-in set up reads no tools yet');
	pg_assert_same(null, ws_api_mcp_oauth_read(null));

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/api_mcp.php');
	pg_assert_true(strpos($source, '$read = ws_api_mcp_oauth_read(ws_mcp_oauth_setup(') !== false, 'the create route keeps what the sign-in setup met');
}
