<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the report screens' shared view (includes/fn/report_view.php):
 * the chart a level gets, the summary figures from the grand total, and
 * the series of a line, bars and the map.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function pg_test_report_view_bucket($name, $count, $total, $extra = array())
{
	$bucket = pg_order_report_bucket($name);
	$bucket['count'] = $count;
	$bucket['total'] = $total;

	return array_merge($bucket, $extra);
}

function test_report_view_chart_kind()
{
	foreach (array('year', 'month', 'day') as $level) {
		pg_assert_same('line', pg_report_view_chart_kind($level), $level);
	}

	pg_assert_same('map', pg_report_view_chart_kind('billing_country'));
	pg_assert_same('none', pg_report_view_chart_kind(''));

	foreach (array('order_status', 'payment_method', 'utm_source', 'billing_state', 'billing_city', 'currency_code', 'special_offer_code') as $level) {
		pg_assert_same('bars', pg_report_view_chart_kind($level), $level);
	}

	foreach (array('card_number', 'cardholder', 'billing_email_address', 'ip_address', 'billing_last_name') as $level) {
		pg_assert_same('none', pg_report_view_chart_kind($level), $level);
	}
}

// The figures are the Grand Total row's: the count, then the money columns
// in the table's order, the charge columns only when shown.
function test_report_view_figures_follow_the_grand_total_row()
{
	$grand = pg_test_report_view_bucket('', 3, 123456, array('subtotal' => 100000, 'discount' => 1000, 'tax' => 20000, 'shipping' => 4456, 'surcharge' => 0));

	$figures = pg_report_view_figures($grand, array(), '$');

	pg_assert_same(array(lang('Orders'), lang('Subtotal'), lang('Discount'), lang('Tax'), lang('Shipping'), lang('Total')), array_column($figures, 'label'));
	pg_assert_same(pg_format_number(3, 0), $figures[0]['text']);
	pg_assert_same(pg_format_money(1234.56, '$'), $figures[5]['text'], 'total from minor units');
	pg_assert_same(pg_format_money(1000, '$'), $figures[1]['text']);

	$with_charge = pg_report_view_figures($grand, array('surcharge'), '$');

	pg_assert_same(lang('Card surcharge'), $with_charge[5]['label'], 'a charge column before Total');
	pg_assert_same(lang('Total'), $with_charge[6]['label']);
}

// A stored entity becomes the character: tiles are written as text.
function test_report_view_money_decodes_the_symbol()
{
	pg_assert_same(pg_format_money(10, "\u{20BA}"), pg_report_view_money(1000, '&#8378;'));
}

function test_report_view_line_keeps_the_time_order()
{
	$groups = array(
		0 => pg_test_report_view_bucket('09', 2, 5000),
		1 => pg_test_report_view_bucket('10', 1, 20000),
		2 => pg_test_report_view_bucket('11', 4, 1000),
	);
	$names = array(0 => 'September', 1 => 'October', 2 => 'November');

	$chart = pg_report_view_chart('line', $groups, $names, 'Month', '$');

	pg_assert_same('line', $chart['kind']);
	pg_assert_same(array(50.0, 200.0, 10.0), $chart['values']);
	pg_assert_same(array('September', 'October', 'November'), $chart['names'], 'each point names its group');
	pg_assert_same(array(pg_format_money(50, '$'), pg_format_money(200, '$'), pg_format_money(10, '$')), $chart['notes'], 'the figure each tip shows');
	pg_assert_same(3, count($chart['tips']));
	pg_assert_contains('October: ' . pg_format_money(200, '$'), $chart['tips'][1]);
	pg_assert_same(lang(array('string' => 'Total by {var:1}', 'vars' => 'Month')), $chart['label']);
}

function test_report_view_bars_take_the_largest()
{
	$groups = array();
	$names = array();

	for ($i = 1; $i <= 14; $i++) {
		$groups[$i] = pg_test_report_view_bucket('m' . $i, 1, $i * 100);
		$names[$i] = 'Method ' . $i;
	}

	$chart = pg_report_view_chart('bars', $groups, $names, 'Payment Method', '$');

	pg_assert_same(PG_REPORT_VIEW_ROWS, count($chart['rows']));
	pg_assert_same('Method 14', $chart['rows'][0]['text'], 'largest first');
	pg_assert_same(14.0, $chart['rows'][0]['value']);
	pg_assert_same(pg_format_money(14, '$'), $chart['rows'][0]['note']);
	pg_assert_false(isset($chart['map']));
}

function test_report_view_map_merges_spellings()
{
	$groups = array(
		0 => pg_test_report_view_bucket('TR', 5, 50000),
		1 => pg_test_report_view_bucket('Turkey', 1, 10000),
		2 => pg_test_report_view_bucket('US', 2, 30000),
		3 => pg_test_report_view_bucket('', 1, 500),
	);
	$names = array(0 => 'TR', 1 => 'Turkey', 2 => 'US', 3 => '');
	$codes = array(0 => 'TR', 1 => 'tr', 2 => 'US', 3 => '');

	$chart = pg_report_view_chart('map', $groups, $names, 'Billing Country', '$', $codes);

	pg_assert_same('world-countries.svg', $chart['map']);
	pg_assert_same(array('TR', 'US'), array_column($chart['places'], 'id'));
	pg_assert_contains(pg_format_money(600, '$'), $chart['places'][0]['text'], 'two spellings summed');
	$shades = (array) $chart['shades'];
	pg_assert_true($shades['TR'] > $shades['US'], 'the larger country is darker');
	pg_assert_same(4, count($chart['rows']), 'every group listed, an unknown one too');
}

function test_report_view_steps()
{
	pg_assert_same(array(), pg_report_view_steps(array('a' => 0)));
	pg_assert_same(array('a' => 4, 'b' => 3, 'c' => 2, 'd' => 1), pg_report_view_steps(array('a' => 40, 'b' => 30, 'c' => 20, 'd' => 10)));
	pg_assert_same(array('a' => 4), pg_report_view_steps(array('a' => 5)), 'a lone place is the darkest');
}

function test_report_view_nothing_to_draw()
{
	pg_assert_same(null, pg_report_view_chart('none', array(pg_test_report_view_bucket('a', 1, 1)), array('a'), 'x', '$'));
	pg_assert_same(null, pg_report_view_chart('line', array(), array(), 'x', '$'));
}

// Year, month and day draw the days, named by all three; the order kept.
function test_report_view_time_groups_take_the_finest_date_level()
{
	$day = function ($name, $total) {
		return pg_test_report_view_bucket($name, 1, $total);
	};
	$results = array(
		0 => array_merge(pg_test_report_view_bucket('2026', 3, 600), array('results' => array(
			0 => array_merge(pg_test_report_view_bucket('10', 2, 500), array('results' => array(0 => $day('30', 200), 1 => $day('31', 300)))),
			1 => array_merge(pg_test_report_view_bucket('11', 1, 100), array('results' => array(0 => $day('01', 100)))),
		))),
	);
	$name = function ($raw, $level) {
		return ($level === 'month') ? 'M' . $raw : $raw;
	};

	list($groups, $names, $level) = pg_report_view_time_groups($results, array('year', 'month', 'day'), $name);

	pg_assert_same(array_map('pg_test_report_view_day', array('2026-10-30', '2026-10-31', '2026-11-01')), $names);
	pg_assert_same(array(200, 300, 100), array_column($groups, 'total'));
	pg_assert_same('day', $level);

	list($groups, $names, $level) = pg_report_view_time_groups($results, array('year', 'payment_method'), $name);

	pg_assert_same(array('2026'), $names, 'a named level after the year stops the walk');
	pg_assert_same('year', $level);

	list($groups, $names, $level) = pg_report_view_time_groups($results, array('order_status'), $name);

	pg_assert_same(array(), $groups);
	pg_assert_same('', $level);
}

// A day as the period above the chart writes it.
function pg_test_report_view_day($date)
{
	if (!defined('TIME_FORMAT')) {
		define('TIME_FORMAT', 'twenty_four_hours');
	}
	if (!defined('DATE_FORMAT')) {
		define('DATE_FORMAT', 'day_month');
	}

	return get_absolute_time(array('timestamp' => strtotime($date . ' 00:00'), 'type' => 'date', 'format' => 'plain_text'));
}

// The points are named in the site's order, not in the order of the levels.
function test_report_view_points_are_named_as_dates()
{
	$name = function ($raw, $level) {
		return ($level === 'month') ? get_month_name_from_number($raw) : $raw;
	};
	$date = function (array $parts) use ($name) {
		return pg_report_view_date_name($parts, $name);
	};
	$day = pg_test_report_view_day('2026-11-24');
	$november = lang('November');
	$short = strtr('Nov', pg_short_month_names());

	pg_assert_same($day, $date(array('year' => '2026', 'month' => '11', 'day' => '24')));
	pg_assert_same($day, $date(array('day' => '24', 'month' => '11', 'year' => '2026')), 'whatever the levels\' order');
	pg_assert_false(strpos($day, '2026 ') === 0, 'the year is not first');
	pg_assert_same($november . ' 2026', $date(array('year' => '2026', 'month' => '11')));
	pg_assert_same((DATE_FORMAT === 'month_day') ? $short . ' 24' : '24 ' . $short, $date(array('month' => '11', 'day' => '24')), 'no year asked, none written');
	pg_assert_same('2026', $date(array('year' => '2026')));
	pg_assert_same($november, $date(array('month' => '11')));
	pg_assert_same('2026 24', $date(array('year' => '2026', 'day' => '24')), 'no month, no date');
	pg_assert_same('2026 ' . $november . ' 31', $date(array('year' => '2026', 'month' => '11', 'day' => '31')), 'no such day');
	pg_assert_same('', $date(array('year' => '', 'month' => '', 'day' => '')));
}

function pg_test_report_view_visitor_group($name, $count)
{
	return array('name' => $name, 'visitors' => array(), 'count' => $count, 'page_views' => $count * 3, 'custom_form_submitted' => 0,
		'order_created' => 0, 'order_retrieved' => 0, 'order_checked_out' => 0, 'order_completed' => 0, 'order_total' => 0);
}

// The visitor report's figures are its Grand Total row's cells: the counts,
// the percentages over visitors and the order money.
function test_report_view_visitor_figures_follow_the_grand_total_row()
{
	$grand = array('count' => 3, 'page_views' => 1234, 'custom_form_submitted' => 1, 'order_completed' => 2, 'order_total' => 100001);
	$percent = function ($value) {
		return lang(array('string' => '{var:1}%', 'vars' => pg_format_number($value, 2)));
	};

	$figures = pg_report_view_visitor_figures($grand, true, '$');

	pg_assert_same(array(lang('Visitors'), lang('Page Views'), lang('Custom Form Submitted') . ' %', lang('Order Completed') . ' %', lang('Order Total'), lang('Order amount per visitor')), array_column($figures, 'label'));
	pg_assert_same(pg_format_number(3, 0), $figures[0]['text']);
	pg_assert_same(pg_format_number(1234, 0), $figures[1]['text']);
	pg_assert_same($percent(1 / 3 * 100), $figures[2]['text'], 'as the cell: submitted over visitors');
	pg_assert_same($percent(2 / 3 * 100), $figures[3]['text']);
	pg_assert_same(pg_format_money(1000.01, '$'), $figures[4]['text'], 'from minor units');
	pg_assert_same(pg_format_money(100001 / 3 / 100, '$'), $figures[5]['text'], 'rounded, never cut');
	pg_assert_same(pg_format_money(333.34, '$'), $figures[5]['text']);

	$plain = pg_report_view_visitor_figures($grand, false, '$');
	pg_assert_same(array(lang('Visitors'), lang('Page Views'), lang('Custom Form Submitted') . ' %'), array_column($plain, 'label'), 'no order figure without e-commerce');

	$empty = pg_report_view_visitor_figures(array(), true, '$');
	pg_assert_same($percent(0), $empty[2]['text'], 'no visitor is 0%');
	pg_assert_same(pg_format_money(0, '$'), $empty[5]['text']);
}

// The visitor chart counts visitors: no money, the same kinds of chart.
function test_report_view_visitor_chart_counts_visitors()
{
	$groups = array(0 => pg_test_report_view_visitor_group('09', 2), 1 => pg_test_report_view_visitor_group('10', 1));
	$names = array(0 => 'September', 1 => 'October');

	$line = pg_report_view_visitor_chart('line', $groups, $names, 'Month');

	pg_assert_same(array(2, 1), $line['values']);
	pg_assert_same(lang(array('string' => 'Visitors by {var:1}', 'vars' => 'Month')), $line['label']);
	pg_assert_same('September: ' . lang(array('string' => '{var:1} visitor{suffix:1}', 'vars' => pg_format_number(2, 0), 'suffix' => 's')), $line['tips'][0]);
	pg_assert_false(strpos(implode(' ', $line['tips']), '$') !== false, 'no money');

	$bars = array();
	$bar_names = array();
	for ($i = 1; $i <= 12; $i++) {
		$bars[$i] = pg_test_report_view_visitor_group('s' . $i, $i);
		$bar_names[$i] = 'Source ' . $i;
	}
	$chart = pg_report_view_visitor_chart('bars', $bars, $bar_names, 'Referring Host');
	pg_assert_same(PG_REPORT_VIEW_ROWS, count($chart['rows']));
	pg_assert_same(array('text' => 'Source 12', 'value' => 12, 'note' => pg_format_number(12, 0), 'share' => lang(array('string' => '{var:1}%', 'vars' => pg_format_number(12 / 78 * 100, 2)))), $chart['rows'][0], 'the share of all groups, not only of those drawn');

	$countries = array(0 => pg_test_report_view_visitor_group('TR', 4), 1 => pg_test_report_view_visitor_group('Turkey', 1), 2 => pg_test_report_view_visitor_group('US', 2));
	$map = pg_report_view_visitor_chart('map', $countries, array(0 => 'TR', 1 => 'Turkey', 2 => 'US'), 'Country', array(0 => 'TR', 1 => 'TR', 2 => 'US'));
	pg_assert_same(array('TR', 'US'), array_column($map['places'], 'id'));
	pg_assert_contains(lang(array('string' => '{var:1} visitor{suffix:1}', 'vars' => pg_format_number(5, 0), 'suffix' => 's')), $map['places'][0]['text'], 'two spellings summed');
	$shades = (array) $map['shades'];
	pg_assert_true($shades['TR'] > $shades['US']);

	pg_assert_same(null, pg_report_view_visitor_chart('none', $groups, $names, 'x'));
	pg_assert_same(null, pg_report_view_visitor_chart('bars', array(), array(), 'x'));
	pg_assert_same('map', pg_report_view_chart_kind('country'), 'the visitor report country');
}

// A country level names the place where the site's country list knows its
// code; a name, an unknown code or an empty value stays as stored.
function test_report_view_country_name()
{
	$names = array('TR' => 'Türkiye', 'DE' => 'Germany');

	pg_assert_same('Türkiye', pg_report_view_country_name('billing_country', 'TR', $names));
	pg_assert_same('Germany', pg_report_view_country_name('country', 'de', $names), 'a code in any case');
	pg_assert_same('Germany', pg_report_view_country_name('shipping_country', ' DE ', $names));
	pg_assert_same('Turkey', pg_report_view_country_name('billing_country', 'Turkey', $names), 'a stored name stays');
	pg_assert_same('XX', pg_report_view_country_name('billing_country', 'XX', $names), 'an unknown code stays');
	pg_assert_same('', pg_report_view_country_name('billing_country', '', $names));
	pg_assert_same('TR', pg_report_view_country_name('billing_state', 'TR', $names), 'only a country level');
}

// A country the site never renamed is named in the panel's language
// (pg_geo_country_label(): the shipped "Turkey" reads "Türkiye"); a name the
// site edited stays as typed.
function test_report_view_country_name_follows_the_panel_language()
{
	$names = array('TR' => 'Turkey', 'DE' => 'Germany', 'XK' => 'pg-test Kosova');

	pg_assert_same(pg_geo_country_label('Turkey', 'TR'), pg_report_view_country_name('billing_country', 'TR', $names));
	pg_assert_same('Türkiye', pg_report_view_country_name('shipping_country', 'tr', $names), 'an unedited name is translated');
	pg_assert_same(pg_geo_country_label('Germany', 'DE'), pg_report_view_country_name('country', 'DE', $names));
	pg_assert_same('pg-test Kosova', pg_report_view_country_name('billing_country', 'XK', $names), 'an edited name stays');
}
