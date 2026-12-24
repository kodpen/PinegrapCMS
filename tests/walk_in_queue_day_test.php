<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the day a walk-in queue place is on (pg_waiting_day() in
 * includes/fn/walk_in_queue.php): the day its opening began, so a place open
 * past midnight stays on that evening until its next opening, and the closing
 * time that goes with it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Friday 18:00 to 00:00 and Saturday 00:00 to 02:00; 2026-11-27 is a Friday.
const WALK_IN_QUEUE_DAY_NIGHT = '{"5":[["18:00","24:00"]],"6":[["00:00","02:00"]]}';

function _walk_in_queue_day($hours, $exceptions, $text, $zone = 'Europe/Istanbul')
{
	$zone = new DateTimeZone($zone);

	return pg_waiting_day($hours, $exceptions, (new DateTime($text, $zone))->getTimestamp(), $zone);
}

function _walk_in_queue_day_closes($hours, $exceptions, $text, $zone = 'Europe/Istanbul')
{
	$zone = new DateTimeZone($zone);
	$closes = pg_waiting_closes_at($hours, $exceptions, (new DateTime($text, $zone))->getTimestamp(), $zone);

	return ($closes === 0) ? '' : (new DateTime('@' . $closes))->setTimezone($zone)->format('Y-m-d H:i');
}

function test_walk_in_queue_day_past_midnight_is_the_evening_it_opened()
{
	$night = WALK_IN_QUEUE_DAY_NIGHT;

	pg_assert_same(20261127, _walk_in_queue_day($night, array(), '2026-11-27 23:50'), 'Friday evening');
	pg_assert_same(20261127, _walk_in_queue_day($night, array(), '2026-11-28 00:00'), 'the moment of midnight');
	pg_assert_same(20261127, _walk_in_queue_day($night, array(), '2026-11-28 00:30'), 'still Friday');
	pg_assert_same(20261127, _walk_in_queue_day($night, array(), '2026-11-28 01:59:59'), 'the last second');
	pg_assert_same(20261127, _walk_in_queue_day($night, array(), '2026-11-28 02:01'), 'closed: the last people are still called');
	pg_assert_same(20261127, _walk_in_queue_day($night, array(), '2026-11-28 12:00'), 'noon on Saturday, shut');
	pg_assert_same(20261127, _walk_in_queue_day($night, array(), '2026-12-04 17:59'), 'until the next opening');
	pg_assert_same(20261204, _walk_in_queue_day($night, array(), '2026-12-04 18:00'), 'which begins the next day');

	// Open every night: the next opening is on the same Saturday.
	$nights = '{"5":[["18:00","24:00"]],"6":[["00:00","02:00"],["18:00","24:00"]],"7":[["00:00","02:00"],["10:00","16:00"]]}';
	pg_assert_same(20261127, _walk_in_queue_day($nights, array(), '2026-11-28 17:59'));
	pg_assert_same(20261128, _walk_in_queue_day($nights, array(), '2026-11-28 18:00'), 'the next opening');
	pg_assert_same(20261128, _walk_in_queue_day($nights, array(), '2026-11-29 09:59'));
	pg_assert_same(20261129, _walk_in_queue_day($nights, array(), '2026-11-29 10:00'));
	pg_assert_same(20261129, _walk_in_queue_day($nights, array(), '2026-11-29 20:00'), 'a day opening, over');
	pg_assert_same(20261130, _walk_in_queue_day($nights, array(), '2026-11-30 09:00'), 'did not run on: the calendar day');
}

function test_walk_in_queue_day_past_midnight_closes_when_the_night_ends()
{
	$night = WALK_IN_QUEUE_DAY_NIGHT;

	pg_assert_same('2026-11-28 02:00', _walk_in_queue_day_closes($night, array(), '2026-11-27 23:50'), 'two more hours');
	pg_assert_same('2026-11-28 02:00', _walk_in_queue_day_closes($night, array(), '2026-11-28 00:30'));
	pg_assert_same('', _walk_in_queue_day_closes($night, array(), '2026-11-28 02:01'), 'closed');
	pg_assert_same('', _walk_in_queue_day_closes($night, array(), '2026-11-28 12:00'));

	// 23:50 with a wait of 15 minutes: given, no longer "closing".
	$zone = new DateTimeZone('Europe/Istanbul');
	$now = (new DateTime('2026-11-27 23:50', $zone))->getTimestamp();
	pg_assert_same('', pg_waiting_join_refusal(3, 0, 900, $now, pg_waiting_closes_at($night, array(), $now, $zone)));
}

function test_walk_in_queue_day_of_a_place_not_open_across_midnight_is_the_calendar_day()
{
	$until_midnight = '{"5":[["18:00","24:00"]],"6":[["10:00","14:00"]]}';
	pg_assert_same(20261127, _walk_in_queue_day($until_midnight, array(), '2026-11-27 23:59'));
	pg_assert_same(20261128, _walk_in_queue_day($until_midnight, array(), '2026-11-28 00:00'), 'the evening does not run on');
	pg_assert_same('2026-11-28 00:00', _walk_in_queue_day_closes($until_midnight, array(), '2026-11-27 23:50'));

	$from_midnight = '{"5":[["18:00","23:00"]],"6":[["00:00","02:00"]]}';
	pg_assert_same(20261128, _walk_in_queue_day($from_midnight, array(), '2026-11-28 00:30'), 'an opening that began at midnight');
	pg_assert_same('2026-11-27 23:00', _walk_in_queue_day_closes($from_midnight, array(), '2026-11-27 22:50'));

	$office = '{"5":[["09:00","12:00"],["13:00","17:00"]]}';
	pg_assert_same(20261127, _walk_in_queue_day($office, array(), '2026-11-27 16:00'));
	pg_assert_same(20261127, _walk_in_queue_day($office, array(), '2026-11-27 23:00'), 'after closing, the same day');

	foreach (array(array(), '', '{}', 'not json') as $none) {
		pg_assert_same(20261128, _walk_in_queue_day($none, array(), '2026-11-28 00:30'), 'no hours');
	}
}

function test_walk_in_queue_day_open_around_the_clock_is_the_calendar_day()
{
	// An opening that never ends would keep one day for ever: a day open from
	// 00:00 to 24:00 is its own, and its numbers start again at midnight.
	$always = array();

	for ($day = 1; $day <= 7; $day++) {
		$always[$day] = array(array('00:00', '24:00'));
	}

	pg_assert_same(20261127, _walk_in_queue_day($always, array(), '2026-11-27 23:50'));
	pg_assert_same(20261128, _walk_in_queue_day($always, array(), '2026-11-28 00:30'));
	pg_assert_true(_walk_in_queue_day_closes($always, array(), '2026-11-27 23:50') > '2026-11-29', 'it does not close');

	// Friday evening, the whole of Saturday, Sunday until 02:00.
	$weekend = array(5 => array(array('18:00', '24:00')), 6 => array(array('00:00', '24:00')), 7 => array(array('00:00', '02:00')));
	pg_assert_same(20261128, _walk_in_queue_day($weekend, array(), '2026-11-28 00:30'), 'Saturday is its own opening');
	pg_assert_same(20261128, _walk_in_queue_day($weekend, array(), '2026-11-29 01:00'), 'and runs on into Sunday');
	pg_assert_same(20261128, _walk_in_queue_day($weekend, array(), '2026-11-29 02:01'), 'shut, until Friday');
	pg_assert_same('2026-11-29 02:00', _walk_in_queue_day_closes($weekend, array(), '2026-11-28 12:00'));
}

function test_walk_in_queue_day_with_days_off_and_special_hours()
{
	$night = WALK_IN_QUEUE_DAY_NIGHT;

	$saturday_off = array('2026-11-28' => array());
	pg_assert_same(20261128, _walk_in_queue_day($night, $saturday_off, '2026-11-28 00:30'), 'Saturday is a day off');
	pg_assert_same('2026-11-28 00:00', _walk_in_queue_day_closes($night, $saturday_off, '2026-11-27 23:50'));

	$friday_off = array('2026-11-27' => array());
	pg_assert_same(20261128, _walk_in_queue_day($night, $friday_off, '2026-11-28 00:30'), 'no evening ran on');
	pg_assert_same('2026-11-28 02:00', _walk_in_queue_day_closes($night, $friday_off, '2026-11-28 00:30'), 'the weekly hours still hold');

	// New Year's Eve, a Thursday without weekly hours, and its night.
	$special = array('2026-12-31' => array(array('20:00', '24:00')), '2027-01-01' => array(array('00:00', '04:00'), array('18:00', '24:00')));
	pg_assert_same(20261231, _walk_in_queue_day($night, $special, '2027-01-01 03:00'), 'special hours, over the year');
	pg_assert_same('2027-01-01 04:00', _walk_in_queue_day_closes($night, $special, '2026-12-31 23:00'));
	pg_assert_same(20261231, _walk_in_queue_day($night, $special, '2027-01-01 17:59'));
	pg_assert_same(20270101, _walk_in_queue_day($night, $special, '2027-01-01 18:00'));
	pg_assert_same(20270101, _walk_in_queue_day($night, $special, '2027-01-02 01:00'), 'special evening, weekly morning');
}

function test_walk_in_queue_day_over_the_clock_change()
{
	// Berlin, Sunday 2026-10-25: 03:00 goes back to 02:00.
	$night = '{"6":[["18:00","24:00"]],"7":[["00:00","04:00"]]}';
	$zone = new DateTimeZone('Europe/Berlin');
	$opens = (new DateTime('2026-10-24 18:00', $zone))->getTimestamp();

	pg_assert_same($opens + 11 * 3600, pg_waiting_closes_at($night, array(), $opens + 60, $zone), 'the night has an hour more');
	pg_assert_same(20261024, pg_waiting_day($night, array(), $opens + 11 * 3600, $zone));

	// Berlin, Sunday 2026-03-29: 02:00 goes forward to 03:00.
	$opens = (new DateTime('2026-03-28 18:00', $zone))->getTimestamp();
	pg_assert_same($opens + 9 * 3600, pg_waiting_closes_at($night, array(), $opens + 60, $zone), 'and an hour less');
	pg_assert_same(20260328, pg_waiting_day($night, array(), $opens + 9 * 3600, $zone));

	// Beirut, Sunday 2026-03-29: midnight itself is skipped.
	$zone = new DateTimeZone('Asia/Beirut');
	$opens = (new DateTime('2026-03-28 18:00', $zone))->getTimestamp();
	pg_assert_same(20260328, pg_waiting_day($night, array(), $opens + 6 * 3600, $zone), '01:00, the first moment of Sunday');
	pg_assert_same($opens + 9 * 3600, pg_waiting_closes_at($night, array(), $opens + 60, $zone));
}

function test_walk_in_queue_day_stays_in_the_queue_until_the_place_closes()
{
	// A number is given only up to the closing time, so the day it is written
	// with has to be in the queue until then: otherwise nobody calls its person.
	$zone = new DateTimeZone('Europe/Istanbul');
	$weeks = array(
		WALK_IN_QUEUE_DAY_NIGHT,
		'{"1":[["00:00","24:00"]],"2":[["00:00","24:00"]],"3":[["00:00","05:00"],["20:00","24:00"]],"4":[["00:00","23:00"]]}',
		'{"5":[["08:00","12:00"],["13:00","24:00"]],"6":[["00:00","03:00"],["12:00","24:00"]],"7":[["00:00","03:00"]]}',
	);
	$start = (new DateTime('2026-11-23 00:00', $zone))->getTimestamp();

	foreach ($weeks as $index => $hours) {
		$bad = array();

		for ($now = $start; $now < $start + 8 * 86400; $now += 1500) {
			$closes = pg_waiting_closes_at($hours, array(), $now, $zone);

			if (($closes > 0) && !in_array(pg_waiting_day($hours, array(), $now, $zone), pg_waiting_queue_days($hours, array(), $closes - 1, $zone), true)) {
				$bad[] = date('D H:i', $now);
			}
		}

		pg_assert_same(array(), $bad, 'week ' . $index);
	}
}

function test_walk_in_queue_day_is_asked_by_every_reader()
{
	$zone = date_default_timezone_get();
	date_default_timezone_set('Europe/Istanbul');
	$place = array('hours' => pg_booking_hours_clean(WALK_IN_QUEUE_DAY_NIGHT), 'exceptions' => array());
	$night = mktime(0, 0, 20, 11, 28, 2026);

	pg_assert_same(20261127, pg_waiting_place_day($place, $night));

	// A second press 40 seconds later, over midnight, takes no second number.
	$kept = array('service' => 's1', 'state' => 'waiting', 'day' => 20261127, 'joined_at' => $night - 40);
	pg_assert_true(pg_waiting_take_repeated($kept, 's1', $place, $night));
	date_default_timezone_set($zone);

	pg_assert_false(function_exists('pg_waiting_today'), 'no day without a place');

	foreach (array('queue.php', 'queue_kiosk.php', 'queue_report.php', 'includes/api/resources/queue.php', 'includes/fn/walk_in_queue_desk.php',
		'includes/fn/walk_in_queue_places.php', 'includes/fn/walk_in_queue_screens.php', 'includes/fn/walk_in_queue_tickets.php') as $file) {
		pg_assert_true(preg_match('/pg_waiting_place_(queue_)?days?\(\$/', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file)) === 1, $file);
	}
}
