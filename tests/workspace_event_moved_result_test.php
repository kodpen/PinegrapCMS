<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the dates a repeating calendar event has after a proposed change
 * of its start or end (ws_event_repeats_move_result(), includes/workspace/
 * event_repeats.php), as its card and the assistant are told them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_days.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/event_repeats.php');

// Six Mondays, 11 January to 15 February 2027, 14:00 to 15:00.
function workspace_event_moved_result_row($with = array())
{
	$row = $with + array('id' => '7', 'start_time' => '2027-01-11 14:00:00', 'end_time' => '2027-01-11 15:00:00', 'recurrence' => '1',
		'recurrence_number' => '5', 'recurrence_type' => 'week', 'recurrence_month_type' => 'day_of_the_month');

	foreach (array('sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat') as $day) {
		$row += array('recurrence_day_' . $day => '0');
	}

	return $row;
}

function workspace_event_moved_result_dates($dates)
{
	return implode(', ', array_map('ws_customer_date_text', $dates));
}

function test_workspace_event_moved_result_names_every_date()
{
	pg_assert_same('After the change it has 6 dates: ' . workspace_event_moved_result_dates(array('2027-01-12', '2027-01-19', '2027-01-26', '2027-02-02', '2027-02-09', '2027-02-16')) . '.',
		ws_event_repeats_move_result(workspace_event_moved_result_row(), '2027-01-12 14:00:00', array(2), true));
	pg_assert_same('The date that is no longer cancelled falls on ' . ws_customer_date_text('2027-01-26') . '.',
		ws_event_repeats_back_said(workspace_event_moved_result_row(), '2027-01-12 14:00:00', array(2)));
	pg_assert_same('The dates that are no longer cancelled fall on ' . workspace_event_moved_result_dates(array('2027-01-12', '2027-01-26')) . '.',
		ws_event_repeats_back_said(workspace_event_moved_result_row(), '2027-01-12 14:00:00', array(2, 0, 40)), 'in their order; a number past the series names none');
	pg_assert_same('', ws_event_repeats_back_said(workspace_event_moved_result_row(), '2027-01-12 14:00:00', array()));
}

// A new clock time or a new end: the removed date stays removed.
function test_workspace_event_moved_result_of_the_same_days()
{
	pg_assert_same('Its dates stay the same.', ws_event_repeats_move_result(workspace_event_moved_result_row(), '2027-01-11 18:30:00', array(2), false));
	pg_assert_same('Its dates stay the same.', ws_event_repeats_move_result(workspace_event_moved_result_row(), '2027-01-11 14:00:00', array(), false));
}

// Not a shift of each date by the same number of days.
function test_workspace_event_moved_result_follows_the_rule()
{
	$weekdays = workspace_event_moved_result_row(array('recurrence_type' => 'day', 'recurrence_number' => '3', 'recurrence_day_mon' => '1', 'recurrence_day_wed' => '1'));
	pg_assert_contains('4 dates: ' . workspace_event_moved_result_dates(array('2027-01-12', '2027-01-13', '2027-01-18', '2027-01-20')) . '.', ws_event_repeats_move_result($weekdays, '2027-01-12 14:00:00', array(), true));

	$monthly = workspace_event_moved_result_row(array('recurrence_type' => 'month', 'recurrence_number' => '2'));
	pg_assert_contains('3 dates: ' . workspace_event_moved_result_dates(array('2027-01-31', '2027-02-28', '2027-03-31')) . '.', ws_event_repeats_move_result($monthly, '2027-01-31 14:00:00', array(), true));

	foreach (array($weekdays, $monthly) as $row) {
		$start = '2027-01-31';
		pg_assert_contains(workspace_event_moved_result_dates(pg_calendar_event_dates($row, $start)), ws_event_repeats_move_result($row, $start . ' 14:00:00', array(), true), 'the calendar\'s own walk');
	}
}

function test_workspace_event_moved_result_of_a_long_series()
{
	$row = workspace_event_moved_result_row(array('recurrence_number' => '52'));
	pg_assert_same('After the change it has 53 dates, the first on ' . ws_customer_date_text('2027-01-12') . ', the last on ' . ws_customer_date_text('2028-01-11') . '.',
		ws_event_repeats_move_result($row, '2027-01-12 14:00:00', array(2), true));
	pg_assert_contains(ws_customer_date_text('2027-01-26'), ws_event_repeats_back_said($row, '2027-01-12 14:00:00', array(2)));
	pg_assert_same('', ws_event_repeats_back_said($row, '2027-01-12 14:00:00', range(0, 12)), 'too many to name');

	$huge = workspace_event_moved_result_row(array('recurrence_number' => '999999999'));
	pg_assert_same('', ws_event_repeats_move_result($huge, '2027-01-12 14:00:00', array(2), true), 'not worked out, so not said');
	pg_assert_same('', ws_event_repeats_back_said($huge, '2027-01-12 14:00:00', array(2)));
}

function test_workspace_event_moved_result_of_one_date()
{
	pg_assert_same('', ws_event_repeats_move_result(workspace_event_moved_result_row(array('recurrence' => '0')), '2027-01-12 14:00:00', array(), true));
	pg_assert_same('', ws_event_repeats_move_result(workspace_event_moved_result_row(), '2027-01-11 18:00:00', array(1, 2, 3, 4, 5), false), 'one date left');
	pg_assert_contains('6 dates', ws_event_repeats_move_result(workspace_event_moved_result_row(), '2027-01-12 14:00:00', array(1, 2, 3, 4, 5), true), 'all of them again');
}
