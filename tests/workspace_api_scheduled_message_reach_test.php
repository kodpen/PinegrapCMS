<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for which scheduled messages the Workspace API reaches by id and
 * what its delete checks before the rehearsal, without a database.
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

require_once(PG_FUNCTIONS_DIR . '/includes/mcp/tools.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/scopes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_threads.php');

function ws_api_scheduled_reach_test_source($name)
{
	$function = new ReflectionFunction($name);
	$lines = file($function->getFileName());

	return preg_replace('~^\s*//.*$~m', '', implode('', array_slice($lines, $function->getStartLine() - 1, $function->getEndLine() - $function->getStartLine() + 1)));
}

// The API has no direct messages and no mailbox rooms: one scheduled in
// either is not there for it, whatever route reaches it by id.
function test_ws_api_scheduled_message_channel_hidden()
{
	pg_assert_true(ws_api_scheduled_message_channel_hidden(array('id' => 4, 'kind' => 'direct')), 'a direct message');
	pg_assert_true(ws_api_scheduled_message_channel_hidden(array('id' => 5, 'kind' => 'mailbox')), 'a mailbox room');
	pg_assert_false(ws_api_scheduled_message_channel_hidden(array('id' => 6, 'kind' => 'public')), 'a public channel');
	pg_assert_false(ws_api_scheduled_message_channel_hidden(array('id' => 7, 'kind' => 'private')), 'a private channel');
	pg_assert_false(ws_api_scheduled_message_channel_hidden(array('id' => 8, 'kind' => 'thread')), 'a discussion');

	// A channel that is gone leaves a failed message the person may still
	// delete.
	pg_assert_false(ws_api_scheduled_message_channel_hidden(null), 'a channel that is gone');
}

function test_ws_api_scheduled_message_mine_or_404_hides_direct_messages()
{
	$source = ws_api_scheduled_reach_test_source('ws_api_scheduled_message_mine_or_404');

	pg_assert_contains('ws_api_scheduled_message_channel_hidden(', $source, 'delete, update and send skip a direct message');
}

// Delete refuses a row the run has claimed with 422; its dry run meets
// that refusal before it stops, rather than promise a deletion.
function test_ws_api_scheduled_messages_delete_checks_running_before_the_rehearsal()
{
	$source = ws_api_scheduled_reach_test_source('ws_api_scheduled_messages_delete');
	$running = strpos($source, 'running_at');
	$busy = strpos($source, "lang('It is being posted right now.')");
	$stop = strpos($source, 'api_dry_run_stop(');

	pg_assert_true($running !== false, 'delete looks at running_at');
	pg_assert_true(($busy !== false) && ($stop !== false) && ($busy < $stop), 'the refusal comes before the rehearsal stops');
}
