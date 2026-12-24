<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for update_recurring_commissions() in includes/fn/ecommerce.php after
 * the site's time zone is changed: a period written in the old zone is not
 * written again, a missing one still is.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The function in a namespace whose database functions keep rows in an array.
require_once(__DIR__ . '/recurring_commissions_daily_claim_test.php');

// Writes a profile's commissions in one zone, changes the zone and runs the
// check twice. $lost is the index of a row taken away before the change.
// Returns the days of the commissions: as written, and after each check.
function recurring_commissions_time_zone_test_run($from, $to, $profile = array(), $lost = null)
{
	recurring_commissions_daily_claim_test_load();

	$store = 'PgTestRecurringCommissions\store';
	$check = 'PgTestRecurringCommissions\update_recurring_commissions';
	$kept = date_default_timezone_get();

	try {
		date_default_timezone_set($from);

		$store::$commissions = array();
		$store::$profiles = array($profile + array(
			'id' => '4',
			'affiliate_code' => 'A1',
			'order_id' => '9',
			'amount' => '500',
			'start_date' => date('Y-m-d', mktime(0, 0, 0, (int) date('n') - 4, 10, (int) date('Y'))),
			'period' => 'monthly',
			'number_of_commissions' => '4',
		));

		$store::$stored = 1000;
		call_user_func($check);

		$written = $store::$commissions;

		if ($lost !== null) {
			array_splice($store::$commissions, $lost, 1);
		}

		date_default_timezone_set($to);
		$counts = array(count($written));

		for ($run = 0; $run < 2; $run++) {
			$store::$stored = 1000;
			call_user_func($check);
			$counts[] = count($store::$commissions);
		}

		$last = end($store::$commissions);

		return array($counts, date('Y-m-d', (int) $last['created_timestamp']));
	} finally {
		date_default_timezone_set($kept);
	}
}

function test_recurring_commissions_time_zone_moved_writes_nothing_again()
{
	$moves = array(
		'west' => array('Europe/Istanbul', 'Europe/London'),
		'east' => array('Europe/Istanbul', 'Asia/Tokyo'),
		'the longest way west' => array('Pacific/Kiritimati', 'Etc/GMT+12'),
		'the longest way east' => array('Etc/GMT+12', 'Pacific/Kiritimati'),
	);

	foreach ($moves as $name => $move) {
		list($counts) = recurring_commissions_time_zone_test_run($move[0], $move[1]);
		pg_assert_same(array(4, 4, 4), $counts, $name);
	}
}

function test_recurring_commissions_time_zone_moved_month_ends_and_years()
{
	$profiles = array(
		'the last day of each month' => array('start_date' => '2023-12-31', 'number_of_commissions' => '14'),
		'yearly from a leap day' => array('start_date' => '2020-02-29', 'period' => 'yearly', 'number_of_commissions' => '4'),
	);

	foreach ($profiles as $name => $profile) {
		$count = (int) $profile['number_of_commissions'];

		foreach (array('Pacific/Kiritimati', 'Etc/GMT+12') as $to) {
			list($counts) = recurring_commissions_time_zone_test_run('Europe/Istanbul', $to, $profile);
			pg_assert_same(array($count, $count, $count), $counts, $name . ', ' . $to);
		}
	}
}

function test_recurring_commissions_time_zone_moved_a_missing_period_is_written()
{
	$profile = array('start_date' => '2024-01-31', 'number_of_commissions' => '4');

	foreach (array('Europe/London', 'Asia/Tokyo') as $to) {
		list($counts, $day) = recurring_commissions_time_zone_test_run('Europe/Istanbul', $to, $profile, 1);
		pg_assert_same(array(4, 4, 4), $counts, 'one row more, once: ' . $to);
		pg_assert_same('2024-02-29', $day, 'the period that was missing: ' . $to);
	}
}
