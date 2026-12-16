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
	pg_assert_contains("ws_notify(\$user_id, 'call', array(", $send);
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
