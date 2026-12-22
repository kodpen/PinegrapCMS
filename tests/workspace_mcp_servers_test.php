<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults found in the site's MCP servers under an alias
 * (includes/workspace/mcp.php): the MCP servers card with a server that
 * answers on its own, the conversation a read of the tools leaves on the
 * server's row, and the credential kept when a server's address changes.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mcp.php');

// The source of one function of mcp.php.
function workspace_mcp_servers_test_function($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/mcp.php');
	$start = strpos($source, 'function ' . $name . '(');
	$end = ($start === false) ? false : strpos($source, "\nfunction ", $start + 1);

	return ($start === false) ? '' : (($end === false) ? substr($source, $start) : substr($source, $start, $end - $start));
}

// The card keeps, by server id, whether each row asks for something
// ($asks, for the five rows of the pane). A server that answers on its own
// once overwrote that list with a true or false: in PHP 8 the next row's
// $asks[$id] stopped Site Settings with "Cannot use a scalar value as an
// array", or the rows before it fell out of the pane.
function test_workspace_mcp_servers_card_keeps_the_rows_that_ask()
{
	$card = workspace_mcp_servers_test_function('ws_mcp_settings_card');

	pg_assert_true($card !== '', 'ws_mcp_settings_card is found');

	preg_match_all('/\$asks\s*=(?!=)[^;]*;/', $card, $found);

	pg_assert_same(array('$asks = array();'), $found[0], 'the list is set once, empty; only its rows are written after');
	pg_assert_contains('$asks[$id] = ', $card, 'each row says whether it asks');
}

// An administrator who asks for the tools with their own account opens a
// conversation of their own. The row once kept its version with no session:
// the next call with the site's account skipped the handshake and went out
// without a session, which a server that keeps sessions refuses, and every
// such call failed until the tools were read again with the site's account.
function test_workspace_mcp_servers_read_with_own_account_keeps_the_sites_conversation()
{
	$server = array('protocol' => '2025-06-18', 'session_id' => 'site-session');

	pg_assert_same(array('protocol' => '2025-06-18', 'session_id' => 'site-session'),
		ws_mcp_read_conversation($server, array('protocol' => '2025-11-25', 'session' => 'own-session', 'person' => true)),
		'a person\'s conversation leaves the site\'s as it was');

	pg_assert_same(array('protocol' => '', 'session_id' => ''),
		ws_mcp_read_conversation(array('protocol' => '', 'session_id' => ''), array('protocol' => '2025-06-18', 'session' => 'own-session', 'person' => true)),
		'never a version without its session');

	pg_assert_same(array('protocol' => '2025-11-25', 'session_id' => 'new-session'),
		ws_mcp_read_conversation($server, array('protocol' => '2025-11-25', 'session' => 'new-session', 'person' => false)),
		'the site\'s own read keeps what it agreed on');
}

// A credential left empty on the form is kept. It was kept when the address
// moved to another host too, so the token made for one service was sent to
// whatever server the new address named. It is kept only while the kind of
// sign-in and the host stay the same, as a server's OAuth sign-in already
// ends when its address changes.
function test_workspace_mcp_servers_credential_kept_only_for_the_same_host()
{
	$server = array('auth_kind' => 'bearer', 'url' => 'https://api.example.com/mcp');

	pg_assert_true(ws_mcp_credential_kept($server, 'bearer', 'https://api.example.com/mcp'), 'the same address');
	pg_assert_true(ws_mcp_credential_kept($server, 'bearer', 'https://API.example.com/v2/mcp'), 'another path on the same host');
	pg_assert_true(!ws_mcp_credential_kept($server, 'bearer', 'https://other.example.net/mcp'), 'another host');
	pg_assert_true(!ws_mcp_credential_kept($server, 'bearer', 'https://api.example.com:8443/mcp'), 'another port');
	pg_assert_true(!ws_mcp_credential_kept($server, 'header', 'https://api.example.com/mcp'), 'another kind of sign-in');
	pg_assert_true(!ws_mcp_credential_kept(null, 'bearer', 'https://api.example.com/mcp'), 'a new server keeps nothing');
}
