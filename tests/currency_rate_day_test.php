<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The recorded exchange rate is asked for days of the calendar alone: MySQL 8
 * ends a query that compares a DATE column with 31 February, where MariaDB
 * and MySQL 5.7 find no row.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_currency_rate_is_not_asked_for_a_day_out_of_the_calendar()
{
	$days = array('2026-02-28', '9999-12-31', '2026-02-31', '2026-13-01', '0000-00-00', 'abc');
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/currency_rate_day_run.php') . ' ' . implode(' ', array_map('escapeshellarg', $days)) . ' 2>&1', $said);
	$result = json_decode(implode("\n", $said), true);
	pg_assert_true(is_array($result), implode("\n", $said));

	pg_assert_same(array('2026-02-20', 1), $result['2026-02-28'], 'the last day of February');
	pg_assert_same(array('2026-02-20', 1), $result['9999-12-31'], 'the latest rate (pg_currency_rate_latest())');

	foreach (array('2026-02-31', '2026-13-01', '0000-00-00', 'abc') as $day) {
		pg_assert_same(array(false, 0), $result[$day], $day . ': no rate, and the database is not asked');
	}
}
