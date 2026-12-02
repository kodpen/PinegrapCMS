<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the chat in the Workspace's frame: which mount a person gets
 * (the chat page or the frame), where the chat page's addresses lead a
 * person of the frame, the talk workspace.php opens, the list's "Site
 * visitors" section and its gate, New direct message's "Other accounts",
 * and the counts that make slot 23's sum.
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
require_once(PG_FUNCTIONS_DIR . '/chat.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function chat_frame_mount_js($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/' . $file);
}

// A person of the team whose menu draws slot 23 gets the frame; anybody
// else keeps the chat's page and its "Chat" row.
function test_chat_frame_mount_for()
{
	pg_assert_same('frame', pg_chat_mount_for(true, true, false), 'team, Workspace on');
	pg_assert_same('frame', pg_chat_mount_for(true, false, true), 'team, Workspace off, direct messages on');
	pg_assert_same('frame', pg_chat_mount_for(true, true, true), 'team, both on');
	pg_assert_same('page', pg_chat_mount_for(true, false, false), 'team, nothing of the frame');
	pg_assert_same('page', pg_chat_mount_for(false, true, true), 'an account outside the team');

	$viewer = pg_test_function_source('pg_chat_viewer_mount');

	pg_assert_contains("ws_rights(\$user)", $viewer, 'the team is ws_rights()');
	pg_assert_contains('ws_direct_on()', $viewer, 'and the direct messages\' switch');
}

// The chat page sends a person of the frame on: a conversation to its
// talk, an account to a new talk, anything else to the frame.
function test_chat_frame_url()
{
	$base = '/pinegrap/workspace.php';

	pg_assert_same($base . '?chat=12', pg_chat_frame_url($base, array('chat' => '12')));
	pg_assert_same($base . '?chat_with=7', pg_chat_frame_url($base, array('with' => '7')));
	pg_assert_same($base . '?chat=12', pg_chat_frame_url($base, array('chat' => '12', 'with' => '7')), 'the conversation first');
	pg_assert_same($base, pg_chat_frame_url($base, array()));
	pg_assert_same($base, pg_chat_frame_url($base, array('chat' => 'x', 'with' => '-3')), 'nothing that is no id');

	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/conversations.php');

	pg_assert_contains("if (pg_chat_viewer_mount(\$user) === 'frame') {", $page, 'the page asks the mount');
	pg_assert_true(strpos($page, 'pg_chat_direct_url(') < strpos($page, 'pg_chat_viewer_mount('), 'a teammate\'s ?with=N goes to the direct message first');
}

// workspace.php opens a talk of the chat's by address, with the Workspace
// on or off.
function test_chat_frame_talk_asked()
{
	pg_assert_same(array('chat' => 5, 'with' => 0), ws_chat_talk_asked(array('chat' => '5'), true));
	pg_assert_same(array('chat' => 'ai', 'with' => 0), ws_chat_talk_asked(array('chat' => 'ai'), true));
	pg_assert_same(array('chat' => 0, 'with' => 9), ws_chat_talk_asked(array('chat_with' => '9'), true));
	pg_assert_same(null, ws_chat_talk_asked(array('chat' => '5'), false), 'chat off');
	pg_assert_same(null, ws_chat_talk_asked(array('channel' => '5'), true), 'nothing of the chat');
	pg_assert_same(null, ws_chat_talk_asked(array('chat' => 'nope'), true), 'no id');

	pg_assert_true(ws_talks_address_allowed(array('chat' => '5')), 'Workspace off: a talk');
	pg_assert_true(ws_talks_address_allowed(array('chat_with' => '9')), 'Workspace off: a new talk');
	pg_assert_false(ws_talks_address_allowed(array('chat' => '5', 'view' => 'home')), 'but no view beside it');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/workspace.php');

	pg_assert_contains("'chat_talk'    => ws_chat_talk_asked(\$_GET, pg_chat_enabled()),", $screen, 'the config carries the talk');
	pg_assert_true(strpos($screen, 'pg_chat_frame_assets()') < strpos($screen, 'ws_screen_assets('), 'the chat script comes before the screen\'s');

	$js = chat_frame_mount_js('workspace.js');

	pg_assert_contains("parts: 'talk',", $js, 'the screen mounts the talk alone');
	pg_assert_contains('self.showChat(CFG.chat_talk);', $js, 'when the address asks for it');
}

// The section holds the chat's rows, drawn by the chat's own script, while
// the chat is on; its count is the chat's part of the row.
function test_chat_frame_section_gate()
{
	$side = pg_test_function_source('ws_side_chat');

	pg_assert_contains('if (!pg_chat_enabled()) {', $side, 'chat off: no section');
	pg_assert_contains("'config' => pg_chat_page_config(),", $side, 'the script\'s settings');
	pg_assert_contains("'unread' => (int) pg_chat_unread_total(),", $side, 'the count the menu row adds');
	pg_assert_contains("'chat'     => ws_side_chat(),", pg_test_function_source('ws_side_payload'), 'Workspace on');
	pg_assert_contains("'chat'     => ws_side_chat(),", pg_test_function_source('ws_side_talks_payload'), 'Workspace off');

	$list = chat_frame_mount_js('workspace_side.js');

	pg_assert_contains("sectionToggle(visitorsHead, 'visitors', t('dm_visitors'), '', visitorsShut, countBadge(data.chat.unread, false));", $list, 'its own head and count');
	pg_assert_contains("parts: 'list',", $list, 'the chat draws the rows');
	pg_assert_contains('paintRowBadge(rowSum(current()));', $list, 'its count moves the row');
	pg_assert_contains('(data.chat && data.chat.unread)', $list, 'the row is the list\'s sum');
	pg_assert_false(strpos($list, 'ws-side-visitors no-popover') !== false, 'no row to the chat page');
}

// The chat's mounts: the page both parts and its doors, the frame one part
// whose count goes to the list instead of the chat's own row.
function test_chat_frame_chat_mounts()
{
	$js = chat_frame_mount_js('chat_backend.src.js');

	pg_assert_contains("window.PGChat = { mount: pgChatMount };", $js);
	pg_assert_contains("pgChatMount({ root: pageRoot, parts: 'both' });", $js, 'the page mounts both');
	pg_assert_contains("var hasList = (parts !== 'talk');", $js);
	pg_assert_contains("var hasTalk = (parts !== 'list');", $js);
	pg_assert_contains("frame.count(count);", $js, 'the frame\'s count goes to the list');
	pg_assert_contains("frame.leave();", $js, 'leaving a talk goes back to the Workspace');
	pg_assert_contains("if ((frame.chat === 'ai') && config.ai) {", $js, 'staff\'s AI Chat in the frame');
	// The rows count what pg_chat_unread_total() counts.
	pg_assert_contains("return !!conversation.unread && (conversation.status !== 'closed') && mine;", $js);
	// The lines are a channel's.
	foreach (array("'ws-msg-avatar'", "'ws-msg-main'", "'ws-msg-meta'", "'ws-msg-body pg-chat-text'", "'ws-msg-system'") as $class) {
		pg_assert_contains($class, $js, $class);
	}
}

// "Other accounts" for staff only.
function test_chat_frame_other_accounts()
{
	pg_assert_true(ws_direct_others_offered(0, true), 'administrator');
	pg_assert_true(ws_direct_others_offered(2, true), 'manager');
	pg_assert_false(ws_direct_others_offered(3, true), 'a user with the Workspace right');
	pg_assert_false(ws_direct_others_offered(1, false), 'chat off');

	$js = chat_frame_mount_js('workspace.js');

	pg_assert_contains("t('dm_others')", $js);
	pg_assert_contains("'?chat_with=' + parseInt(person.id, 10)", $js, 'a chat conversation in the frame');
}

// Slot 23's "Chat" form carries the phone's dot.
function test_chat_frame_menu_dot()
{
	$menu = pg_test_function_source('output_menu');

	pg_assert_contains("\$menu_items[23]['chat_dot'] = \$ws_menu_talks;", $menu);
	pg_assert_contains("' data-pg-chat-dot'", $menu);
	pg_assert_contains("row.hasAttribute('data-pg-chat-dot')", chat_frame_mount_js('workspace_side.js'));
	pg_assert_contains("document.querySelector('[data-pg-chat-dot]')", chat_frame_mount_js('backend.src.js'));
}
