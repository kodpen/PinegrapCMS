<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The sentence that tells every date of a repeating calendar event: in the
 * assistant's reads and the API's rule, and on the card of a change that
 * gives the event another start or end (includes/fn/calendar_event_days.php,
 * includes/workspace/event_repeats.php).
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/calendar_event_days.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/event_repeats.php');

// 28, 29 and 30 December 2026, 14:00 to 15:00.
function calendar_event_days_test_row($with = array())
{
	$row = $with + array('id' => '13', 'start_time' => '2026-12-28 14:00:00', 'end_time' => '2026-12-28 15:00:00', 'recurrence' => '1',
		'recurrence_number' => '2', 'recurrence_type' => 'day', 'recurrence_month_type' => 'day_of_the_month');

	foreach (array('sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat') as $day) {
		$row += array('recurrence_day_' . $day => '1');
	}

	return $row;
}

function test_calendar_event_days_are_told_with_every_date()
{
	pg_assert_same('Repeats daily: 3 dates in all, 2026-12-28, 2026-12-29, 2026-12-30. The start and the end given are those of the first date; a change of them applies to every date.',
		pg_calendar_event_days_told(calendar_event_days_test_row(), array()));
	pg_assert_same('', pg_calendar_event_days_told(calendar_event_days_test_row(array('recurrence' => '0')), array()), 'an event of one day');
}

function test_calendar_event_days_leave_out_removed_dates()
{
	$last = pg_calendar_event_days_told(calendar_event_days_test_row(), array('2'));

	pg_assert_contains('2 dates in all, 2026-12-28, 2026-12-29.', $last);
	pg_assert_contains('1 more was removed from the calendar and is not counted.', $last);

	$first = pg_calendar_event_days_told(calendar_event_days_test_row(), array(0));

	pg_assert_contains('2 dates in all, 2026-12-29, 2026-12-30.', $first);
	pg_assert_contains('those of 2026-12-28, which was removed', $first, 'the stored start is no date of the event');

	pg_assert_contains('every date was removed from the calendar', pg_calendar_event_days_told(calendar_event_days_test_row(), array(0, 1, 2)));
	pg_assert_contains('3 dates in all', pg_calendar_event_days_told(calendar_event_days_test_row(), array(7)), 'a number past the series removes nothing');
}

function test_calendar_event_days_name_the_rule()
{
	$weekdays = calendar_event_days_test_row(array('recurrence_day_sun' => '0', 'recurrence_day_sat' => '0', 'recurrence_number' => '5'));

	pg_assert_contains('Repeats daily on Mon, Tue, Wed, Thu, Fri: 6 dates in all, 2026-12-28, 2026-12-29, 2026-12-30, 2026-12-31, 2027-01-01, 2027-01-04.', pg_calendar_event_days_told($weekdays, array()));
	pg_assert_contains('Repeats weekly: 53 dates in all, the first on 2026-12-28, the last on 2027-12-27.', pg_calendar_event_days_told(calendar_event_days_test_row(array('recurrence_type' => 'week', 'recurrence_number' => '52')), array()));
	pg_assert_contains('Repeats monthly: 2 dates in all, 2026-12-28, 2027-01-28.', pg_calendar_event_days_told(calendar_event_days_test_row(array('recurrence_type' => 'month', 'recurrence_number' => '1')), array()));
	pg_assert_contains('Repeats monthly on the same weekday of the month: 2 dates in all, 2026-12-28, 2027-01-25.',
		pg_calendar_event_days_told(calendar_event_days_test_row(array('recurrence_type' => 'month', 'recurrence_month_type' => 'day_of_the_week', 'recurrence_number' => '1')), array()));
	pg_assert_contains('Repeats yearly: 2 dates in all', pg_calendar_event_days_told(calendar_event_days_test_row(array('recurrence_type' => 'year', 'recurrence_number' => '1')), array()));
}

// Stored before the form took at most 999: the dates are not all worked out.
function test_calendar_event_days_huge_count_is_not_walked()
{
	$row = calendar_event_days_test_row(array('recurrence_number' => '999999999'));

	pg_assert_contains('Repeats daily: 1000000000 dates in all, less those removed, counted from 2026-12-28.', pg_calendar_event_days_told($row, array(1)));
	pg_assert_same('This event repeats, and the change applies to all its dates.', ws_event_repeats_move_said($row, array(1)));
}

// The dates are the calendar's own.
function test_calendar_event_days_come_from_the_calendars_walk()
{
	$row = calendar_event_days_test_row(array('start_time' => '2027-01-31 10:00:00', 'recurrence_type' => 'month', 'recurrence_number' => '3'));

	pg_assert_contains(implode(', ', pg_calendar_event_dates($row, '2027-01-31')) . '.', pg_calendar_event_days_told($row, array()));
	pg_assert_contains('pg_calendar_event_dates(', pg_test_function_source('pg_calendar_event_days_facts'));
}

function test_calendar_event_days_on_the_change_card()
{
	$text = ws_event_repeats_move_said(calendar_event_days_test_row(), array());

	pg_assert_same('This event repeats daily: 3 dates in all, the last now on ' . ws_customer_date_text('2026-12-30') . '. The change applies to all of them.', $text);
	pg_assert_contains('weekly: 3 dates', ws_event_repeats_move_said(calendar_event_days_test_row(array('recurrence_type' => 'week')), array()));
	pg_assert_contains('on chosen days of the week: 3 dates', ws_event_repeats_move_said(calendar_event_days_test_row(array('recurrence_day_sun' => '0')), array()));
	pg_assert_contains('2 dates in all, the last now on ' . ws_customer_date_text('2026-12-29'), ws_event_repeats_move_said(calendar_event_days_test_row(), array(2)));
	pg_assert_same('', ws_event_repeats_move_said(calendar_event_days_test_row(array('recurrence' => '0')), array()));
	pg_assert_same('', ws_event_repeats_move_said(calendar_event_days_test_row(), array(1, 2)), 'one date left');
}

// Said for a new start or a new end, not for a new name.
function test_calendar_event_days_card_asks_for_a_new_time()
{
	$body = pg_test_function_source('ws_change_calendar_event_dates_warning');

	pg_assert_contains('ws_change_calendar_event_move($record, $values) === null', $body);
	pg_assert_contains('ws_event_repeats_move_said($record, $cancelled)', $body);
	pg_assert_false(strpos($body, "if (!isset(\$values['start_time'])) {"), 'a new end is said too');
}

function test_calendar_event_days_are_in_every_read()
{
	$rule = api_calendar_event_recurrence(calendar_event_days_test_row(), array(2));

	pg_assert_same(2, $rule['times']);
	pg_assert_contains('2 dates in all, 2026-12-28, 2026-12-29.', $rule['summary']);
	pg_assert_same('string', api_calendar_recurrence_schema()['summary']);
	pg_assert_same(null, api_calendar_event_recurrence(calendar_event_days_test_row(array('recurrence' => '0'))));

	pg_assert_contains('ws_event_repeats_told(', pg_test_function_source('ws_ai_record_present'), 'read_record');
	pg_assert_contains("\$found[\$index]['repeats'] = \$present['repeats']", pg_test_function_source('ws_ai_tool_run'), 'search_records');
	pg_assert_contains('ws_event_repeats_of(', pg_test_function_source('ws_search_ai_records_seen'), 'search_records by its filters');
	pg_assert_contains("'repeats'", pg_test_function_source('ws_api_claude_record_present'));
}
