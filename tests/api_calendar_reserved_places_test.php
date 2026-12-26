<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * reserved_places in the external API: the deletes of a calendar event and a
 * change that moves it say how many places are reserved on the dates still to
 * come, with or without notify_reserved, and so do their dry runs.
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

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/calendars.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_changed.php');

function test_api_calendar_reserved_places_a_change_that_moves()
{
	$row = array('start_time' => '2027-07-05 18:00:00', 'end_time' => '2027-07-05 19:00:00', 'all_day' => '0', 'location' => 'Hall');

	pg_assert_false(api_calendar_event_moved_by($row, array('name' => 'Other', 'published' => '0')), 'other words move nobody');
	pg_assert_false(api_calendar_event_moved_by($row, $row), 'the same times and place sent again');
	pg_assert_false(api_calendar_event_moved_by($row, array()), 'nothing written but the calendars');

	foreach (array('start_time' => '2027-07-05 18:30:00', 'end_time' => '2027-07-05 20:00:00', 'all_day' => '1', 'location' => '') as $column => $value) {
		pg_assert_true(api_calendar_event_moved_by($row, array($column => $value)), $column);
	}
}

// The count stands before the dry run's stop and the first write, and is not
// asked under notify_reserved.
function test_api_calendar_reserved_places_is_asked_before_the_stop()
{
	foreach (array('api_calendar_events_delete' => 'DELETE FROM calendar_events', 'api_calendar_events_update' => 'UPDATE calendar_events SET') as $handler => $write) {
		$source = pg_test_function_source($handler);
		$asked = strpos($source, 'api_calendar_event_reserved_places($id)');

		pg_assert_true($asked !== false, $handler . ' asks');
		pg_assert_true($asked < strpos($source, 'api_dry_run_stop('), $handler . ': the dry run says it');
		pg_assert_true($asked < strpos($source, $write), $handler . ': before the write');
		pg_assert_true($asked < strpos($source, 'notify_reserved'), $handler . ': whether or not they are told');
	}

	pg_assert_contains('pg_calendar_event_places_reserved($id)', pg_test_function_source('api_calendar_event_reserved_places'), 'the number of the event screen');
}

function test_api_calendar_reserved_places_is_declared()
{
	$found = array();

	foreach (api_schema() as $route) {
		if (in_array($route['id'], array('calendars.event_delete', 'calendars.event_delete_post'), true)) {
			$found[$route['id']] = $route['returns'];
		}
	}

	$returns = array('id' => 'integer', 'deleted' => 'boolean', 'reserved_told' => 'CalendarReservedTold', 'reserved_places' => 'integer?');
	pg_assert_same(array('calendars.event_delete' => $returns, 'calendars.event_delete_post' => $returns), $found);
	pg_assert_same('integer?', api_calendar_event_schema()['reserved_places']);
}

// The dates are worked out from one read of the event, however many of them
// are held.
function test_api_calendar_reserved_places_dates_to_come()
{
	$now = 1000;
	$windows = array(0 => array(100, 200), 1 => array(900, 1000), 3 => array(1100, 1200));
	$series = array('recurrence' => 1, 'separate_reservations' => 1, 'total_recurrence_number' => 3);

	pg_assert_false(pg_calendar_event_date_to_come($series, array(2), 0, $windows, $now), 'over');
	pg_assert_true(pg_calendar_event_date_to_come($series, array(2), 1, $windows, $now), 'ends now');
	pg_assert_false(pg_calendar_event_date_to_come($series, array(2), 2, $windows, $now), 'taken off the calendar');
	pg_assert_true(pg_calendar_event_date_to_come($series, array(2), 3, $windows, $now), 'to come');
	pg_assert_false(pg_calendar_event_date_to_come($series, array(2), 4, $windows, $now), 'past the end of a shorter series');

	$shared = array('separate_reservations' => 0) + $series;
	pg_assert_true(pg_calendar_event_date_to_come($shared, array(2), 0, $windows, $now), 'shared places are held while one date is left');
	pg_assert_false(pg_calendar_event_date_to_come($shared, array(1, 2, 3), 0, array(0 => array(100, 200)), $now), 'the dates left are over');

	$once = array('recurrence' => 0, 'separate_reservations' => 0, 'total_recurrence_number' => 3);
	pg_assert_true(pg_calendar_event_date_to_come($once, array(), 0, array(0 => array(1100, 1200)), $now), 'a one-off event');
	pg_assert_false(pg_calendar_event_date_to_come($once, array(), 1, array(0 => array(1100, 1200)), $now), 'no longer repeats');
}
