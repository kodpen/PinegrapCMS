<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a gift card's sale stands apart from the sale of goods
 * (includes/fn/gift_card_sales.php): the Order Report, the API's sales report
 * and Profit and loss come to the same net sales, the goals of a product group
 * and the best sellers leave the cards out, and a shop without gift cards
 * reads as before. Each shop is worked out by helpers/gift_card_sales_run.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

const GIFT_CARD_SALES_TEST_CHAIR = 1;
const GIFT_CARD_SALES_TEST_CARD = 2;
const GIFT_CARD_SALES_TEST_GONE = 3;
const GIFT_CARD_SALES_TEST_LAMP = 4;

// The figures of a shop in New York selling in US dollars and in euros, in
// cents; null where the run is not possible.
function gift_card_sales_test_shop($tables)
{
	if (!function_exists('exec') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	$shop = $tables + array('base' => 'USD', 'zone' => 'America/New_York', 'from' => '2026-03-01', 'to' => '2026-03-31');

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/gift_card_sales_run.php') . ' ' . escapeshellarg(json_encode($shop)) . ' 2>&1', $lines);
	$figures = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($figures), 'the run answers: ' . mb_substr(implode(' ', $lines), 0, 600));

	return is_array($figures) ? $figures : null;
}

function gift_card_sales_test_order($id, $day, $values)
{
	return $values + array('id' => $id, 'order_number' => 100 + $id, 'order_date' => strtotime('2026-03-' . $day . ' 23:30:00 America/New_York'));
}

function gift_card_sales_test_item($id, $order_id, $product_id, $price, $values = array())
{
	return $values + array('id' => $id, 'order_id' => $order_id, 'product_id' => $product_id, 'price' => $price);
}

// Order 1 sells a card of 100.00, order 2 buys a chair of 100.00 with it.
// Order 3 holds a card and a chair with a discount, tax and shipping, order 4
// a card and a lamp in euros at 1.10 with a discount, order 5 a card whose
// product was deleted since. Order 6 is a cart.
function gift_card_sales_test_mixed_shop()
{
	return array(
		'products' => array(
			array('id' => GIFT_CARD_SALES_TEST_CHAIR, 'name' => 'CHAIR', 'gift_card' => 0),
			array('id' => GIFT_CARD_SALES_TEST_CARD, 'name' => 'CARD', 'gift_card' => 1),
			array('id' => GIFT_CARD_SALES_TEST_LAMP, 'name' => 'Gift card lamp', 'gift_card' => 0),
		),
		'products_groups_xref' => array(
			array('product' => GIFT_CARD_SALES_TEST_CHAIR, 'product_group' => 5),
			array('product' => GIFT_CARD_SALES_TEST_CARD, 'product_group' => 5),
			array('product' => GIFT_CARD_SALES_TEST_LAMP, 'product_group' => 5),
			// Gift cards alone, goods alone, and a group no goal on money reads.
			array('product' => GIFT_CARD_SALES_TEST_CARD, 'product_group' => 6),
			array('product' => GIFT_CARD_SALES_TEST_CHAIR, 'product_group' => 7),
			array('product' => GIFT_CARD_SALES_TEST_CARD, 'product_group' => 8),
		),
		'orders' => array(
			gift_card_sales_test_order(1, '02', array('subtotal' => 10000, 'total' => 10000)),
			gift_card_sales_test_order(2, '03', array('subtotal' => 10000, 'gift_card_discount' => 10000, 'total' => 0)),
			gift_card_sales_test_order(3, '03', array('subtotal' => 25000, 'discount' => 2500, 'tax' => 1800, 'shipping' => 700, 'total' => 25000)),
			gift_card_sales_test_order(4, '04', array('subtotal' => 10000, 'discount' => 1000, 'total' => 9000, 'charged_currency' => 'EUR', 'charged_rate' => 1.1)),
			gift_card_sales_test_order(5, '31', array('subtotal' => 7000, 'total' => 7000)),
			gift_card_sales_test_order(6, '05', array('status' => 'incomplete')),
		),
		'order_items' => array(
			gift_card_sales_test_item(1, 1, GIFT_CARD_SALES_TEST_CARD, 10000),
			gift_card_sales_test_item(2, 2, GIFT_CARD_SALES_TEST_CHAIR, 10000),
			gift_card_sales_test_item(3, 3, GIFT_CARD_SALES_TEST_CARD, 5000),
			gift_card_sales_test_item(4, 3, GIFT_CARD_SALES_TEST_CHAIR, 20000, array('tax_total' => 2000, 'tax_rate' => 10)),
			gift_card_sales_test_item(5, 4, GIFT_CARD_SALES_TEST_CARD, 3333),
			gift_card_sales_test_item(6, 4, GIFT_CARD_SALES_TEST_LAMP, 6667),
			gift_card_sales_test_item(7, 5, GIFT_CARD_SALES_TEST_GONE, 7000),
			gift_card_sales_test_item(8, 6, GIFT_CARD_SALES_TEST_CARD, 1000, array('quantity' => 2)),
			gift_card_sales_test_item(9, 6, GIFT_CARD_SALES_TEST_LAMP, 500),
			gift_card_sales_test_item(10, 6, GIFT_CARD_SALES_TEST_CARD, 9999, array('saved_for_later' => 1)),
		),
		'gift_cards' => array(
			array('id' => 1, 'order_id' => 1, 'order_item_id' => 1),
			array('id' => 2, 'order_id' => 5, 'order_item_id' => 7),
		),
	);
}

function test_gift_card_sales_of_each_order()
{
	$figures = gift_card_sales_test_shop(gift_card_sales_test_mixed_shop());

	if ($figures === null) {
		return;
	}

	pg_assert_same(array(GIFT_CARD_SALES_TEST_CARD, GIFT_CARD_SALES_TEST_GONE), $figures['products'], 'told by the switch or by an issued card, never by a name');
	// 3: 50.00 less its tenth of the discount. 4: 33.33 less 3.33, at 1.10.
	pg_assert_same(array(1 => 10000, 3 => 4500, 4 => 3300, 5 => 7000), $figures['sold']);
	pg_assert_same(array(6 => 2000), $figures['carts'], 'a cart by its active lines');
	pg_assert_same(24800, $figures['between'], 'the last evening of the period counts');
}

function test_gift_card_sales_net_sales_are_the_same_everywhere()
{
	$figures = gift_card_sales_test_shop(gift_card_sales_test_mixed_shop());

	if ($figures === null) {
		return;
	}

	$report = $figures['report'];

	pg_assert_same(63000, $report['subtotal'], 'the subtotal keeps the cards');
	pg_assert_same(3600, $report['discount']);
	pg_assert_same(24800, $report['gift_cards_sold']);
	pg_assert_same(34600, $report['net_sales']);
	pg_assert_same(34600, $figures['profit'], 'the goods of Profit and loss');
	pg_assert_same($report['total'], $report['subtotal'] - $report['discount'] + $report['tax'] + $report['shipping'] - $report['gift_card_discount'], 'the total adds up as before');

	pg_assert_same(24800, $figures['api']['totals']['gift_cards_sold'], 'the API says the same');
	pg_assert_same(34600, $figures['api']['totals']['net_sales']);

	$days = array_column($figures['api']['periods'], null, 'period');
	pg_assert_same(array(4500, 28000), array($days['2026-03-03']['gift_cards_sold'], $days['2026-03-03']['net_sales']), 'each day its own, by the site\'s clock');
	pg_assert_same(array(10000, 0), array($days['2026-03-02']['gift_cards_sold'], $days['2026-03-02']['net_sales']), 'the day only a card was sold');
}

function test_gift_card_sales_stay_out_of_goals_and_the_ranking()
{
	$figures = gift_card_sales_test_shop(gift_card_sales_test_mixed_shop());

	if ($figures === null) {
		return;
	}

	pg_assert_same(37334, $figures['goal'], 'the group\'s goods: 100.00 + 200.00 + 73.34');
	pg_assert_same(3, (int) $figures['goal_average']['orders'], 'an order of a card alone is no order of goods');
	pg_assert_same(0, $figures['goal_cards_alone'], 'a group of gift cards alone counts nothing');
	pg_assert_same(array(5, 6), $figures['card_groups'], 'both groups holding a card, not the goods\' and not the order count\'s');
	pg_assert_same(array('CHAIR' => 2, 'Gift card lamp' => 1), array_map('intval', $figures['best']));
	pg_assert_same(4, (int) $figures['best_cards']['qty']);
	pg_assert_same(25666, (int) $figures['best_cards']['revenue']);
}

// A goal that leaves gift cards out says so, or one on a group of gift cards
// alone would stand at 0 with nothing to tell why; the whole shop's revenue
// beside it says that it counts them.
function test_gift_card_sales_goals_say_what_they_leave_out()
{
	$left_out = 'Gift cards are not counted here; they count when they are spent.';

	pg_assert_same($left_out, pg_dashboard_v2_goal_cards_text('revenue', 6, array(5, 6)), 'gift cards alone');
	pg_assert_same($left_out, pg_dashboard_v2_goal_cards_text('aov', 5, array(5, 6)), 'a mixed group');
	pg_assert_same('', pg_dashboard_v2_goal_cards_text('revenue', 7, array(5, 6)), 'a group of goods');
	pg_assert_same('', pg_dashboard_v2_goal_cards_text('orders', 5, array(5, 6)), 'a count of orders');
	pg_assert_same('What customers paid; gift cards on the day they are sold.', pg_dashboard_v2_goal_cards_text('revenue', 0, array(5)), 'the whole shop beside it');
	pg_assert_same('', pg_dashboard_v2_goal_cards_text('revenue', 0, array()), 'no such goal, nothing to say');
}

function test_gift_card_sales_of_a_shop_without_cards()
{
	$shop = gift_card_sales_test_mixed_shop();
	$shop['products'][1]['gift_card'] = 0;
	$shop['gift_cards'] = array();
	$figures = gift_card_sales_test_shop($shop);

	if ($figures === null) {
		return;
	}

	pg_assert_same(array(), $figures['products']);
	pg_assert_same(2, $figures['queries'], 'the products are asked once, no order is read');
	pg_assert_same(0, $figures['report']['gift_cards_sold']);
	pg_assert_same(59400, $figures['report']['net_sales'], 'subtotal less discount');
	pg_assert_same(array('gift_cards_sold' => 0, 'net_sales' => 59400), array_intersect_key($figures['api']['totals'], array('gift_cards_sold' => 0, 'net_sales' => 0)));
	pg_assert_same(null, $figures['best_cards']);
	pg_assert_same(3, count($figures['best']), 'every product is ranked');
}

// The two columns are drawn only when a card was sold: a shop without gift
// cards keeps the table and the figures it had.
function test_gift_card_sales_columns_only_with_cards()
{
	pg_assert_same(array(), pg_order_report_sale_columns(array('gift_cards_sold' => 0, 'net_sales' => 5000)));
	pg_assert_same(array('gift_cards_sold', 'net_sales'), pg_order_report_sale_columns(array('gift_cards_sold' => 100, 'net_sales' => 5000)));

	$grand = array('gift_cards_sold' => 2500, 'net_sales' => 7500, 'total' => 10000) + pg_order_report_bucket('');

	pg_assert_same(6, count(pg_report_view_figures($grand, array(), '$')), 'as before');

	$figures = pg_report_view_figures($grand, array(), '$', pg_order_report_sale_columns($grand));

	pg_assert_same(array(lang('Total'), lang('Gift cards sold'), lang('Net sales')), array_slice(array_column($figures, 'label'), 5));
}

// Every screen reads the one reader; none tells a gift card on its own.
function test_gift_card_sales_have_one_reader()
{
	$readers = array(
		'/view_order_report.php' => 'pg_gift_card_sales(',
		'/includes/api/resources/reports.php' => 'pg_gift_card_sales(',
		'/erp_profit.php' => 'pg_gift_card_sales_between(',
		'/includes/dashboard/v2/cards/goals.php' => 'pg_gift_card_sale_products()',
		'/includes/dashboard/widgets/widget_3.php' => 'pg_gift_card_sale_products()',
	);

	foreach ($readers as $file => $call) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . $file);
		pg_assert_contains($call, $source, $file);
		pg_assert_false(strpos($source, 'gift_card = 1') !== false, $file . ' does not judge a product itself');
	}
}
