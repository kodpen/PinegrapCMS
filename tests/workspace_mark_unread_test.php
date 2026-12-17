<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Mark as unread" on a Workspace message (ws_channel_unread_mark(),
 * includes/workspace/channels.php): where the person's read mark is set,
 * where it is refused, the panel action, the Site API route and the screen
 * holding the mark.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/actions.php');
require_once(PG_FUNCTIONS_DIR . '/includes/panel/actions.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function workspace_mark_unread_test_message($id, $extra = array())
{
	return array_merge(array('id' => $id, 'channel_id' => 7, 'kind' => 'message', 'sender_kind' => 'user', 'sender_id' => 3), $extra);
}

// The body of one method of the channel screen in workspace.js, or ''.
function workspace_mark_unread_test_method($name)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace.js'));

	if (!preg_match('/\n        ' . preg_quote($name, '/') . ': function \([^)]*\) \{\n(.*?)\n        \},\n/s', $source, $match)) {
		return '';
	}

	return $match[1];
}

// The mark goes to the message before the chosen one, backwards as well as
// forwards: the chosen message and all after it count as unread.
function test_workspace_mark_unread_sets_the_mark_before_the_message()
{
	$channel = array('id' => 7, 'kind' => 'public');
	$member = array('channel_id' => 7, 'user_id' => 3, 'last_read_id' => 500);

	pg_assert_same(156, ws_channel_unread_mark($channel, $member, workspace_mark_unread_test_message(157)));
	pg_assert_same(156, ws_channel_unread_mark($channel, $member, workspace_mark_unread_test_message('157', array('channel_id' => '7'))), 'ids as the database gives them');
	pg_assert_same(0, ws_channel_unread_mark($channel, $member, workspace_mark_unread_test_message(1)), 'the very first message');
	pg_assert_same(156, ws_channel_unread_mark($channel, array('last_read_id' => 10) + $member, workspace_mark_unread_test_message(157)), 'a mark behind the message moves forward to it');
	pg_assert_same(156, ws_channel_unread_mark($channel, $member, workspace_mark_unread_test_message(157, array('sender_id' => 9))), 'somebody else\'s message too');

	// A discussion, a direct message and a guest's room have it as well.
	foreach (array('private', 'thread', 'direct', 'guest') as $kind) {
		pg_assert_same(156, ws_channel_unread_mark(array('id' => 7, 'kind' => $kind), $member, workspace_mark_unread_test_message(157)), $kind);
	}
}

// Nobody outside the channel keeps a mark; a system line, a message of
// another channel or of an earlier version is not offered; a talk with an
// assistant and a mailbox's room have no such entry.
function test_workspace_mark_unread_refuses()
{
	$channel = array('id' => 7, 'kind' => 'public');
	$member = array('channel_id' => 7, 'user_id' => 3, 'last_read_id' => 500);

	pg_assert_true(is_string(ws_channel_unread_mark($channel, null, workspace_mark_unread_test_message(157))), 'not a member');
	pg_assert_true(is_string(ws_channel_unread_mark($channel, $member, null)), 'no message');
	pg_assert_true(is_string(ws_channel_unread_mark($channel, $member, workspace_mark_unread_test_message(157, array('channel_id' => 8)))), 'another channel\'s message');
	pg_assert_true(is_string(ws_channel_unread_mark($channel, $member, workspace_mark_unread_test_message(157, array('kind' => 'system')))), 'a system line');
	pg_assert_true(is_string(ws_channel_unread_mark($channel, $member, workspace_mark_unread_test_message(157, array('sender_kind' => 'system')))), 'a line the system wrote');
	pg_assert_true(is_string(ws_channel_unread_mark($channel, $member, workspace_mark_unread_test_message(157), 157)), 'a message of an earlier version');
	pg_assert_same(158, ws_channel_unread_mark($channel, $member, workspace_mark_unread_test_message(159), 157), 'the first message after the floor');

	foreach (array('assistant', 'mailbox') as $kind) {
		pg_assert_true(is_string(ws_channel_unread_mark(array('id' => 7, 'kind' => $kind), $member, workspace_mark_unread_test_message(157))), $kind);
	}
}

// The writer sets the person's own mark only: no GREATEST(), no other row,
// no notification line.
function test_workspace_mark_unread_writes_the_own_mark_only()
{
	$source = pg_test_function_source('ws_channel_mark_unread');

	pg_assert_contains('UPDATE ws_channel_members SET last_read_id = ', $source);
	pg_assert_contains("AND user_id = '\" . (int) \$user_id . \"'", $source, 'the person\'s own row');
	pg_assert_false(strpos($source, 'GREATEST') !== false, 'the mark moves back');
	pg_assert_false(strpos($source, 'ws_inbox') !== false, 'no notification changes');

	$check = pg_test_function_source('ws_channel_unread_check');

	pg_assert_contains('ws_channel_unread_mark($channel, ws_channel_membership(', $check);
	pg_assert_contains('ws_channel_floor(', $check);
}

// The panel's action: the check, then the write; the workspace door.
function test_workspace_mark_unread_is_a_panel_action()
{
	$actions = pg_test_function_source('ws_handle_action');
	$start = strpos($actions, "case 'ws_channel_unread':");

	pg_assert_true($start !== false, 'the action is handled');

	$case = substr($actions, $start, 900);

	pg_assert_contains('ws_channel_unread_check($viewer, $channel, ', $case);
	pg_assert_true(strpos($case, 'ws_channel_unread_check(') < strpos($case, 'ws_channel_mark_unread('), 'checked before it is written');

	$row = pg_panel_action('ws_channel_unread');

	pg_assert_same('pg_panel_ws', $row['handler'], 'the workspace door, with its session and member checks');
	pg_assert_true($row['token'], 'the form token is checked');
}

// Opening the same channel again while its mark is held (a jump to a
// message in it) reads nothing.
function test_workspace_mark_unread_open_can_keep_the_mark()
{
	$actions = pg_test_function_source('ws_handle_action');
	$case = substr($actions, strpos($actions, "case 'ws_channel_open':"));
	$case = substr($case, 0, strpos($case, "case 'ws_brief_recap':"));

	pg_assert_contains("empty(\$request['keep_unread'])", $case);
}

// The Site API does it by the same function: POST /workspace/channels/{id}/unread.
function test_workspace_mark_unread_api_route()
{
	$found = null;

	foreach (ws_api_routes() as $route) {
		if ($route['id'] === 'workspace.channels.unread') {
			$found = $route;
		}
	}

	pg_assert_true(is_array($found), 'the route is declared');
	pg_assert_same('POST', $found['method']);
	pg_assert_same('/workspace/channels/{id}/unread', $found['path']);
	pg_assert_same('workspace:write', $found['scope']);
	pg_assert_true(!empty($found['dry_run']), 'it takes dry_run');

	$source = pg_test_function_source($found['handler']);

	pg_assert_true(strpos($source, 'ws_api_direct_reads_open();') < strpos($source, 'ws_api_viewer()'), 'a direct message is open to it');
	pg_assert_contains('ws_api_person_only();', $source);
	pg_assert_contains('ws_channel_unread_check($viewer, $channel, ', $source);
	pg_assert_true(strpos($source, 'api_dry_run_stop(') < strpos($source, 'ws_channel_mark_unread('), 'the dry run stops before the write');
}

// The menu's entry in a channel, a discussion and a direct message, for a
// member only and not on a system line; the screen then holds the mark.
function test_workspace_mark_unread_on_the_screen()
{
	foreach (array('messageActions', 'directActions') as $method) {
		$body = workspace_mark_unread_test_method($method);

		pg_assert_contains("label: t('mark_unread')", $body, $method);
		pg_assert_contains('self.unreadOffered(message)', $body, $method);
	}

	$offered = workspace_mark_unread_test_method('unreadOffered');

	pg_assert_contains('self.channel.joined', $offered, 'a reader who has not joined has no mark to move');
	pg_assert_contains("message.kind !== 'system'", $offered);

	$sync = workspace_mark_unread_test_method('sync');

	pg_assert_contains('!self.heldUnread', $sync, 'a held mark is not read again by the next look');

	$send = workspace_mark_unread_test_method('send');

	pg_assert_contains('self.heldUnread = false;', $send, 'writing in it reads it again');
}
