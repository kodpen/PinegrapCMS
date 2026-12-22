<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A Workspace change to a calendar event that moves its times is checked
 * against the rooms it books, as the event screen and the external API
 * check it: ws_change_calendar_event_move() says whether the stored times
 * change and to what, ws_change_calendar_event_room_refusal() refuses a
 * repeating event that books a room and a room another event holds.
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

function workspace_change_calendar_room_test_record()
{
	return array('id' => '7', 'start_time' => '2026-12-16 10:00:00', 'end_time' => '2026-12-16 12:00:00', 'recurrence' => '0', 'name' => 'B');
}

// Moving the start and end gives the times the row will hold.
function test_workspace_change_calendar_event_move_gives_new_times()
{
	$move = ws_change_calendar_event_move(workspace_change_calendar_room_test_record(), array('start_time' => '2026-12-15 10:30:00', 'end_time' => '2026-12-15 11:30:00'));

	pg_assert_same(array('2026-12-15 10:30:00', '2026-12-15 11:30:00'), $move, 'both times moved');
}

// One time sent keeps the other stored one.
function test_workspace_change_calendar_event_move_keeps_the_unsent_time()
{
	$move = ws_change_calendar_event_move(workspace_change_calendar_room_test_record(), array('end_time' => '2026-12-16 13:00:00'));

	pg_assert_same(array('2026-12-16 10:00:00', '2026-12-16 13:00:00'), $move, 'start kept, end moved');
}

// The same times, a name alone or all_day alone move nothing.
function test_workspace_change_calendar_event_move_is_null_when_times_stay()
{
	$record = workspace_change_calendar_room_test_record();

	pg_assert_same(null, ws_change_calendar_event_move($record, array('start_time' => '2026-12-16 10:00:00')), 'same start');
	pg_assert_same(null, ws_change_calendar_event_move($record, array('name' => 'C', 'all_day' => true)), 'no time sent');
}

// A new event books no room yet; nothing to check.
function test_workspace_change_calendar_event_move_is_null_for_a_new_event()
{
	pg_assert_same(null, ws_change_calendar_event_move(null, array('start_time' => '2026-12-15 10:30:00')), 'create');
}

// ws_change_check() asks the room check for a calendar event.
function test_workspace_change_check_asks_the_room_check()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
	$start = strpos($source, "case 'calendar_event':\n            if (\$action === 'delete')");

	pg_assert_true($start !== false, 'the calendar_event branch of ws_change_check()');
	pg_assert_contains('ws_change_calendar_event_room_refusal(', substr($source, $start, 2500), 'room check in the branch');
}
