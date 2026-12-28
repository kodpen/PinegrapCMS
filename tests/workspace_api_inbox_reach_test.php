<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the inbox's read mark and unread counts in the external API
 * (includes/workspace/api_inbox.php, api_sync.php) that need no database:
 * a caller that cannot reach direct messages (an application key, an OAuth
 * connection) neither marks a direct message's lines read nor counts them;
 * the person's own team devices session does both.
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

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_sync.php');

function test_workspace_api_inbox_reach_where()
{
	pg_assert_same('', ws_api_inbox_reach_where(true, true), 'the person\'s own session in a route that opened both reads: every line');
	pg_assert_contains("kind = 'assistant'", ws_api_inbox_reach_where(true), 'the person\'s own session elsewhere: a talk\'s lines left out');

	$where = ws_api_inbox_reach_where(false);

	pg_assert_contains("kind IN ('direct', 'assistant')", $where, 'a key or a connection: the direct message\'s and the talk\'s lines left out');
	pg_assert_contains('NOT EXISTS', $where);
	pg_assert_contains('ws_inbox.channel_id', $where);
}

function test_workspace_api_inbox_reach_counts()
{
	// The count before and after the mark, and the sync's, read the caller's
	// reach first.
	$unread = pg_test_function_source('ws_api_inbox_unread');

	pg_assert_contains('ws_api_direct_reads_open()', $unread, 'ws_api_inbox_unread');
	pg_assert_contains('ws_api_inbox_reach_where(ws_direct_api_reach(), ws_talk_api_reach())', $unread, 'ws_api_inbox_unread');

	$sync = pg_test_function_source('ws_api_sync');

	pg_assert_contains("'inbox_unread' => ws_api_inbox_unread(", $sync, 'the sync counts as the inbox does');
	pg_assert_true(strpos($sync, 'ws_inbox_unread_count(') === false, 'the sync no longer counts every row');
}

function test_workspace_api_inbox_reach_mark()
{
	$source = pg_test_function_source('ws_api_inbox_read');

	pg_assert_contains('ws_api_direct_reads_open()', $source, 'ws_api_inbox_read');
	pg_assert_contains('ws_api_inbox_reach_where(', $source, 'the lines marked are the ones the caller reaches');
	pg_assert_true(strpos($source, 'ws_api_direct_reads_open()') < strpos($source, 'ws_inbox_mark_read('), 'the reach is read before the mark');
}
