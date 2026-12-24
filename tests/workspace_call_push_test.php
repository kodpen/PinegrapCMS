<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the road a Workspace call's notification takes to a phone, one
 * pure step at a time: who a call of two tells, with the row as the database
 * gives it; no quiet-hours wait for a person who set none; the bell's ladder
 * letting a call's line through; and the push's urgency, high for a call.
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
require_once(PG_FUNCTIONS_DIR . '/includes/push.php');
require_once(PG_FUNCTIONS_DIR . '/includes/notifications.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/quiet_hours.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// The call's row as db_item() gives it: every value a string.
function test_workspace_call_push_line_written_for_a_row_of_strings()
{
	$call = array('id' => '31', 'channel_id' => '7', 'started_by' => '3', 'kind' => 'voice', 'state' => 'live', 'started_at' => '1797543000', 'ended_at' => '0');

	pg_assert_same(array(8), ws_call_notice_to($call, array(3, 8), 1797543000), 'the other of two is told at the start');
	pg_assert_same(array(8), ws_call_notice_to($call, array('8', '3'), 1797543001), 'member ids as strings');
	pg_assert_true(ws_call_rings($call, 8, array(3), 2, 1797543000), 'the call rings the other person at its start');
	pg_assert_same(array(), ws_call_notice_to($call, array(3, 8, 9), 1797543000), 'three rows: a group, told by ws_call_notice_group_to()');
}

// No quiet hours set: the push waits for nothing, at 00:30 in Istanbul too.
function test_workspace_call_push_no_quiet_hours_no_wait()
{
	$at = 1797543000; // 2026-12-18 00:30 in Europe/Istanbul

	foreach (array(null, '', 'null', '{}', '{"start":"","end":""}') as $setting) {
		pg_assert_same(0, pg_quiet_hours_left($setting, 'Europe/Istanbul', 31, $at), var_export($setting, true));
	}

	pg_assert_false(pg_quiet_hours_push_held('ws', 0), 'a row due with no range left goes');
}

// The bell's ladder lets a call's line through while the Workspace is on.
function test_workspace_call_push_line_through_the_ladder()
{
	pg_assert_true(pg_notification_ws_kind_through('call', true, array()), 'with the Workspace on');
	pg_assert_false(pg_notification_ws_kind_through('call', false, array('flow_finished')), 'with it off a call is not written anyway');
}

// A wake-up for a call goes with Urgency high, everything else normal.
function test_workspace_call_push_urgency()
{
	pg_assert_same('high', pg_push_urgency(array('call')));
	pg_assert_same('high', pg_push_urgency(array('mention', 'call')), 'a call among other lines');
	pg_assert_same('normal', pg_push_urgency(array('mention')));
	pg_assert_same('normal', pg_push_urgency(array()), 'a panel notification or a chat message');
	pg_assert_same('normal', pg_push_urgency(null));
}

// The queue sends the urgency of the lines due, and the header carries it.
function test_workspace_call_push_urgency_wiring()
{
	pg_assert_contains('pg_push_notify_user($user_id, pg_push_urgency(pg_push_queue_ws_kinds($relevant_rows)), $relevant_rows)', pg_test_function_source('pg_push_queue_run'));
	pg_assert_contains('pg_push_send_to_subscription($subscription, (int) $badge, $urgency)', pg_test_function_source('pg_push_notify_user'));
	pg_assert_contains("'Urgency: ' . ((\$urgency === 'high') ? 'high' : 'normal')", pg_test_function_source('pg_push_send_to_subscription'));
	pg_assert_contains("(string) (\$row['source'] ?? '') === 'ws'", pg_test_function_source('pg_push_queue_ws_kinds'), 'only Workspace rows name an inbox line');
}
