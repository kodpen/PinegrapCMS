<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a shop closed for a holiday (30 December to 3 January, and one
 * Wednesday): the special hours of a member of staff on a public holiday, a
 * person's quiet hours on the days they do not work, and the
 * working days the daily digest counts.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/bookings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_booking.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/quiet_hours.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/digest_sheet.php');

// The closed days as date => true: 30 December to 3 January and Wednesday
// 6 January.
function closed_for_a_holiday_test_days()
{
	return array_fill_keys(array('2026-12-30', '2026-12-31', '2027-01-01', '2027-01-02', '2027-01-03', '2027-01-06'), true);
}

// The local moment quiet ends at, or 'now' when it is not quiet.
function closed_for_a_holiday_test_quiet($at, $off, $off_days = 1, $zone = 'Europe/Istanbul')
{
	$date = new DateTime($at, new DateTimeZone($zone));
	$setting = array('start' => '22:00', 'end' => '07:00', 'off_days' => $off_days);
	$left = pg_quiet_hours_left($setting, $zone, 31, $date->getTimestamp(), $off);

	return ($left === 0) ? 'now' : $date->modify('+' . $left . ' seconds')->format('Y-m-d H:i');
}

function test_closed_for_a_holiday_quiet_on_the_closed_days()
{
	$off = closed_for_a_holiday_test_days();

	pg_assert_same('2027-01-04 07:00', closed_for_a_holiday_test_quiet('2026-12-29 23:00', $off), 'the night before the closure waits for the first working day');
	pg_assert_same('2027-01-04 07:00', closed_for_a_holiday_test_quiet('2026-12-30 11:00', $off), 'a closed Wednesday');
	pg_assert_same('2027-01-07 07:00', closed_for_a_holiday_test_quiet('2027-01-06 11:00', $off), 'one holiday in the middle of a week');
	pg_assert_same('now', closed_for_a_holiday_test_quiet('2027-01-05 11:00', $off), 'the working day before it');
	pg_assert_same('now', closed_for_a_holiday_test_quiet('2027-01-06 11:00', $off, 0), 'without the switch a holiday is as any day');
	pg_assert_same('2026-12-31 07:00', closed_for_a_holiday_test_quiet('2026-12-30 23:00', $off, 0), 'and the range ends the next morning');
}

// Three weeks of leave are longer than the usual look ahead.
function test_closed_for_a_holiday_quiet_through_a_long_leave()
{
	$off = array();

	for ($day = 4; $day <= 24; $day++) {
		$off[sprintf('2027-01-%02d', $day)] = true;
	}

	pg_assert_same('2027-01-25 07:00', closed_for_a_holiday_test_quiet('2027-01-04 11:00', $off), 'held until the first day back, never sent in the leave');
}

function test_closed_for_a_holiday_quiet_reads_whole_days_only()
{
	$notify = pg_test_function_source('ws_quiet_hours_off_dates');

	pg_assert_contains('ws_plan_off_days(', $notify, 'the days off of the plan calendar');
	pg_assert_contains("!empty(\$event['all_day'])", $notify, 'an hour of leave is no day off');
	pg_assert_contains('ws_quiet_hours_off_dates($user_id, $now)', pg_test_function_source('ws_quiet_hours_delay'), 'every push asks it');
}

function test_closed_for_a_holiday_digest_working_days()
{
	$off = closed_for_a_holiday_test_days();
	$day_off = function ($date) use ($off) {
		return (isset($off[$date]) || ((int) date('N', strtotime($date)) > 5)) ? 'closed' : '';
	};
	$paid = mktime(10, 0, 0, 12, 29, 2026);

	pg_assert_same(0, ws_digest_sheet_working_days($paid, mktime(9, 0, 0, 1, 4, 2027), $day_off), 'paid on the last open day: nothing has passed on the first one');
	pg_assert_same(2, ws_digest_sheet_working_days($paid, mktime(9, 0, 0, 1, 7, 2027), $day_off), 'Monday and Tuesday; the Wednesday is closed');

	// The one midnight of the queries agrees with the count on every day.
	for ($day = 4; $day <= 12; $day++) {
		$now = mktime(9, 0, 0, 1, $day, 2027);
		$before = ws_digest_sheet_two_working_days($now, $day_off);

		for ($back = 0; $back <= 20; $back++) {
			$since = mktime(10, 0, 0, 1, $day - $back, 2027);
			pg_assert_same(ws_digest_sheet_working_days($since, $now, $day_off) > 2, $since < $before, date('Y-m-d', $since) . ' on ' . date('Y-m-d', $now));
		}
	}
}

// A week of its own counts too, and a site closed all year ends the search.
function test_closed_for_a_holiday_digest_week_and_long_closure()
{
	$monday = mktime(9, 0, 0, 12, 21, 2026);
	$sundays = function ($date) {
		return ((int) date('N', strtotime($date)) === 7) ? 'Sunday' : '';
	};

	pg_assert_same(1, ws_digest_sheet_working_days(mktime(9, 0, 0, 12, 18, 2026), $monday, $sundays), 'Saturday is worked');
	pg_assert_true(ws_digest_sheet_two_working_days($monday, function () {
		return 'closed';
	}) < $monday - 30 * 86400, 'no working day at all: no order of the last month is late');
	pg_assert_contains("'day_off'    => 'ws_day_off'", pg_test_function_source('ws_digest_sheet_orders'), 'the sheet asks the site\'s own week and holidays');
}

// The starts of a day as clock times, for one member of staff.
function closed_for_a_holiday_test_slots($service, $staff, $day, $events)
{
	$zone = 'America/Chicago';
	$busy = pg_booking_ws_ranges($events, $staff['exceptions'], new DateTimeZone($zone));

	return array_map(function ($start) use ($zone) {
		return (new DateTime('@' . $start))->setTimezone(new DateTimeZone($zone))->format('H:i');
	}, pg_booking_slots($service, $staff, $day, $busy, 0, array('zone' => $zone)));
}

// An all-day Workspace event, as stored: up to 23:59:59 of its last day.
function closed_for_a_holiday_test_event($kind, $from, $to, $more = array())
{
	$zone = new DateTimeZone('America/Chicago');

	return $more + array(
		'id' => 1, 'kind' => $kind, 'scope' => 'company', 'department_id' => 0, 'all_day' => 1, 'skipped' => 0,
		'starts_at' => (new DateTime($from . ' 00:00:00', $zone))->getTimestamp(),
		'ends_at' => (new DateTime($to . ' 23:59:59', $zone))->getTimestamp(),
	);
}

function test_closed_for_a_holiday_special_hours_open_their_day_only()
{
	$service = array('length_minutes' => 60);
	$staff = array('id' => 1, 'user_id' => 5, 'hours' => array('3' => array(array('09:00', '12:00')), '4' => array(array('09:00', '12:00'))),
		'exceptions' => '{"2026-12-31":[["10:00","13:00"]],"2027-01-01":[]}');
	$holiday = closed_for_a_holiday_test_event('holiday', '2026-12-30', '2027-01-03');

	pg_assert_same(array('10:00', '11:00', '12:00'), closed_for_a_holiday_test_slots($service, $staff, '2026-12-31', array($holiday)), 'the day with special hours');
	pg_assert_same(array(), closed_for_a_holiday_test_slots($service, $staff, '2026-12-30', array($holiday)), 'the day before stays closed');
	pg_assert_same(array(), closed_for_a_holiday_test_slots($service, $staff, '2027-01-01', array($holiday)), 'a row without hours opens nothing');

	foreach (array('leave', 'meeting', 'visit', 'other') as $kind) {
		$event = closed_for_a_holiday_test_event($kind, '2026-12-31', '2026-12-31');
		pg_assert_same(array(), closed_for_a_holiday_test_slots($service, $staff, '2026-12-31', array($holiday, $event)), $kind . ' still takes the day');
	}

	$plain = array('exceptions' => '') + $staff;
	pg_assert_same(array(), closed_for_a_holiday_test_slots($service, $plain, '2026-12-31', array($holiday)), 'without special hours the holiday closes');
	pg_assert_same(array(array($holiday['starts_at'], $holiday['ends_at'] + 1)), pg_booking_ws_ranges(array($holiday), '', new DateTimeZone('America/Chicago')), 'and is one whole range');
}

// Hours up to midnight: the closed days beside the opened one keep no buffer
// from it, whether they are the same holiday or another one.
function test_closed_for_a_holiday_leaves_no_buffer_on_the_opened_day()
{
	$service = array('length_minutes' => 720, 'buffer_before' => 30, 'buffer_after' => 30);
	$staff = array('hours' => '', 'exceptions' => array('2026-12-31' => array(array('00:00', '24:00'))));
	$one = array(closed_for_a_holiday_test_event('holiday', '2026-12-30', '2027-01-03'));
	$two = array(closed_for_a_holiday_test_event('holiday', '2026-12-30', '2026-12-30'), closed_for_a_holiday_test_event('holiday', '2027-01-01', '2027-01-01'));

	pg_assert_same(array('00:00', '12:00'), closed_for_a_holiday_test_slots($service, $staff, '2026-12-31', $one), 'one long holiday');
	pg_assert_same(array('00:00', '12:00'), closed_for_a_holiday_test_slots($service, $staff, '2026-12-31', $two), 'a holiday on each side');

	$leave = array(closed_for_a_holiday_test_event('leave', '2026-12-30', '2026-12-30'));
	pg_assert_same(array(), array_intersect(array('00:00'), closed_for_a_holiday_test_slots($service, $staff, '2026-12-31', $leave)), 'leave keeps its buffer');
}

// A holiday of every year, and the special hours of one person only.
function test_closed_for_a_holiday_yearly_and_one_person()
{
	$zone = new DateTimeZone(date_default_timezone_get());
	$at = function ($time) use ($zone) {
		return (new DateTime($time, $zone))->getTimestamp();
	};
	$row = array('id' => 1, 'kind' => 'holiday', 'scope' => 'company', 'department_id' => 0, 'all_day' => 1, 'yearly' => 1, 'skipped' => 0,
		'starts_at' => $at('2024-12-31 00:00:00'), 'ends_at' => $at('2024-12-31 23:59:59'));
	$copies = pg_booking_ws_yearly(array($row), $at('2026-12-29 00:00:00'), $at('2027-01-03 00:00:00'), $zone);
	$staff = array(
		array('id' => 1, 'user_id' => 5, 'exceptions' => '{"2026-12-31":[["10:00","13:00"]]}'),
		array('id' => 2, 'user_id' => 6, 'exceptions' => ''),
	);
	$closed = array(array($at('2026-12-31 00:00:00'), $at('2027-01-01 00:00:00')));

	pg_assert_same(array(2 => $closed), pg_booking_ws_busy($copies, $staff, array()), 'the site: open for the one with special hours, closed for the other');
	pg_assert_same(array(), pg_booking_agenda_ws_ranges($copies, $staff[0]['exceptions']), 'New booking: open too');
	pg_assert_same($closed, pg_booking_agenda_ws_ranges($copies), 'and closed without them');
}

// Every query of the calendar's rows reads the kind the rule asks for.
function test_closed_for_a_holiday_queries_read_the_kind()
{
	pg_assert_same(2, substr_count(pg_test_function_source('pg_booking_busy_between'), 'SELECT id, kind,'), 'the site\'s two reads');
	pg_assert_same(2, substr_count(pg_test_function_source('pg_booking_agenda_ws_busy'), 'SELECT ws_events.kind,'), 'New booking\'s two reads');
	pg_assert_contains("\$staff['exceptions']", pg_test_function_source('pg_booking_agenda_free_slots'), 'with the member\'s own days');
}
