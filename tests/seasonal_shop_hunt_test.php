<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a shop that is closed for half the year: the sales watch once
 * what was bought is off sale.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Hourly counts of the 8 weeks before $cut, $per_hour orders each hour.
function seasonal_shop_test_counts($cut, $per_hour)
{
	return array_fill($cut - (8 * 168) - 2, (8 * 168) + 2, $per_hour);
}

// Orders that stopped because everything that sold is off sale are the end of
// the season, not a fault; with goods that still sell they are one.
function test_seasonal_shop_sales_watch_closed()
{
	$cut = 500000;
	$end = $cut * 3600;
	$all = pg_sales_watch_norm(seasonal_shop_test_counts($cut, 2), $cut);
	$stopped = pg_sales_watch_judge_orders($all, array(), $end, 0, 0.002);

	pg_assert_true(is_array($stopped), 'the orders stopped');

	// Nothing that sold is for sale any more.
	pg_assert_true(pg_sales_watch_closed_for_now($stopped, pg_sales_watch_norm(array(), $cut), array(), $end, 0, 0.002));
	// A gift card now and then goes on: too few orders to miss one.
	pg_assert_true(pg_sales_watch_closed_for_now($stopped, pg_sales_watch_norm(array($cut - 30 => 12, $cut - 60 => 12), $cut), array(), $end, 0, 0.002));
	// The goods are all still there: a fault.
	pg_assert_same(false, pg_sales_watch_closed_for_now($stopped, $all, array(), $end, 0, 0.002));
	// Orders as usual are no alert at all.
	pg_assert_same(false, pg_sales_watch_closed_for_now(null, null, array(), $end, 0, 0.002));
}

// The sentence carries the figures and why it is told once, inside the
// length an alert keeps.
function test_seasonal_shop_sales_watch_sentence()
{
	$text = pg_sales_watch_closed_sentence('Site', array('hours' => 12, 'orders' => 0, 'expected' => 7.2));

	pg_assert_contains('Site: 0 orders in 12 hours, about 7 expected. ', $text);
	pg_assert_contains('told only once', $text);
	pg_assert_true(strlen($text) <= PG_OPS_ALERT_DETAIL_MAX);
}
