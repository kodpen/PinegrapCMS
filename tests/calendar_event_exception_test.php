<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the parameters of a repeating event instance's Remove / Unremove
 * link (update_calendar_event_exception.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_calendar_event_exception_request_reads_a_link()
{
	pg_assert_same(
		array('action' => 'create', 'calendar_event_id' => 12, 'recurrence_number' => 0),
		pg_calendar_event_exception_request(array('action' => 'create', 'calendar_event_id' => '12', 'recurrence_number' => '0', 'token' => 'x')));
	pg_assert_same('delete', pg_calendar_event_exception_request(array('action' => 'delete', 'calendar_event_id' => '3', 'recurrence_number' => '2'))['action']);
}

function test_calendar_event_exception_request_refuses_missing_or_wrong_values()
{
	// Only the token: a warning and a blank page before.
	pg_assert_same(null, pg_calendar_event_exception_request(array('token' => 'x')));
	pg_assert_same(null, pg_calendar_event_exception_request(array('action' => 'bogus', 'calendar_event_id' => '3', 'recurrence_number' => '1')));
	pg_assert_same(null, pg_calendar_event_exception_request(array('action' => 'create', 'calendar_event_id' => '0', 'recurrence_number' => '1')));
	pg_assert_same(null, pg_calendar_event_exception_request(array('action' => 'create', 'calendar_event_id' => '3', 'recurrence_number' => '-1')));
	pg_assert_same(null, pg_calendar_event_exception_request(array('action' => 'create', 'calendar_event_id' => '3x', 'recurrence_number' => '1')));
	pg_assert_same(null, pg_calendar_event_exception_request(array('action' => 'create', 'calendar_event_id' => array('3'), 'recurrence_number' => '1')));
}

function test_calendar_event_exception_number_must_be_an_instance_of_the_event()
{
	pg_assert_true(pg_calendar_event_exception_number_ok(0, '1', '3'));
	pg_assert_true(pg_calendar_event_exception_number_ok(3, '1', '3'));
	pg_assert_false(pg_calendar_event_exception_number_ok(99, '1', '3'), 'a 3-repeat event has no instance 99');
	pg_assert_false(pg_calendar_event_exception_number_ok(1, '0', '0'), 'an event that does not repeat');
}

function test_calendar_event_exception_create_is_not_written_twice()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/update_calendar_event_exception.php');

	pg_assert_true(strpos($source, '$_GET[\'calendar_event_id\']') === false, 'the id is read through the request check only');
	pg_assert_true(strpos($source, 'INSERT INTO calendar_event_exceptions') === false, 'one function takes a date off, for Remove and for Close this day');

	$remove = pg_test_function_source('pg_calendar_event_date_remove');
	$lock = strpos($remove, 'SELECT GET_LOCK(');
	$look = strpos($remove, 'pg_calendar_event_date_removed(');
	pg_assert_true(($lock !== false) && ($lock < $look) && ($look < strpos($remove, 'INSERT INTO calendar_event_exceptions')), 'an existing exception is looked for first, and by one request at a time');
}

// A weekly event as calendar_events stores it, for the Unremove room check.
function _calendar_event_exception_test_weekly($start, $end)
{
	return array(
		'start_time' => $start,
		'end_time' => $end,
		'recurrence' => '1',
		'recurrence_type' => 'week',
		'recurrence_month_type' => 'day_of_the_month',
		'recurrence_day_sun' => '0', 'recurrence_day_mon' => '0', 'recurrence_day_tue' => '0', 'recurrence_day_wed' => '0',
		'recurrence_day_thu' => '0', 'recurrence_day_fri' => '0', 'recurrence_day_sat' => '0',
	);
}

function test_calendar_event_exception_unremove_window_ends_an_overnight_instance_the_next_day()
{
	// 22:00 to 02:00 weekly: the third instance ends on the morning after.
	// The room check read 22:00 to 02:00 of the same day, a window that ends
	// before it starts, so no booking ever clashed and the room was taken twice.
	pg_assert_same(
		array('2026-11-16 22:00:00', '2026-11-17 02:00:00'),
		pg_calendar_event_exception_unremove_window(_calendar_event_exception_test_weekly('2026-11-02 22:00:00', '2026-11-03 02:00:00'), 2));
}

function test_calendar_event_exception_unremove_window_keeps_a_multi_day_instance()
{
	pg_assert_same(
		array('2026-11-09 00:00:00', '2026-11-10 23:59:00'),
		pg_calendar_event_exception_unremove_window(_calendar_event_exception_test_weekly('2026-11-02 00:00:00', '2026-11-03 23:59:00'), 1));
}

function test_calendar_event_exception_unremove_window_keeps_a_same_day_instance()
{
	pg_assert_same(
		array('2026-11-09 10:00:00', '2026-11-09 12:00:00'),
		pg_calendar_event_exception_unremove_window(_calendar_event_exception_test_weekly('2026-11-02 10:00:00', '2026-11-02 12:00:00'), 1));

	// The first instance is the event's own times.
	pg_assert_same(
		array('2026-11-02 10:00:00', '2026-11-02 12:00:00'),
		pg_calendar_event_exception_unremove_window(_calendar_event_exception_test_weekly('2026-11-02 10:00:00', '2026-11-02 12:00:00'), 0));
}

function test_calendar_event_exception_unremove_checks_the_room_through_the_window()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/update_calendar_event_exception.php');
	pg_assert_true(strpos($source, 'pg_calendar_event_exception_unremove_window(') !== false, 'Unremove does not take the instance window from the shared function');
}

function pg_test_exception_event($start, $type = 'week', $days = array())
{
	return array(
		'start_time' => $start,
		'recurrence_type' => $type,
		'recurrence_month_type' => 'day_of_the_month',
		'recurrence_days' => $days + array('sun' => '0', 'mon' => '0', 'tue' => '0', 'wed' => '0', 'thu' => '0', 'fri' => '0', 'sat' => '0'),
	);
}

function test_calendar_event_exceptions_stay_when_only_the_clock_time_changes()
{
	// 18:00 moved to 18:30: every repeat keeps its day, so a removed one
	// stays removed (before, any time change brought them all back).
	pg_assert_false(pg_calendar_event_exceptions_moved(
		pg_test_exception_event('2027-07-05 18:00:00'),
		pg_test_exception_event('2027-07-05 18:30')));
	// The same time typed again, whatever the site's clock change does.
	pg_assert_false(pg_calendar_event_exceptions_moved(
		pg_test_exception_event('2027-07-05 10:00:00'),
		pg_test_exception_event('2027-07-05 10:00')));
}

function test_calendar_event_exceptions_go_when_the_repeat_days_move()
{
	pg_assert_true(pg_calendar_event_exceptions_moved(
		pg_test_exception_event('2027-07-05 10:00:00'),
		pg_test_exception_event('2027-07-06 10:00')));
	pg_assert_true(pg_calendar_event_exceptions_moved(
		pg_test_exception_event('2027-07-05 10:00:00', 'week'),
		pg_test_exception_event('2027-07-05 10:00', 'month')));

	$month_day = pg_test_exception_event('2027-07-05 10:00:00', 'month');
	$month_week = $month_day;
	$month_week['recurrence_month_type'] = 'day_of_the_week';
	pg_assert_true(pg_calendar_event_exceptions_moved($month_day, $month_week));

	pg_assert_true(pg_calendar_event_exceptions_moved(
		pg_test_exception_event('2027-07-05 10:00:00', 'day', array('mon' => '1', 'wed' => '1')),
		pg_test_exception_event('2027-07-05 10:00', 'day', array('mon' => '1', 'thu' => '1'))));
	// The weekday boxes mean nothing to a weekly repeat.
	pg_assert_false(pg_calendar_event_exceptions_moved(
		pg_test_exception_event('2027-07-05 10:00:00', 'week', array('mon' => '1')),
		pg_test_exception_event('2027-07-05 10:00', 'week', array('fri' => '1'))));
}

// A visitor's calendar takes a file again only when its SEQUENCE has grown,
// and that number is the event's last save.
function test_calendar_event_exception_taken_off_or_put_back_counts_as_a_save()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_remove.php');
	$insert = strpos($source, 'INSERT INTO calendar_event_exceptions');
	pg_assert_true($insert !== false);
	pg_assert_true(strpos($source, 'pg_calendar_event_dates_changed($event_id);', $insert) !== false, 'a date taken off');

	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/update_calendar_event_exception.php');
	$back = strpos($screen, 'if ($put_back) {');
	pg_assert_true($back !== false);
	pg_assert_same(0, strpos(ltrim(substr($screen, $back + 16)), 'pg_calendar_event_dates_changed($calendar_event_id);'), 'a date put back');

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_remove.php');
	pg_assert_true(function_exists('pg_calendar_event_dates_changed'));
	pg_assert_true(strpos($source, 'GREATEST(UNIX_TIMESTAMP(), last_modified_timestamp + 1)') !== false, 'grows within one second too');
}
