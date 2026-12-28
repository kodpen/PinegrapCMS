<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the figures the reports work out in a currency without decimals:
 * order profit, Profitability, Profit and loss, the stock value and the net
 * price of an account's price list are whole units where they are printed,
 * answered or written to a file, and what they are added up from stays exact.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_currency.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/profitability.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/price_lists.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/storefront.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_9.php');

function erp_whole_unit_reports_row()
{
	return array('revenue' => 1000050, 'cost_product' => 333333, 'cost_payment' => 28549, 'cost_marketplace' => 0,
		'cost_shipping' => 60049, 'cost_other' => 0, 'net' => 578119, 'margin' => 57.8);
}

function test_erp_whole_unit_reports_order_profit()
{
	$row = erp_whole_unit_reports_row();
	$shown = erp_order_profit_whole($row, 100);

	pg_assert_same(array(1000100, 333300, 28500, 0, 60000, 0), array($shown['revenue'], $shown['cost_product'], $shown['cost_payment'],
		$shown['cost_marketplace'], $shown['cost_shipping'], $shown['cost_other']), 'each figure is a whole unit');
	pg_assert_same(578300, $shown['net'], 'the net is what the lines leave');
	pg_assert_same(57.8, $shown['margin'], 'the margin is that of the exact figures');
	pg_assert_same($row, erp_order_profit_whole($row, 1), 'a currency with decimals keeps them, three of them too');

	$loss = erp_order_profit_whole(array('revenue' => 0, 'cost_product' => 33350) + $row, 100);
	pg_assert_same(-(33400 + 28500 + 60000), $loss['net'], 'a loss');
}

function test_erp_whole_unit_reports_profitability_rows()
{
	$rows = erp_profitability_whole(array('web' => erp_whole_unit_reports_row(), 'marketplace:1' => erp_whole_unit_reports_row()), 100);

	pg_assert_same(array('web', 'marketplace:1'), array_keys($rows), 'the channels keep their names');
	pg_assert_same(578300, $rows['marketplace:1']['net']);

	// The sum is made of the exact rows, not of the printed ones.
	$group = array('product_id' => 1, 'channel' => 'web', 'units' => 1, 'orders' => 1, 'estimate' => 0, 'incomplete' => 0, 'margin' => null)
		+ array('revenue' => 1040, 'net' => 1040) + erp_profitability_blank();
	$totals = erp_profitability_totals(array($group, $group, $group));
	pg_assert_same(3100, erp_order_profit_whole($totals['all'], 100)['revenue'], 'three times 10.40 is 31, not 30');
}

function test_erp_whole_unit_reports_break_even()
{
	$group = array('units' => 3, 'revenue' => 1000000, 'cost_product' => 400000, 'cost_payment' => 0,
		'cost_marketplace' => 0, 'cost_shipping' => 0, 'cost_other' => 0);
	$even = erp_order_profit_break_even($group, 20.0, 100);

	pg_assert_same(133400, $even['price'], '1,333.33 a unit: 1,333 would lose');
	pg_assert_same(166700, $even['target_price']);
	pg_assert_same(333300, $even['average_price'], 'the average is the nearest');
	pg_assert_same(133334, erp_order_profit_break_even($group, 20.0)['price'], 'a currency with decimals');
	pg_assert_same(100000, erp_order_profit_break_even(array('cost_product' => 300000) + $group, null, 100)['price'], 'a whole price stays');
}

function test_erp_whole_unit_reports_profit_and_loss()
{
	$figures = erp_profit_finish(array('sales' => 1000000, 'cogs' => 333333, 'cogs_estimated' => 60, 'expenses' => 10000) + erp_profit_blank(), 100);

	pg_assert_same(array(333300, 100), array($figures['cogs'], $figures['cogs_estimated']));
	pg_assert_same(666700, $figures['gross'], 'revenue less the cost as printed');
	pg_assert_same(656700, $figures['net']);
	pg_assert_same(666667, erp_profit_finish(array('sales' => 1000000, 'cogs' => 333333) + erp_profit_blank())['gross'], 'a currency with decimals');
}

function test_erp_whole_unit_reports_stock_value()
{
	$row = array('inventory' => '1', 'inventory_quantity' => 10, 'closed_quantity' => 7, 'avg_cost' => 33333);
	$worth = erp_stock_worth($row);
	pg_assert_same(566661, $worth['total'], 'what is added up is exact');

	$shown = erp_stock_worth_whole($worth, 100);
	pg_assert_same(array(566700, 233300, 333400), array($shown['total'], $shown['closed'], $shown['sale']), 'the two parts add up to the total');
	pg_assert_same(10, $shown['units']);
	pg_assert_same($worth, erp_stock_worth_whole($worth, 1), 'a currency with decimals');
	pg_assert_same(array('total' => 200, 'closed' => 0, 'sale' => 200), erp_stock_worth_whole(array('total' => 150, 'closed' => 0), 100), 'the sums of several products');
}

function test_erp_whole_unit_reports_dashboard_stock_value()
{
	$row = array('stock_value' => '1234567', 'supplier_value' => '0');
	$summary = pg_dashboard_stock_summary_from_row($row, array('pieces' => 2, 'value' => 2050), 100);

	pg_assert_same(array(1236600, 2100), array($summary['value'], $summary['closed_value']));
	pg_assert_same(1236617, pg_dashboard_stock_summary_from_row($row, array('pieces' => 2, 'value' => 2050))['value'], 'a currency with decimals');
}

function test_erp_whole_unit_reports_account_net_price()
{
	$row = array('list_price' => '125000', 'price' => '0', 'discount_rate' => '7.500');

	pg_assert_same(115600, erp_account_price_net($row, 0, 100), 'what the store charges');
	pg_assert_same(115625, erp_account_price_net($row, 0), 'a currency with decimals');
	pg_assert_same(115600, erp_account_price_net(array('list_price' => '115560', 'discount_rate' => '0.000') + $row, 0, 100));
}

// The screens, the files and the API ask the base currency's own unit.
function test_erp_whole_unit_reports_ask_the_home_unit()
{
	foreach (array('erp_order_profit_card', 'erp_order_profit_for_orders', 'erp_profitability_report', 'erp_profit_report', 'erp_api_orders_profit',
		'erp_stock_move_cost_texts', 'erp_account_price_cells', 'erp_api_stock_plan_list') as $function) {
		pg_assert_contains('erp_home_unit()', pg_test_function_source($function), $function);
	}

	pg_assert_contains("\$today, '', 1);", pg_test_function_source('erp_profitability_break_evens'), 'a break-even price is worked out from exact figures');
	pg_assert_contains('pg_shop_money_step()', pg_test_function_source('pg_dashboard_stock_summary'));

	foreach (array('/includes/fn/erp_stock_list.php', '/includes/erp/accountant.php') as $file) {
		pg_assert_contains('erp_stock_worth_whole(', (string) file_get_contents(PG_FUNCTIONS_DIR . $file), $file);
	}
}
