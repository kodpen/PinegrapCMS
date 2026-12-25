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
