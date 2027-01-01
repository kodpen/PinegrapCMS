<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a guest's room (includes/workspace/guests.php): the message a
 * line answers is quoted to the guest only from the room's current
 * conversation, and a vote reaches only a poll the page lists.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// Function definitions only: nothing in this file runs a query when loaded.
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/guests.php');

/**
 * A quoted message row in room 7 after floor 100.
 */
function ws_guest_rooms_test_quote($fields = array())
{
	return $fields + array('id' => 150, 'channel_id' => 7, 'deleted_at' => 0, 'sender_kind' => 'user', 'sender_id' => 3, 'kind' => 'message');
}

function test_ws_guest_quote_reached_reads_a_line_of_the_current_conversation()
{
	pg_assert_same(true, ws_guest_quote_reached(ws_guest_rooms_test_quote(), 7, 100, array()));
	pg_assert_same(true, ws_guest_quote_reached(ws_guest_rooms_test_quote(array('sender_kind' => 'guest', 'sender_id' => 2)), 7, 100, array()));
	pg_assert_same(true, ws_guest_quote_reached(ws_guest_rooms_test_quote(array('sender_kind' => 'app', 'sender_id' => 9, 'kind' => 'note')), 7, 100, array(9 => array(array(0, 0)))));
}

function test_ws_guest_quote_reached_refuses_a_message_before_the_clear()
{
	// A guest answers an id of the earlier conversation: its words are the team's.
	pg_assert_same(false, ws_guest_quote_reached(ws_guest_rooms_test_quote(array('id' => 100)), 7, 100, array()));
	pg_assert_same(false, ws_guest_quote_reached(ws_guest_rooms_test_quote(array('id' => 40)), 7, 100, array()));
}

function test_ws_guest_quote_reached_refuses_what_the_page_does_not_list()
{
	pg_assert_same(false, ws_guest_quote_reached(null, 7, 100, array()));
	pg_assert_same(false, ws_guest_quote_reached(ws_guest_rooms_test_quote(array('channel_id' => 8)), 7, 100, array()));
	pg_assert_same(false, ws_guest_quote_reached(ws_guest_rooms_test_quote(array('deleted_at' => 5)), 7, 100, array()));
	pg_assert_same(false, ws_guest_quote_reached(ws_guest_rooms_test_quote(array('kind' => 'task')), 7, 100, array()));
	pg_assert_same(false, ws_guest_quote_reached(ws_guest_rooms_test_quote(array('sender_kind' => 'app', 'sender_id' => 4)), 7, 100, array(9 => array(array(0, 0)))));
	pg_assert_same(false, ws_guest_quote_reached(ws_guest_rooms_test_quote(array('sender_kind' => 'system', 'kind' => 'system')), 7, 100, array()));
}

function test_ws_guest_poll_reached_takes_a_poll_of_the_current_conversation()
{
	pg_assert_same(true, ws_guest_poll_reached(array('channel_id' => 7, 'message_id' => 150), array('id' => 150, 'channel_id' => 7, 'deleted_at' => 0), 7, 100));
}

function test_ws_guest_poll_reached_refuses_a_poll_whose_question_was_deleted()
{
	// The panel and the API refuse it too (ws_poll_vote_check()).
	pg_assert_same(false, ws_guest_poll_reached(array('channel_id' => 7, 'message_id' => 150), array('id' => 150, 'channel_id' => 7, 'deleted_at' => 1700000000), 7, 100));
	pg_assert_same(false, ws_guest_poll_reached(array('channel_id' => 7, 'message_id' => 150), null, 7, 100));
}

function test_ws_guest_poll_reached_refuses_another_room_or_an_earlier_conversation()
{
	pg_assert_same(false, ws_guest_poll_reached(array('channel_id' => 8, 'message_id' => 150), array('id' => 150, 'channel_id' => 8, 'deleted_at' => 0), 7, 100));
	pg_assert_same(false, ws_guest_poll_reached(array('channel_id' => 7, 'message_id' => 90), array('id' => 90, 'channel_id' => 7, 'deleted_at' => 0), 7, 100));
	pg_assert_same(false, ws_guest_poll_reached(array('channel_id' => 7, 'message_id' => 150), array('id' => 151, 'channel_id' => 7, 'deleted_at' => 0), 7, 100));
	pg_assert_same(false, ws_guest_poll_reached(null, array('id' => 150, 'channel_id' => 7, 'deleted_at' => 0), 7, 100));
}

function test_ws_guest_link_choice_error_takes_a_one_time_link_and_an_offered_time()
{
	$durations = array(3600 => '1 hour', 604800 => '7 days', 31536000 => '1 year');

	pg_assert_same('', ws_guest_link_choice_error('once', 0, $durations));
	pg_assert_same('', ws_guest_link_choice_error('anything', 0, $durations));
	pg_assert_same('', ws_guest_link_choice_error('timed', 3600, $durations));
	pg_assert_same('', ws_guest_link_choice_error('timed', '604800', $durations));
}

function test_ws_guest_link_choice_error_refuses_a_time_not_offered_or_too_long()
{
	$durations = array(3600 => '1 hour', 604800 => '7 days', 31536000 => '1 year');

	pg_assert_true(ws_guest_link_choice_error('timed', 0, $durations) !== '');
	pg_assert_true(ws_guest_link_choice_error('timed', 120, $durations) !== '');
	// Offered for short links, longer than a guest's link is made for.
	pg_assert_true(ws_guest_link_choice_error('timed', 31536000, $durations) !== '');
}

function test_ws_guest_clean_text_leaves_no_fence_title_or_command_at_a_line_start()
{
	// Each mark taken once left the rest of a doubled one behind.
	pg_assert_same('hello', ws_guest_clean_text('``````hello'));
	pg_assert_same('Warning', ws_guest_clean_text('::::::Warning'));
	pg_assert_same('help', ws_guest_clean_text('//help'));
	pg_assert_same("one\ntwo", ws_guest_clean_text("one\n``` ```two"));
}

function test_ws_guest_clean_text_keeps_marks_inside_a_line()
{
	pg_assert_same('see a/b and ```x```', ws_guest_clean_text('see a/b and ```x```'));
}

function test_ws_guest_cookie_renewed_keeps_an_open_ended_session_in_use()
{
	$now = 1800000000;

	// From a one-time link: no end of its own, idle for 30 days ends it.
	pg_assert_same(true, ws_guest_cookie_renewed(array('expires_at' => 0, 'last_seen_at' => $now - 61), $now));
	pg_assert_same(true, ws_guest_cookie_renewed(array('expires_at' => '0', 'last_seen_at' => $now - 86400 * 29), $now));
}

function test_ws_guest_cookie_renewed_leaves_a_timed_or_just_seen_session()
{
	$now = 1800000000;

	// A timed link's cookie runs to the link's end, set at the claim.
	pg_assert_same(false, ws_guest_cookie_renewed(array('expires_at' => $now + 3600, 'last_seen_at' => $now - 600), $now));
	// Seen within the minute: nothing written, nothing sent.
	pg_assert_same(false, ws_guest_cookie_renewed(array('expires_at' => 0, 'last_seen_at' => $now - 30), $now));
}

function test_ws_guest_signature_mark_changes_with_a_task_card()
{
	$row = array('last_id' => 200, 'total' => 50, 'changed' => 1700000000);

	pg_assert_same('200.50.1700000000', ws_guest_signature_mark($row, 0));
	// A task moved or renamed touches no message: its card's time is in the mark.
	pg_assert_true(ws_guest_signature_mark($row, 3400000000) !== ws_guest_signature_mark($row, 3400000060));
	pg_assert_same('', ws_guest_signature_mark(null, 5));
}

function test_ws_guest_row_shown_lists_a_kept_line()
{
	pg_assert_same('line', ws_guest_row_shown(array('id' => 150, 'deleted_at' => 0), array()));
}

function test_ws_guest_row_shown_draws_a_trace_only_when_it_stayed()
{
	// Deleted after somebody else wrote: the bare line, as the panel draws it.
	pg_assert_same('trace', ws_guest_row_shown(array('id' => 150, 'deleted_at' => 2000), array(150 => true)));
	// Deleted while nobody else had written after it: left out as before.
	pg_assert_same('', ws_guest_row_shown(array('id' => 150, 'deleted_at' => 2000), array()));
	pg_assert_same('', ws_guest_row_shown(array('id' => 150, 'deleted_at' => 2000), array(151 => true)));
}

function test_ws_guest_deleted_sql_reads_deletes_since_the_rule()
{
	pg_assert_same("deleted_at = 0", ws_guest_deleted_sql(0));
	pg_assert_same("(m.deleted_at = 0 OR m.deleted_at >= '1000')", ws_guest_deleted_sql(1000, 'm.'));
}

function test_ws_guest_trace_line_is_bare()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/guests.php');

	pg_assert_contains("'deleted'      => lang('This message was deleted.')", $source, 'the line\'s words are the panel\'s translated text');

	$js = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/workspace_guest.js');
	$start = strpos($js, 'function drawTrace(');
	$part = ($start === false) ? '' : substr($js, $start, 1200);

	pg_assert_contains("t('deleted')", $part, 'the trace line reads "This message was deleted."');
	pg_assert_true(strpos($part, 'pg-guest-tool') === false, 'nothing to act on in a trace line');
	pg_assert_true(strpos($part, 'message.html') === false, 'never the words of the message');
}

// Ending a share or a room that is ended already (a second manager, a drawer
// left open) writes nothing: the end is claimed where ended_at is still 0,
// so no second "stopped sharing" or "ended the conversation" line is posted
// and who ended it and when stay as they were.
function test_ws_guest_end_and_share_end_claim_an_open_share_only()
{
	$body = pg_test_function_source('ws_guest_way_in_close');

	pg_assert_contains("SET ended_at = '\" . \$now . \"', ended_by = '\" . (int) \$viewer['id'] . \"' WHERE id = '\" . (int) \$guest['id'] . \"' AND ended_at = 0\"", $body, 'the end is claimed on an open share');
	pg_assert_contains("if (mysqli_affected_rows(db::\$con) !== 1) {\n        return false;", $body, 'an ended one closes nothing more');

	foreach (array('ws_guest_end', 'ws_channel_share_change') as $function) {
		$body = pg_test_function_source($function);
		$claim = strpos($body, 'if (' . (($function === 'ws_guest_end') ? '!' : '') . 'ws_guest_way_in_close($viewer, $guest,');

		pg_assert_true($claim !== false, $function . ': the end is claimed');
		pg_assert_true($claim < strpos($body, 'ws_guest_way_in_closed_line('), $function . ': claimed before the line is posted');
	}
}

// A guest's room names a task only while the task is in that room's channel.
function test_ws_guest_task_card_reads_a_task_of_the_guests_channel_only()
{
	$task = array('id' => 4, 'channel_id' => 7, 'title' => 'Measure the worktop', 'status' => 'open', 'due_date' => null);
	$card = ws_guest_task_card($task, 7);

	pg_assert_same('Measure the worktop', $card['title']);
	pg_assert_same('', $card['due']);

	foreach (array(array('channel_id' => 8) + $task, array('channel_id' => 0) + $task, null) as $elsewhere) {
		$card = ws_guest_task_card($elsewhere, 7);

		pg_assert_same(lang('This task is no longer in this channel.'), $card['title'], 'the line stands in place of the title');
		pg_assert_same(array('', '', true), array($card['status'], $card['due'], $card['open']), 'nothing of the task is told');
	}
}

function test_ws_guest_messages_draws_its_task_cards_through_the_channel()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/guests.php');

	pg_assert_contains("\$message['task'] = ws_guest_task_card(ws_task((int) \$row['task_id']), \$channel_id);", $source);
	pg_assert_same(1, substr_count($source, "(string) \$task['title']"), 'a task\'s title is read in one place');
}
