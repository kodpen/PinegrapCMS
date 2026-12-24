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

	pg_assert_true(strpos($source, "\$tax = erp_profit_order_left_sql('COALESCE(orders.tax, 0)'") !== false, 'the tax left after a refund');
	pg_assert_true(strpos($source, 'pg_order_base_sql($tax)') !== false, 'the tax is read in base');
	pg_assert_same(false, strpos($source, 'SUM(COALESCE(orders.tax, 0))'), 'no plain sum of the tax');
}

// The API's sales report adds every amount up in the base currency.
function test_market_sums_api_sales_report()
{
	if (!defined('PG_API_PANEL')) {
		define('PG_API_PANEL', true);
	}

	require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/reports.php');

	$source = pg_test_market_sums_source('includes/api/resources/reports.php');

	// Every figure, of a placed order or a cart, is summed through
	// pg_order_base_sql() (api_reports_sales_figures()).
	pg_assert_true(strpos($source, 'SUM(" . pg_order_base_sql($expr) . ") AS " . $name') !== false, 'every figure is read in base');

	$figures = api_reports_sales_figures(false);

	foreach (array('subtotal', 'discount', 'tax', 'shipping', 'gift_card_discount', 'surcharge', 'installment_charges', 'total') as $column) {
		pg_assert_same('orders.' . $column, $figures[$column] ?? null, $column . ' is summed');
		pg_assert_same(false, strpos($source, 'SUM(' . $column . ') AS ' . $column), $column . ': no plain sum');
	}

	pg_assert_same(array_keys($figures), array_keys(api_reports_sales_figures(true)), 'a cart has the same figures');
}

// The dashboard's revenue goal counts a market's orders in base.
function test_market_sums_revenue_goal()
{
	$source = pg_test_market_sums_source('includes/dashboard/v2/cards/goals.php');

	pg_assert_true(strpos($source, 'SUM(" . $base(\'orders.total\') . ")') !== false, 'the total goes through the base callable');
	pg_assert_true(strpos($source, 'return pg_order_base_sql($expr);') !== false, 'the callable reads in base');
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

// Mailchimp is sent an order in the currency its amounts are in, and a
// customer's total spent in base.
function test_market_sums_mailchimp_order()
{
	$source = pg_test_market_sums_source('mailchimp.php');

	pg_assert_true(strpos($source, "\$mailchimp_order['currency_code'] = pg_order_amount_currency(\$order, BASE_CURRENCY_CODE);") !== false, 'the order\'s own currency');
	pg_assert_same(false, strpos($source, "\$mailchimp_order['currency_code'] = BASE_CURRENCY_CODE;"), 'never the base code for every order');
	pg_assert_true(strpos($source, "SUM(\" . pg_order_base_sql(pg_customer_value_order_amount_sql('orders', pg_schema_has('orders', 'refunded_amount'))) . \") AS total FROM orders") !== false, 'total spent in base');
	pg_assert_true(strpos($source, "(pg_order_charged_ready() ? \"charged_currency,\" : \"\")") !== false, 'the charged currency is read');
}

// A scheduled check on today's sales counts a market's orders in base.
function test_market_sums_scheduled_sales_today()
{
	$source = pg_test_market_sums_source('includes/workspace/scheduled.php');

	pg_assert_true(strpos($source, "SUM(\" . pg_order_base_sql('orders.total') . \")") !== false, 'the total is read in base');
	pg_assert_same(false, strpos($source, 'SUM(total)'), 'no plain sum');
}

// The value of the orders waiting to be sent (the To ship lane and the Next
// up card) adds each order up once, in base.
function test_market_sums_to_ship_value()
{
	$source = pg_test_market_sums_source('includes/dashboard/widgets/widget_9.php');

	pg_assert_contains('"SELECT orders.id, orders.order_date, " . pg_order_base_sql(\'orders.total\') . " AS order_total
        FROM orders
        WHERE', $source, 'one row an order, its total in base');
	pg_assert_same(false, strpos($source, 'orders.total AS order_total'), 'no plain total');
}

// The first dashboard's Activity and Orders cards print an order, and a
// cart, in the currency it is kept in, as the orders list does.
function test_market_order_rows_of_the_first_dashboard()
{
	foreach (array('widget_7' => 1, 'widget_8' => 2) as $file => $rows) {
		$source = pg_test_market_sums_source('includes/dashboard/widgets/' . $file . '.php');

		pg_assert_same($rows, substr_count($source, 'pg_order_total_html('), $file . ': each total in its own currency');
		pg_assert_same($rows, substr_count($source, "', orders.charged_currency'"), $file . ': the currency is read');
		pg_assert_same(0, preg_match('/(prepare_amount|pg_format_money)\(\$[a-z_]*total/', $source) + preg_match('/prepare_amount\([^)]*total/', $source), $file . ': no total under the base symbol');
	}
}
