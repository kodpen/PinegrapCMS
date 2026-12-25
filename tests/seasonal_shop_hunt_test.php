<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a shop that is closed for half the year: the sales watch once
 * what was bought is off sale, the stock plan in the last days of a season.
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

// A day's sales for each of $count days from $from on.
function seasonal_shop_test_days(array $days, $from, $count, $sold)
{
	for ($i = 0; $i < $count; $i++) {
		$days[erp_stock_plan_shift_day($from, $i)] = array('sold' => $sold, 'stock' => 50);
	}

	return $days;
}

// Last year's weeks after the last day of the season sold next to nothing:
// the plan lowers what it orders, as it did a week before when a few of those
// weeks' days were still open.
function test_seasonal_shop_stock_plan_season_ends()
{
	require_once PG_FUNCTIONS_DIR . '/includes/erp/stock_plan.php';

	$today = '2027-09-29';
	$from = '2026-01-01';
	$year_ago = erp_stock_plan_shift_day($today, -ERP_STOCK_PLAN_YEAR_DAYS);
	$before = erp_stock_plan_shift_day($year_ago, -ERP_STOCK_PLAN_SPEED_DAYS);

	$summer = seasonal_shop_test_days(array(), $before, ERP_STOCK_PLAN_SPEED_DAYS, 10);

	pg_assert_same(ERP_STOCK_PLAN_SEASON_MIN + 0.0, erp_stock_plan_season(seasonal_shop_test_days($summer, $year_ago, 5, 4), $today, $from), '20 units ahead');
	pg_assert_same(ERP_STOCK_PLAN_SEASON_MIN + 0.0, erp_stock_plan_season(seasonal_shop_test_days($summer, $year_ago, 1, 4), $today, $from), '4 units ahead');
	pg_assert_same(ERP_STOCK_PLAN_SEASON_MIN + 0.0, erp_stock_plan_season($summer, $today, $from), 'nothing ahead');

	// Weeks without a piece in stock do not say that nobody asked.
	$empty = $summer;
	for ($i = 0; $i < ERP_STOCK_PLAN_SPEED_DAYS; $i++) {
		$empty[erp_stock_plan_shift_day($year_ago, $i)] = array('sold' => 0, 'stock' => 0);
	}
	pg_assert_same(1.0, erp_stock_plan_season($empty, $today, $from), 'sold out');

	// A product that sells a piece now and then has no season.
	pg_assert_same(1.0, erp_stock_plan_season(seasonal_shop_test_days(array(), $before, 19, 1), $today, $from));
	pg_assert_same(1.0, erp_stock_plan_season(array(), $today, $from));
}
