<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the day of the week beside each date the assistant reads
 * (includes/workspace/ai_times.php): events, bookings, plan items and tasks,
 * while an application's answer stays as it was.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_times.php');

// The dates an answer named a day early (4 January 2027 is a Monday).
function test_workspace_ai_weekdays_of_a_date()
{
	foreach (array(
		array('2027-01-01', 'Friday'),
		array('2027-01-03', 'Sunday'),
		array('2027-01-04', 'Monday'),
		array('2027-01-07T20:00:00', 'Thursday'),
		array('2027-01-07T00:30:00+03:00', 'Thursday'),
		array('2027-01-07 20:00', 'Thursday'),
		array('2028-02-29', 'Tuesday'),
		array('2027-02-29', ''),
		array('2027-01-06T22:00:00Z', ''),
		array('10:00', ''),
		array('0000-00-00', ''),
		array('', ''),
		array(null, ''),
		array(20270104, ''),
	) as $case) {
		pg_assert_same($case[1], ws_ai_day_of($case[0]), json_encode($case[0]));
	}
}

function test_workspace_ai_weekdays_stand_beside_the_dates()
{
	pg_assert_same(array('id' => 5, 'start' => '2027-01-03T10:00:00', 'start_weekday' => 'Sunday', 'end' => '2027-01-05T10:00:00', 'end_weekday' => 'Tuesday', 'created_at' => '2026-12-28T10:00:00'),
		ws_ai_days_beside(array('id' => 5, 'start' => '2027-01-03T10:00:00', 'end' => '2027-01-05T10:00:00', 'created_at' => '2026-12-28T10:00:00')), 'the date stays, a time of writing has none');
	pg_assert_same(array('start_at' => '2027-01-04T10:00:00+03:00', 'start_at_weekday' => 'Monday', 'end_at' => '2027-01-04T11:00:00+03:00'),
		ws_ai_days_beside(array('start_at' => '2027-01-04T10:00:00+03:00', 'end_at' => '2027-01-04T11:00:00+03:00')), 'the same day is named once');
	pg_assert_same(array('worked_on' => '2026-12-27', 'worked_on_weekday' => 'Sunday', 'minutes' => 90), ws_ai_days_beside(array('worked_on' => '2026-12-27', 'minutes' => 90)), 'the day somebody worked');
	pg_assert_same(array('start_date' => null, 'due_date' => '2027-01-05', 'due_date_weekday' => 'Tuesday'), ws_ai_days_beside(array('start_date' => null, 'due_date' => '2027-01-05')));

	$rows = array('day' => '2027-01-04', 'slots' => array(array('start_at' => '2027-01-04T10:00:00+03:00')));
	pg_assert_same(array('day' => '2027-01-04', 'day_weekday' => 'Monday', 'slots' => $rows['slots']), ws_ai_days_module('booking_times', $rows), 'the times of one day');
	pg_assert_same($rows, ws_ai_days_module('invoices', $rows), 'a kind that does not ask');
}

function test_workspace_ai_weekdays_in_a_sentence()
{
	pg_assert_same('Repeats weekly: 2 dates in all, 2026-12-28 (Monday), 2027-01-04 (Monday). The start is that of 2026-12-28 (Monday), which was removed.',
		ws_ai_days_named('Repeats weekly: 2 dates in all, 2026-12-28, 2027-01-04 (Monday). The start is that of 2026-12-28, which was removed.'), 'each once');
	pg_assert_same('at 2027-01-04T10:00:00, no 12027-01-04', ws_ai_days_named('at 2027-01-04T10:00:00, no 12027-01-04'));

	$event = array('start' => '2026-12-28T18:00:00', 'recurrence' => array('summary' => 'counted from 2026-12-28.'));
	$told = array('start' => '2026-12-28T18:00:00', 'start_weekday' => 'Monday', 'recurrence' => array('summary' => 'counted from 2026-12-28 (Monday).'));
	pg_assert_same($told, ws_ai_days_module('calendar_events', $event), 'one event');
	pg_assert_same(array('data' => array($told, array('recurrence' => null))), ws_ai_days_module('calendar_events', array('data' => array($event, array('recurrence' => null)))), 'a list');
}

// An application's answers are a contract: the same tools leave them alone.
function test_workspace_ai_weekdays_not_for_an_application()
{
	$ref = array('meta' => '04.01.2027 18:00 · Hall', 'about' => 'Mon 04.01.2027 18:00 · Hall');
	$event = array('start' => '2026-12-28T18:00:00');

	pg_assert_same($ref['about'], ws_ai_ref_about($ref));
	pg_assert_same('Jane', ws_ai_ref_about(array('meta' => 'Jane')), 'a kind without one');

	ws_ai_tool_caller(array('viewer' => array(), 'app' => array(), 'left_out' => array()));

	try {
		pg_assert_false(ws_ai_days_asked());
		pg_assert_same($ref['meta'], ws_ai_ref_about($ref));
		pg_assert_same($event, ws_ai_days_module('calendar_events', $event));
	} finally {
		ws_ai_tool_caller(null);
	}
}

function test_workspace_ai_weekdays_reach_every_read()
{
	$record = pg_test_function_source('ws_ai_record_present');

	pg_assert_contains('$dayed = ($scopes === null) && ws_ai_days_asked();', $record, 'an application reads a record with its scopes');
	pg_assert_contains('$dayed ? ws_ai_ref_about($ref)', $record);
	pg_assert_contains('$dayed ? ws_ai_days_named(', $record);
	pg_assert_same(2, substr_count(pg_test_function_source('ws_search_ai_records_seen') . pg_test_function_source('ws_search_ai_shop_records'), 'ws_ai_ref_about($ref)'), 'the filtered searches');
	pg_assert_contains('ws_ai_ref_about($item)', pg_test_function_source('ws_ai_tool_run'));
	pg_assert_contains("ws_ai_days_module('plan_items'", pg_test_function_source('ws_ai_module_reads_plan'));
	pg_assert_contains('ws_ai_days_module($key', pg_test_function_source('ws_ai_module_reads_read'));
	pg_assert_false(strpos(pg_test_function_source('ws_api_plan_item_present'), 'weekday'), 'the route\'s answer');

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_agenda_kinds.php');
	pg_assert_contains("'start_weekday' => ws_ai_day_of(", pg_test_function_source('ws_ai_agenda_rows'), 'a booking by its own words');

	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_module_reads.php');
	pg_assert_same(array(), array_diff(array_keys(ws_ai_days_kinds()), array_keys(ws_ai_module_reads_catalogue())), 'kinds that are read');
}
