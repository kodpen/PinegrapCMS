<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the window of GET /calendars/events (from and to,
 * includes/api/calendar_window.php): a repeating event is found on each of
 * its days there, paging neither loses nor repeats an event, both days the
 * clock changes, whole days, an event that began before the window, and the
 * same read by the assistant.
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

require_once(PG_FUNCTIONS_DIR . '/includes/api/time.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/response.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/calendars.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/calendar_window.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_module_reads.php');

// The body run with the site in the given zone.
function api_calendar_window_test_in($zone, $body)
{
	$kept = date_default_timezone_get();
	date_default_timezone_set($zone);

	try {
		$body();
	} finally {
		date_default_timezone_set($kept);
	}
}

// Every Monday 14:00 to 15:00 from 2 November 2026, 20 repeats.
function api_calendar_window_test_row($with = array())
{
	$row = $with + array('id' => '7', 'start_time' => '2026-11-02 14:00:00', 'end_time' => '2026-11-02 15:00:00', 'all_day' => '0', 'recurrence' => '1',
		'recurrence_number' => '20', 'recurrence_type' => 'week', 'recurrence_month_type' => 'day_of_the_month');

	foreach (array('sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat') as $day) {
		$row += array('recurrence_day_' . $day => '1');
	}

	return $row;
}

function api_calendar_window_test_days($from, $to)
{
	return api_calendar_window(array('from' => strtotime($from), 'to' => api_time_parse_end_bound($to)));
}

function api_calendar_window_test_told($row, $window)
{
	return api_calendar_window_told($row, pg_calendar_event_days_between($row, array(), $window['start'], $window['end']));
}

function test_api_calendar_window_bounds()
{
	pg_assert_same(null, api_calendar_window(array('starts_after' => 5, 'starts_before' => 9)), 'the list as it was');

	api_calendar_window_test_in('Europe/Berlin', function () {
		$week = api_calendar_window_test_days('2027-01-04', '2027-01-10');

		pg_assert_same(array('2027-01-04 00:00:00', '2027-01-11 00:00:00', true, true), array(date('Y-m-d H:i:s', $week['start']), date('Y-m-d H:i:s', $week['end']), $week['ordered'], $week['fits']), 'the last day whole');

		// 366 whole days, two clock changes in them.
		pg_assert_true(api_calendar_window_test_days('2027-01-01', '2028-01-01')['fits'], '366 days');
		pg_assert_false(api_calendar_window_test_days('2027-01-01', '2028-01-02')['fits'], '367 days');
		pg_assert_false(api_calendar_window_test_days('2027-01-05', '2027-01-04')['ordered'], 'ends before it starts');

		$open = api_calendar_window(array('from' => strtotime('2027-01-01')));
		pg_assert_same(array('2028-01-02 00:00:00', true, true), array(date('Y-m-d H:i:s', $open['end']), $open['ordered'], $open['fits']), 'no end');

		$until = api_calendar_window(array('to' => api_time_parse_end_bound('2028-01-01')));
		pg_assert_same(array('2027-01-01 00:00:00', true, true), array(date('Y-m-d H:i:s', $until['start']), $until['ordered'], $until['fits']), 'no start');
	});
}

function test_api_calendar_window_finds_a_repeating_event_on_its_day()
{
	$window = api_calendar_window_test_days('2027-01-04', '2027-01-10');
	$row = api_calendar_window_test_row();
	$placed = api_calendar_window_placed(array($row), array(), $window);

	pg_assert_same(array(array('id' => 7, 'at' => '2027-01-04 14:00:00', 'count' => 1)), $placed);

	$told = api_calendar_window_test_told($row, $window);

	pg_assert_same(1, $told['count']);
	pg_assert_same(array(array('number' => 9, 'start' => date('c', strtotime('2027-01-04 14:00:00')), 'end' => date('c', strtotime('2027-01-04 15:00:00')))), $told['dates']);
	pg_assert_contains('it takes place on 2027-01-04 (Monday).', $told['summary']);
	pg_assert_same(array(), api_calendar_window_placed(array($row), array(7 => array(9)), $window), 'that date was removed');
}

function test_api_calendar_window_tells_an_event_of_one_date()
{
	$row = api_calendar_window_test_row(array('recurrence' => '0', 'start_time' => '2026-12-30 09:00:00', 'end_time' => '2027-01-05 17:00:00'));

	pg_assert_same(array('count' => 1, 'dates' => array(array('number' => 0, 'start' => date('c', strtotime('2026-12-30 09:00:00')), 'end' => date('c', strtotime('2027-01-05 17:00:00')))), 'summary' => null),
		api_calendar_window_told($row, null), 'its own start, before the window');

	$row['end_time'] = '0000-00-00 00:00:00';
	pg_assert_same(null, api_calendar_window_told($row, null)['dates'][0]['end'], 'stored without an end');
}

function test_api_calendar_window_caps_the_dates_not_the_count()
{
	$row = api_calendar_window_test_row(array('recurrence_type' => 'day', 'recurrence_number' => '900', 'start_time' => '2026-01-01 08:00:00', 'end_time' => '2026-01-01 09:00:00'));
	$told = api_calendar_window_test_told($row, api_calendar_window_test_days('2027-01-01', '2028-01-01'));

	pg_assert_same(array(366, 62, 365), array($told['count'], count($told['dates']), $told['dates'][0]['number']));

	$row['recurrence_number'] = '5000';
	$told = api_calendar_window_told($row, array(0 => array('2026-01-01', '2026-01-01')));

	pg_assert_same(array(null, 1), array($told['count'], count($told['dates'])), 'too many to work out');
	pg_assert_contains('is not known.', $told['summary']);
}

// 02:30 is skipped on 28 March and comes twice on 31 October 2027.
function test_api_calendar_window_on_the_days_the_clock_changes()
{
	api_calendar_window_test_in('Europe/Berlin', function () {
		$row = api_calendar_window_test_row(array('recurrence_type' => 'day', 'recurrence_number' => '700', 'start_time' => '2026-11-02 02:30:00', 'end_time' => '2026-11-02 03:30:00'));

		foreach (array('2027-03-28' => '02:00', '2027-10-31' => '01:00') as $day => $zone_after) {
			$window = api_calendar_window_test_days($day, $day);
			$told = api_calendar_window_test_told($row, $window);

			pg_assert_same(1, $told['count'], $day . ': that day alone, once');
			pg_assert_same($day . 'T03:30:00+' . $zone_after, $told['dates'][0]['end']);
			pg_assert_same($day . ' 02:30:00', api_calendar_window_placed(array($row), array(), $window)[0]['at'], 'its place is the stored hour');

			$whole = api_calendar_window_test_row(array('all_day' => '1', 'recurrence_type' => 'day', 'recurrence_number' => '700', 'start_time' => '2026-11-02 00:00:00', 'end_time' => '2026-11-02 23:59:00'));
			$told = api_calendar_window_test_told($whole, $window);

			pg_assert_same(array(1, $day), array($told['count'], substr($told['dates'][0]['start'], 0, 10)), $day . ': a whole day');
		}

		// The place of a skipped hour turns back into itself.
		foreach (array('2027-03-28 02:30:00', '2027-10-31 02:30:00') as $wall) {
			pg_assert_same(array('at' => $wall, 'id' => 4), api_calendar_window_cursor_read(api_calendar_window_cursor($wall, 4)));
		}
	});
}

function test_api_calendar_window_cursors_are_not_mixed()
{
	pg_assert_same(null, api_calendar_window_cursor_read(api_cursor_encode(1800000000, 4)), 'of the list without a window');
	pg_assert_same(null, api_cursor_decode(api_calendar_window_cursor('2027-01-04 14:00:00', 4)), 'and the other way round');
	pg_assert_same(null, api_calendar_window_cursor_read('w.?'));
}

// Pages of two over both kinds, several of them at the same moment.
function test_api_calendar_window_pages_hold_every_event_once()
{
	$singles = $placed = array();

	foreach (array(1 => '04 09', 4 => '04 14', 5 => '04 14', 8 => '06 10') as $id => $at) {
		$singles[] = array('id' => $id, 'at' => '2027-01-' . $at . ':00:00', 'count' => 1);
	}

	foreach (array(9 => '04 09', 2 => '04 14', 6 => '05 08', 3 => '06 10') as $id => $at) {
		$placed[] = array('id' => $id, 'at' => '2027-01-' . $at . ':00:00', 'count' => 1);
	}

	$after = null;
	$seen = array();

	do {
		$left = array_values(array_filter($singles, function ($event) use ($after) {
			return ($after === null) || (strcmp($event['at'], $after['at']) > 0) || (($event['at'] === $after['at']) && ($event['id'] > $after['id']));
		}));
		$page = api_calendar_window_page(array_slice($left, 0, 3), $placed, $after, 3);
		$more = (count($page) > 2);
		$page = array_slice($page, 0, 2);
		$seen = array_merge($seen, array_column($page, 'id'));
		$last = end($page);
		$after = api_calendar_window_cursor_read(api_calendar_window_cursor($last['at'], $last['id']));
	} while ($more);

	pg_assert_same(array(1, 9, 2, 4, 5, 6, 3, 8), $seen);
}

// The condition of who may see an event is laid on both reads before any
// limit or count; without a window the list is the one it was.
function test_api_calendar_window_keeps_who_sees_what()
{
	$list = pg_test_function_source('api_calendar_window_list');

	pg_assert_same(2, substr_count($list, 'array_merge($where, '), 'both reads carry the conditions');

	$handler = pg_test_function_source('api_calendar_events_list_for');

	pg_assert_true(strpos($handler, 'api_calendar_ids_visible(') < strpos($handler, 'api_calendar_window_list('), 'the calendars first');
	pg_assert_contains("calendar_events.start_time >= '", $handler, 'starts_after is the first start');
	pg_assert_contains("calendar_events.start_time < '", $handler, 'starts_before too');
}

function test_api_calendar_window_single_event_sql()
{
	$sql = api_calendar_window_single_sql(api_calendar_window_test_days('2027-01-04', '2027-01-10'));

	pg_assert_contains("start_time < '2027-01-11 00:00:00'", $sql);
	pg_assert_contains("end_time > '2027-01-04 00:00:00'", $sql, 'over when it ends as the window begins');
	pg_assert_contains("(all_day = 1 AND end_time >= '2027-01-04 00:00:00')", $sql, 'its last whole day');
}

// The assistant asks by the window, and reads the dates as one sentence.
function test_api_calendar_window_in_the_assistants_read()
{
	$body = array('data' => array(
		array('id' => 1, 'in_window' => array('count' => 1, 'dates' => array(array('number' => 9)), 'summary' => 'On the days asked for it takes place on 2027-01-04.')),
		array('id' => 2, 'in_window' => array('count' => 1, 'dates' => array(array('number' => 0)), 'summary' => null)),
		array('id' => 3),
	), 'page' => array('next_cursor' => 'w.x'));

	pg_assert_same(array('data' => array(array('id' => 1, 'on_range' => 'On the days asked for it takes place on 2027-01-04.'), array('id' => 2), array('id' => 3)), 'page' => array('next_cursor' => 'w.x')),
		ws_ai_module_reads_on_range($body));
	pg_assert_contains('ws_ai_module_reads_on_range(', pg_test_function_source('ws_ai_module_reads_read'));
}
