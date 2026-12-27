<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the notification of a Workspace call
 * (includes/workspace/call_notice.php): who is told, the line's state and
 * words, that it is sent at once and read on accept or decline, and that
 * opening the conversation does not read it.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notice_places.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_inbox.php');

function workspace_call_notice_test_call(array $over = array())
{
	return $over + array('id' => 9, 'channel_id' => 4, 'started_by' => 2, 'kind' => 'voice', 'state' => 'live', 'started_at' => 1000, 'ended_at' => 0);
}

// In a conversation of two the other person is told; the starter never.
function test_workspace_call_notice_tells_the_other_of_two()
{
	$call = workspace_call_notice_test_call();

	pg_assert_same(array(5), ws_call_notice_to($call, array(2, 5), 1000), 'the other person');
	pg_assert_same(array(5), ws_call_notice_to($call, array(5, 2, 5), 1001), 'each person once');
	pg_assert_same(array(), ws_call_notice_to($call, array(2), 1000), 'nobody else in the channel');
}

// A group's call rings nobody, so nobody is told here; nor of a call
// already over or past its ring.
function test_workspace_call_notice_tells_nobody_in_a_group_or_after_the_ring()
{
	$call = workspace_call_notice_test_call();

	pg_assert_same(array(), ws_call_notice_to($call, array(2, 5, 7), 1000), 'a group of three');
	pg_assert_same(array(), ws_call_notice_to(workspace_call_notice_test_call(array('state' => 'ended')), array(2, 5), 1000), 'an ended call');
	pg_assert_same(array(), ws_call_notice_to($call, array(2, 5), 1000 + WS_CALL_RING), 'past the ring');
	pg_assert_same(array(), ws_call_notice_to(null, array(2, 5), 1000), 'no call');
}

// Ringing while the call rings the person, answered once they were in it,
// missed otherwise.
function test_workspace_call_notice_state()
{
	$call = workspace_call_notice_test_call();

	pg_assert_same('ringing', ws_call_notice_state($call, 5, false, array(2), 2, 1010));
	pg_assert_same('answered', ws_call_notice_state($call, 5, true, array(2, 5), 2, 1010), 'accepted');
	pg_assert_same('answered', ws_call_notice_state(workspace_call_notice_test_call(array('state' => 'ended')), 5, true, array(), 0, 2000), 'accepted, then over');
	pg_assert_same('missed', ws_call_notice_state($call, 5, false, array(2), 2, 1000 + WS_CALL_RING), 'the ring ended unanswered');
	pg_assert_same('missed', ws_call_notice_state(workspace_call_notice_test_call(array('state' => 'ended')), 5, false, array(), 0, 1010), 'the caller hung up');
	pg_assert_same('missed', ws_call_notice_state(null, 5, false, array(), 0, 1010), 'the call is gone');
}

function test_workspace_call_notice_words()
{
	pg_assert_same(array('title' => 'Ada is calling you', 'body' => 'Voice call'), ws_call_notice_words('ringing', 'voice', 'Ada'));
	pg_assert_same(array('title' => 'Ada is calling you', 'body' => 'Video call'), ws_call_notice_words('ringing', 'video', 'Ada'));
	pg_assert_same(array('title' => 'Ada called you', 'body' => 'Missed voice call'), ws_call_notice_words('missed', 'voice', 'Ada'));
	pg_assert_same(array('title' => 'Ada called you', 'body' => 'Missed video call'), ws_call_notice_words('missed', 'video', 'Ada'));
	pg_assert_same(array('title' => 'Ada called you', 'body' => 'Voice call'), ws_call_notice_words('answered', 'voice', 'Ada'));
}

// The line is written when the call starts, read on accept and decline,
// sent with no chat wait, and drawn from the call's state.
function test_workspace_call_notice_wiring()
{
	$start = pg_test_function_source('ws_call_start');
	pg_assert_contains('$line_id = ws_call_line_post_started(', $start);
	pg_assert_contains('ws_call_notice_send(ws_call($call_id), $channel, $line_id);', $start);

	pg_assert_contains('ws_call_notice_read((int) $party[\'id\'], $call);', pg_test_function_source('ws_call_join'), 'accepted');

	$decline = pg_test_function_source('ws_call_decline');
	pg_assert_true(strpos($decline, 'ws_call_notice_read(') < strpos($decline, 'ws_call_end_row($call'), 'declined: read before the call ends');

	$send = pg_test_function_source('ws_call_notice_send');
	pg_assert_contains('ws_call_notice_send_to($user_id, $call, $line_id, $group)', $send);
	pg_assert_contains("ws_notify((int) \$user_id, 'call', array(", pg_test_function_source('ws_call_notice_send_to'));
	pg_assert_contains('ws_channel_is_guest($channel)', $send, 'a guest room rings nobody');
	pg_assert_false(strpos($send, 'quiet') !== false, 'the devices are woken');
	pg_assert_false(strpos($send, 'notify_level') !== false || strpos($send, 'ws_channel_notify') !== false, 'the conversation\'s level is not asked');

	// The chat's wait is for a mention, a guest's message and an answer.
	pg_assert_false(strpos(pg_test_function_source('ws_notify'), "'call'") !== false, 'no chat wait for a call');

	$read = pg_test_function_source('ws_call_notice_read');
	pg_assert_contains("kind = 'call'", $read);
	pg_assert_contains("AND created_at >= '\" . (int) \$call['started_at']", $read, 'only this call\'s line: a missed call before it stays unread');
	pg_assert_contains("case 'call':", pg_test_function_source('ws_inbox_describe'));
	pg_assert_contains("(\$row['kind'] === 'call') && (!function_exists('ws_calls_on') || !ws_calls_on())", pg_test_function_source('ws_inbox_row_visible'), 'with calls off nothing shows');
}

// Opening the conversation reads every line but a call's.
function test_workspace_call_notice_not_read_by_opening_the_channel()
{
	pg_assert_contains("kind <> 'call'", ws_channel_notices_condition(4, 5, 100));
}

// The line counts on the bell alone, and the API gives its state.
function test_workspace_call_notice_places_and_api()
{
	pg_assert_same('', ws_notice_tool_kinds()['call'] ?? null);
	pg_assert_same('string?', ws_api_inbox_schema()['call_state'] ?? null);
	pg_assert_contains("'call_state'        => isset(\$described['call_state'])", pg_test_function_source('ws_api_inbox_present'));
}

// A group's call rings nobody: each member but the starter is told it
// started, save those who set the channel's notifications to nothing.
function test_workspace_call_notice_group_tells_each_member()
{
	$call = workspace_call_notice_test_call();

	pg_assert_same(array(5, 7), ws_call_notice_group_to($call, array(2 => 'all', 5 => 'mentions', 7 => 'all')), 'every member but the starter');
	pg_assert_same(array(5), ws_call_notice_group_to($call, array(2 => 'all', 5 => 'all', 7 => 'none')), 'not where the channel says nothing');
	pg_assert_same(array(), ws_call_notice_group_to($call, array(2 => 'all', 5 => 'all')), 'a conversation of two is rung, not told');
	pg_assert_same(array(), ws_call_notice_group_to(workspace_call_notice_test_call(array('state' => 'ended')), array(2 => 'all', 5 => 'all', 7 => 'all')), 'an ended call');
	pg_assert_same(array(), ws_call_notice_group_to(null, array(2 => 'all', 5 => 'all', 7 => 'all')), 'no call');
}

// A group's line is started while the call is on and ended after: nobody
// misses a group's call, joined or not.
function test_workspace_call_notice_group_state_and_words()
{
	$call = workspace_call_notice_test_call();

	pg_assert_same('started', ws_call_notice_state($call, 5, false, array(2), 3, 1010));
	pg_assert_same('started', ws_call_notice_state($call, 5, false, array(2), 3, 1000 + WS_CALL_RING), 'past the 45 s, still on');
	pg_assert_same('started', ws_call_notice_state($call, 5, true, array(2, 5), 4, 1010), 'joined');
	pg_assert_same('ended', ws_call_notice_state(workspace_call_notice_test_call(array('state' => 'ended')), 5, false, array(), 3, 2000), 'over, never missed');
	pg_assert_same('ended', ws_call_notice_state(null, 5, false, array(), 3, 2000), 'the call is gone');

	pg_assert_same(array('title' => 'Ada started a voice call', 'body' => '#team'), ws_call_notice_words('started', 'voice', 'Ada', '#team'));
	pg_assert_same(array('title' => 'Ada started a video call', 'body' => '#team'), ws_call_notice_words('started', 'video', 'Ada', '#team'));
	pg_assert_same(array('title' => 'Ada started a voice call', 'body' => 'Ended'), ws_call_notice_words('ended', 'voice', 'Ada', '#team'));

	pg_assert_same('bi-camera-video', ws_call_notice_icon('started', 'video'));
	pg_assert_same('bi-telephone', ws_call_notice_icon('ended', 'video'));
	pg_assert_same('bi-telephone-x', ws_call_notice_icon('missed', 'voice'));
	pg_assert_same('bi-telephone', ws_call_notice_icon('ringing', 'voice'));
}

// A group's line waits the chat's minute while the person has the
// Workspace open, as any line; one line a call, written at its start.
function test_workspace_call_notice_group_wiring()
{
	$send = pg_test_function_source('ws_call_notice_send');

	pg_assert_contains('ws_call_notice_group_to($call, $notify)', $send);
	pg_assert_contains('ws_call_notice_send_to($user_id, $call, $line_id, $group)', $send, 'the chat\'s wait for a group only');
	pg_assert_contains("'chat_wait'  => (bool) \$chat_wait,", pg_test_function_source('ws_call_notice_send_to'));
	pg_assert_contains("!empty(\$data['chat_wait'])", pg_test_function_source('ws_notify'));
	pg_assert_false(strpos(pg_test_function_source('ws_call_join'), 'ws_call_notice_send') !== false, 'joining writes no line');
}

// Opening a group's channel reads its call line; a conversation of two's
// stays for Accept or Decline.
function test_workspace_call_notice_group_read_by_opening()
{
	pg_assert_false(strpos(ws_channel_notices_condition(4, 5, 100, true), "'call'") !== false, 'a group reads its call line');
	pg_assert_contains("kind <> 'call'", ws_channel_notices_condition(4, 5, 100, false));
	pg_assert_contains('ws_call_channel_people($channel_id) > 2', pg_test_function_source('ws_channel_notices_read'));
}

// The group's silent card: new, not full, not to the starter or one in it.
function test_workspace_call_group_card()
{
	$call = workspace_call_notice_test_call();

	pg_assert_true(ws_call_group_card($call, 5, array(2), 1, 3, 1010));
	pg_assert_true(ws_call_group_card($call, 5, array(2, 7), 3, 6, 1010), 'three of four in it');
	pg_assert_false(ws_call_group_card($call, 5, array(2, 7, 8), 4, 6, 1010), 'full');
	pg_assert_false(ws_call_group_card($call, 5, array(2, 5), 2, 3, 1010), 'already in it');
	pg_assert_false(ws_call_group_card($call, 2, array(2), 1, 3, 1010), 'the starter');
	pg_assert_false(ws_call_group_card($call, 5, array(2), 1, 2, 1010), 'a conversation of two rings instead');
	pg_assert_false(ws_call_group_card($call, 5, array(2), 1, 3, 1000 + WS_CALL_RING), 'after 45 s');
	pg_assert_false(ws_call_group_card(workspace_call_notice_test_call(array('state' => 'ended')), 5, array(), 0, 3, 1010), 'ended');
	pg_assert_false(ws_call_rings($call, 5, array(2), 3, 1010), 'and a group is still rung by nobody');

	$for = pg_test_function_source('ws_call_rings_for');

	pg_assert_contains("((string) \$call['my_notify'] !== 'none') && ws_call_group_card(", $for, 'no card where the channel says nothing');
	pg_assert_contains("'group'      => true,", $for);
	pg_assert_contains("ws_call_notice_words('started'", $for, 'the card says what the line says');
}
