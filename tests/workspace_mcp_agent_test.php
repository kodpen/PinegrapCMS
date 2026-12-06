<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pure parts of an MCP server that is an agent itself
 * (includes/workspace/mcp_agent.php) that tests/workspace_mcp_test.php does
 * not cover: what the agent's answer may do once it is posted in the asker's
 * name.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mcp_ask.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/mcp_agent.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/messages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');

function test_workspace_mcp_agent_answer_mentions_nobody_by_a_typed_name()
{
	$agents = array(array('label' => '@mimar', 'token' => '<@app:4>'));
	$people = array(array('id' => 12, 'username' => 'erdal', 'reads' => true));
	$answer = ws_mcp_agent_neutral('Done. @erdal please check, @mimar take over, and tell @everyone and @herkes. Mail ops@example.com.', 4000);

	// What ws_message_send() makes of the answer before it stores it.
	$stored = ws_mentions_typed($answer, $agents, $people);

	pg_assert_false(strpos($stored, '<@user:') !== false, 'a typed @name is no person\'s tag');
	pg_assert_false(strpos($stored, '<@app:') !== false, 'a typed @handle is no agent\'s tag');
	pg_assert_false(ws_message_everyone($stored), '@everyone or @herkes rings nobody');
	pg_assert_contains('ops@example.com', $stored, 'an e-mail address stays as it is');
	pg_assert_same('Done. erdal please check', str_replace(array("\u{2060}", '@'), '', mb_substr($stored, 0, 26)), 'the words read as before');
}

function test_workspace_mcp_agent_answer_tag_after_its_bracket_is_no_mention()
{
	$people = array(array('id' => 12, 'username' => 'erdal', 'reads' => true));
	$stored = ws_mentions_typed(ws_mcp_agent_neutral('See <@user:12> and <@erdal>, <@everyone>', 4000), array(), $people);

	pg_assert_false(strpos($stored, '<@user:') !== false, 'neither the tag nor the name after the changed bracket');
	pg_assert_false(ws_message_everyone($stored), 'nor everyone after it');
}

function test_workspace_mcp_agent_answer_body_fits_once_stored()
{
	$people = array(array('id' => 12, 'username' => 'erdal', 'reads' => true));
	$body = ws_mcp_agent_answer_body('helpdesk', 'ask', str_repeat('@erdal ', 1000));

	pg_assert_true(mb_strlen($body) <= WS_MESSAGE_MAX, 'cut to the room there is');
	pg_assert_true(mb_strlen(ws_mentions_typed($body, array(), $people)) <= WS_MESSAGE_MAX, 'and not made longer than a message may be when it is sent');
}
