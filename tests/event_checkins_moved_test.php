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

// An event made a series: a ticket used on its one evening is entered on that day, wherever it stands in the series.
function test_event_checkins_moved_used_before_the_series()
{
	$used = array(
		array('id' => -4, 'ticket_id' => 4, 'recurrence_number' => 0, 'day' => '2026-12-28'),
		array('id' => -5, 'ticket_id' => 5, 'recurrence_number' => 0, 'day' => '2026-12-28'),
	);

	pg_assert_same(array('move' => array(), 'drop' => array()),
		pg_event_checkins_moved($used, array(), event_checkins_moved_test_weeks('2026-12-28'), '2026-12-28'));
	pg_assert_same(array('move' => array(-4 => 2, -5 => 2), 'drop' => array()),
		pg_event_checkins_moved($used, array(), event_checkins_moved_test_weeks('2026-12-14'), '2026-12-28'));

	// The series starts on a later day: nobody was there yet.
	pg_assert_same(array('move' => array(), 'drop' => array(-4, -5)),
		pg_event_checkins_moved($used, array(), event_checkins_moved_test_weeks('2027-01-04'), '2026-12-28'));
}

// Two entries of a ticket told to be of one day stay one a date.
function test_event_checkins_moved_one_entry_a_date()
{
	pg_assert_same(array('move' => array(-4 => 1), 'drop' => array(7)),
		pg_event_checkins_moved(array(
			array('id' => -4, 'ticket_id' => 4, 'recurrence_number' => 0, 'day' => '2026-12-21'),
			array('id' => 7, 'ticket_id' => 4, 'recurrence_number' => 1, 'day' => '2026-12-21'),
		), array(), event_checkins_moved_test_weeks('2026-12-14'), '2026-12-28'));
}

// A series made one event: the date of the series that is its day now, whose entries make their tickets used.
function test_event_checkins_moved_series_made_one_event()
{
	$before = event_checkins_moved_test_weeks('2026-12-14');

	pg_assert_same(2, pg_event_checkins_number($before, array('2026-12-28')));
	pg_assert_same(0, pg_event_checkins_number($before, array('2026-12-14')));
	pg_assert_same(null, pg_event_checkins_number($before, array('2026-12-29')));
	pg_assert_same(null, pg_event_checkins_number($before, array()));
}

// A series switched off and on again: an entry kept meanwhile goes to the date it was made on, one past midnight to the evening before.
function test_event_checkins_moved_series_switched_on_again()
{
	$days = event_checkins_moved_test_weeks('2026-12-14');

	pg_assert_same('2026-12-28', pg_event_checkins_day_of(strtotime('2026-12-28 19:30:00'), $days));
	pg_assert_same('2026-12-28', pg_event_checkins_day_of(strtotime('2026-12-29 01:10:00'), $days));
	pg_assert_same('2026-12-28', pg_event_checkins_day_of(strtotime('2026-12-28 05:00:00'), $days));
	pg_assert_same('', pg_event_checkins_day_of(strtotime('2026-12-29 09:00:00'), $days));

	$entry = event_checkins_moved_test_entry(1, 4, 2) + array('day' => '2026-12-28');

	pg_assert_same(array('move' => array(), 'drop' => array()), pg_event_checkins_moved(array($entry), array(), $days, '2026-12-28'));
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
