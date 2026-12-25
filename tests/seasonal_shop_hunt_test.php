<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a shop that is closed for half the year: the sales watch once
 * what was bought is off sale, the stock plan in the last days of a season,
 * a report's line over the months without a sale.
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

// The record of a shop open from 1 May to 30 September that sells 10 a day
// in both years, its stock 0 at every night of the closed months.
function seasonal_shop_test_two_years()
{
	$days = array();

	for ($day = '2026-01-01'; $day < '2028-01-01'; $day = erp_stock_plan_shift_day($day, 1)) {
		$open = (substr($day, 5) >= '05-01') && (substr($day, 5) <= '09-30');
		$days[$day] = $open ? array('sold' => 10, 'stock' => 50) : array('sold' => 0, 'stock' => 0);
	}

	return $days;
}

// The weeks after the opening sell what they sold a year before: the closed
// months in the earlier window are no slow weeks.
function test_seasonal_shop_stock_plan_season_opens()
{
	require_once PG_FUNCTIONS_DIR . '/includes/erp/stock_plan.php';

	$days = seasonal_shop_test_two_years();

	foreach (array('2027-05-16', '2027-05-20', '2027-06-01', '2027-06-15', '2027-07-10') as $today) {
		pg_assert_same(10.0, erp_stock_plan_speed($days, $today, '2026-01-01'), 'speed on ' . $today);
		pg_assert_same(1.0, erp_stock_plan_season($days, $today, '2026-01-01'), 'season on ' . $today);
	}

	// The first days of the opening are too few to know what a day sold.
	foreach (array('2027-05-02', '2027-05-10') as $today) {
		pg_assert_same(1.0, erp_stock_plan_season($days, $today, '2026-01-01'), 'season on ' . $today);
	}

	// The end of the season is read as before.
	pg_assert_same(0.88, erp_stock_plan_season($days, '2027-08-12', '2026-01-01'));
	pg_assert_same(0.5, erp_stock_plan_season($days, '2027-09-15', '2026-01-01'));
	pg_assert_same(0.5, erp_stock_plan_season($days, '2027-09-29', '2026-01-01'));

	// Days filled in from the orders do not know the stock of the winter:
	// they count as in stock and the opening still reads as a rise.
	$filled = array_map(function ($row) {
		return array('stock' => null) + $row;
	}, $days);
	pg_assert_same(2.0, erp_stock_plan_season($filled, '2027-05-20', '2026-01-01'), 'stock unknown');
}

// What the earlier window's days in stock change, and what they do not.
function test_seasonal_shop_stock_plan_season_days_in_stock()
{
	require_once PG_FUNCTIONS_DIR . '/includes/erp/stock_plan.php';

	$today = '2027-06-15';
	$from = '2026-01-01';
	$year_ago = erp_stock_plan_shift_day($today, -ERP_STOCK_PLAN_YEAR_DAYS);
	$before = erp_stock_plan_shift_day($year_ago, -ERP_STOCK_PLAN_SPEED_DAYS);
	$window = function ($in_stock, $sold, $ahead) use ($before, $year_ago) {
		$days = array();
		for ($i = 0; $i < ERP_STOCK_PLAN_SPEED_DAYS; $i++) {
			$open = ($i >= (ERP_STOCK_PLAN_SPEED_DAYS - $in_stock));
			$days[erp_stock_plan_shift_day($before, $i)] = array('sold' => $open ? $sold : 0, 'stock' => $open ? 50 : 0);
		}

		return seasonal_shop_test_days($days, $year_ago, ERP_STOCK_PLAN_SPEED_DAYS, $ahead);
	};

	// A product never out of stock: the plain ratio of the two windows.
	for ($sold = 1; $sold <= 12; $sold++) {
		for ($ahead = 1; $ahead <= 12; $ahead++) {
			pg_assert_same(round(min(2.0, max(0.5, $ahead / $sold)), 2), erp_stock_plan_season($window(56, $sold, $ahead), $today, $from), $sold . ' then ' . $ahead);
		}
	}

	// A real rise or fall after the opening stays one, inside the bounds.
	pg_assert_same(1.5, erp_stock_plan_season($window(20, 10, 15), $today, $from));
	pg_assert_same(2.0, erp_stock_plan_season($window(20, 10, 40), $today, $from));
	pg_assert_same(0.5, erp_stock_plan_season($window(20, 10, 2), $today, $from));

	// One day with 30 units, or none in stock, says nothing about a season.
	pg_assert_same(1.0, erp_stock_plan_season($window(1, 30, 5), $today, $from));
	pg_assert_same(1.0, erp_stock_plan_season($window(13, 30, 5), $today, $from));
	pg_assert_same(0.5, erp_stock_plan_season($window(14, 30, 5), $today, $from));
	pg_assert_same(1.0, erp_stock_plan_season($window(0, 0, 5), $today, $from));

	// Sold only on days that ended with nothing left.
	$sold_out = $window(0, 0, 5);
	foreach (array_keys($window(56, 1, 1)) as $day) {
		if ($day < $year_ago) {
			$sold_out[$day] = array('sold' => 3, 'stock' => 0);
		}
	}
	pg_assert_same(1.0, erp_stock_plan_season($sold_out, $today, $from));

	// A leap day in the earlier window is a day like the others.
	$days = array();
	for ($day = '2027-12-01'; $day < '2028-07-01'; $day = erp_stock_plan_shift_day($day, 1)) {
		$days[$day] = ($day < '2028-02-01') ? array('sold' => 0, 'stock' => 0) : array('sold' => 10, 'stock' => 50);
	}
	pg_assert_same(1.0, erp_stock_plan_season($days, '2029-03-05', '2027-12-01'));
}

// A product missing for weeks and back again was not in less demand; one that
// did not come back was at the end of its season.
function test_seasonal_shop_stock_plan_season_gap_ahead()
{
	require_once PG_FUNCTIONS_DIR . '/includes/erp/stock_plan.php';

	$today = '2027-06-15';
	$from = '2026-01-01';
	$year_ago = erp_stock_plan_shift_day($today, -ERP_STOCK_PLAN_YEAR_DAYS);
	$before = erp_stock_plan_shift_day($year_ago, -ERP_STOCK_PLAN_SPEED_DAYS);
	// 10 a day in both windows, but for the days out of stock: first => count.
	$record = function (array $gaps) use ($before) {
		$days = seasonal_shop_test_days(array(), $before, 2 * ERP_STOCK_PLAN_SPEED_DAYS, 10);
		foreach ($gaps as $first => $count) {
			for ($i = $first; $i < ($first + $count); $i++) {
				$days[erp_stock_plan_shift_day($before, $i)] = array('sold' => 0, 'stock' => 0);
			}
		}

		return $days;
	};

	foreach (array(7, 14, 28) as $count) {
		pg_assert_same(1.0, erp_stock_plan_season($record(array(14 => $count)), $today, $from), $count . ' days before');
		pg_assert_same(1.0, erp_stock_plan_season($record(array(70 => $count)), $today, $from), $count . ' days ahead');
		pg_assert_same(1.0, erp_stock_plan_season($record(array(14 => $count, 70 => $count)), $today, $from), $count . ' days in both');
	}

	// Out from a day on to the window's end: the end of a season, as before.
	pg_assert_same(0.75, erp_stock_plan_season($record(array(98 => 14)), $today, $from));
	pg_assert_same(0.5, erp_stock_plan_season($record(array(84 => 28)), $today, $from));
	pg_assert_same(0.5, erp_stock_plan_season($record(array(61 => 51)), $today, $from), '5 days left of the season');

	// A gap and then the end: only the gap is left out.
	pg_assert_same(0.67, erp_stock_plan_season($record(array(60 => 14, 98 => 14)), $today, $from));

	// Back for the last 13 days only: too few days to read; for 14, enough.
	pg_assert_same(1.0, erp_stock_plan_season(seasonal_shop_test_days($record(array(56 => 43)), erp_stock_plan_shift_day($before, 99), 13, 20), $today, $from));
	pg_assert_same(2.0, erp_stock_plan_season(seasonal_shop_test_days($record(array(56 => 42)), erp_stock_plan_shift_day($before, 98), 14, 20), $today, $from));
}

// Results of a report by year, month (and day) from "2027-09" => total.
function seasonal_shop_test_results(array $totals)
{
	$results = array();

	foreach ($totals as $date => $total) {
		$at = &$results;
		foreach (explode('-', (string) $date) as $part) {
			$found = array_search($part, array_column($at, 'name'), true);
			if ($found === false) {
				$at[] = array('name' => $part, 'count' => 1, 'total' => $total, 'results' => array());
				$found = count($at) - 1;
			}
			$at = &$at[$found]['results'];
		}
		unset($at);
	}

	return $results;
}

// The line of a report falls to zero in the months, days and years without a
// sale instead of going straight from September to May.
function test_seasonal_shop_report_line_months_without_a_sale()
{
	$name = function ($raw, $level) {
		return ($level === 'month') ? 'M' . $raw : $raw;
	};
	$day = function ($date) {
		if (!defined('TIME_FORMAT')) {
			define('TIME_FORMAT', 'twenty_four_hours');
		}
		if (!defined('DATE_FORMAT')) {
			define('DATE_FORMAT', 'day_month');
		}

		return get_absolute_time(array('timestamp' => strtotime($date . ' 00:00'), 'type' => 'date', 'format' => 'plain_text'));
	};
	$line = function (array $totals, array $levels, array $period = array(0, 0)) use ($name) {
		list($groups, $names) = pg_report_view_time_groups(seasonal_shop_test_results($totals), $levels, $name, $period);

		return array_combine($names, array_column($groups, 'total'));
	};

	pg_assert_same(array('M08 2027' => 500, 'M09 2027' => 300, 'M10 2027' => 0, 'M11 2027' => 0, 'M12 2027' => 0, 'M01 2028' => 0, 'M02 2028' => 0, 'M03 2028' => 0, 'M04 2028' => 0, 'M05 2028' => 400),
		$line(array('2027-08' => 500, '2027-09' => 300, '2028-05' => 400), array('year', 'month')));
	pg_assert_same(array($day('2028-02-28') => 5, $day('2028-02-29') => 0, $day('2028-03-01') => 0, $day('2028-03-02') => 7),
		$line(array('2028-02-28' => 5, '2028-03-02' => 7), array('year', 'month', 'day')), 'days, a leap day among them');
	pg_assert_same(array('2024' => 5, '2025' => 0, '2026' => 7), $line(array('2024' => 5, '2026' => 7), array('year')));

	// The period's own months before and after the season are there too.
	pg_assert_same(array('M07 2027' => 0, 'M08 2027' => 0, 'M09 2027' => 300, 'M10 2027' => 0, 'M11 2027' => 0),
		$line(array('2027-09' => 300), array('year', 'month'), array(mktime(0, 0, 0, 7, 1, 2027), mktime(12, 0, 0, 11, 9, 2027))));
	pg_assert_same(array('M09 2027' => 300, 'M10 2027' => 0),
		$line(array('2027-09' => 300), array('year', 'month'), array(0, mktime(12, 0, 0, 10, 9, 2027))), 'no first day given');

	// Sorted by the total, or named by the month alone, the groups stay.
	pg_assert_same(array('M05 2028' => 900, 'M09 2027' => 300), $line(array('2028-05' => 900, '2027-09' => 300), array('year', 'month')));
	pg_assert_same(array('M05' => 1, 'M09' => 2), $line(array('05' => 1, '09' => 2), array('month')));
	pg_assert_same(array(), $line(array(), array('year')));

	// Two orders ten years apart do not become a line of thousands of days.
	pg_assert_same(2, count($line(array('2018-01-01' => 1, '2028-01-01' => 1), array('year', 'month', 'day'))));
	pg_assert_same(array($day('2027-09-01') => 1, $day('2027-09-02') => 0, $day('2027-09-03') => 1),
		$line(array('2027-09-01' => 1, '2027-09-03' => 1), array('year', 'month', 'day'), array(mktime(0, 0, 0, 1, 1, 2010), 0)), 'a period too long to draw leaves the gaps filled');
}
