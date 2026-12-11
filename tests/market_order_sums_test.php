<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that sums over orders read each order in the base currency
 * (pg_order_base_sql()): a market's order keeps its amounts in the currency
 * it was charged in, so a plain SUM(orders.total) adds euros to liras.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The source of a file under pinegrap/.
function pg_test_market_sums_source($file)
{
	return (string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $file);
}

// The VAT report's tax of orders not invoiced yet is in the home currency.
function test_market_sums_vat_uninvoiced_orders()
{
	$source = pg_test_market_sums_source('includes/erp/vat_report.php');

	pg_assert_true(strpos($source, "pg_order_base_sql('COALESCE(orders.tax, 0)')") !== false, 'the tax is read in base');
	pg_assert_same(false, strpos($source, 'SUM(COALESCE(orders.tax, 0))'), 'no plain sum of the tax');
}

// The API's sales report adds every amount up in the base currency.
function test_market_sums_api_sales_report()
{
	$source = pg_test_market_sums_source('includes/api/resources/reports.php');

	foreach (array('subtotal', 'discount', 'tax', 'shipping', 'surcharge', 'total') as $column) {
		pg_assert_true(strpos($source, "SUM(\" . pg_order_base_sql('orders." . $column . "') . \") AS " . $column) !== false, $column . ' is read in base');
		pg_assert_same(false, strpos($source, 'SUM(' . $column . ') AS ' . $column), $column . ': no plain sum');
	}
}

// The dashboard's revenue goal counts a market's orders in base.
function test_market_sums_revenue_goal()
{
	$source = pg_test_market_sums_source('includes/dashboard/v2/cards/goals.php');

	pg_assert_true(strpos($source, "SUM(\" . pg_order_base_sql('orders.total') . \")") !== false, 'the total is read in base');
	pg_assert_same(false, strpos($source, 'SUM(total)'), 'no plain sum');
}

// The refunds still owed, on the dashboard, are summed in base as the orders
// list's To refund card sums them.
function test_market_sums_refunds_owed()
{
	$source = pg_test_market_sums_source('includes/dashboard/widgets/widget_9.php');

	pg_assert_true(strpos($source, 'SUM(" . pg_order_base_sql(pg_order_cancel_refund_owed_sql(') !== false, 'the owed amount is read in base');
	pg_assert_same(false, strpos($source, 'SUM(" . pg_order_cancel_refund_owed_sql('), 'no plain sum');
}
