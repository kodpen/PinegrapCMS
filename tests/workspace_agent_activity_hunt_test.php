<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults found on the Agents card's activity block
 * (includes/workspace/agent_activity.php): a failed request's words hidden
 * from a reader who may not read its channel, a deleted message linked as
 * its channel only, and token figures held to the INT UNSIGNED columns.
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

function test_workspace_agent_activity_shown_row_hides_error()
{
	$row = array('channel_id' => 3, 'message_id' => 40, 'status' => 'failed', 'error' => 'The Acme invoice in #board was not found.');

	pg_assert_same('', ws_agent_activity_shown_row($row, false)['error'], 'a reader who may not read the channel gets no failure text');
	pg_assert_same($row['error'], ws_agent_activity_shown_row($row, true)['error'], 'a reader of the channel keeps it');
	pg_assert_same('failed', ws_agent_activity_shown_row($row, false)['status'], 'the state stays');
	pg_assert_same('Door down', ws_agent_activity_shown_row(array('channel_id' => 0, 'error' => 'Door down'), false)['error'], 'a wake in no channel keeps it');
}

function test_workspace_agent_activity_place_deleted_message()
{
	$row = array('channel_id' => 3, 'message_id' => 40);

	pg_assert_same(array('name' => '#general', 'url' => 'workspace.php?channel=3'), ws_agent_activity_place($row, 'general', true, false), 'a deleted message links to its channel');
	pg_assert_same(array('name' => '', 'url' => ''), ws_agent_activity_place($row, 'secret', false, false));
	pg_assert_same('workspace.php?channel=3&message=40', ws_agent_activity_place($row, 'general', true)['url'], 'a message that is there keeps its link');
}

function test_workspace_ai_usage_tokens_held_to_column()
{
	$huge = ws_ai_usage_tokens(array('usage' => array('prompt_tokens' => 1e20, 'completion_tokens' => '99999999999')));

	pg_assert_same(4294967295, $huge['in'], 'a huge figure never wraps below zero');
	pg_assert_same(4294967295, $huge['out'], 'a string past the column is held to it');

	$anthropic = ws_ai_usage_tokens(array('usage' => array('input_tokens' => 4000000000, 'cache_read_input_tokens' => 4000000000, 'output_tokens' => 5)));

	pg_assert_same(4294967295, $anthropic['in'], 'the Anthropic sum is held too');

	$gemini = ws_ai_usage_tokens(array('usageMetadata' => array('promptTokenCount' => 10, 'candidatesTokenCount' => 4000000000, 'thoughtsTokenCount' => 4000000000)));

	pg_assert_same(4294967295, $gemini['out']);
	pg_assert_same(array('in' => 0, 'out' => 0, 'cache_read' => 0, 'cache_written' => 0, 'advisor' => 0), ws_ai_usage_tokens(array('usage' => array('prompt_tokens' => -5, 'completion_tokens' => 'many'))), 'negative and words count nothing');
	pg_assert_same(12, ws_ai_usage_tokens(array('usage' => array('prompt_tokens' => '12', 'completion_tokens' => 1)))['in'], 'a numeric string is read');
}
