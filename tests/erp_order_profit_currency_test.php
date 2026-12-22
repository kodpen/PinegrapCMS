<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the profit of an order charged in another currency
 * (includes/erp/order_profit.php): its costs kept in the base currency are
 * taken in the order's own, and every reader brings the figures back to the
 * base one before it shows or adds them.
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

require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit.php');

// 1,200.00 of a currency worth 0.025 base units, tax 200.00 in it.
function erp_order_profit_currency_test_input($changes = array())
{
	return $changes + array(
		'order' => array('id' => 41, 'status' => 'complete', 'total' => 120000, 'gift_card_discount' => 0, 'tax' => 20000,
			'refunded_amount' => 0, 'shipping' => 0, 'payment_method' => 'Credit/Debit Card', 'erp_invoice_id' => 0,
			'charged_currency' => 'TRY', 'charged_rate' => '0.02500000'),
		'items' => array(array('id' => 501, 'product_id' => 7, 'quantity' => 2, 'price' => 50000, 'tax_total' => 20000)),
		'averages' => array(7 => 333),
		'rates' => array('payment' => array('Credit/Debit Card' => array('percent' => 2.0, 'fixed' => 25))),
		'rate' => 0.025,
	);
}

// The product costs 3.33 a unit in the base currency: 6.66 / 0.025 = 266.40.
// Before, 6.66 was taken off a revenue in the order's own currency.
function test_erp_order_profit_costs_in_the_charged_currency()
{
	$result = erp_order_profit_compute(erp_order_profit_currency_test_input());

	pg_assert_same(100000, $result['profit']['revenue']);
	pg_assert_same(26640, $result['profit']['cost_product'], 'the line is converted, not the unit');
	pg_assert_same(2400 + 1000, $result['profit']['cost_payment'], '2% of the total and 0.25 of the base');
	pg_assert_same(100000 - 26640 - 3400, $result['profit']['net']);

	// A kept row is in the order's currency already.
	$result = erp_order_profit_compute(erp_order_profit_currency_test_input(array('kept' => array('item:501' => 26000))));
	pg_assert_same(26000, $result['profit']['cost_product']);

	// The invoice's stock moves are in the base currency.
	$input = erp_order_profit_currency_test_input(array('invoice_moves' => array(array('product_id' => 7, 'quantity' => 2, 'cost_total' => 700))));
	$input['order']['erp_invoice_id'] = 88;
	pg_assert_same(28000, erp_order_profit_compute($input)['profit']['cost_product']);
}

// No rate for the order's day: its costs cannot be told.
function test_erp_order_profit_unknown_rate_is_incomplete()
{
	$result = erp_order_profit_compute(erp_order_profit_currency_test_input(array('rate' => null)));

	pg_assert_same(0, $result['profit']['cost_product']);
	pg_assert_same('incomplete', $result['profit']['state']);
}

// The readers' figures: each converted, the net worked out from them, so
// they add up; a base order is left as it is.
function test_erp_order_profit_in_base()
{
	$row = array('revenue' => 100000, 'cost_product' => 26640, 'cost_payment' => 3410, 'cost_marketplace' => 0,
		'cost_shipping' => 0, 'cost_other' => 0, 'net' => 69950, 'margin' => '70.0',
		'charged_currency' => 'TRY', 'charged_rate' => '0.02500000');

	$base = erp_order_profit_in_base($row, 'USD');
	pg_assert_same(2500, $base['revenue']);
	pg_assert_same(666, $base['cost_product']);
	pg_assert_same(85, $base['cost_payment']);
	pg_assert_same(2500 - 666 - 85, $base['net']);
	pg_assert_same('70.0', $base['margin']);

	pg_assert_same($row, erp_order_profit_in_base($row, 'TRY'));

	$row['charged_rate'] = '0';
	pg_assert_same(0, erp_order_profit_in_base($row, 'USD')['net'], 'no rate counts 0, as the order total does');
}

// The basis changes when a charged currency is filled, and marks the order's
// kept rows as its own currency's; a base order's stays the plain hash.
function test_erp_order_profit_basis_of_a_charged_order()
{
	$order = erp_order_profit_currency_test_input()['order'];
	$charged = erp_order_profit_basis($order);

	pg_assert_same(32, strlen($charged));
	pg_assert_same(ERP_ORDER_PROFIT_CHARGED_BASIS, $charged[0]);

	$order['charged_currency'] = '';
	pg_assert_same(1, preg_match('/^[0-9a-f]{32}$/', erp_order_profit_basis($order)));
	pg_assert_false($charged === erp_order_profit_basis($order));
}

// Every reader of the profit rows converts them.
function test_erp_order_profit_readers_convert()
{
	foreach (array('erp/profitability.php', 'erp/order_profit_view.php', 'erp/api_order_profit.php', 'fn/product_insights.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/' . $file);

		pg_assert_contains('erp_order_profit_in_base($', $source, $file);
		pg_assert_contains('pg_order_card_rate_select_sql(', $source, $file);
	}
}
