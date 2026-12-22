<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a first use of direct messages: the Workspace list's way to the
 * Chat switch while they are off, "New direct message" in a team of one,
 * the person card in a direct message, the bell menu's two choices and the
 * "/" list's words for "this conversation".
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

// The body of one method of the channel screen in workspace.js, or ''.
function workspace_direct_first_use_test_method($name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	if (!preg_match('/\n        ' . preg_quote($name, '/') . ': function \([^)]*\) \{\n(.*?)\n        \},\n/s', $source, $match)) {
		return '';
	}

	return $match[1];
}

// The door: only with the Workspace on, direct messages off and a reader
// who may open the switch.
function test_workspace_direct_door_by_switches_and_right()
{
	$url = '/pinegrap/welcome.php#settings/contact/pgset-chat';

	pg_assert_same($url, ws_direct_door(true, false, $url), 'Workspace on, Chat off, may open Site Settings');
	pg_assert_same('', ws_direct_door(true, true, $url), 'Chat on: the section itself is drawn');
	pg_assert_same('', ws_direct_door(false, false, $url), 'Workspace off: no list to put it in');
	pg_assert_same('', ws_direct_door(true, false, ''), 'a reader who may not open the switch sees what they saw');

	$payload = pg_test_function_source('ws_side_payload');

	pg_assert_contains("'direct_door' => ws_direct_ready() ? ws_direct_door(true, ws_direct_on(), ws_direct_switch_url(validate_user())) : '',", $payload);

	$switch = pg_test_function_source('ws_direct_switch_url');

	pg_assert_contains("pg_settings_may_open('contact', \$user)", $switch, 'the right of the Communication screen');
	pg_assert_contains("pg_settings_return_url('contact', 'pgset-chat')", $switch, 'opened on the Chat card');

	$side = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_side.js');

	pg_assert_contains("if (!data.directs && data.directDoor && !talksOnly && !chatsShut && !unreadOnly) {", $side);
	pg_assert_contains("sectionToggle(chatsHead, 'directs', t('side_chats')", $side, 'the row stands under the "Chats" head');
	pg_assert_contains("t('dm_door')", $side);
	pg_assert_true(in_array('dm_door', ws_side_js_keys(), true), 'the list is sent the row\'s words');
}

// "New direct message" in a team of one: its text, and "Add a user" for a
// role that may add users; nothing once somebody else is there.
function test_workspace_direct_picker_empty_by_team_and_right()
{
	$add = '/pinegrap/add_user.php';

	pg_assert_same(null, ws_direct_picker_empty(1, 0, $add), 'somebody else is there');

	$admin = ws_direct_picker_empty(0, 0, $add);

	pg_assert_same('There is nobody else in the team yet.', $admin['text']);
	pg_assert_same('Add a user', $admin['add_label']);
	pg_assert_same($add, $admin['add_url']);

	pg_assert_same($add, ws_direct_picker_empty(0, 2, $add)['add_url'], 'a manager may add users');

	$editor = ws_direct_picker_empty(0, 3, $add);

	pg_assert_same('There is nobody else in the team yet.', $editor['text']);
	pg_assert_same('', $editor['add_url'], 'an editor is not offered the link');
	pg_assert_same('', $editor['add_label']);

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains('alone = data.empty || null;', $js);
	pg_assert_contains("list.appendChild(el('div', 'pg-text-meta py-3', t('dm_none')));", $js, 'a search without a match keeps "Nobody found."');
}

// The person card is a message action: the request names it before the
// channel is checked, so a direct message answers it.
function test_workspace_direct_person_card_is_a_message_action()
{
	$direct = array('id' => 4, 'kind' => 'direct');

	pg_assert_same('message', ws_direct_action_class('ws_person_card'));
	pg_assert_same('', ws_direct_refusal($direct, 'ws_person_card'), 'the card answers in a direct message');
	pg_assert_true(ws_direct_refusal($direct, '') !== '', 'an unnamed action is refused, as the card was');

	$action = pg_test_function_source('ws_person_card_action');

	pg_assert_true(strpos($action, 'ws_action_current($action);') < strpos($action, 'ws_action_channel($viewer, $request)'), 'named before the channel is checked');
}

// The bell menu of a direct message: every message or never; a kept
// "mentions" is marked as every message.
function test_workspace_direct_bell_rows()
{
	pg_assert_same(array('all', 'none'), ws_direct_notify_choices());
	pg_assert_same('all', ws_direct_notify_shown('all'));
	pg_assert_same('all', ws_direct_notify_shown('mentions'));
	pg_assert_same('none', ws_direct_notify_shown('none'));

	$menu = workspace_direct_first_use_test_method('directMenu');

	pg_assert_contains("[['all', t('notify_all')], ['none', t('notify_none')]].forEach(", $menu);
	pg_assert_contains("var notifyShown = (channel.notify === 'none') ? 'none' : 'all';", $menu);
	pg_assert_false(strpos($menu, 'notify_mentions') !== false, 'no "Only when I am mentioned"');

	$channel = workspace_direct_first_use_test_method('channelMenu');

	pg_assert_contains("['mentions', t('notify_mentions')]", $channel, 'a channel keeps its three');
}

// The "/" list's words in a direct message: "this conversation", one entry
// per command it offers, and rows that wrap.
function test_workspace_direct_command_rows_text()
{
	$texts = ws_direct_command_texts();

	pg_assert_same(array_keys(ws_direct_commands()), array_keys($texts));
	pg_assert_contains('this conversation', $texts['search']['description']);
	pg_assert_contains('this conversation', $texts['notify']['description']);
	pg_assert_contains('this conversation', $texts['help']['description']);

	foreach ($texts as $key => $text) {
		pg_assert_false(strpos($text['description'], 'this channel') !== false, '/' . $key . ' does not say "this channel"');
		pg_assert_true($text['example'] !== '', '/' . $key . ' has an example');
	}

	pg_assert_false(strpos($texts['notify']['example'], 'mentions') !== false, 'the example uses a choice the bell offers');

	$present = pg_test_function_source('ws_direct_present');

	pg_assert_contains("'command_texts' => ws_direct_command_texts(),", $present);

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace.js');

	pg_assert_contains('var offered = direct ? directCommandRows(BOOT.commands, direct) : BOOT.commands;', $js);
	pg_assert_contains("(item.wrap ? ' ws-picker-wrap' : '')", $js);

	$css = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/css/backend.src.css');

	pg_assert_contains(".ws-picker-item.ws-picker-wrap .ws-picker-meta {\n  flex: 1 0 100%;", $css);
}
