<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the door's entries of a series whose days move
 * (includes/fn/event_checkins_moved.php): an entry stays with its day, never
 * marks a coming date as entered, and a ticket has one entry a date. The
 * three places that move an event ask it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/event_checkins_moved.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/event_checkins_moved.php');
}

function event_checkins_moved_test_weeks($start, $count = 6)
{
	return pg_calendar_event_recurrence_dates($start, $count - 1, 'week', array(), '');
}

function event_checkins_moved_test_entry($id, $ticket, $number)
{
	return array('id' => (string) $id, 'ticket_id' => (string) $ticket, 'recurrence_number' => (string) $number);
}

// A course moved by a week keeps each evening entered, and nobody is entered on the coming one.
function test_event_checkins_moved_go_with_their_day()
{
	$before = event_checkins_moved_test_weeks('2026-12-14');
	$after = event_checkins_moved_test_weeks('2026-12-21');

	// Ticket 4 came on the 14th and the 21st, ticket 5 on the 14th alone,
	// ticket 6 on the 21st alone.
	$plan = pg_event_checkins_moved(array(
		event_checkins_moved_test_entry(1, 4, 0),
		event_checkins_moved_test_entry(2, 4, 1),
		event_checkins_moved_test_entry(3, 5, 0),
		event_checkins_moved_test_entry(4, 6, 1),
	), $before, $after, '2026-12-28');

	pg_assert_same(array(2 => 0, 4 => 0), $plan['move']);
	pg_assert_same(array(1), $plan['drop']);
}

// An entry whose day is gone is dropped when its number is today or to come.
function test_event_checkins_moved_whose_day_is_gone()
{
	$before = event_checkins_moved_test_weeks('2026-12-14');
	$entries = array(event_checkins_moved_test_entry(1, 4, 0), event_checkins_moved_test_entry(2, 4, 1));

	// Mondays become Tuesdays: the first evening is over either way.
	pg_assert_same(array('move' => array(), 'drop' => array(2)),
		pg_event_checkins_moved($entries, $before, event_checkins_moved_test_weeks('2026-12-15'), '2026-12-22'));
	pg_assert_same(array('move' => array(), 'drop' => array()),
		pg_event_checkins_moved($entries, $before, event_checkins_moved_test_weeks('2026-12-15'), '2026-12-23'));
}

// Moved back a week, and saved with the same days.
function test_event_checkins_moved_back_or_not_at_all()
{
	$before = event_checkins_moved_test_weeks('2026-12-21');
	$entries = array(event_checkins_moved_test_entry(1, 4, 0), event_checkins_moved_test_entry(2, 4, 1));

	pg_assert_same(array('move' => array(1 => 1, 2 => 2), 'drop' => array()),
		pg_event_checkins_moved($entries, $before, event_checkins_moved_test_weeks('2026-12-14'), '2026-12-28'));
	pg_assert_same(array('move' => array(), 'drop' => array()), pg_event_checkins_moved($entries, $before, $before, '2026-12-28'));
	pg_assert_same(array('move' => array(), 'drop' => array()),
		pg_event_checkins_moved($entries, $before, event_checkins_moved_test_weeks('2026-12-21', 9), '2026-12-28'));
}

// The event screen, the API and the Workspace read the days before the event is saved and follow after.
function test_event_checkins_moved_asked_by_every_writer()
{
	foreach (array(
		'edit_calendar_event.php'                => '"UPDATE calendar_events',
		'includes/api/resources/calendars.php'   => 'api_exec("UPDATE calendar_events SET " . implode',
		'includes/workspace/changes.php'         => 'db_q("UPDATE calendar_events SET " . implode',
	) as $file => $write) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		$at = strpos($source, $write);
		$before = strpos($source, 'pg_event_checkins_before(');
		$follow = strpos($source, 'pg_event_checkins_follow(');

		pg_assert_true(($at !== false) && ($before !== false) && ($before < $at), $file . ' reads the days first');
		pg_assert_true(($follow !== false) && ($follow > $at), $file . ' follows after the save');
	}
}
