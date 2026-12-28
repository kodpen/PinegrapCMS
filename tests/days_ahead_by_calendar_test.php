<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the days counted ahead by the calendar next to a clock change:
 * the first charge a price notice may change (subscription_renewal.php), the
 * day a tax exemption is asked about (subscription_exemption.php), the
 * charges whose VAT id is asked about (subscription_vat.php), how far
 * ahead a booking is offered (bookings.php, booking_manage.php,
 * widgets_booking.php) and the due date of a survey's follow-up task
 * (feedback_followup.php). In America/New_York the clocks go forward on
 * 2027-03-14 and back on 2026-11-01.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_exemption.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/bookings.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/booking_manage.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_booking.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');

// Runs $check with New York as the site's zone, then restores the zone.
function days_ahead_test_in_new_york($check)
{
	$before = date_default_timezone_get();
	date_default_timezone_set('America/New_York');

	try {
		$check();
	} finally {
		date_default_timezone_set($before);
	}
}

// The first charge a notice given at $now may change, for a monthly
// subscription charged next at $next.
function days_ahead_test_effective($now, $next)
{
	$next = strtotime($next);
	$row = array('next_charge_at' => (string) $next, 'created_at' => (string) strtotime('-1 month', $next), 'period' => 'monthly');

	return date('Y-m-d H:i', pg_subscription_price_effective_at($row, array(), strtotime($now)));
}

function test_days_ahead_price_notice()
{
	days_ahead_test_in_new_york(function () {
		pg_assert_same(14, pg_subscription_price_notice_days());

		// Clocks back: 14 times 86400 seconds end at 23:30 on the 13th day.
		pg_assert_same('2026-12-07 23:45', days_ahead_test_effective('2026-10-25 00:30', '2026-11-07 23:45'), 'a charge on the 13th day keeps its price');
		pg_assert_same('2026-12-08 00:15', days_ahead_test_effective('2026-10-25 00:30', '2026-11-08 00:15'), 'nor does one a quarter of an hour short of 14 days');
		pg_assert_same('2026-11-08 00:30', days_ahead_test_effective('2026-10-25 00:30', '2026-11-08 00:30'), 'the 14th day at the same time takes it');

		// Clocks forward: they end an hour late.
		pg_assert_same('2027-03-20 12:00', days_ahead_test_effective('2027-03-06 12:00', '2027-03-20 12:00'), 'a charge 14 days later is not put off by a month');
		pg_assert_same('2027-04-20 11:59', days_ahead_test_effective('2027-03-06 12:00', '2027-03-20 11:59'), 'a minute short of 14 days is');

		pg_assert_same('2026-06-24 12:00', days_ahead_test_effective('2026-06-10 12:00', '2026-06-24 12:00'), 'an ordinary day');
		pg_assert_same('2026-07-24 11:59', days_ahead_test_effective('2026-06-10 12:00', '2026-06-24 11:59'), 'an ordinary day, a minute short');
	});
}

// The day the exemption is asked about at $now, the next charge being far.
function days_ahead_test_exemption_day($now)
{
	$asked = array();
	$now = strtotime($now);
	$row = array('id' => '7', 'amount' => '10000', 'currency' => '', 'status' => 'active', 'period' => 'yearly', 'recurring_start_date' => '',
		'created_at' => (string) strtotime('-10 months', $now), 'next_charge_at' => (string) strtotime('+2 months', $now));

	pg_subscription_exemption_state(function ($day) use (&$asked) {
		$asked[] = $day;

		return true;
	}, $row, array(), $now);

	return $asked;
}

function test_days_ahead_exemption_day()
{
	days_ahead_test_in_new_york(function () {
		pg_assert_same(17, pg_subscription_vat_window_days());
		pg_assert_same(array('2026-11-17'), days_ahead_test_exemption_day('2026-10-31 00:30'), 'clocks back');
		pg_assert_same(array('2027-03-30'), days_ahead_test_exemption_day('2027-03-13 23:30'), 'clocks forward');
		pg_assert_same(array('2026-06-27'), days_ahead_test_exemption_day('2026-06-10 23:30'), 'an ordinary day');
	});
}

// The end of the window in which VAT ids are asked about at $now, and how
// often the id of a charge at that very moment is asked about when the daily
// job runs then and an hour and a half later.
function days_ahead_test_vat_window($now)
{
	$now = strtotime($now);
	$charge = strtotime('+17 days', $now);
	$detail = null;
	$asked = 0;
	$ends = array();

	foreach (array($now, $now + 5400) as $run) {
		pg_subscription_vat_run($run, array('event' => function ($id, $kind, $order_id, $amount, $text) use (&$detail) {
			$detail = $text;

			return 1;
		}), array(
			'rows' => function ($until) use (&$ends, &$detail, $charge) {
				$ends[] = date('Y-m-d H:i', $until);

				return ($charge > $until) ? array() : array(array('id' => 7, 'next_charge_at' => (string) $charge, 'vat_detail' => $detail,
					'tax_exempt' => '1', 'vat_id' => 'FR40303265045', 'vat_checked_at' => '1', 'vat_request_id' => '', 'tax_number' => '', 'billing_country' => 'FR'));
			},
			'check' => function ($id) use (&$asked, $run) {
				$asked++;

				return array('id' => $id, 'country' => 'FR', 'number' => substr($id, 2), 'status' => 'valid', 'name' => '',
					'address' => '', 'request_id' => '', 'checked_at' => $run, 'error' => '', 'cached' => false);
			},
			'site_country' => function () { return 'DE'; },
			'clock' => function () { return 0; },
		), 90);
	}

	return $ends[0] . ', asked ' . $asked;
}

function test_days_ahead_vat_window()
{
	days_ahead_test_in_new_york(function () {
		pg_assert_same('2026-11-17 00:30, asked 1', days_ahead_test_vat_window('2026-10-31 00:30'), 'clocks back');
		pg_assert_same('2027-03-30 23:30, asked 1', days_ahead_test_vat_window('2027-03-13 23:30'), 'clocks forward');
		pg_assert_same('2026-06-27 23:30, asked 1', days_ahead_test_vat_window('2026-06-10 23:30'), 'an ordinary day');
	});
}

// The hours offered on $day at $now with a horizon of 7 days, for a service
// of an hour between 09:00 and 13:00.
function days_ahead_test_hours($now, $day)
{
	$zone = new DateTimeZone('America/New_York');
	$staff = array('hours' => array_fill(1, 7, array(array('09:00', '13:00'))));
	$slots = pg_booking_slots(array('length_minutes' => 60), $staff, $day, array(), (new DateTime($now, $zone))->getTimestamp(),
		array('zone' => 'America/New_York', 'horizon_days' => 7));

	return array_map(function ($start) use ($zone) {
		return (new DateTime('@' . $start))->setTimezone($zone)->format('H:i');
	}, $slots);
}

// The booking functions take the zone with the policy, whatever PHP's own is.
function test_days_ahead_booking_times()
{
	$before = date_default_timezone_get();

	try {
		foreach (array('America/New_York', 'Europe/Istanbul') as $site) {
			date_default_timezone_set($site);
			pg_assert_same(array('09:00', '10:00'), days_ahead_test_hours('2026-10-28 10:00', '2026-11-04'), 'clocks back, PHP in ' . $site);
			pg_assert_same(array('09:00', '10:00'), days_ahead_test_hours('2027-03-10 10:00', '2027-03-17'), 'clocks forward, PHP in ' . $site);
			pg_assert_same(array('09:00', '10:00'), days_ahead_test_hours('2026-06-10 10:00', '2026-06-17'), 'an ordinary day, PHP in ' . $site);
		}
	} finally {
		date_default_timezone_set($before);
	}
}

function test_days_ahead_booking_months()
{
	$months = function ($now, $days) {
		return pg_booking_manage_months((new DateTime($now, new DateTimeZone('America/New_York')))->getTimestamp(), $days, 'America/New_York');
	};

	pg_assert_same(array('2026-10', '2026-11', '2026-12'), $months('2026-10-17 00:30', 45), 'clocks back');
	pg_assert_same(array('2027-03'), $months('2027-03-01 23:30', 30), 'clocks forward');
	pg_assert_same(array('2026-06'), $months('2026-06-10 23:30', 20), 'an ordinary day');
	pg_assert_same(array('2026-06', '2026-07'), $months('2026-06-10 23:30', 21), 'an ordinary day, one further');
}

// The last day of the month the booking calendar offers, a service of a
// quarter of an hour being given round the clock.
function test_days_ahead_booking_month_days()
{
	$last = function ($now, $days, $month) {
		$staff = array(array('id' => 1, 'hours' => array_fill(1, 7, array(array('00:00', '24:00')))));
		$offered = pg_booking_month_days(array('length_minutes' => 15), $staff, $month, array(),
			(new DateTime($now, new DateTimeZone('America/New_York')))->getTimestamp(), array('zone' => 'America/New_York', 'horizon_days' => $days));

		return end($offered);
	};

	pg_assert_same('2026-11-07', $last('2026-10-31 00:30', 7, '2026-11'), 'clocks back');
	pg_assert_same('2027-03-20', $last('2027-03-13 23:30', 7, '2027-03'), 'clocks forward');
	pg_assert_same('2026-06-17', $last('2026-06-10 23:30', 7, '2026-06'), 'an ordinary day');
}

function test_days_ahead_followup_due_date()
{
	days_ahead_test_in_new_york(function () {
		$due = function ($now) {
			$row = array('contact_id' => 884, 'record_type' => 'booking', 'record_id' => 12, 'score' => 2, 'comment' => '');

			return pg_feedback_followup_input($row, array('name' => 'After a booking', 'kind' => PG_FEEDBACK_CSAT), 5, 0, strtotime($now))['due_date'];
		};

		pg_assert_same(2, PG_FEEDBACK_FOLLOWUP_DAYS);
		pg_assert_same('2026-11-02', $due('2026-10-31 00:30'), 'clocks back');
		pg_assert_same('2027-03-15', $due('2027-03-13 23:30'), 'clocks forward');
		pg_assert_same('2026-06-12', $due('2026-06-10 23:30'), 'an ordinary day');
	});
}
