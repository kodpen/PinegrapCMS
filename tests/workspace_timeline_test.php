<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Decision Timeline (includes/workspace/timeline.php) that need
 * no database.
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

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');

// A change an MCP server's agent proposed is named by that server, never
// as Claude's; Claude and Pinegrap AI keep the screen's own words; an
// application or an OAuth client is named by its own key.
function test_workspace_timeline_proposer_key()
{
	pg_assert_same('', ws_timeline_proposer_key('claude', 0), 'Claude: the screen says it');
	pg_assert_same('', ws_timeline_proposer_key('', 0), 'an old request with no agent is Claude');
	pg_assert_same('', ws_timeline_proposer_key('ai', 4), 'Pinegrap AI: the screen says it');
	pg_assert_same('mcp:7', ws_timeline_proposer_key('mcp', 7), 'an MCP agent by its server');
	pg_assert_same('mcp', ws_timeline_proposer_key('mcp', 0), 'an MCP agent whose server is not kept');
	pg_assert_same('app:12', ws_timeline_proposer_key('app:12', 0), 'an application');
	pg_assert_same('oauth:3', ws_timeline_proposer_key('oauth:3', 0), 'an OAuth client');
}

function test_workspace_timeline_proposer_name_empty_and_mcp()
{
	pg_assert_same('', ws_timeline_proposer_name(''), 'no name for Claude or Pinegrap AI');
	pg_assert_same(lang('MCP server'), ws_timeline_proposer_name('mcp'), 'an MCP agent with no server kept');
}
