<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a channel of the team shared with a guest: a team member asks
 * there every agent and assistant the channel allows unshared (the brief,
 * the @ list, a typed handle, "Ask for approval", the seen-by list, Claude,
 * Pinegrap AI and model agents), a guest's own room stays closed, and a
 * guest's line asks nobody, whatever it tags.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// A function's source without its line comments.
function workspace_shared_channel_agents_source($function)
{
	$reflection = new ReflectionFunction($function);
	$lines = file($reflection->getFileName());

	return (string) preg_replace('~^\s*//.*$~m', '', implode('', array_slice($lines, $reflection->getStartLine() - 1, $reflection->getEndLine() - $reflection->getStartLine() + 1)));
}

// None of the places that decided who may be asked closes on a share any
// longer; voice messages still do.
function test_workspace_shared_channel_agents_no_share_refusal()
{
	$places = array(
		'ws_channel_detail', 'ws_mentions_typed_channel', 'ws_claude_channel_allowed', 'ws_ai_channel_allowed',
		'ws_model_channel_allowed', 'ws_model_channel_verdict', 'ws_approval_agent_options', 'ws_approval_agents_offered_in',
		'ws_message_seen_agents_of',
	);

	foreach ($places as $function) {
		pg_assert_false(strpos(workspace_shared_channel_agents_source($function), 'ws_channel_share_open(') !== false, $function . ': a shared channel is judged as unshared');
	}

	pg_assert_contains('ws_channel_share_open(', workspace_shared_channel_agents_source('ws_voice_channel_allowed'), 'voice messages are still not written out where a guest listens');
}

// The brief still empties the four fields in a guest's own room.
function test_workspace_shared_channel_agents_brief_keeps_the_guest_room_closed()
{
	$detail = workspace_shared_channel_agents_source('ws_channel_detail');
	$guest = strpos($detail, "if (\$brief['guest'] !== null) {");

	pg_assert_true($guest !== false, 'a guest\'s room');

	foreach (array("\$brief['claude'] = null;", "\$brief['ai'] = null;", "\$brief['apps'] = array();", "\$brief['approval_agents'] = array();") as $line) {
		$at = strpos($detail, $line, (int) $guest);
		pg_assert_true(($at !== false) && ($at < $guest + 400), $line . ' in a guest\'s room only');
	}
}

// Claude and Pinegrap AI: the channel's own switch decides, never in a
// guest's room, a discussion as its channel.
function test_workspace_shared_channel_agents_claude_and_ai_by_their_switch()
{
	$public = array('id' => 41, 'kind' => 'public', 'claude_access' => 1, 'ai_access' => 1);

	pg_assert_true(ws_claude_channel_allowed($public), 'Claude, allowed by the channel');
	pg_assert_true(ws_ai_channel_allowed($public), 'Pinegrap AI, allowed by the channel');
	pg_assert_false(ws_claude_channel_allowed(array('claude_access' => 2) + $public), 'Claude, closed by the channel');
	pg_assert_false(ws_ai_channel_allowed(array('ai_access' => 2) + $public), 'Pinegrap AI, closed by the channel');
	pg_assert_false(ws_claude_channel_allowed(array('kind' => 'guest') + $public), 'Claude: never in a guest\'s room');
	pg_assert_false(ws_ai_channel_allowed(array('kind' => 'guest') + $public), 'Pinegrap AI: never in a guest\'s room');
}

// A model agent: its row decides, never in a guest's room.
function test_workspace_shared_channel_agents_model_agent_by_its_row()
{
	$row = array('allowed' => 1);

	pg_assert_true(ws_model_channel_verdict(array('kind' => 'private', 'ai_access' => 0), $row));
	pg_assert_false(ws_model_channel_verdict(array('kind' => 'guest', 'ai_access' => 1), $row), 'a guest\'s room');
	pg_assert_false(ws_model_channel_verdict(array('kind' => 'private', 'ai_access' => 0), array('allowed' => 0)), 'its row no longer allows it');
}

// A typed handle becomes the tag where the channel's @ list offers the agent.
function test_workspace_shared_channel_agents_typed_handle()
{
	$agents = array(array('label' => '@koopa', 'token' => '<@app:70>'));

	pg_assert_same('<@app:70> bak', ws_mentions_typed('@koopa bak', $agents, array()));
	pg_assert_contains('ws_agent_picker_entries(ws_agent_reach_rows($channel))', workspace_shared_channel_agents_source('ws_mentions_typed_channel'), 'the agents the channel offers, shared or not');
}

// A guest's line asks none of the four, whatever it tags: each request
// maker tests the sender before it writes a request.
function test_workspace_shared_channel_agents_guest_line_asks_nobody()
{
	foreach (array('ws_claude_after_send', 'ws_ai_after_send') as $function) {
		$source = workspace_shared_channel_agents_source($function);
		$test = strpos($source, 'ws_message_by_guest($message_id)');
		$insert = strpos($source, 'INSERT INTO ws_ai_requests');

		pg_assert_true(($test !== false) && ($insert !== false) && ($test < $insert), $function . ': the sender is tested before a request is written');
		pg_assert_true($test < strpos($source, 'ws_message_system('), $function . ': no refusal line under a guest\'s message');
	}

	$wake = workspace_shared_channel_agents_source('ws_agent_after_send');
	$test = strpos($wake, "if (\$sender['sender_kind'] === 'guest') {");
	pg_assert_true(($test !== false) && ($test < strpos($wake, 'INSERT INTO ws_ai_requests')), 'an application or model agent: no request for a guest\'s line');

	pg_assert_contains("=== 'guest'", workspace_shared_channel_agents_source('ws_message_by_guest'));

	// The guest's own doors still reach no request maker and no tag maker.
	foreach (array('ws_guest_send', 'ws_guest_react', 'ws_guest_vote', 'ws_guest_check') as $function) {
		$source = workspace_shared_channel_agents_source($function);

		foreach (array('ws_message_ask_assistants(', 'ws_claude_after_send(', 'ws_ai_after_send(', 'ws_agent_after_send(', 'ws_mentions_typed_channel(', 'ws_message_send_check(') as $call) {
			pg_assert_false(strpos($source, $call) !== false, $function . ' calls no ' . $call);
		}
	}

	pg_assert_same('ask koopa', ws_guest_clean_text('ask <@app:70>koopa'), 'a guest writes no tag');
}
