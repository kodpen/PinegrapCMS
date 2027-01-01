<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the units refunded before they were sent, of orders without an
 * invoice, in the profit and loss report (includes/erp/profit.php): they cost
 * nothing there, as on the order's Profit card and in Profitability, and a
 * unit lost in a return is counted once (includes/erp/profit_goods_lost.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/profit.php');

// A shop selling a chair that costs 60.00 and a lamp nobody knows the cost
// of, worked out by helpers/erp_gift_card_profit_run.php; null where the run
// is not possible.
function erp_profit_unsent_units_shop($tables)
{
	if (!function_exists('exec') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	$shop = $tables + array(
		'base' => 'EUR',
		'lost' => array('2026-01-01', '2026-12-31'),
		'products' => array(array('id' => 1, 'name' => 'CHAIR'), array('id' => 2, 'name' => 'LAMP')),
		'erp_product_costs' => array(array('product_id' => 1, 'avg_cost' => 6000)),
	);

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/erp_gift_card_profit_run.php') . ' ' . escapeshellarg(json_encode($shop)) . ' 2>&1', $lines);
	$figures = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($figures), 'the run answers: ' . mb_substr(implode(' ', $lines), 0, 400));

	return is_array($figures) ? $figures : null;
}

// Three chairs at 100.00 of 5 March, one refunded by lines on the order screen.
function erp_profit_unsent_units_order($order = array(), $line = array())
{
	return array(
		'orders' => array($order + array('id' => 1, 'order_number' => 101, 'order_date' => strtotime('2026-03-05 12:00:00 UTC'), 'subtotal' => 30000, 'total' => 30000, 'refunded_amount' => 10000)),
		'order_items' => array($line + array('id' => 11, 'order_id' => 1, 'product_id' => 1, 'quantity' => 3, 'price' => 10000)),
		'order_refunds' => array(array('order_id' => 1, 'amount_cents' => 10000, 'notes' => 'points-lines:11=1', 'created_at' => '2026-03-06 09:00:00')),
	);
}

function test_erp_profit_unsent_units_cost_the_same_in_three_places()
{
	$figures = erp_profit_unsent_units_shop(erp_profit_unsent_units_order());

	if ($figures === null) {
		return;
	}

	$report = $figures['all'];
	pg_assert_same(array(20000, 12000, 8000), array($report['revenue'], $report['cogs'], $report['net']), 'Profit and loss');
	pg_assert_same(array(20000, 12000, 8000, 'final'), array_slice($figures['order'][1], 0, 4), 'the order\'s Profit card');
	pg_assert_same(array(1 => array(20000, 12000, 8000)), $figures['profitability'], 'Profitability');

	pg_assert_same(array(1 => 12000), $report['costs'], 'By product');
	pg_assert_same(array(1 => 2), array_map('intval', $report['units']), 'the units that were sold');
	pg_assert_same(12000, $report['account_costs'], 'By account');
	pg_assert_same(array(0, 0, 12000, 0), array_slice($report['months'], 0, 4), 'By month');
	pg_assert_same(12000, $figures['api']['totals']['cost_of_goods'] ?? $figures['api']['totals']['cogs'] ?? null, 'the API');
	pg_assert_contains('120', $figures['workbook'], 'the workbook');

	// Without the orders nothing of it is there.
	pg_assert_same(0, $figures['invoices']['cogs']);
}

function test_erp_profit_unsent_units_are_not_the_sent_ones()
{
	// All three were marked as shipped before the refund.
	$figures = erp_profit_unsent_units_shop(erp_profit_unsent_units_order(array(), array('shipped_quantity' => 3, 'show_shipped_quantity' => 1)));

	if ($figures === null) {
		return;
	}

	pg_assert_same(array(18000, 18000), array($figures['all']['cogs'], $figures['order'][1][1]), 'goods that left keep their cost');

	// A parcel that left after the refund held the other two.
	$parcel = array('shipping_tracking_numbers' => array(array('order_id' => 1, 'number' => 'TR1', 'created_at' => strtotime('2026-03-08 09:00:00 UTC'))));
	$figures = erp_profit_unsent_units_shop(erp_profit_unsent_units_order() + $parcel);
	pg_assert_same(array(12000, 12000), array($figures['all']['cogs'], $figures['order'][1][1]));

	// One sold at the counter was handed over as it was paid.
	$figures = erp_profit_unsent_units_shop(erp_profit_unsent_units_order(array('type' => 'local')));
	pg_assert_same(array(18000, 18000), array($figures['all']['cogs'], $figures['order'][1][1]));
}

function test_erp_profit_unsent_line_given_back_whole_needs_no_cost()
{
	$shop = erp_profit_unsent_units_order(array('subtotal' => 40000, 'total' => 41000, 'shipping' => 1000, 'refunded_amount' => 10000));
	$shop['order_items'][] = array('id' => 12, 'order_id' => 1, 'product_id' => 2, 'quantity' => 1, 'price' => 10000);
	$shop['order_refunds'][0]['notes'] = 'points-lines:12=1';
	$figures = erp_profit_unsent_units_shop($shop);

	if ($figures === null) {
		return;
	}

	pg_assert_same(array(31000, 18000, 0, 1), array($figures['all']['revenue'], $figures['all']['cogs'], $figures['all']['uncosted'], $figures['all']['estimated']), 'the lamp was never sold; the shipping has no cost');
	pg_assert_same(18000, $figures['order'][1][1]);

	$shop['order_refunds'][0]['notes'] = 'points-lines:11=1';
	pg_assert_same(1, erp_profit_unsent_units_shop($shop)['all']['uncosted'], 'the lamp was sold and its cost is not known');
}

function test_erp_profit_unsent_units_of_an_order_in_another_currency()
{
	// Charged in dollars, 2 to the euro; the goods cost euros.
	$figures = erp_profit_unsent_units_shop(erp_profit_unsent_units_order(array('charged_currency' => 'USD', 'charged_rate' => 2)));

	if ($figures === null) {
		return;
	}

	pg_assert_same(12000, $figures['all']['cogs'], 'two chairs in the base currency');
	pg_assert_same($figures['all']['cogs'], $figures['profitability'][1][1], 'Profitability');
	pg_assert_same($figures['all']['revenue'], $figures['profitability'][1][0]);
}

// Never sent and lost in a return: its cost is in the goods lost alone. Sent
// and lost: in the cost of goods alone.
function test_erp_profit_unsent_units_lost_in_a_return_are_counted_once()
{
	$shop = array(
		'order_returns' => array(array('id' => 5, 'order_id' => 1, 'status' => 'refunded', 'received_at' => strtotime('2026-04-10 12:00:00 UTC'), 'refunded_at' => strtotime('2026-04-10 12:00:00 UTC'))),
		'order_return_items' => array(array('id' => 7, 'return_id' => 5, 'order_item_id' => 11, 'quantity' => 1, 'fit_quantity' => 0)),
		'order_refunds' => array(),
	);
	$figures = erp_profit_unsent_units_shop($shop + erp_profit_unsent_units_order());

	if ($figures === null) {
		return;
	}

	$totals = $figures['lost']['all']['totals'];
	pg_assert_same(array(12000, 6000, 2000), array($totals['cogs'], $totals['goods_lost'], $totals['net']), 'nothing says it was sent');

	$sent = array('shipped_quantity' => 3, 'show_shipped_quantity' => 1);
	$totals = erp_profit_unsent_units_shop($shop + erp_profit_unsent_units_order(array(), $sent))['lost']['all']['totals'];
	pg_assert_same(array(18000, 0, 2000), array($totals['cogs'], $totals['goods_lost'], $totals['net']));

	// Two sent, one of them back and thrown away; the third refunded before.
	$sent['shipped_quantity'] = 2;
	$both = array('order_refunds' => array(array('order_id' => 1, 'amount_cents' => 10000, 'notes' => 'points-lines:11=2', 'created_at' => '2026-03-06 09:00:00'))) + $shop;
	$totals = erp_profit_unsent_units_shop($both + erp_profit_unsent_units_order(array('refunded_amount' => 20000), $sent))['lost']['all']['totals'];
	pg_assert_same(array(12000, 0, -2000), array($totals['cogs'], $totals['goods_lost'], $totals['net']), 'the one that never left is not the lost one');
}

// What By product says each product earned, by the product's id.
function erp_profit_unsent_units_products($figures)
{
	ksort($figures['all']['products']);

	return $figures['all']['products'];
}

// Two lamps given back whole, before they were sent: the chairs keep what they
// were sold for, and the lamp earned nothing.
function test_erp_profit_unsent_units_take_their_own_refund_by_product()
{
	$shop = erp_profit_unsent_units_order(array('subtotal' => 40000, 'total' => 40000, 'refunded_amount' => 10000));
	$shop['order_items'][] = array('id' => 12, 'order_id' => 1, 'product_id' => 2, 'quantity' => 2, 'price' => 5000);
	$shop['order_refunds'][0]['notes'] = 'points-lines:12=2';
	$figures = erp_profit_unsent_units_shop($shop);

	if ($figures === null) {
		return;
	}

	pg_assert_same(array(1 => 30000, 2 => 0), erp_profit_unsent_units_products($figures), 'By product');
	pg_assert_same(30000, $figures['all']['revenue']);
	pg_assert_same(30000, $figures['profitability'][1][0], 'Profitability says the same of the chairs');

	// One lamp of the two.
	$shop['orders'][0]['refunded_amount'] = 5000;
	$shop['order_refunds'][0] = array('amount_cents' => 5000, 'notes' => 'points-lines:12=1') + $shop['order_refunds'][0];
	pg_assert_same(array(1 => 30000, 2 => 5000), erp_profit_unsent_units_products(erp_profit_unsent_units_shop($shop)));

	// An amount names no line: every product bears its share.
	$shop['order_refunds'][0]['notes'] = '';
	pg_assert_same(array(1 => 26250, 2 => 8750), erp_profit_unsent_units_products(erp_profit_unsent_units_shop($shop)));
}

function test_erp_profit_refund_over_lines()
{
	pg_assert_same(array(0 => 500, 1 => 1500), erp_profit_refund_over_lines(2000, array(1000, 3000), array()), 'no unit named');
	pg_assert_same(array(0 => 0, 1 => 1000), erp_profit_refund_over_lines(1000, array(1000, 3000), array(1 => 1 / 3)), 'a third of a line');
	pg_assert_same(array(0 => 200, 1 => 3000), erp_profit_refund_over_lines(3200, array(1000, 3000), array(1 => 1)), 'more than the units were worth: the rest off what is left');
	pg_assert_same(array(0 => 0, 1 => 700), erp_profit_refund_over_lines(700, array(1000, 3000), array(1 => 1)), 'less than they were worth: what was kept stays with them');
	pg_assert_same(array(0 => 1000, 1 => 3000), erp_profit_refund_over_lines(4000, array(1000, 3000), array(0 => 1, 1 => 1)), 'all of it');
	pg_assert_same(array(0 => 0, 1 => 0), erp_profit_refund_over_lines(0, array(1000, 3000), array(1 => 1)));
}
