<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the external API's reports: the visitor reports in
 * includes/api/resources/visitors.php (the window a report covers, the paid /
 * organic split) and the sales report's periods and totals in
 * includes/api/resources/reports.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/clock_turn.php');

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/visitors.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/reports.php');

// The presenter's money helper lives in includes/api/response.php, which loads
// only behind the API's own entry. A stand-in of the same shape.
if (!function_exists('api_money')) {
	function api_money($minor_units)
	{
		return (int) $minor_units;
	}
}

// $count grouped rows as the sales query reads them, one order of 100 each.
function api_reports_test_sales_rows($count)
{
	$rows = array();

	for ($day = 0; $day < $count; $day++) {
		$rows[] = array(
			'period' => date('Y-m-d', strtotime('2015-01-01 12:00:00') + ($day * 86400)),
			'orders' => '1', 'subtotal' => '100', 'discount' => '0', 'tax' => '18',
			'shipping' => '0', 'gift_card_discount' => '0', 'surcharge' => '0',
			'installment_charges' => '0', 'total' => '100',
		);
	}

	return $rows;
}

function test_api_reports_window_defaults_to_thirty_days_ending_today()
{
	list($today, $window) = pg_test_in_one(PG_TEST_ONE_DAY, function () {
		return array(date('Y-m-d'), api_visitors_window(array(), 400));
	});

	pg_assert_same($today, $window['last'], 'ends today');
	pg_assert_same(30, $window['days'], 'thirty days, today included');
}

function test_api_reports_window_counts_whole_days_across_a_clock_change()
{
	$zone = date_default_timezone_get();

	// Berlin moves its clocks on 2026-03-29: that day is 23 hours long, and a
	// count made by dividing seconds by 86400 would come out short.
	date_default_timezone_set('Europe/Berlin');

	$window = api_visitors_window(array(
		'from' => strtotime('2026-03-01 00:00:00'),
		'to'   => strtotime('2026-03-31 00:00:00'),
	), 400);

	date_default_timezone_set($zone);

	pg_assert_same('2026-03-01', $window['first'], 'first day');
	pg_assert_same('2026-03-31', $window['last'], 'last day');
	pg_assert_same(31, $window['days'], 'every day of March');
}

// Without from the window is thirty days whatever the clock did in between:
// 29 times 86400 seconds back from the end of a day lands on another day once
// a clock change lies between.
function test_api_reports_window_defaults_to_thirty_days_across_a_clock_change()
{
	$zone = date_default_timezone_get();

	date_default_timezone_set('Europe/Berlin');

	$autumn = api_visitors_window(array('to' => strtotime('2026-11-10 23:59:59')), 400);
	$spring = api_visitors_window(array('to' => strtotime('2026-04-10 00:30:00')), 400);

	date_default_timezone_set($zone);

	pg_assert_same('2026-10-12', $autumn['first'], 'twenty-nine days before, clocks set back');
	pg_assert_same(30, $autumn['days'], 'thirty days in autumn');
	pg_assert_same('2026-03-12', $spring['first'], 'twenty-nine days before, clocks set forward');
	pg_assert_same(30, $spring['days'], 'thirty days in spring');
}

// Every page marked as home is counted on one row, the root's, which carries
// the id of the first of them: asked for another home page, that row answers
// under the page asked for, with its own score.
function test_api_reports_pages_of_a_second_home_page()
{
	$rows = array(
		''         => array('key' => '', 'page_id' => 3, 'record_id' => null, 'visits' => 40, 'score' => 81),
		'?r=abc'   => array('key' => '?r=abc', 'page_id' => 0, 'record_id' => 5, 'visits' => 2, 'score' => null),
		'about-us' => array('key' => 'about-us', 'page_id' => 12, 'record_id' => null, 'visits' => 6, 'score' => 70),
	);
	$homes = array(
		array('page_id' => '3', 'page_home' => 'yes', 'seo_score' => '81', 'scored' => true),
		array('page_id' => '9', 'page_home' => 'yes', 'seo_score' => '64', 'scored' => true),
	);

	$second = api_reports_pages_of($rows, 9, $homes);

	pg_assert_same(array(''), array_keys($second), 'the root\'s row');
	pg_assert_same(9, $second['']['page_id'], 'under the page asked for');
	pg_assert_same(64, $second['']['score'], 'with its own score');
	pg_assert_same(40, $second['']['visits']);

	$first = api_reports_pages_of($rows, 3, $homes);
	pg_assert_same(array(3, 81), array($first['']['page_id'], $first['']['score']), 'the first home page');

	pg_assert_same(array('about-us'), array_keys(api_reports_pages_of($rows, 12, $homes)), 'another page');
	pg_assert_same(array(), api_reports_pages_of($rows, 44, $homes), 'a page without figures');
}

function test_api_reports_channel_needs_a_flag_to_call_a_visit_paid()
{
	$dimensions = api_visitors_dimensions();

	$channel = $dimensions['channel'];

	pg_assert_same(pg_visitor_channel_sql(), $channel, 'the channel is the summary rule');

	if (!defined('PAY_PER_CLICK_FLAG') || trim((string)PAY_PER_CLICK_FLAG) === '') {

		pg_assert_true(strpos($channel, 'tracking_code') === false, 'no flag, no tracking code pattern');

	}

	pg_assert_true(strpos($channel, "THEN 'organic'") !== false, 'a search engine referral is organic');
	pg_assert_same('channel', api_visitors_summary_dimensions()['channel'], 'kept under the summary dimension channel');
}

// Up to the limit every period comes back and the totals are theirs: the
// whole window.
function test_api_reports_sales_tally_adds_up_every_period()
{
	$max = api_reports_sales_max_periods();

	$tally = api_reports_sales_tally(api_reports_test_sales_rows($max), $max);

	pg_assert_same($max, count($tally['periods']), 'every period');
	pg_assert_same($max, $tally['totals']['orders'], 'every order counted');
	pg_assert_same($max * 100, $tally['totals']['total'], 'every order added up');
	pg_assert_same($max * 18, $tally['totals']['tax'], 'tax too');
	pg_assert_same(array('period' => '2015-01-01', 'orders' => 1, 'subtotal' => 100, 'discount' => 0,
		'tax' => 18, 'shipping' => 0, 'gift_card_discount' => 0, 'surcharge' => 0,
		'installment_charges' => 0, 'return_paid' => 0, 'total' => 100, 'gift_cards_sold' => 0, 'returned_goods' => 0, 'net_sales' => 100), $tally['periods'][0], 'one period');
}

// A period's figures add up to its total: the gift card and the installment
// charge are in orders.total, so leaving them out made subtotal - discount +
// tax + shipping + surcharge miss the total of an order that had either.
function test_api_reports_sales_figures_add_up_to_the_total()
{
	$tally = api_reports_sales_tally(array(array(
		'period' => '2026-12-01', 'orders' => '1', 'subtotal' => '10000', 'discount' => '500',
		'tax' => '1800', 'shipping' => '700', 'gift_card_discount' => '2000', 'surcharge' => '150',
		'installment_charges' => '300', 'total' => '10450',
	)), api_reports_sales_max_periods());

	$period = $tally['periods'][0];

	pg_assert_same(2000, $period['gift_card_discount'], 'gift card');
	pg_assert_same(300, $period['installment_charges'], 'installment charge');
	pg_assert_same($period['total'], $period['subtotal'] - $period['discount'] + $period['tax'] + $period['shipping']
		- $period['gift_card_discount'] + $period['surcharge'] + $period['installment_charges'], 'the figures make the total');
	pg_assert_same(2000, $tally['totals']['gift_card_discount'], 'in the totals too');

	$schema = api_sales_report_schema();

	pg_assert_same('integer', $schema['totals']['installment_charges'] ?? null, 'declared');
}

// What was sold in gift cards stands beside the figures that make the total:
// net sales is the subtotal less the discount and those cards. Days and months
// are named by the site's clock, as the query names them.
function test_api_reports_sales_net_sales_leave_the_gift_cards_out()
{
	$sales = array(
		7 => array('order_date' => mktime(23, 59, 59, 12, 1, 2026), 'sold' => 4500),
		9 => array('order_date' => mktime(0, 0, 0, 12, 2, 2026), 'sold' => 300),
	);

	pg_assert_same(array('2026-12-01' => 4500, '2026-12-02' => 300), api_reports_sales_cards($sales, 'day'));
	pg_assert_same(array('2026-12' => 4800), api_reports_sales_cards($sales, 'month'));

	$tally = api_reports_sales_tally(array(array(
		'period' => '2026-12', 'orders' => '2', 'subtotal' => '25300', 'discount' => '2500',
		'tax' => '1800', 'shipping' => '700', 'gift_card_discount' => '0', 'surcharge' => '0',
		'installment_charges' => '0', 'total' => '25300',
	)), api_reports_sales_max_periods(), api_reports_sales_cards($sales, 'month'));

	pg_assert_same(25300, $tally['totals']['subtotal'], 'the subtotal keeps the cards');
	pg_assert_same(4800, $tally['totals']['gift_cards_sold']);
	pg_assert_same(18000, $tally['totals']['net_sales']);
	pg_assert_same(18000, $tally['periods'][0]['net_sales']);

	foreach (array('totals', 0) as $part) {
		$figures = ($part === 0) ? api_sales_report_schema()['periods'][0] : api_sales_report_schema()['totals'];
		pg_assert_same(array('integer', 'integer'), array($figures['gift_cards_sold'] ?? null, $figures['net_sales'] ?? null), 'declared');
	}
}

// A placed order is read from its own figures; a cart (status=incomplete)
// has none until it is placed, so its money comes from its active lines and
// its recipients' shipping, as the Order Report sums a cart: read from
// orders.total, every abandoned basket counted 0.
function test_api_reports_sales_cart_figures_come_from_its_lines()
{
	$placed = api_reports_sales_figures(false);

	pg_assert_same('orders.total', $placed['total'], 'placed: its own total');
	pg_assert_same('orders.gift_card_discount', $placed['gift_card_discount'], 'placed: its gift card');

	$cart = api_reports_sales_figures(true);

	pg_assert_same('COALESCE(cart_lines.subtotal, 0)', $cart['subtotal'], 'cart: its lines');
	pg_assert_same('COALESCE(cart_lines.tax, 0)', $cart['tax'], 'cart: its lines\' tax');
	pg_assert_same('COALESCE(cart_ships.shipping, 0)', $cart['shipping'], 'cart: its recipients\' shipping');
	pg_assert_same('orders.discount', $cart['discount'], 'cart: a discount written when sent to pay');
	pg_assert_same('0', $cart['gift_card_discount'], 'cart: no gift card yet');
	pg_assert_same('(COALESCE(cart_lines.subtotal, 0) - orders.discount + COALESCE(cart_lines.tax, 0) + COALESCE(cart_ships.shipping, 0))', $cart['total'], 'cart: total of its figures');
	pg_assert_same(array_keys($placed), array_keys($cart), 'the same figures');

	$joins = api_reports_sales_cart_joins(100, 200, ' AND (cart_items.saved_for_later = 0)');

	pg_assert_true(strpos($joins, 'LEFT JOIN (SELECT cart_items.order_id') !== false, 'the lines summed per cart');
	pg_assert_true(strpos($joins, ') AS cart_lines ON cart_lines.order_id = orders.id') !== false, 'joined to its order');
	pg_assert_true(strpos($joins, ') AS cart_ships ON cart_ships.order_id = orders.id') !== false, 'the recipients joined');
	pg_assert_same(2, substr_count($joins, "(cart_orders.status = 'incomplete') AND (cart_orders.order_date >= 100) AND (cart_orders.order_date <= 200)"), 'only the window\'s carts are summed');
	pg_assert_same(2, substr_count($joins, ' AND (cart_items.saved_for_later = 0)'), 'a line saved for later counts nowhere');
	pg_assert_true(strpos($joins, 'cart_items.ship_to_id = cart_recipients.id') !== false, 'a recipient with an active line');
}

// One period more than an answer carries is refused, not cut: cut at 400,
// 500 days of sales were reported as the first 400 and their totals.
function test_api_reports_sales_tally_refuses_a_window_past_the_limit()
{
	$max = api_reports_sales_max_periods();

	pg_assert_same(null, api_reports_sales_tally(api_reports_test_sales_rows($max + 1), $max));
}

// A window with no sales is an answer of zeros, not a refusal.
function test_api_reports_sales_tally_of_no_orders_is_zero()
{
	$tally = api_reports_sales_tally(array(), api_reports_sales_max_periods());

	pg_assert_same(array(), $tally['periods'], 'no periods');
	pg_assert_same(0, $tally['totals']['total'], 'nothing sold');
}

// The period the sales query gives an order: the same reading of the zone's
// offsets the SQL expression makes, the offset of the last stretch that began
// at or before the order, added to the order date.
function api_reports_test_sales_period($stamp, $stretches, $interval)
{
	$offset = $stretches[0][1];

	foreach ($stretches as $stretch) {
		if ($stretch[0] <= $stamp) {
			$offset = $stretch[1];
		}
	}

	return gmdate(($interval === 'month') ? 'Y-m' : 'Y-m-d', $stamp + $offset);
}

// Berlin moves its clocks forward on 2026-03-29 at 01:00 UTC. Asked from
// winter, an order placed at half past midnight on 31 March was put on the
// 30th by the winter offset.
function test_api_reports_sales_days_follow_a_spring_clock_change()
{
	$from = gmmktime(0, 0, 0, 3, 1, 2026);
	$to = gmmktime(0, 0, 0, 4, 30, 2026);

	$stretches = api_reports_sales_zone_offsets($from, $to, 'Europe/Berlin');

	pg_assert_same(array(array($from, 3600), array(gmmktime(1, 0, 0, 3, 29, 2026), 7200)), $stretches, 'winter, then summer');

	pg_assert_same('2026-03-29', api_reports_test_sales_period(gmmktime(23, 30, 0, 3, 28, 2026), $stretches, 'day'), 'the night before the change');
	pg_assert_same('2026-03-31', api_reports_test_sales_period(gmmktime(22, 30, 0, 3, 30, 2026), $stretches, 'day'), 'half past midnight in summer');
	pg_assert_same('2026-04', api_reports_test_sales_period(gmmktime(22, 30, 0, 3, 31, 2026), $stretches, 'month'), 'half past midnight on 1 April');
}

// Berlin moves its clocks back on 2026-10-25 at 01:00 UTC. Asked from winter,
// a summer order at half past midnight fell on the day and month before.
function test_api_reports_sales_days_follow_an_autumn_clock_change()
{
	$from = gmmktime(0, 0, 0, 9, 1, 2026);
	$to = gmmktime(0, 0, 0, 11, 30, 2026);

	$stretches = api_reports_sales_zone_offsets($from, $to, 'Europe/Berlin');

	pg_assert_same(array(array($from, 7200), array(gmmktime(1, 0, 0, 10, 25, 2026), 3600)), $stretches, 'summer, then winter');

	pg_assert_same('2026-10-25', api_reports_test_sales_period(gmmktime(22, 30, 0, 10, 24, 2026), $stretches, 'day'), 'summer, half past midnight');
	pg_assert_same('2026-10-26', api_reports_test_sales_period(gmmktime(23, 30, 0, 10, 25, 2026), $stretches, 'day'), 'winter, half past midnight');
	pg_assert_same('2026-10', api_reports_test_sales_period(gmmktime(22, 30, 0, 9, 30, 2026), $stretches, 'month'), 'half past midnight on 1 October');
	pg_assert_same('2026-11', api_reports_test_sales_period(gmmktime(23, 30, 0, 10, 31, 2026), $stretches, 'month'), 'half past midnight on 1 November');
}

// The report's window is inclusive (order_date <= to), but getTransitions()
// leaves out a change on its end second. Santiago moves its clocks back on
// 2026-04-05 at 03:00 UTC (Sunday 00:00 to Saturday 23:00): an order placed
// on that very second, with the window ending there, was put on Sunday by the
// summer offset instead of Saturday 23:00.
function test_api_reports_sales_change_on_the_windows_last_second()
{
	$from = gmmktime(0, 0, 0, 3, 1, 2026);
	$change = gmmktime(3, 0, 0, 4, 5, 2026);

	$stretches = api_reports_sales_zone_offsets($from, $change, 'America/Santiago');

	pg_assert_same(array(array($from, -10800), array($change, -14400)), $stretches, 'the change on the last second is kept');
	pg_assert_same('2026-04-04', api_reports_test_sales_period($change, $stretches, 'day'), 'the order on that second is Saturday 23:00');

	// A second earlier the change is outside the window and left out.
	pg_assert_same(array(array($from, -10800)), api_reports_sales_zone_offsets($from, $change - 1, 'America/Santiago'), 'a second before');

	// A window that starts on the change is one stretch, in the new offset.
	pg_assert_same(array(array($change, -14400)), api_reports_sales_zone_offsets($change, $change + 86400, 'America/Santiago'), 'starting on it');
}

// A zone without clock changes is one stretch, and an unknown name falls back
// to the zone PHP runs in rather than failing the report.
function test_api_reports_sales_zone_without_changes_is_one_stretch()
{
	$from = gmmktime(0, 0, 0, 1, 1, 2026);
	$to = gmmktime(0, 0, 0, 12, 31, 2026);

	pg_assert_same(array(array($from, 10800)), api_reports_sales_zone_offsets($from, $to, 'Europe/Istanbul'), 'Istanbul');
	pg_assert_same(array(array($from, 0)), api_reports_sales_zone_offsets($from, $to, 'UTC'), 'UTC');

	$fallback = api_reports_sales_zone_offsets($from, $to, 'Nowhere/Atlantis');

	pg_assert_same($from, $fallback[0][0], 'still answers');
}

// The grouping is worked out from the offsets in plain arithmetic on a fixed
// date: no CONVERT_TZ (the named zone tables may be missing) and nothing the
// session's time_zone could move.
function test_api_reports_sales_period_sql_reads_every_stretch()
{
	$spring = gmmktime(1, 0, 0, 3, 29, 2026);

	$sql = api_reports_sales_period_sql(array(array(gmmktime(0, 0, 0, 3, 1, 2026), 3600), array($spring, 7200)), 'day');

	pg_assert_same("DATE_FORMAT(DATE_ADD(CAST('1970-01-01 00:00:00' AS DATETIME), INTERVAL (order_date + CASE WHEN order_date >= "
		. $spring . " THEN 7200 ELSE 3600 END) SECOND), '%Y-%m-%d')", $sql, 'day');

	pg_assert_same("DATE_FORMAT(DATE_ADD(CAST('1970-01-01 00:00:00' AS DATETIME), INTERVAL (order_date + 0) SECOND), '%Y-%m')",
		api_reports_sales_period_sql(array(array(0, 0)), 'month'), 'month, one stretch');

	pg_assert_true(stripos($sql, 'CONVERT_TZ') === false && stripos($sql, 'FROM_UNIXTIME') === false, 'no zone tables, no session zone');
}
