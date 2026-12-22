<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for direct messages on a site whose Workspace is off: the panel
 * actions let through (a direct message's only, held to the classes of
 * ws_direct_action_classes()), the screen gate and the addresses
 * workspace.php opens, the sync and the list carrying direct messages only,
 * the main menu's "Chat" form of slot 23 and the card at the list's foot.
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
require_once(__DIR__ . '/helpers/source_reader.php');

// The list holds the bootstrap, the sync, the tick, the menu's list, New
// direct message's people and the actions classed as a message, but for
// Forward and the workspace search box; nothing that makes an item or
// manages a channel.
function test_workspace_direct_off_actions_are_messages()
{
	$listed = ws_talk_actions_without_workspace();
	$classes = ws_direct_action_classes();
	$extra = ws_talk_actions_without_channel();

	pg_assert_same(array('ws_bootstrap', 'ws_sync', 'ws_tick', 'ws_side', 'ws_direct_people'), $extra);

	foreach ($listed as $action) {
		pg_assert_true(in_array($action, $extra, true) || (($classes[$action] ?? '') === 'message'), $action . ' is a message action');
	}

	foreach ($classes as $action => $class) {
		if (($class === 'message') && !in_array($action, array('ws_forward', 'ws_palette'), true)) {
			pg_assert_true(in_array($action, $listed, true), $action . ' answers in a direct message with the Workspace off');
		}
	}

	pg_assert_false(in_array('ws_forward', $listed, true), 'Forward reaches a channel or a note');
	pg_assert_false(in_array('ws_palette', $listed, true), 'the workspace search box reads every channel');
	pg_assert_same(count($listed), count(array_unique($listed)), 'each once');
}

// The switch: an action of the list answers while direct messages are on
// and names a channel, a message or a call, or is one that may name none.
function test_workspace_direct_off_switch()
{
	pg_assert_true(ws_action_switch_allows('ws_send', array('channel_id' => 4), false, false, false, true), 'a line in a talk');
	pg_assert_true(ws_action_switch_allows('ws_react', array('message_id' => 9), false, false, false, true), 'a reaction names its message');
	pg_assert_true(ws_action_switch_allows('ws_call_sync', array('call_id' => 2), false, false, false, true), 'a call names itself');
	pg_assert_true(ws_action_switch_allows('ws_sync', array(), false, false, false, true), 'the sync of the list');
	pg_assert_true(ws_action_switch_allows('ws_side', array(), false, false, false, true), 'the menu\'s list');
	pg_assert_false(ws_action_switch_allows('ws_send', array(), false, false, false, true), 'a line naming no talk');
	pg_assert_false(ws_action_switch_allows('ws_send', array('channel_id' => 4), false, false, false, false), 'direct messages off');
	pg_assert_false(ws_action_switch_allows('ws_task_save', array('channel_id' => 4), false, false, false, true), 'an item');
	pg_assert_false(ws_action_switch_allows('ws_channel_update', array('channel_id' => 4), false, false, false, true), 'managing a channel');
	pg_assert_false(ws_action_switch_allows('ws_forward', array('channel_id' => 4), false, false, false, true), 'Forward');
	pg_assert_false(ws_action_switch_allows('ws_channels', array(), false, false, false, true), 'the channel list');
	pg_assert_true(ws_action_switch_allows('ws_channels', array(), true, false, false, false), 'Workspace on: any action');

	$entry = pg_test_function_source('ws_handle_action');

	pg_assert_contains("ws_ready() && ws_mail_on(), ws_direct_on())) {", $entry, 'the entry asks the gate');
	pg_assert_contains('$talk_refused = ws_talk_request_refusal($action, $request);', $entry, 'and the kind of the channel named');

	$refusal = pg_test_function_source('ws_talk_request_refusal');

	pg_assert_contains('ws_channel_is_direct(ws_channel($channel_id))', $refusal, 'a direct message only');

	$card = pg_test_function_source('ws_person_card_action');

	pg_assert_contains('ws_talk_request_refusal($action', $card, 'the person card from a talk\'s head');
}

// workspace.php opens with the Workspace off for a talk, ?direct=N and New
// direct message only.
function test_workspace_direct_off_addresses()
{
	pg_assert_true(ws_talks_address_allowed(array()), 'nothing chosen');
	pg_assert_true(ws_talks_address_allowed(array('channel' => '4', 'message' => '9')), 'a talk at a line');
	pg_assert_true(ws_talks_address_allowed(array('direct' => '7')), 'a person\'s talk');
	pg_assert_true(ws_talks_address_allowed(array('new' => 'direct')), 'New direct message');
	pg_assert_false(ws_talks_address_allowed(array('view' => 'home')), 'Today');
	pg_assert_false(ws_talks_address_allowed(array('new' => 'channel')), 'a new channel');
	pg_assert_false(ws_talks_address_allowed(array('channel' => '4', 'view' => 'board')), 'a channel\'s board');
	pg_assert_false(ws_talks_address_allowed(array('palette' => '1')), 'the search box');

	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace.php');

	pg_assert_contains('$viewer = ws_screen_gate($user, false, false, true);', $page);
	pg_assert_contains("!ws_talks_address_allowed(\$_GET) || (isset(\$_GET['channel']) && !ws_channel_is_direct(\$ws_talk_channel))", $page);
	pg_assert_contains("if (!\$ws_talks_only) {\n    ws_ensure_first_channel(\$viewer);", $page, 'no first channel is made');
	pg_assert_contains("!(\$talks && ws_direct_on())", pg_test_function_source('ws_screen_gate'));

	foreach (array('workspace_tasks.php', 'workspace_notes.php', 'workspace_calendar.php', 'workspace_board.php') as $file) {
		pg_assert_contains('ws_screen_gate($user);', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file . ' stays the Workspace\'s');
	}

	pg_assert_false(strpos(pg_test_function_source('ws_direct_url_for'), 'ws_enabled()') !== false, 'the chat\'s doors lead to a direct message whatever the switch');
}

// The sync and the list carry direct messages only with the Workspace off.
function test_workspace_direct_off_payloads()
{
	$actions = pg_test_function_source('ws_handle_action');

	pg_assert_contains("\$places = ws_enabled() ? ws_notice_apply(", $actions, 'the sync\'s list');
	pg_assert_contains("\$out['groups'] = ws_enabled() ? ws_groups_for(\$viewer) : array();", $actions);

	pg_assert_contains('return ws_side_talks_payload($viewer, $screen);', pg_test_function_source('ws_side_payload'));

	$talks = pg_test_function_source('ws_side_talks_payload');

	pg_assert_contains("'talks'    => true,", $talks);
	pg_assert_contains("'channels' => array(),", $talks);
	pg_assert_contains("'nav'      => array('head' => array(), 'top' => array(), 'tools' => array(), 'more' => array()),", $talks, 'no gear, Today or dock');
	pg_assert_contains("'card'     => ws_talks_card(validate_user()),", $talks);
	pg_assert_same(array(), ws_side_talks_payload(array('member' => true, 'id' => 5), ''), 'direct messages off: nothing');
}

// Slot 23's "Chat" form, the card and the list's talks-only drawing.
function test_workspace_direct_off_row_list_and_card()
{
	$menu = pg_test_function_source('output_menu');

	pg_assert_contains("\$ws_menu_talks = !\$ws_menu_on && \$ws_menu_rights && \$ws_menu_rights['member'] && ws_direct_on();", $menu);
	pg_assert_contains("\$menu_items[23]['menu_icon'] = \$ws_menu_talks ? 'chat' : 'workspace';", $menu);
	pg_assert_contains("\$menu_items[23]['title'] = \$ws_menu_talks ? 'Chat' : 'Workspace';", $menu);
	pg_assert_contains("(\$ws_menu_talks ? 0 : ws_notice_count((int) \$user['id'], \$ws_menu_rights)) + ws_direct_unread_count((int) \$user['id'])", $menu, 'the direct messages and the chat');
	pg_assert_contains('$ws_menu_chat_in = true;', $menu, 'no slot 30 for a team member');

	pg_assert_same('chat_workspace_card.1', WS_TALKS_CARD_KEY);
	pg_assert_true(pg_tour_key_allowed(WS_TALKS_CARD_KEY), 'closed as a hint, in user.tours_seen');
	pg_assert_contains("pg_settings_may_open('features', \$user)", pg_test_function_source('ws_talks_card'), 'the button only for a person who may change the switch');

	$side = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_side.js');

	pg_assert_contains('var talksOnly = !!state.data.talks;', $side);
	pg_assert_contains("fragment.appendChild(talkCard(state.data.card));", $side);
	pg_assert_contains("request('tour_seen', { key: card.key })", $side);
	pg_assert_contains("if (!talksOnly) {\n            scroll.appendChild(channelsBox);", $side, 'no channels');
	pg_assert_contains("workspaceUrl('new=direct')", $side);

	foreach (array('talk_find', 'talk_card_title', 'talk_card_text', 'talk_card_on', 'talk_card_close') as $key) {
		pg_assert_true(isset(ws_side_js_strings()[$key]), $key . ' is translated for the list');
	}
}

// With the Workspace off the record search and the block search answer "The
// workspace is not switched on.": a talk's composer offers neither the "#"
// button, the "#" list nor "Pull" in its insert menu.
function test_workspace_direct_off_composer_no_records()
{
	pg_assert_false(ws_action_switch_allows('ws_ref_search', array('type' => 'all'), false, false, false, true), 'the record search');
	pg_assert_false(ws_action_switch_allows('ws_block_search', array(), false, false, false, true), 'the block search');

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains("if (!CFG.talks) {\n                parts.push(record);", $js, 'no # button');
	pg_assert_contains('if (!CFG.talks && (match = /(^', $js, 'no # list');
	pg_assert_contains("(CFG.blocks && !CFG.talks) ? { icon: 'bi-box-arrow-in-down'", $js, 'no Pull');
}

// With the Workspace off the page reads "Chat" in every view: workspace.js
// swaps the heading to the entry of the view it draws (screenHeading()), and
// the way back on a phone names the list "Chat", not "Channels".
function test_workspace_direct_off_heading_stays_chat()
{
	$headings = ws_talks_headings(array(
		'channel' => array('heading' => 'Channels', 'description' => 'Conversations'),
		'home'    => array('heading' => 'Today', 'description' => 'What waits'),
	));

	pg_assert_same(array('channel', 'home'), array_keys($headings));

	foreach ($headings as $key => $entry) {
		pg_assert_same(array('heading' => lang('Chat'), 'description' => ''), $entry, $key);
	}

	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace.php');

	pg_assert_contains('$headings = ws_talks_headings($headings);', $page);

	$js = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains("t(CFG.talks ? 'dm_back' : 'channels')", $js);
	pg_assert_same(lang('Chat'), ws_direct_js_strings()['dm_back']);
}
