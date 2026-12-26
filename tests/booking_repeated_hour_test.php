<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a booking's time in the hour the clocks repeat (2026.11.0;
 * pg_booking_repeated_zone(), includes/fn/bookings.php): which of the two it
 * is on the customer's texts, the staff agenda and the Workspace calendar,
 * every other hour of the year as it was; the hour the clocks skip in the
 * API; the site's zone on a staff screen.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_agenda.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/calendar.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/home.php');

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/time.php');

function _booking_repeated_hour_at($utc)
{
	return (new DateTime($utc, new DateTimeZone('UTC')))->getTimestamp();
}

// Runs $check with PHP's zone set to $zone.
function _booking_repeated_hour_in($zone, $check)
{
	$before = date_default_timezone_get();
	date_default_timezone_set($zone);

	try {
		return $check();
	} finally {
		date_default_timezone_set($before);
	}
}

function test_booking_repeated_hour_zone_of_a_moment()
{
	$cases = array(
		// 2027-10-31, Berlin: 2:00 CEST … 2:59 CEST, 2:00 CET … 2:59 CET.
		array('Europe/Berlin', '2027-10-30 23:59:59', ''),
		array('Europe/Berlin', '2027-10-31 00:00:00', 'CEST'),
		array('Europe/Berlin', '2027-10-31 00:59:59', 'CEST'),
		array('Europe/Berlin', '2027-10-31 01:00:00', 'CET'),
		array('Europe/Berlin', '2027-10-31 01:59:59', 'CET'),
		array('Europe/Berlin', '2027-10-31 02:00:00', ''),
		// The spring change skips an hour and repeats none.
		array('Europe/Berlin', '2027-03-28 00:59:59', ''),
		array('Europe/Berlin', '2027-03-28 01:00:00', ''),
		array('America/New_York', '2027-11-07 05:30:00', 'EDT'),
		array('America/New_York', '2027-11-07 06:30:00', 'EST'),
		// Half an hour comes twice, and the zone has offsets for names.
		array('Australia/Lord_Howe', '2027-04-03 14:15:00', ''),
		array('Australia/Lord_Howe', '2027-04-03 14:45:00', '+11'),
		array('Australia/Lord_Howe', '2027-04-03 15:15:00', '+1030'),
		array('Europe/Istanbul', '2027-10-31 00:30:00', ''),
		array('UTC', '2027-10-31 00:30:00', ''),
	);

	foreach ($cases as $case) {
		pg_assert_same($case[2], pg_booking_repeated_zone(_booking_repeated_hour_at($case[1]), $case[0]), $case[0] . ' ' . $case[1]);
	}
}

// Every quarter of an hour of a year outside the repeated hour reads as the
// plain clock formats it, on each text.
function test_booking_repeated_hour_leaves_the_rest_of_the_year()
{
	foreach (array('Europe/Berlin' => 8, 'America/New_York' => 8, 'Europe/Istanbul' => 0) as $zone => $named) {
		$count = _booking_repeated_hour_in($zone, function () use ($zone) {
			$count = 0;
			$code = pg_time_format_code();

			for ($at = _booking_repeated_hour_at('2027-01-01 00:00:00'), $to = $at + 365 * 86400; $at < $to; $at += 900) {
				$plain = date($code, $at);

				if (pg_booking_time_label($at, $zone) !== $plain) {
					$count++;
					continue;
				}

				$end = $at + 900;

				if (pg_booking_repeated_zone($end, $zone) !== '') {
					continue;
				}

				$range = $plain . ' – ' . date($code, $end);
				$times = pg_booking_message_times($at, $end, $zone, 'j/n/Y', $code);

				if (($times['time'] !== $range) || (pg_booking_agenda_time($at) !== $plain)
					|| (strpos(pg_booking_agenda_range($at, $end), $plain . ' – ') !== 0)
					|| (substr(pg_booking_agenda_range($at, $end), -strlen(date($code, $end))) !== date($code, $end))) {
					pg_assert_same($range, $times['time'] . ' / ' . pg_booking_agenda_range($at, $end), $zone . ' ' . gmdate('c', $at));
				}
			}

			return $count;
		});

		pg_assert_same($named, $count, $zone . ': only the quarters of the repeated hour name their zone');
	}
}

function test_booking_repeated_hour_ranges()
{
	$cases = array(
		array('Europe/Berlin', '2027-10-31 00:00:00', 60, '02:00 CEST – 02:00 CET'),
		array('Europe/Berlin', '2027-10-31 01:00:00', 60, '02:00 – 03:00 CET'),
		array('Europe/Berlin', '2027-10-30 23:30:00', 60, '01:30 – 02:30 CEST'),
		array('Europe/Berlin', '2027-10-30 23:00:00', 60, '01:00 – 02:00 CEST'),
		array('Europe/Berlin', '2027-10-30 23:00:00', 180, '01:00 – 03:00'),
		array('America/New_York', '2027-11-07 05:00:00', 30, '01:00 – 01:30 EDT'),
		array('America/New_York', '2027-11-07 06:00:00', 30, '01:00 – 01:30 EST'),
	);

	foreach ($cases as $case) {
		$start = _booking_repeated_hour_at($case[1]);
		$end = $start + $case[2] * 60;

		pg_assert_same($case[3], pg_booking_message_times($start, $end, $case[0], 'j/n/Y', 'H:i')['time'], 'the customer: ' . $case[3]);

		$staff = _booking_repeated_hour_in($case[0], function () use ($start, $end) {
			return array(pg_booking_agenda_range($start, $end), date(pg_time_format_code(), $start), date(pg_time_format_code(), $end));
		});
		$wanted = strtr($case[3], array(substr($case[3], 0, 5) => $staff[1]));
		$parts = explode(' – ', $case[3]);
		$wanted = $staff[1] . substr($parts[0], 5) . ' – ' . $staff[2] . substr($parts[1], 5);
		pg_assert_same($wanted, $staff[0], 'the staff: ' . $case[3]);
	}

	// A start told alone, as the staff's bell does.
	$start = _booking_repeated_hour_at('2027-10-31 01:00:00');
	pg_assert_same('02:00 CET', pg_booking_message_times($start, $start, 'Europe/Berlin', 'j/n/Y', 'H:i')['time']);
}

// One of the two hours is taken: the other still says which it is.
function test_booking_repeated_hour_offered_alone()
{
	$first = _booking_repeated_hour_at('2027-10-31 00:00:00');
	$labels = pg_booking_time_labels(array($first), 'Europe/Berlin');
	pg_assert_same(' CEST', substr($labels[$first], -5));

	$labels = _booking_repeated_hour_in('Europe/Berlin', function () use ($first) {
		return pg_booking_agenda_slot_labels(array($first + 3600), 30);
	});
	pg_assert_same(' CET', substr($labels[$first + 3600], -4));
}

function test_booking_repeated_hour_on_the_calendar()
{
	_booking_repeated_hour_in('Europe/Berlin', function () {
		$event = function ($start, $minutes) {
			return array('id' => 1, 'kind' => 'booking', 'title' => 'Night', 'starts_at' => $start, 'ends_at' => $start + $minutes * 60, 'all_day' => 0, 'layer' => 'Booking', 'url' => '');
		};
		$first = _booking_repeated_hour_at('2027-10-31 00:00:00');
		$place = function ($one) {
			$days = ws_booking_calendar_place(array('2027-10-30' => array('events' => array()), '2027-10-31' => array('events' => array())), array($one));

			return array_map(function ($day) {
				return array_map(function ($drawn) {
					return array($drawn['time'], $drawn['time_zone'], $drawn['until'], $drawn['until_zone']);
				}, $day['events']);
			}, array_values($days));
		};

		pg_assert_same(array(array(), array(array('02:00', 'CEST', '02:00', 'CET'))), $place($event($first, 60)));
		pg_assert_same(array(array(), array(array('04:00', '', '05:00', ''))), $place($event($first + 3 * 3600, 60)));
		// A night booking: each day names what lies on it.
		pg_assert_same(array(array(array('22:00', '', '24:00', '')), array(array('00:00', '', '02:30', 'CET'))), $place($event($first - 4 * 3600, 330)));

		$rows = ws_home_calendar_rows(array($event($first, 60), array('kind' => 'meeting') + $event($first, 60)), strtotime('2027-10-31 00:00:00'), strtotime('2027-10-31 23:59:59'), $first);
		pg_assert_same(array('CEST', 'CET'), array($rows[0]['time_zone'], $rows[0]['until_zone']), 'today\'s card');
		pg_assert_same('', $rows[1]['time_zone'], 'what is no booking is left as it was');
	});
}

function test_booking_repeated_hour_skipped_hour_in_the_api()
{
	_booking_repeated_hour_in('Europe/Berlin', function () {
		foreach (array('2027-03-28T02:00', '2027-03-28 02:59:59', '20270328T0230') as $value) {
			pg_assert_true(api_time_skipped($value), $value);
		}

		foreach (array('2027-03-28T01:59', '2027-03-28T03:00', '2027-03-28T02:00Z', '2027-03-28T02:00+01:00', '2027-10-31T02:00', '2027-03-28', '1806195600', 'no time', '') as $value) {
			pg_assert_false(api_time_skipped($value), $value);
		}

		pg_assert_same(_booking_repeated_hour_at('2027-10-31 01:00:00'), api_time_parse('2027-10-31T02:00'), 'of the repeated hour the second, as the parameter says');
	});

	// The change skips midnight: the day alone is still that day.
	_booking_repeated_hour_in('America/Santiago', function () {
		pg_assert_false(api_time_skipped('2027-09-05'));
		pg_assert_true(api_time_skipped('2027-09-05T00:00'));
	});
}

function test_booking_repeated_hour_site_zone_note()
{
	$now = _booking_repeated_hour_at('2027-01-15 12:00:00');

	pg_assert_contains('Europe/Berlin', pg_booking_agenda_zone_note('America/New_York', 'Europe/Berlin', $now));
	pg_assert_contains('Africa/Lagos', pg_booking_agenda_zone_note('Europe/Berlin', 'Africa/Lagos', $now), 'the same clock in winter alone');

	foreach (array('', 'Europe/Berlin', 'Europe/Paris', 'No/Zone') as $same) {
		pg_assert_same('', pg_booking_agenda_zone_note($same, 'Europe/Berlin', $now), 'nothing for ' . $same);
	}
}
