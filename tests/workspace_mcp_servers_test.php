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

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mcp.php');

// The source of one function of mcp.php.
function workspace_mcp_servers_test_function($name)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/mcp.php');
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
