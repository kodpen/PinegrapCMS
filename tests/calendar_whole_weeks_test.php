<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the whole weeks a calendar draws (pg_list_period_whole_weeks(),
 * includes/fn/list_period.php) and for the four screens that draw them: the
 * Work Calendar, My calendar, Communication's Sends calendar and a Data
 * table's calendar. With Monday first the weeks are the ones each screen
 * counted by itself before; the weekday heads and the weekend follow the
 * days when the week starts on another day.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * Every month from January 2019 to December 2032.
 */
function calendar_whole_weeks_test_months()
{
	$months = array();

	for ($year = 2019; $year <= 2032; $year++) {
		for ($month = 1; $month <= 12; $month++) {
			$months[] = sprintf('%04d-%02d', $year, $month);
		}
	}

	return $months;
}

/**
 * The days from one to another, stepped at noon.
 */
function calendar_whole_weeks_test_between($from, $to)
{
	$days = array();

	for ($at = strtotime($from . ' 12:00:00'); date('Y-m-d', $at) <= $to; $at = strtotime('+1 day', $at)) {
		$days[] = date('Y-m-d', $at);
	}

	return $days;
}

/**
 * The Monday-first weeks as the Work Calendar and My calendar counted them.
 */
function calendar_whole_weeks_test_old_workspace($month)
{
	$first = $month . '-01';
	$last = date('Y-m-t', strtotime($first . ' 12:00:00'));

	return calendar_whole_weeks_test_between(
		date('Y-m-d', strtotime($first . ' 12:00:00 -' . ((int) date('N', strtotime($first . ' 12:00:00')) - 1) . ' days')),
		date('Y-m-d', strtotime($last . ' 12:00:00 +' . (7 - (int) date('N', strtotime($last . ' 12:00:00'))) . ' days'))
	);
}

/**
 * The Monday-first weeks as the Sends calendar counted them: a month's, or
 * the week of a day.
 */
function calendar_whole_weeks_test_old_sends($view, $date)
{
	$first = new DateTime((($view === 'month') ? substr($date, 0, 7) . '-01' : $date) . ' 12:00:00');
	$last = new DateTime((($view === 'month') ? $first->format('Y-m-t') : $date) . ' 12:00:00');
	$first->modify('-' . ((int) $first->format('N') - 1) . ' days');
	$last->modify('+' . (7 - (int) $last->format('N')) . ' days');
	$days = array();

	for ($day = clone $first; $day <= $last; $day->modify('+1 day')) {
		$days[] = $day->format('Y-m-d');
	}

	return $days;
}

/**
 * The Monday-first weeks as a Data table's calendar counted them.
 */
function calendar_whole_weeks_test_old_table($month)
{
	$first = strtotime($month . '-01 12:00:00');
	$last = strtotime(date('Y-m-t', $first) . ' 12:00:00');
	$day = strtotime('-' . ((int) date('N', $first) - 1) . ' days', $first);
	$end = strtotime('+' . (7 - (int) date('N', $last)) . ' days', $last);
	$days = array();

	while ($day <= $end) {
		$days[] = date('Y-m-d', $day);
		$day = strtotime('+1 day', $day);
	}

	return $days;
}

/**
 * Runs a check in a zone whose clock changes, one whose midnight is skipped
 * by the change, and one without a change.
 */
function calendar_whole_weeks_test_zones($check)
{
	$zone = date_default_timezone_get();

	try {
		foreach (array('Europe/Berlin', 'America/Santiago', 'UTC') as $name) {
			date_default_timezone_set($name);
			$check($name);
		}
	} finally {
		date_default_timezone_set($zone);
	}
}

function test_calendar_whole_weeks_monday_first_are_the_weeks_each_screen_counted()
{
	calendar_whole_weeks_test_zones(function ($zone) {
		foreach (calendar_whole_weeks_test_months() as $month) {
			$days = pg_list_period_whole_weeks($month, 1);

			pg_assert_same(calendar_whole_weeks_test_old_workspace($month), $days, 'Work Calendar and My calendar, ' . $month . ' ' . $zone);
			pg_assert_same(calendar_whole_weeks_test_old_sends('month', $month . '-15'), $days, 'Sends, ' . $month . ' ' . $zone);
			pg_assert_same(calendar_whole_weeks_test_old_table($month), $days, 'Data table, ' . $month . ' ' . $zone);
		}
	});
}

function test_calendar_whole_weeks_a_day_gives_its_own_week()
{
	calendar_whole_weeks_test_zones(function ($zone) {
		foreach (calendar_whole_weeks_test_between('2026-01-01', '2027-01-10') as $date) {
			pg_assert_same(calendar_whole_weeks_test_old_sends('week', $date), pg_list_period_whole_weeks($date, 1), $date . ' ' . $zone);

			foreach (array(0, 6) as $first_day) {
				$week = pg_list_period_whole_weeks($date, $first_day);

				pg_assert_same(7, count($week), $date);
				pg_assert_same($first_day, (int) date('w', strtotime($week[0] . ' 12:00:00')), $date);
				pg_assert_true(in_array($date, $week, true), $date);
			}
		}
	});
}

function test_calendar_whole_weeks_sunday_and_saturday_first_hold_the_month_and_no_week_more()
{
	calendar_whole_weeks_test_zones(function ($zone) {
		foreach (array(0, 6) as $first_day) {
			foreach (calendar_whole_weeks_test_months() as $month) {
				$days = pg_list_period_whole_weeks($month, $first_day);
				$name = $month . ' from ' . $first_day . ' ' . $zone;
				$last = date('Y-m-t', strtotime($month . '-01 12:00:00'));

				pg_assert_same(0, count($days) % 7, 'whole weeks, ' . $name);
				pg_assert_same($first_day, (int) date('w', strtotime($days[0] . ' 12:00:00')), 'the first day, ' . $name);
				pg_assert_same(calendar_whole_weeks_test_between($days[0], $days[count($days) - 1]), $days, 'no day left out, ' . $name);
				pg_assert_true(in_array($month . '-01', array_slice($days, 0, 7), true), 'the 1st is in the first week, ' . $name);
				pg_assert_true(in_array($last, array_slice($days, -7), true), 'the last day is in the last week, ' . $name);
			}
		}
	});
}

function test_calendar_whole_weeks_known_months()
{
	// 1 February 2026 is a Sunday, the 28th a Saturday.
	$sunday = pg_list_period_whole_weeks('2026-02', 0);
	pg_assert_same(array('2026-02-01', '2026-02-28', 28), array($sunday[0], end($sunday), count($sunday)), 'four weeks from Sunday');

	$saturday = pg_list_period_whole_weeks('2026-02', 6);
	pg_assert_same(array('2026-01-31', '2026-03-06', 35), array($saturday[0], end($saturday), count($saturday)), 'five from Saturday');
}

function test_calendar_whole_weeks_read_the_panel_language_when_no_day_is_given()
{
	pg_assert_same(pg_list_period_whole_weeks('2026-11', pg_list_period_week_first_day()), pg_list_period_whole_weeks('2026-11'));
}

/**
 * The weekday heads of a server-drawn grid: name => whether it is marked as
 * a weekend, in the order of the columns.
 */
function calendar_whole_weeks_test_heads($html)
{
	$start = strpos($html, '<div class="ws-cal-head"');
	preg_match_all('~<div( class="ws-cal-weekend")?>([^<]*)</div>~', substr($html, $start, strpos($html, '<div class="ws-cal-grid"') - $start), $found, PREG_SET_ORDER);
	$heads = array();

	foreach ($found as $head) {
		$heads[$head[2]] = ($head[1] !== '');
	}

	return $heads;
}

function test_calendar_whole_weeks_server_drawn_heads_stand_over_their_days()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/messages_calendar.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/render.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/wtable_calendar.php');

	$weekend = array(lang('Mon') => false, lang('Tue') => false, lang('Wed') => false, lang('Thu') => false, lang('Fri') => false, lang('Sat') => true, lang('Sun') => true);
	$names = array_keys($weekend);

	foreach (array(1 => 0, 0 => 6, 6 => 5) as $first_day => $at) {
		$heads = array();

		foreach (array_merge(array_slice($names, $at), array_slice($names, 0, $at)) as $name) {
			$heads[$name] = $weekend[$name];
		}

		foreach (array('week', 'month') as $view) {
			$days = pg_messages_calendar_days($view, '2026-11-14', '2026-11-14', $first_day);
			$html = pg_messages_calendar_grid_html($view, $days, array(), 'messages_sends.php?view=calendar');
			pg_assert_same($heads, calendar_whole_weeks_test_heads($html), 'Sends, ' . $view . ' from ' . $first_day);
		}

		$html = ws_wtable_calendar_grid_html(ws_wtable_calendar_days('2026-11', '2026-11-14', $first_day), array('days' => array()), '', '');
		pg_assert_same($heads, calendar_whole_weeks_test_heads($html), 'Data table from ' . $first_day);
	}
}

function test_calendar_whole_weeks_no_screen_counts_its_own()
{
	// Sends and Data tables get their days from the grid they draw.
	$asks = array(
		'includes/fn/calendar_grid.php'         => 'pg_list_period_whole_weeks(',
		'includes/fn/messages_calendar.php'     => 'pg_calendar_grid_days(',
		'includes/workspace/calendar.php'       => 'pg_list_period_whole_weeks(',
		'includes/workspace/my_calendar.php'    => 'pg_list_period_whole_weeks(',
		'includes/workspace/wtable_calendar.php' => 'pg_calendar_grid_days(',
	);

	foreach ($asks as $file => $call) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains($call, $source, $file);
		pg_assert_same(0, preg_match("/7 - \\(int\\)|format\\('N'\\) - 1|\\)\\) - 1\\) \\. ' days'/", $source), 'no week of its own in ' . $file);
	}
}
