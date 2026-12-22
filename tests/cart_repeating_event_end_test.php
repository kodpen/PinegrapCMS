<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_calendar_event_repeat_left() in includes/fn/calendar.php: the
 * cart keeps a reservation of a repeating event with shared places until its
 * last date ends, at the same moment as the event page and the room check.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function cart_repeating_event_end_test_event($start, $end, $type, $count, $fields = array())
{
	$event = array(
		'start_time' => $start,
		'end_time' => $end,
		'recurrence' => '1',
		'recurrence_number' => (string) $count,
		'recurrence_type' => $type,
		'recurrence_month_type' => 'day_of_the_month',
	);

	foreach (array('sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat') as $day) {
		$event['recurrence_day_' . $day] = '1';
	}

	return array_merge($event, $fields);
}

// Runs $check with the default time zone set to $zone, then restores it.
function cart_repeating_event_end_test_in_zone($zone, $check)
{
	$before = date_default_timezone_get();
	date_default_timezone_set($zone);

	try {
		$check();
	} finally {
		date_default_timezone_set($before);
	}
}

// The event has a repeat left up to and including the second $end, none after.
function cart_repeating_event_end_test_ends_at($end, $event, $exceptions, $message)
{
	$end = strtotime($end);
	pg_assert_true(pg_calendar_event_repeat_left($event, $exceptions, $end - 3600), $message . ': an hour before the end');
	pg_assert_true(pg_calendar_event_repeat_left($event, $exceptions, $end), $message . ': at the end');
	pg_assert_false(pg_calendar_event_repeat_left($event, $exceptions, $end + 1), $message . ': a second after the end');
}

function test_cart_repeating_event_first_held_as_the_clocks_go_forward()
{
	// The first night, 28 to 29 March 2026, lasts seven hours in Berlin.
	cart_repeating_event_end_test_in_zone('Europe/Berlin', function () {
		$event = cart_repeating_event_end_test_event('2026-03-28 22:00:00', '2026-03-29 06:00:00', 'week', 1);
		cart_repeating_event_end_test_ends_at('2026-04-05 06:00:00', $event, array(), 'spring');
	});
}

function test_cart_repeating_event_first_held_as_the_clocks_go_back()
{
	// The first night, 24 to 25 October 2026, lasts nine hours in Berlin.
	cart_repeating_event_end_test_in_zone('Europe/Berlin', function () {
		$event = cart_repeating_event_end_test_event('2026-10-24 22:00:00', '2026-10-25 06:00:00', 'week', 1);
		cart_repeating_event_end_test_ends_at('2026-11-01 06:00:00', $event, array(), 'autumn');
	});
}

function test_cart_repeating_event_last_held_on_a_clock_change()
{
	cart_repeating_event_end_test_in_zone('Europe/Berlin', function () {
		$event = cart_repeating_event_end_test_event('2026-03-21 22:00:00', '2026-03-22 06:00:00', 'week', 1);
		cart_repeating_event_end_test_ends_at('2026-03-29 06:00:00', $event, array(), 'the last night is the short one');

		$event = cart_repeating_event_end_test_event('2026-03-21 00:00:00', '2026-03-22 23:59:00', 'week', 1);
		cart_repeating_event_end_test_ends_at('2026-03-29 23:59:00', $event, array(), 'two whole days');
	});
}

function test_cart_repeating_event_end_of_each_repeat_rule()
{
	$weekdays = array('recurrence_day_sat' => '0', 'recurrence_day_sun' => '0');
	$by_weekday = array('recurrence_month_type' => 'day_of_the_week');

	foreach (array('UTC', 'Europe/Berlin') as $zone) {
		cart_repeating_event_end_test_in_zone($zone, function () use ($zone, $weekdays, $by_weekday) {
			$start = '2026-01-30 10:00:00';
			$end = '2026-01-30 12:00:00';
			$sets = array(
				'daily' => array('2026-02-09', 'day', 10, array()),
				'daily on weekdays' => array('2026-02-13', 'day', 10, $weekdays),
				'weekly' => array('2026-04-10', 'week', 10, array()),
				'monthly by date' => array('2026-02-28', 'month', 1, array()),
				'monthly by the last weekday' => array('2026-04-24', 'month', 3, $by_weekday),
				'yearly' => array('2028-01-30', 'year', 2, array()),
			);

			foreach ($sets as $name => $set) {
				$event = cart_repeating_event_end_test_event($start, $end, $set[1], $set[2], $set[3]);
				cart_repeating_event_end_test_ends_at($set[0] . ' 12:00:00', $event, array(), $zone . ' ' . $name);
			}
		});
	}
}

function test_cart_repeating_event_leaves_removed_dates_out()
{
	$event = cart_repeating_event_end_test_event('2026-11-02 10:00:00', '2026-11-02 12:00:00', 'week', 3);
	cart_repeating_event_end_test_ends_at('2026-11-23 12:00:00', $event, array('1'), 'the last date stays');
	cart_repeating_event_end_test_ends_at('2026-11-16 12:00:00', $event, array('3'), 'the last date is removed');
	pg_assert_false(pg_calendar_event_repeat_left($event, array('1', '2', '3'), strtotime('2026-11-01')), 'every repeat is removed');
}

function test_cart_repeating_event_without_a_repeat()
{
	$start = '2026-11-02 10:00:00';
	$end = '2026-11-02 12:00:00';
	$now = strtotime('2026-11-02 11:00:00');
	$no_day = array();

	foreach (array('sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat') as $day) {
		$no_day['recurrence_day_' . $day] = '0';
	}

	pg_assert_false(pg_calendar_event_repeat_left(cart_repeating_event_end_test_event($start, $end, 'week', 0), array(), $now), 'no repeat stored');
	pg_assert_false(pg_calendar_event_repeat_left(cart_repeating_event_end_test_event($start, $end, 'week', 5, array('recurrence' => '0')), array(), $now), 'an event that no longer repeats');
	pg_assert_false(pg_calendar_event_repeat_left(cart_repeating_event_end_test_event($start, $end, '', 5), array(), $now), 'an unknown repeat type');
	pg_assert_false(pg_calendar_event_repeat_left(cart_repeating_event_end_test_event($start, $end, 'day', 999999999, $no_day), array(), $now), 'daily on no day of the week');
}

function test_cart_repeating_event_huge_stored_count_stops_early()
{
	$event = cart_repeating_event_end_test_event('2026-11-02 10:00:00', '2026-11-02 12:00:00', 'day', 999999999);
	pg_assert_true(pg_calendar_event_repeat_left($event, array(), strtotime('2026-12-22')), 'stops at the first date left');
}

function test_cart_repeating_event_asks_the_shared_rule()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	$start = strpos($source, 'function check_for_recurring_instance_in_the_future(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_contains('return pg_calendar_event_repeat_left(', $body, 'the cart asks the shared rule');
	pg_assert_contains('FROM calendar_event_exceptions', $body, 'it reads the removed dates');
}
