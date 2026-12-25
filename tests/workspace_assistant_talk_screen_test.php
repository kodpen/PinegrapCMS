<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a person's talks with the assistants on the Workspace's screen
 * (includes/workspace/assistant_talk_side.php): the list's group
 * "Assistants" (its rows, unread dot and time, read only for its person),
 * the address that opens a talk, the talk left out of every channel list,
 * the search's heading, and the channel view that draws the talk
 * (assets/js/workspace.js, assets/js/workspace_side.js).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/assistant_panel.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function workspace_assistant_talk_screen_test_assistants()
{
	return array(
		array('key' => 'ai', 'name' => 'Pinegrap AI', 'avatar' => '/ai.svg'),
		array('key' => 'claude', 'name' => 'Claude', 'avatar' => '/claude.svg'),
	);
}

// The body of one method of the channel screen in workspace.js, or ''.
function workspace_assistant_talk_screen_test_method($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	if (!preg_match('/\n        ' . preg_quote($name, '/') . ': function \([^)]*\) \{\n(.*?)\n        \},\n/s', $source, $match)) {
		return '';
	}

	return $match[1];
}

function test_workspace_assistant_talk_screen_group_rows()
{
	$now = mktime(15, 30, 0, 12, 15, 2026);

	pg_assert_same(null, ws_talk_side(array(), array(), $now), 'no assistant to ask: no group');

	$side = ws_talk_side(workspace_assistant_talk_screen_test_assistants(), array(
		'ai' => array('id' => 7, 'last_message_id' => 40, 'last_message_at' => mktime(15, 6, 0, 12, 15, 2026), 'unread' => 2),
	), $now);

	pg_assert_same(2, count($side['rows']), 'a row for every assistant the person may ask, talked with or not');
	pg_assert_same('ai', $side['rows'][0]['key']);
	pg_assert_true($side['rows'][0]['unread'], 'an answer past the mark: the dot');
	pg_assert_same('15:06', $side['rows'][0]['time'], 'today: the hour');
	pg_assert_same('claude', $side['rows'][1]['key']);
	pg_assert_false($side['rows'][1]['unread'], 'no talk yet: no dot');
	pg_assert_same('', $side['rows'][1]['time'], 'no talk yet: no time');

	$empty = ws_talk_side(workspace_assistant_talk_screen_test_assistants(), array(
		'claude' => array('id' => 9, 'last_message_id' => 0, 'last_message_at' => $now, 'unread' => 1),
	), $now);

	pg_assert_false($empty['rows'][1]['unread'], 'a talk with no line yet shows nothing');
	pg_assert_same(lang('Yesterday'), ws_talk_side_time(mktime(9, 0, 0, 12, 14, 2026), $now));
	pg_assert_same('', ws_talk_side_time(0, $now));
}

function test_workspace_assistant_talk_screen_group_read_for_its_person()
{
	pg_assert_same(array(), ws_talk_side_assistants(array('id' => 3, 'member' => false)), 'not of the team: no group');
	pg_assert_same(null, ws_talk_side_for(array('id' => 3, 'member' => false)));
	pg_assert_same(array(), ws_talk_side_talks(array('id' => 0)), 'nobody: nothing read');

	$read = pg_test_function_source('ws_talk_side_talks');
	pg_assert_contains("c.kind = 'assistant' AND c.created_by = '\" . \$me . \"'", $read, 'only talks the person made');
	pg_assert_contains("WHERE m.user_id = '\" . \$me . \"'", $read, 'and is the member of');

	$who = pg_test_function_source('ws_talk_side_assistants');
	pg_assert_contains('ws_user_may_use_assistants(', $who, '"May use assistants" gates the group');
	pg_assert_contains('ws_talk_assistant_on(', $who, 'a switched-off assistant has no row');

	// The group rides the list's one read, beside the direct messages; the
	// Workspace off, the list of talks has none (no talk opens there).
	pg_assert_contains("'assistants' => ws_talk_side_for(\$viewer)", pg_test_function_source('ws_side_payload'));
	pg_assert_false(strpos(pg_test_function_source('ws_side_talks_payload'), 'assistants') !== false);
}

function test_workspace_assistant_talk_screen_address()
{
	$assistants = workspace_assistant_talk_screen_test_assistants();

	pg_assert_same('', ws_talk_side_asked(array(), $assistants), 'not asked');
	pg_assert_same('claude', ws_talk_side_asked(array('assistant' => 'claude'), $assistants));
	pg_assert_same('ai', ws_talk_side_asked(array('assistant' => ''), $assistants), 'the top bar\'s button: the first');
	pg_assert_same('ai', ws_talk_side_asked(array('assistant' => 'model_3'), $assistants), 'an unknown tag: the first');
	pg_assert_same('ai', ws_talk_side_asked(array('assistant' => array('x')), $assistants));
	pg_assert_same('', ws_talk_side_asked(array('assistant' => 'ai'), array()), 'nobody to ask: the screen as without it');

	pg_assert_contains("'assistant_talk' =>", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/workspace.php'));
}

function test_workspace_assistant_talk_screen_left_out_of_channel_lists()
{
	pg_assert_contains("c.kind NOT IN ('thread', 'mailbox', 'direct', 'assistant')", pg_test_function_source('ws_channels_for'), 'the channel list');
	pg_assert_contains("c.kind = 'direct'", pg_test_function_source('ws_directs_for'), 'the direct messages');

	// Any road to a talk's channel id draws the talk, never a channel.
	pg_assert_contains("\$brief['assistant_talk']", pg_test_function_source('ws_channel_detail'));
	pg_assert_contains('channel.assistant_talk', workspace_assistant_talk_screen_test_method('drawCenter'));
}

function test_workspace_assistant_talk_screen_search_heading()
{
	$talk = ws_talk_side_search_hit(array('id' => 5, 'channel_id' => 7), array('id' => 7, 'kind' => 'assistant', 'assistant' => 'claude'));
	pg_assert_same('claude', $talk['assistant']);
	pg_assert_same(lang('Claude'), $talk['assistant_name']);

	$line = ws_talk_side_search_hit(array('id' => 6, 'channel_id' => 8), array('id' => 8, 'kind' => 'public', 'assistant' => ''));
	pg_assert_false(isset($line['assistant']), 'a channel\'s line stays a channel\'s');
	pg_assert_false(isset(ws_talk_side_search_hit(array('id' => 1), null)['assistant']));

	pg_assert_contains('ws_talk_side_search_hit(', pg_test_function_source('ws_message_search'));
	// Only the person reads a talk, so only their lines are found.
	pg_assert_contains('ws_can_read_channel($viewer', pg_test_function_source('ws_message_readable_rows'));
	pg_assert_contains('ws_message_readable_rows($viewer, ', pg_test_function_source('ws_message_search'));

	$search = workspace_assistant_talk_screen_test_method('search');
	pg_assert_contains("t('as_title')", $search, 'the heading "Assistants"');
	pg_assert_contains('self.showAssistant(message.assistant)', $search, 'a hit opens the talk');
	pg_assert_same(lang('Assistants'), ws_talk_side_js_strings()['as_title']);
}

function test_workspace_assistant_talk_screen_talk_view()
{
	$show = workspace_assistant_talk_screen_test_method('showAssistant');
	pg_assert_true($show !== '', 'the channel view draws a talk');
	pg_assert_contains("action: 'assistant_talk_open'", $show, 'read through the panel\'s action');
	pg_assert_contains('pgAssistantTalk.mount(holder', $show, 'drawn by the panel\'s talk');
	pg_assert_contains("place: 'workspace'", $show, 'its lines carry the place Workspace');
	pg_assert_contains("t('as_private')", $show, 'the lock and "Only you see this"');
	pg_assert_contains("api('ws_talk_new'", $show, 'New conversation in its menu');
	pg_assert_false(strpos($show, 'self.composer(') !== false, 'not the screen\'s composer');
	pg_assert_false(strpos($show, 'PGWsCalls') !== false, 'no call');
	pg_assert_false(strpos($show, 'showMembers') !== false, 'no members or Channel info');

	$side = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_side.js');
	$chats = strpos($side, "'ws-side-section ws-side-directs ws-side-chats'");
	$people = strpos($side, "'ws-side-run ws-side-people'");
	$group = strpos($side, "'ws-side-run ws-side-assistants'");
	$door = strpos($side, "'ws-channel-link ws-side-direct-door no-popover'");
	$visitors = strpos($side, "'ws-side-section ws-side-visitors'");
	pg_assert_true(($chats !== false) && ($people > $chats) && ($group > $people) && ($door > $people) && ($visitors > $group), 'the assistants stand in "Chats" under the people and their door, over "Site visitors"');

	// A line sent from the Workspace names its place; the panel's stays.
	pg_assert_contains('pg_assistant_panel_place(', pg_test_function_source('pg_assistant_talk_send'));
	pg_assert_same('workspace', pg_assistant_panel_place('workspace'));
	pg_assert_same('panel', pg_assistant_panel_place('workspace.php'), 'any other text: the panel');
	pg_assert_contains('ws_talk_side_read(', pg_test_function_source('pg_assistant_talk_open'), 'shown, the talk is read');
	pg_assert_contains('ws_talk_side_read(', pg_test_function_source('pg_assistant_talk_sync'));
	pg_assert_contains('workspace.php?assistant=', pg_assistant_panel_workspace_button(), 'the top bar\'s button on the Workspace');
	pg_assert_contains('data-pg-assistant-workspace', pg_assistant_panel_column(true, 'orders.php'), 'Open in Workspace lands on the talk');
}
