<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the shipping report's row order (pg_shipping_report_sort_products())
 * and its day headings (pg_shipping_report_day_name()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Most units first; equal totals keep the order the query read them in
// (product name A to Z), not Z to A as rsort() on the rows left them.
function test_shipping_report_sort_products_ties_keep_query_order()
{
	$products = array(
		7 => array('total' => 5, 'name' => 'Apple', 'id' => 7),
		3 => array('total' => 5, 'name' => 'Banana', 'id' => 3),
		9 => array('total' => 9, 'name' => 'Mango', 'id' => 9),
		4 => array('total' => 5, 'name' => 'Zebra', 'id' => 4),
		1 => array('total' => 1, 'name' => 'Kiwi', 'id' => 1),
	);

	$names = array();

	foreach (pg_shipping_report_sort_products($products) as $product) {
		$names[] = $product['name'];
	}

	pg_assert_same(array('Mango', 'Apple', 'Banana', 'Zebra', 'Kiwi'), $names);
}

// Totals read from the database as text sort as numbers.
function test_shipping_report_sort_products_numeric_totals()
{
	$products = array(
		1 => array('total' => '9', 'name' => 'A'),
		2 => array('total' => 10, 'name' => 'B'),
	);

	$sorted = pg_shipping_report_sort_products($products);

	pg_assert_same('B', $sorted[0]['name']);
	pg_assert_same(array(0, 1), array_keys($sorted));
	pg_assert_same(array(), pg_shipping_report_sort_products(array()));
}

// The day heading follows the site's date pattern (pg_date_pattern()):
// the weekday, the day and month in the site's order, and the full name the
// chart shows, written as the period text beside the table writes them.
function test_shipping_report_day_name_follows_date_format()
{
	foreach (array('en', 'tr') as $language) {
		pg_assert_same(array(lang('Fri'), '13 ' . lang('Nov'), lang('Fri') . ' 13 ' . lang('Nov')), pg_shipping_report_day_name('2026-11-13', false, $language), $language . ' day-month');
		pg_assert_same(array(lang('Fri'), lang('Nov') . ' 13', lang('Fri') . ' ' . lang('Nov') . ' 13'), pg_shipping_report_day_name('2026-11-13', true, $language), $language . ' month-day');
		pg_assert_same(array(lang('Sun'), '1 ' . lang('Mar'), lang('Sun') . ' 1 ' . lang('Mar')), pg_shipping_report_day_name('2026-03-01', false, $language), $language . ' first of the month');
	}
}

// A language that writes a day dot (German) keeps it in day-month order, as
// "Fr., 18. Dez." in the period text; month-day order is kept as chosen.
function test_shipping_report_day_name_keeps_the_day_dot()
{
	pg_assert_same(array(lang('Fri') . '.', '18. ' . lang('Dec'), lang('Fri') . '., 18. ' . lang('Dec')), pg_shipping_report_day_name('2026-12-18', false, 'de'), 'de day-month');
	pg_assert_same(array(lang('Fri'), lang('Dec') . ' 18', lang('Fri') . ' ' . lang('Dec') . ' 18'), pg_shipping_report_day_name('2026-12-18', true, 'de'), 'de month-day');
}

// The day heading and the period text come from the same pattern.
function test_shipping_report_day_name_matches_date_pattern()
{
	foreach (array('en', 'tr', 'de') as $language) {
		foreach (array('day_month', 'month_day') as $format) {
			$day = pg_shipping_report_day_name('2026-12-18', $format === 'month_day', $language);
			$expected = strtr(date(pg_date_pattern('short', $format, false, $language), strtotime('2026-12-18 12:00:00')), array('Fri' => lang('Fri'), 'Dec' => lang('Dec')));
			pg_assert_same($expected, $day[2], $language . ' ' . $format);
		}
	}
}

// The screen draws its headings and chart names through the helper, so the
// date format chosen above them is used.
function test_shipping_report_screen_uses_day_name()
{
	$src = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/view_shipping_report.php');

	pg_assert_contains('pg_shipping_report_day_name(', $src);
	pg_assert_true(strpos($src, "implode(' ', pg_shipping_report_day_name(") === false);
	pg_assert_contains('pg_shipping_report_sort_products(', $src);
	pg_assert_true(strpos($src, 'rsort($products)') === false);
}
