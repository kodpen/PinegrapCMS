<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a small coffee roaster's month: which coffee earned what on an
 * order of several coffees, and what the tax inside a shipping charge is to
 * the order's profit.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/profitability.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_insights.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscriptions_account.php');

function coffee_roaster_test_lines()
{
	// 31 bags at 6.40 that cost 3.10, 6 kilos at 18.00 that cost 11.00.
	return array(
		array('id' => 1, 'product_id' => 76, 'quantity' => 31, 'weight' => 24403),
		array('id' => 2, 'product_id' => 79, 'quantity' => 6, 'weight' => 13284),
	);
}

function test_coffee_roaster_an_invoiced_line_bears_its_own_goods()
{
	$profit = array('order_id' => 16, 'channel' => 'web', 'state' => 'final', 'revenue' => 30640, 'cost_product' => 16210,
		'cost_payment' => 0, 'cost_marketplace' => 0, 'cost_shipping' => 0, 'cost_other' => 0, 'net' => 14430);
	$lines = coffee_roaster_test_lines();
	$costs = erp_profitability_invoice_costs($lines, array(76 => 9610, 79 => 6600));
	pg_assert_same(array(1 => 9610, 2 => 6600), $costs);

	$split = erp_profitability_split($profit, $lines, $costs);
	pg_assert_same(array(9610, 6600), array_column($split, 'cost_product'), 'not shared by what the lines sold for');
	pg_assert_same(14430, array_sum(array_column($split, 'net')), 'the order\'s net is kept');
}

function test_coffee_roaster_a_product_on_two_lines_shares_its_goods_by_pieces()
{
	// One coffee twice, whole bean and ground, beside a voucher and a service.
	$lines = array(
		array('id' => 1, 'product_id' => 76, 'quantity' => 3.0, 'weight' => 2400),
		array('id' => 2, 'product_id' => 76, 'quantity' => 1.0, 'weight' => 400),
		array('id' => 3, 'product_id' => 90, 'quantity' => 1.0, 'weight' => 5000),
		array('id' => 4, 'product_id' => 65, 'quantity' => 1.0, 'weight' => 2500, 'gift_card' => true),
	);

	pg_assert_same(array(1 => 931, 2 => 310), erp_profitability_invoice_costs($lines, array(76 => 1241, 65 => 100)),
		'a line without goods has no cost of its own, a gift card none at all');
	pg_assert_same(array(), erp_profitability_invoice_costs($lines, array()));
}

function test_coffee_roaster_the_report_reads_the_invoices_own_lines()
{
	$source = pg_test_function_source('erp_profitability_item_costs');
	pg_assert_contains("source_ref LIKE 'invoice:%'", $source);
	pg_assert_contains("erp_stock_moves.kind = 'sale'", $source);
	// A bundle's moves are its parts': the line names the product that was sold.
	pg_assert_contains('erp_invoice_items.product_id', $source);
	pg_assert_contains('erp_profitability_item_costs(', pg_test_function_source('erp_profitability_report'));
	pg_assert_contains('erp_profitability_item_costs(', pg_test_function_source('pg_product_insights_margin'));
}

function test_coffee_roaster_the_tax_inside_the_shipping_is_no_revenue()
{
	// 306.40 of coffee, 70.47 of tax on it, 77.70 of shipping holding 14.53.
	$order = array('id' => 16, 'status' => 'complete', 'total' => 45457, 'gift_card_discount' => 0, 'tax' => 7047,
		'shipping' => 7770, 'refunded_amount' => 0, 'payment_method' => '', 'erp_invoice_id' => 0);
	pg_assert_same(38410, erp_order_profit_revenue($order), 'a store whose charges hold none');
	pg_assert_same(36957, erp_order_profit_revenue($order, 1453), 'what its invoice comes to without tax');
	pg_assert_same(0, erp_order_profit_revenue(array('refunded_amount' => 45457) + $order, 1453), 'refunded in full');

	$result = erp_order_profit_compute(array('order' => $order, 'items' => array(), 'charge_tax' => 1453));
	pg_assert_same(36957, $result['profit']['revenue']);
}

function test_coffee_roaster_the_tax_inside_a_charge_is_read_as_on_the_invoice()
{
	$goods = array('order_item_id' => 1, 'tax_total' => 7047);
	$lines = array($goods, array('tax_total' => 1453), array('tax_total' => 0));
	pg_assert_same(1453, erp_order_profit_lines_charge_tax($lines), 'the lines that are no order line');
	pg_assert_same(0, erp_order_profit_lines_charge_tax(array($goods)));
}

function test_coffee_roaster_an_order_whose_charge_holds_tax_is_worked_out_again()
{
	$order = array('status' => 'complete', 'total' => 45457, 'tax' => 7047, 'shipping' => 7770);
	$before = erp_order_profit_basis($order);
	pg_assert_same($before, erp_order_profit_basis($order + array('has_charge_tax' => false)), 'any other order is left as it is');
	pg_assert_false($before === erp_order_profit_basis($order + array('has_charge_tax' => true)));

	$orders = array(array('shipping' => 7770), array('shipping' => 0), array('shipping' => 0, 'surcharge' => 150), array('shipping' => 0, 'installment_charges' => 90));
	pg_assert_same(array(true, false, true, true), array_column(erp_order_profit_with_charge_tax($orders, true), 'has_charge_tax'));
	pg_assert_same(array(false, false, false, false), array_column(erp_order_profit_with_charge_tax($orders, false), 'has_charge_tax'), 'charges without tax');
	pg_assert_same(2, substr_count(pg_test_function_source('erp_order_profit_run'), 'erp_order_profit_with_charge_tax('));
}

function test_coffee_roaster_a_box_ordered_again_says_the_subscription_goes_on()
{
	pg_assert_same(array(), pg_subscription_second_notices(array()));
	pg_assert_same(array('You already have a subscription to Huila & more. This order starts a second one beside it.'),
		pg_subscription_second_notices(array('Huila & more', 'Huila & more', '')), 'each product once, plain text');

	$source = pg_test_function_source('pg_subscription_running_names');
	pg_assert_contains("IN ('active', 'past_due', 'paused')", $source, 'one that was cancelled or ended charges nothing more');
	pg_assert_contains('p.recurring = 1', $source, 'a product sold once now starts none');

	$reorder = (string) file_get_contents(PG_FUNCTIONS_DIR . '/order_history_reorder.php');
	pg_assert_contains('pg_subscription_second_notices(pg_subscription_running_names(', $reorder);
}
