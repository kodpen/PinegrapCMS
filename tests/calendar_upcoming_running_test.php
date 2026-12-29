<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the upcoming list of a calendar and its RSS feed: an occurrence
 * is listed until it ends (pg_calendar_occurrence_ended() in
 * includes/fn/calendar.php), not only on the day it begins.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Whether an occurrence is over at a wall clock time of the site.
function calendar_upcoming_running_test_ended($date, $start, $end, $now)
{
	return pg_calendar_occurrence_ended($date, $start, $end, strtotime($now));
}

// The body of get_calendar().
function calendar_upcoming_running_test_view()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/calendar.php');
	$start = strpos($source, 'function get_calendar(');

	return substr($source, $start, strpos($source, "\nfunction ", $start + 10) - $start);
}

function test_calendar_upcoming_event_of_several_days_runs_to_its_end()
{
	$start = '2026-12-30 00:00:00';
	$end = '2027-01-02 23:59:00';

	pg_assert_false(calendar_upcoming_running_test_ended('2026-12-30', $start, $end, '2026-12-29 12:00:00'), 'still to come');
	pg_assert_false(calendar_upcoming_running_test_ended('2026-12-30', $start, $end, '2026-12-31 12:00:00'), 'its second day');
	pg_assert_false(calendar_upcoming_running_test_ended('2026-12-30', $start, $end, '2027-01-02 23:59:00'), 'its last minute');
	pg_assert_true(calendar_upcoming_running_test_ended('2026-12-30', $start, $end, '2027-01-03 00:00:00'), 'the day after');
}

function test_calendar_upcoming_event_past_midnight_runs_to_its_end()
{
	$start = '2026-12-31 22:00:00';
	$end = '2027-01-01 03:00:00';

	pg_assert_false(calendar_upcoming_running_test_ended('2026-12-31', $start, $end, '2027-01-01 00:01:00'));
	pg_assert_true(calendar_upcoming_running_test_ended('2026-12-31', $start, $end, '2027-01-01 03:00:01'));
}

// An event of today is over at its end, as GET /calendars/events?upcoming=1
// counts it, not at midnight.
function test_calendar_upcoming_event_of_today_is_over_at_its_end()
{
	pg_assert_false(calendar_upcoming_running_test_ended('2026-12-31', '2026-12-31 09:00:00', '2026-12-31 10:00:00', '2026-12-31 10:00:00'));
	pg_assert_true(calendar_upcoming_running_test_ended('2026-12-31', '2026-12-31 09:00:00', '2026-12-31 10:00:00', '2026-12-31 10:00:01'));
}

function test_calendar_upcoming_all_day_event_lasts_its_whole_day()
{
	pg_assert_false(calendar_upcoming_running_test_ended('2026-12-31', '2026-12-31 00:00:00', '2026-12-31 23:59:00', '2026-12-31 18:00:00'));
	pg_assert_true(calendar_upcoming_running_test_ended('2026-12-31', '2026-12-31 00:00:00', '2026-12-31 23:59:00', '2027-01-01 00:00:00'));
}

// The repeat of 28 December runs to the 30th, though the event itself ended
// weeks ago; the repeat before it is over.
function test_calendar_upcoming_repeat_runs_to_its_own_end()
{
	$start = '2026-12-07 09:00:00';
	$end = '2026-12-09 17:00:00';

	pg_assert_true(calendar_upcoming_running_test_ended('2026-12-21', $start, $end, '2026-12-30 12:00:00'));
	pg_assert_false(calendar_upcoming_running_test_ended('2026-12-28', $start, $end, '2026-12-30 12:00:00'));
	pg_assert_true(calendar_upcoming_running_test_ended('2026-12-28', $start, $end, '2026-12-30 17:00:01'));
}

// A stored event with no end ends as it starts.
function test_calendar_upcoming_event_without_an_end()
{
	foreach (array('', '0000-00-00 00:00:00', '2026-12-31 19:00:00') as $end) {
		pg_assert_false(calendar_upcoming_running_test_ended('2026-12-31', '2026-12-31 19:00:00', $end, '2026-12-31 18:59:00'), 'before it: "' . $end . '"');
		pg_assert_true(calendar_upcoming_running_test_ended('2026-12-31', '2026-12-31 19:00:00', $end, '2026-12-31 19:00:01'), 'after it: "' . $end . '"');
	}
}

// The end was counted to the day of the question: an event of years ago with
// no end ran until today, and its window grew every day.
function test_calendar_upcoming_event_without_an_end_does_not_run_until_today()
{
	$start = strtotime('2020-03-05 19:00:00');

	foreach (array('', '0000-00-00 00:00:00') as $end) {
		pg_assert_same(array($start, $start), pg_calendar_occurrence_window('2020-03-05', '2020-03-05 19:00:00', $end), 'ends as it starts: "' . $end . '"');
		pg_assert_true(calendar_upcoming_running_test_ended('2020-03-05', '2020-03-05 19:00:00', $end, '2020-03-05 19:00:01'), 'over: "' . $end . '"');
	}
}

// "Now" and the stored times are both read in the site's time zone.
function test_calendar_upcoming_is_measured_in_the_site_time_zone()
{
	$zone = date_default_timezone_get();
	// 1 January 2027, 01:30 UTC.
	$now = gmmktime(1, 30, 0, 1, 1, 2027);

	try {
		date_default_timezone_set('Europe/Istanbul');
		$istanbul = pg_calendar_occurrence_ended('2026-12-31', '2026-12-31 22:00:00', '2027-01-01 03:00:00', $now);
		date_default_timezone_set('America/New_York');
		$new_york = pg_calendar_occurrence_ended('2026-12-31', '2026-12-31 22:00:00', '2027-01-01 03:00:00', $now);
	} finally {
		date_default_timezone_set($zone);
	}

	pg_assert_true($istanbul, '04:30 in Istanbul');
	pg_assert_false($new_york, '20:30 the day before in New York');
}

function test_calendar_upcoming_view_asks_the_one_measure()
{
	$view = calendar_upcoming_running_test_view();

	pg_assert_contains('!pg_calendar_occurrence_ended($event_start_date, $event_start_date_and_time, (string) $calendar_event[\'end_time\'], $date_timestamp)', $view);
	// The words of a running event are the week list's.
	pg_assert_same(2, substr_count($view, "h(\$calendar_event['date_and_time_range'])"));
}

// The feed reads the event's end and asks the same measure.
function test_calendar_upcoming_feed_asks_the_one_measure()
{
	$query = pg_calendar_view_feed_events_query(array('4'));
	pg_assert_contains('calendar_events.end_time', $query[0]);

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page.php');
	$start = strpos($source, "case 'calendar view':");
	$feed = substr($source, $start, strpos($source, "case 'catalog':", $start) - $start);

	pg_assert_contains('!pg_calendar_occurrence_ended($event_start_date, $event_start_date_and_time, (string) $calendar_event[\'end_time\'], $now)', $feed);
}

// A tour sold a year ahead stood under "Thursday, June 10": nobody could
// tell this June from the next.
function test_calendar_upcoming_day_of_another_year_names_it()
{
	$head = function ($date, $date_format) {
		return pg_calendar_upcoming_day($date, $date_format, '2026', '');
	};

	pg_assert_same(lang('Wednesday') . ', ' . lang('June') . ' 10', $head('2026-06-10', 'month_day'));
	pg_assert_same(lang('Wednesday') . ', 10 ' . lang('June'), $head('2026-06-10', 'day_month'));
	pg_assert_same(lang('Thursday') . ', ' . lang('June') . ' 10, 2027', $head('2027-06-10', 'month_day'));
	pg_assert_same(lang('Thursday') . ', 10 ' . lang('June') . ' 2027', $head('2027-06-10', 'day_month'));
	pg_assert_same(lang('Wednesday') . ', 31 ' . lang('December') . ' 2025', $head('2025-12-31', 'day_month'), 'one that began last year and still runs');
	pg_assert_contains("pg_calendar_upcoming_day(\$event['event_start_date'], DATE_FORMAT, date('Y'))", calendar_upcoming_running_test_view());
}
