<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the list screens' period helpers in includes/fn/list_period.php
 * (the month, the week and the year the period navigator's arrows move to, the week's
 * first day, the range heading in the site's date order) and the clock format helpers in includes/fn/core.php
 * (pg_time_format_code(), pg_picker_time_format() and the picker scripts
 * that carry them).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/clock_turn.php');

function list_period_test_range($start, $stop)
{
	return array(
		'start_month' => date('m', strtotime($start)), 'start_day' => date('d', strtotime($start)), 'start_year' => date('Y', strtotime($start)),
		'stop_month' => date('m', strtotime($stop)), 'stop_day' => date('d', strtotime($stop)), 'stop_year' => date('Y', strtotime($stop)),
	);
}

function test_list_period_month_steps_around_a_calendar_month()
{
	$steps = pg_list_period_month_steps(list_period_test_range('2026-10-01', '2026-10-31'));

	pg_assert_same(list_period_test_range('2026-09-01', '2026-09-30'), $steps['previous'], 'the month before');
	pg_assert_same(list_period_test_range('2026-11-01', '2026-11-30'), $steps['next'], 'the month after');
}

function test_list_period_month_steps_move_from_the_last_shown_month()
{
	// The default range of the orders list: Previous is September, not August.
	$steps = pg_list_period_month_steps(list_period_test_range('2026-09-26', '2026-10-27'));

	pg_assert_same(list_period_test_range('2026-09-01', '2026-09-30'), $steps['previous'], 'the month before the last shown month');
	pg_assert_same(list_period_test_range('2026-11-01', '2026-11-30'), $steps['next'], 'the month after the last shown month');

	// The contacts' all-time range: the arrows step from its last month, not
	// from the year 2020.
	$steps = pg_list_period_month_steps(list_period_test_range('2020-03-16', '2026-10-27'));

	pg_assert_same(list_period_test_range('2026-09-01', '2026-09-30'), $steps['previous'], 'all-time range, previous');
	pg_assert_same(list_period_test_range('2026-11-01', '2026-11-30'), $steps['next'], 'all-time range, next');
}

function test_list_period_month_steps_cross_the_year_and_know_february()
{
	$steps = pg_list_period_month_steps(list_period_test_range('2026-12-05', '2026-12-31'));

	pg_assert_same(list_period_test_range('2026-11-01', '2026-11-30'), $steps['previous'], 'December back');
	pg_assert_same(list_period_test_range('2027-01-01', '2027-01-31'), $steps['next'], 'December forward into the next year');

	$steps = pg_list_period_month_steps(list_period_test_range('2026-01-01', '2026-01-31'));

	pg_assert_same(list_period_test_range('2025-12-01', '2025-12-31'), $steps['previous'], 'January back into the previous year');

	$steps = pg_list_period_month_steps(list_period_test_range('2024-01-15', '2024-01-20'));

	pg_assert_same(list_period_test_range('2024-02-01', '2024-02-29'), $steps['next'], 'a leap February');
	pg_assert_same('29', $steps['next']['stop_day'], 'days are zero-padded strings, as the screens keep them');
	pg_assert_same('02', $steps['next']['start_month'], 'months are zero-padded strings');
}

function test_list_period_year_steps_move_from_the_last_shown_year()
{
	// The order report's default range in January: Previous is the year that
	// just ended, not the one before it.
	$steps = pg_list_period_year_steps(list_period_test_range('2026-12-04', '2027-01-02'));

	pg_assert_same(list_period_test_range('2026-01-01', '2026-12-31'), $steps['previous'], 'the year before the last shown year');
	pg_assert_same(list_period_test_range('2028-01-01', '2028-12-31'), $steps['next'], 'the year after the last shown year');

	$steps = pg_list_period_year_steps(list_period_test_range('2026-01-01', '2026-12-31'));

	pg_assert_same(list_period_test_range('2025-01-01', '2025-12-31'), $steps['previous'], 'a whole year back');
	pg_assert_same(list_period_test_range('2027-01-01', '2027-12-31'), $steps['next'], 'a whole year forward');

	list($year, $steps) = pg_test_in_one(PG_TEST_ONE_DAY, function () {
		return array((int) date('Y'), pg_list_period_year_steps(array()));
	});

	pg_assert_same(array((string) ($year - 1), (string) ($year + 1)), array($steps['previous']['start_year'], $steps['next']['stop_year']), 'without a range, around this year');
}

function test_list_period_order_report_reads_the_year_steps()
{
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/view_order_report.php');

	pg_assert_contains('pg_list_period_year_steps(', $source, 'the year arrows');
	pg_assert_false(strpos($source, "\$decrease_year['start_year']") !== false, 'no year arithmetic of its own');
}

function test_list_period_month_steps_without_a_range_step_around_this_month()
{
	list($now, $steps) = pg_test_in_one(PG_TEST_ONE_DAY, function () {
		return array(time(), pg_list_period_month_steps(array()));
	});
	$previous = mktime(0, 0, 0, (int) date('n', $now) - 1, 1, (int) date('Y', $now));
	$next = mktime(0, 0, 0, (int) date('n', $now) + 1, 1, (int) date('Y', $now));

	pg_assert_same(date('Y-m-01', $previous), $steps['previous']['start_year'] . '-' . $steps['previous']['start_month'] . '-' . $steps['previous']['start_day'], 'previous starts the month before this one');
	pg_assert_same(date('Y-m-t', $next), $steps['next']['stop_year'] . '-' . $steps['next']['stop_month'] . '-' . $steps['next']['stop_day'], 'next ends the month after this one');
}

function test_list_period_week_starts_on_monday()
{
	// Wednesday 28 October 2026.
	$steps = pg_list_period_week_steps(list_period_test_range('2026-10-26', '2026-11-01'), 1, mktime(12, 0, 0, 10, 28, 2026));

	pg_assert_same(list_period_test_range('2026-10-19', '2026-10-25'), $steps['previous'], 'the week before, Monday to Sunday');
	pg_assert_same(list_period_test_range('2026-10-26', '2026-11-01'), $steps['current'], 'this week, Monday to Sunday');
	pg_assert_same(list_period_test_range('2026-11-02', '2026-11-08'), $steps['next'], 'the week after, Monday to Sunday');
}

function test_list_period_week_starts_on_sunday()
{
	$steps = pg_list_period_week_steps(list_period_test_range('2026-10-25', '2026-10-31'), 0, mktime(12, 0, 0, 10, 28, 2026));

	pg_assert_same(list_period_test_range('2026-10-18', '2026-10-24'), $steps['previous'], 'the week before, Sunday to Saturday');
	pg_assert_same(list_period_test_range('2026-10-25', '2026-10-31'), $steps['current'], 'this week, Sunday to Saturday');
	pg_assert_same(list_period_test_range('2026-11-01', '2026-11-07'), $steps['next'], 'the week after, Sunday to Saturday');
}

function test_list_period_week_steps_from_any_start_day()
{
	// A Sunday start on a Monday-first site belongs to the week that began
	// the Monday before.
	$steps = pg_list_period_week_steps(list_period_test_range('2026-11-01', '2026-11-30'), 1, mktime(12, 0, 0, 11, 1, 2026));

	pg_assert_same(list_period_test_range('2026-10-19', '2026-10-25'), $steps['previous'], 'previous from a Sunday');
	pg_assert_same(list_period_test_range('2026-10-26', '2026-11-01'), $steps['current'], 'this week on a Sunday');
	pg_assert_same(list_period_test_range('2026-11-02', '2026-11-08'), $steps['next'], 'next from a Sunday');
}

function test_list_period_week_crosses_daylight_saving_and_the_year()
{
	$saved = date_default_timezone_get();
	date_default_timezone_set('Europe/Berlin');

	// Clocks go back on Sunday 25 October 2026.
	$dst = pg_list_period_week_steps(list_period_test_range('2026-10-19', '2026-10-25'), 1, mktime(12, 0, 0, 10, 25, 2026));
	$year = pg_list_period_week_steps(list_period_test_range('2026-12-28', '2027-01-03'), 1, mktime(12, 0, 0, 12, 31, 2026));

	date_default_timezone_set($saved);

	pg_assert_same(list_period_test_range('2026-10-26', '2026-11-01'), $dst['next'], 'next week after the clock change');
	pg_assert_same(list_period_test_range('2026-10-19', '2026-10-25'), $dst['current'], 'the week of the clock change');
	pg_assert_same(list_period_test_range('2027-01-04', '2027-01-10'), $year['next'], 'into the new year');
	pg_assert_same(list_period_test_range('2026-12-21', '2026-12-27'), $year['previous'], 'back from a week across the year');
}

function test_list_period_navigator_recognises_its_own_weeks()
{
	foreach (array(0, 1) as $first_day) {
		$steps = pg_list_period_week_steps(list_period_test_range('2026-10-26', '2026-11-01'), $first_day, mktime(12, 0, 0, 10, 28, 2026));

		foreach ($steps as $key => $week) {
			pg_assert_same('week', pg_period_unit($week, $first_day), $key . ' week, first day ' . $first_day);
			pg_assert_same('month', pg_period_unit($week, 1 - $first_day), $key . ' week is no week from the other first day');
		}
	}

	pg_assert_true(in_array(pg_list_period_week_first_day(), array(0, 1), true), 'first day is Sunday or Monday');
	pg_assert_same(pg_software_language_first_day(lang(array('info' => ''))), pg_list_period_week_first_day(), 'the panel language\'s first day');
	pg_assert_same(1, pg_list_period_week_first_day('tr'), 'Monday in Turkish');
	pg_assert_same(1, pg_list_period_week_first_day('de'), 'Monday in German');
	pg_assert_same(0, pg_list_period_week_first_day('en'), 'Sunday in English');
}

function test_list_period_heading_follows_the_date_order()
{
	$range = list_period_test_range('2026-09-26', '2026-10-27');

	pg_assert_same('26 September 2026 – 27 October 2026', pg_list_period_heading($range, 'day_month'), 'day first');
	pg_assert_same('September 26, 2026 – October 27, 2026', pg_list_period_heading($range, 'month_day'), 'month first');
	pg_assert_same('5 September 2026 – 7 October 2026', pg_list_period_heading(list_period_test_range('2026-09-05', '2026-10-07'), 'day_month'), 'no leading zero on the day');
	pg_assert_same('27 October 2026', pg_list_period_heading(list_period_test_range('2026-10-27', '2026-10-27'), 'day_month'), 'one day is written once');
	pg_assert_same('26 ' . lang('Sep') . ' – 27 ' . lang('Oct') . ' 2026', pg_list_period_heading($range, 'day_month', true), 'short: short months, the year once');
	pg_assert_same(lang('Sep') . ' 26 – ' . lang('Oct') . ' 27, 2026', pg_list_period_heading($range, 'month_day', true), 'short, month first: the year once');
	pg_assert_same('22 ' . lang('Dec') . ' 2025 – 21 ' . lang('Jan') . ' 2026', pg_list_period_heading(list_period_test_range('2025-12-22', '2026-01-21'), 'day_month', true), 'short across two years: each year');
	pg_assert_same(lang('Oct') . ' 27, 2026', pg_list_period_heading(list_period_test_range('2026-10-27', '2026-10-27'), 'month_day', true), 'short, one day written once');
}

function test_list_period_time_format_follows_the_clock_setting()
{
	pg_assert_same('H:i', pg_time_format_code('twenty_four_hours'), '24-hour date() code');
	pg_assert_same('g:i A', pg_time_format_code('twelve_hours'), '12-hour date() code');
	pg_assert_same('HH:mm', pg_picker_time_format('twenty_four_hours'), '24-hour picker format');
	pg_assert_same('h:mm TT', pg_picker_time_format('twelve_hours'), '12-hour picker format');
	pg_assert_same('03:00', date(pg_time_format_code('twenty_four_hours'), mktime(3, 0, 0, 10, 27, 2026)), '3 in the morning on the 24-hour clock');
	pg_assert_same('3:00 AM', date(pg_time_format_code('twelve_hours'), mktime(3, 0, 0, 10, 27, 2026)), 'the same on the 12-hour clock');
}

function test_list_period_picker_scripts_carry_the_clock_format()
{
	if (!defined('DATE_FORMAT')) {
		define('DATE_FORMAT', 'day_month');
	}

	if (!defined('TIME_FORMAT')) {
		define('TIME_FORMAT', 'twenty_four_hours');
	}

	$expected = 'timeFormat: "' . pg_picker_time_format() . '"';

	pg_assert_contains($expected, get_date_picker_format(), 'date picker options');
	pg_assert_contains($expected, get_date_time_picker_format(), 'date and time picker options');
	pg_assert_contains($expected, get_time_picker_format(), 'time picker options');
	pg_assert_false(strpos(get_date_picker_format() . get_date_time_picker_format() . get_time_picker_format(), 'h:mm TT') !== false && pg_picker_time_format() !== 'h:mm TT', 'no 12-hour literal on the 24-hour clock');
}

function test_list_period_every_list_screen_steps_from_the_last_shown_month()
{
	// Each screen once computed "start month - 1" itself; from "26 September -
	// 27 October" that showed August. The visitor report offers period
	// presets instead of a stepper (visitor_report_presets_test.php).
	foreach (array('view_orders.php', 'view_contacts.php', 'view_submitted_forms.php', 'view_order_report.php') as $screen) {
		$source = file_get_contents(dirname(__DIR__) . '/pinegrap/' . $screen);

		pg_assert_contains('pg_list_period_month_steps(', $source, $screen . ' reads the month steps');
		pg_assert_false(strpos($source, "\$decrease_month['new_time']") !== false, $screen . ' has no month arithmetic of its own');
		pg_assert_contains('pg_list_period_week_steps(', $source, $screen . ' reads the week steps');
		pg_assert_false(stripos($source, "'last sunday") !== false, $screen . ' has no Sunday week of its own');
	}

	foreach (array('view_orders.php', 'view_contacts.php', 'view_submitted_forms.php') as $screen) {
		pg_assert_contains('pg_list_period_heading(', file_get_contents(dirname(__DIR__) . '/pinegrap/' . $screen), $screen . ' writes the range in the site date order');
	}
}

function test_list_period_date_filters_say_start_and_end()
{
	// "From" / "To" also name e-mail senders and recipients; one Turkish
	// value cannot fit both.
	foreach (array('view_orders.php', 'view_log.php', 'view_audit_log.php', 'erp_profit.php', 'erp_expenses.php', 'erp_accountant.php', 'erp_export.php', 'view_submitted_forms.php', 'view_contacts.php', 'view_commissions.php') as $screen) {
		$source = file_get_contents(dirname(__DIR__) . '/pinegrap/' . $screen);

		pg_assert_false(strpos($source, "lang('From')") !== false || strpos($source, "lang('To')") !== false, $screen . ' labels its date range Start / End');
	}
}

function test_list_period_date_filter_selects_are_named()
{
	// A label without for= names nothing; the month/day/year selects of each
	// date sit in a fieldset named Start / End and carry their own name.
	foreach (array('view_orders.php', 'view_submitted_forms.php', 'view_contacts.php', 'view_commissions.php') as $screen) {
		$source = file_get_contents(dirname(__DIR__) . '/pinegrap/' . $screen);

		pg_assert_contains("<legend class=\"pg-field-label\">' . lang('Start') . '</legend>", $source, $screen . ' names the start date');
		pg_assert_contains("<legend class=\"pg-field-label\">' . lang('End') . '</legend>", $source, $screen . ' names the end date');

		foreach (array('start_month' => 'Month', 'start_day' => 'Day', 'start_year' => 'Year', 'stop_month' => 'Month', 'stop_day' => 'Day', 'stop_year' => 'Year') as $field => $name) {
			pg_assert_contains('name="' . $field . "\" aria-label=\"' . h(lang('" . $name . "')) . '\"", $source, $screen . ' names ' . $field);
		}
	}
}

function test_list_period_ordered_swaps_a_range_entered_the_wrong_way_round()
{
	pg_assert_same(list_period_test_range('2026-10-01', '2026-10-30'), pg_list_period_ordered(list_period_test_range('2026-10-30', '2026-10-01')), 'start after stop is swapped');
	pg_assert_same(list_period_test_range('2026-10-01', '2026-10-30'), pg_list_period_ordered(list_period_test_range('2026-10-01', '2026-10-30')), 'an ordered range stays');
	pg_assert_same(list_period_test_range('2026-10-15', '2026-10-15'), pg_list_period_ordered(list_period_test_range('2026-10-15', '2026-10-15')), 'one day stays');
	pg_assert_same(list_period_test_range('2025-12-31', '2026-01-01'), pg_list_period_ordered(list_period_test_range('2026-01-01', '2025-12-31')), 'across the year end');

	// Other keys of a screen's session state are kept.
	$state = list_period_test_range('2026-10-30', '2026-10-01') + array('status' => 'complete');
	$ordered = pg_list_period_ordered($state);
	pg_assert_same('complete', $ordered['status'], 'other keys kept');
	pg_assert_same('01', $ordered['start_day'], 'start day swapped with the other keys present');
}

function test_list_period_screens_order_their_range()
{
	$root = dirname(__DIR__) . '/pinegrap/';

	// The Site Log's own two dates: tests/site_log_list_test.php.
	pg_assert_contains('pg_site_log_list_period(', file_get_contents($root . 'view_log.php'), 'view_log.php orders its range');

	// pg_list_period_state() puts the range the right way round as well.
	foreach (array('view_orders.php', 'includes/fn/commission_list.php', 'includes/fn/submitted_form_list.php', 'includes/fn/contact_list.php') as $file) {
		pg_assert_contains('pg_list_period_state(', file_get_contents($root . $file), $file . ' works out its range');
	}

	pg_assert_contains("\$filters['from'] > \$filters['to']", file_get_contents($root . 'includes/erp/audit.php'), 'the ERP audit trail (erp_audit_filters()) reads a reversed range the right way round');
}

function test_site_log_presets_count_calendar_days()
{
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/view_log.php');

	pg_assert_contains("strtotime('-6 days', \$today_timestamp)", $source, 'Last 7 Days steps calendar days');
	pg_assert_contains("strtotime('-29 days', \$today_timestamp)", $source, 'Last 30 Days steps calendar days');
	pg_assert_false(strpos($source, '* 86400)') !== false, 'no preset counts 86400-second days');

	// The week after the spring clock change still starts six calendar days back.
	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/Berlin');
	$today = mktime(0, 0, 0, 3, 30, 2027);
	pg_assert_same('2027-03-24', date('Y-m-d', strtotime('-6 days', $today)), 'seven days back across the change');
	date_default_timezone_set($zone);
}

function test_list_period_range_from_dates()
{
	pg_assert_same(list_period_test_range('2026-10-31', '2026-11-13'), pg_list_period_range_from_dates('2026-10-31', '2026-11-13'), 'the six values of two Y-m-d dates');
	pg_assert_same('31 October 2026 – 13 November 2026', pg_list_period_heading(pg_list_period_range_from_dates('2026-10-31', '2026-11-13'), 'day_month'), 'the shipping report\'s two weeks');
}

function test_list_period_shipping_report_heading()
{
	// It printed date('j F, Y'): English month names and a comma after the
	// month, and the text could not wrap at 375 px. Since RS8c it is the
	// panel's date text, the same shape as the other report screens.
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/view_shipping_report.php');

	pg_assert_contains('$output_date_range = pg_report_view_range(', $source, 'the period in the panel language, one shape on every report');
	pg_assert_false(strpos($source, '$month_and_day_format . \', Y\'') !== false, 'no English date() of its own');
	pg_assert_false(strpos($source, 'text-nowrap">\' . $output_date_range') !== false, 'the period text can wrap');
}

function test_list_period_state_moves_a_stored_default_to_today()
{
	// Written to the session on 31 October; the list is opened again after midnight.
	$stored = list_period_test_range('2026-09-30', '2026-10-31');
	$state = pg_list_period_state($stored + array('status' => 'complete'), array(), strtotime('2026-11-01 03:28:00'));

	$expected = list_period_test_range('2026-10-01', '2026-11-01');
	foreach ($expected as $key => $value) {
		pg_assert_same($value, $state[$key], 'the default range ends today: ' . $key);
	}
	pg_assert_same('complete', $state['status'], 'other keys are kept');
	pg_assert_true(empty($state['range_picked']), 'a default is not marked as picked');
}

// The contacts list starts its default range with the oldest contact; the
// stop day still moves to today, and its Advanced Filters sending that whole
// default back is no pick.
function test_list_period_state_with_its_own_start_day()
{
	$oldest = strtotime('2020-03-16 10:00:00');
	$now = strtotime('2026-11-02 09:00:00');
	$stored = list_period_test_range('2020-03-16', '2026-10-31');

	$state = pg_list_period_state($stored, array(), $now, $oldest);
	foreach (list_period_test_range('2020-03-16', '2026-11-02') as $key => $value) {
		pg_assert_same($value, $state[$key], 'oldest contact to today: ' . $key);
	}

	$state = pg_list_period_state(array(), list_period_test_range('2020-03-16', '2026-11-01'), $now, $oldest);
	pg_assert_true(empty($state['range_picked']), 'yesterday\'s default from a form drawn before midnight is no pick');
	pg_assert_same('02', $state['stop_day']);

	$state = pg_list_period_state(array(), list_period_test_range('2026-10-01', '2026-10-31'), $now, $oldest);
	pg_assert_true(!empty($state['range_picked']), 'another range is a pick');
	pg_assert_same('31', $state['stop_day']);
}

function test_list_period_state_keeps_a_picked_range()
{
	$picked = list_period_test_range('2026-10-01', '2026-10-15');
	$state = pg_list_period_state($picked, $picked, strtotime('2026-11-01 03:28:00'));

	pg_assert_true(!empty($state['range_picked']), 'a range from the request is marked as picked');

	// The next request carries no date: the picked range stays.
	$state = pg_list_period_state($state, array(), strtotime('2026-11-02 10:00:00'));
	foreach ($picked as $key => $value) {
		pg_assert_same($value, $state[$key], 'the picked range stays: ' . $key);
	}
}

function test_list_period_state_replaces_a_bad_part_of_a_picked_range()
{
	$state = pg_list_period_state(array('range_picked' => true) + list_period_test_range('2026-10-01', '2026-10-15'), array('stop_year' => 'x'), strtotime('2026-11-01 12:00:00'));

	pg_assert_same('2026', $state['stop_year'], 'a non-numeric part falls back to the default');
	pg_assert_same('10', $state['start_month'], 'the other parts stay');
}

function test_list_period_state_puts_the_range_the_right_way_round()
{
	$state = pg_list_period_state(list_period_test_range('2026-10-20', '2026-10-01'), array('start_day' => '20'), strtotime('2026-11-01 12:00:00'));

	pg_assert_same('01', $state['start_day'], 'start and stop swapped');
	pg_assert_same('20', $state['stop_day'], 'start and stop swapped');
}

// The default ranges of the days these tests run on, written out.
function list_period_test_default_range($now)
{
	$starts = array('2026-10-31' => '2026-09-30', '2026-11-01' => '2026-10-01');
	$today = date('Y-m-d', $now);

	return list_period_test_range($starts[$today], $today);
}

// The default starts 31 calendar days back at any hour, in the month after
// either clock change too, where 31 * 86400 seconds back is an hour off.
function test_list_period_default_across_a_clock_change()
{
	$before = date_default_timezone_get();
	date_default_timezone_set('Europe/Berlin');

	try {
		$cases = array(
			array('2026-04-10 00:30:00', '2026-03-10', 'forward (29 March), just after midnight'),
			array('2026-04-10 12:00:00', '2026-03-10', 'forward, at noon'),
			array('2026-04-29 00:30:00', '2026-03-29', 'back to the day the clock went forward'),
			array('2026-11-10 23:30:00', '2026-10-10', 'back (25 October), just before midnight'),
			array('2026-11-10 12:00:00', '2026-10-10', 'back, at noon'),
			array('2026-07-15 00:30:00', '2026-06-14', 'no change in between'),
		);

		foreach ($cases as $case) {
			$now = strtotime($case[0]);
			$expected = list_period_test_range($case[1], substr($case[0], 0, 10));

			pg_assert_same($expected, pg_list_period_default($now), $case[2]);
			pg_assert_same($case[1], date('Y-m-d', pg_contact_list_year_start(null, $now)), 'the contacts\' year picker, ' . $case[2]);
		}

		// The menu entries that open a list compare with the same first day.
		$now = strtotime('2026-04-10 00:30:00');
		$oldest = strtotime('2026-03-09 12:00:00');
		pg_assert_contains('&start_month=03&start_day=09&start_year=2026', pg_order_to_ship_menu_url($oldest, $now), 'To ship: an order a day before the default range opens it');
		pg_assert_contains('&start_month=03&start_day=10&start_year=2026', pg_form_unread_menu_url(0, $now), 'Unread: the default range');
	} finally {
		date_default_timezone_set($before);
	}
}

function test_list_period_state_a_default_range_from_the_request_is_not_picked()
{
	// The Advanced Filters form sends its date pickers with every filter,
	// filled with the default: a filter by order number alone on 31 October.
	$evening = strtotime('2026-10-31 23:00:00');
	$request = list_period_test_default_range($evening) + array('order_number' => '1001', 'shipping_status' => 'any');
	$state = pg_list_period_state(array(), $request, $evening);

	pg_assert_true(empty($state['range_picked']), 'the default range sent by the filter form is not a pick');

	// The list is opened again after midnight: the range ends today.
	$night = strtotime('2026-11-01 03:28:00');
	$state = pg_list_period_state($state, array(), $night);
	foreach (list_period_test_default_range($night) as $key => $value) {
		pg_assert_same($value, $state[$key], 'the range follows today: ' . $key);
	}
}

function test_list_period_state_a_filter_sent_after_midnight_from_an_evening_form_is_not_picked()
{
	// The form was drawn at 23:50 and sent at 00:10 with yesterday's default.
	$request = list_period_test_default_range(strtotime('2026-10-31 23:50:00'));
	$night = strtotime('2026-11-01 00:10:00');
	$state = pg_list_period_state(array(), $request, $night);

	pg_assert_true(empty($state['range_picked']), 'yesterday\'s default is not a pick either');
	pg_assert_same('01', $state['stop_day'], 'the range ends today');
	pg_assert_same('11', $state['stop_month'], 'the range ends today');
}

function test_list_period_state_the_default_sent_again_ends_a_pick()
{
	$now = strtotime('2026-11-01 12:00:00');
	$state = pg_list_period_state(array(), list_period_test_range('2026-10-01', '2026-10-15'), $now);
	pg_assert_true(!empty($state['range_picked']), 'another range is a pick');

	// The pickers set back to the default range: the range follows today again.
	$state = pg_list_period_state($state, list_period_test_default_range($now), $now);
	pg_assert_true(empty($state['range_picked']), 'the default range is not a pick');

	$later = strtotime('2026-11-03 09:00:00');
	$state = pg_list_period_state($state, array(), $later);
	pg_assert_same('03', $state['stop_day'], 'the range ends on the new today');
}

function test_list_period_state_a_range_one_day_off_the_default_is_picked()
{
	$now = strtotime('2026-11-01 12:00:00');
	$request = list_period_test_default_range($now);
	$request['start_day'] = '02';
	$state = pg_list_period_state(array(), $request, $now);

	pg_assert_true(!empty($state['range_picked']), 'a range other than the default is a pick');
	pg_assert_same('02', $state['start_day'], 'the picked start is kept');
}
