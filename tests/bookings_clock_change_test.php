<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Bookings over a clock change, in a zone of the northern half, one of the
 * southern half and one without a change: the times offered on the day, the
 * two times of the hour that comes twice, the reminders and the limits.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/bookings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_messages.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_manage.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_booking.php');

// zone => the day the clock goes forward, the day it goes back, and the
// first pass of a repeated half past (UTC).
function bookings_clock_change_test_zones()
{
	return array(
		'Europe/Berlin'    => array('2027-03-28', '2027-10-31', '2027-10-31 00:30:00'),
		'America/New_York' => array('2027-03-14', '2027-11-07', '2027-11-07 05:30:00'),
		'Australia/Sydney' => array('2027-10-03', '2027-04-04', '2027-04-03 15:30:00'),
	);
}

function bookings_clock_change_test_slots($day, $zone, $busy = array())
{
	$staff = array('hours' => array_fill(1, 7, array(array('00:00', '24:00'))));
	$now = (new DateTime($day . ' 12:00', new DateTimeZone($zone)))->getTimestamp() - 5 * 86400;

	return pg_booking_slots(array('length_minutes' => 30), $staff, $day, $busy, $now, array('zone' => $zone));
}

// Half an hour each, a day has 46, 50 or 48 of them, none twice, none at a
// clock time that does not exist and none on another day.
function test_bookings_clock_change_times_offered()
{
	$days = array('Europe/Istanbul' => array('2027-03-28' => 48, '2027-10-31' => 48));

	foreach (bookings_clock_change_test_zones() as $zone => $case) {
		$days[$zone] = array($case[0] => 46, $case[1] => 50);
	}

	foreach ($days as $zone => $counts) {
		foreach ($counts as $day => $count) {
			$starts = bookings_clock_change_test_slots($day, $zone);

			pg_assert_same($count, count(array_unique($starts)), $zone . ' ' . $day);
			pg_assert_same($count, count(array_unique(pg_booking_time_labels($starts, $zone))), $zone . ' ' . $day . ' each time reads its own');

			foreach ($starts as $index => $start) {
				if ((new DateTime('@' . $start))->setTimezone(new DateTimeZone($zone))->format('Y-m-d') !== $day || (($index > 0) && ($start - $starts[$index - 1] !== 1800))) {
					pg_assert_true(false, $zone . ' ' . $day . ' start ' . $index);
				}
			}
		}
	}
}

// Taking one of the two times leaves the other free.
function test_bookings_clock_change_one_of_the_two_taken()
{
	foreach (bookings_clock_change_test_zones() as $zone => $case) {
		$first = (new DateTime($case[2], new DateTimeZone('UTC')))->getTimestamp();
		$starts = bookings_clock_change_test_slots($case[1], $zone, array(array($first, $first + 1800)));

		pg_assert_false(in_array($first, $starts, true), $zone . ' taken');
		pg_assert_true(in_array($first + 3600, $starts, true), $zone . ' the same clock time an hour on is free');
	}
}

// Every 15 minutes the job asks: each reminder goes once, its hours before
// the start as time passes, and the cancel limit closes at the same moment.
function test_bookings_clock_change_reminders_and_limits()
{
	foreach (bookings_clock_change_test_zones() as $zone => $case) {
		foreach (array($case[0], $case[1]) as $day) {
			$start = (new DateTime($day . ' 10:00', new DateTimeZone($zone)))->getTimestamp();
			$sent = array();

			for ($now = $start - 30 * 3600, $last = $now - 900; $now < $start; $last = $now, $now += 900) {
				$due = pg_booking_reminder_due($start, $start - 90 * 3600, array(24, 2), $last, $now);

				if ($due > 0) {
					$sent[] = array($due, ($start - $now) / 3600);
				}
			}

			pg_assert_same(array(array(24, 24), array(2, 2)), $sent, $zone . ' ' . $day);

			$booking = array('status' => 'confirmed', 'start_at' => $start, 'end_at' => $start + 1800);
			$policy = array('cancel_hours' => 24, 'reschedule' => 1);
			pg_assert_true(pg_booking_manage_rights($booking, $policy, $start - 24 * 3600 - 1)['cancel'], $zone . ' ' . $day . ' just in time');
			pg_assert_false(pg_booking_manage_rights($booking, $policy, $start - 24 * 3600 + 1)['cancel'], $zone . ' ' . $day . ' too late');
		}
	}
}
