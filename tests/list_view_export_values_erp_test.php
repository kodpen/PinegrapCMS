<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the typed cells the ERP lists give "Export this view to Excel"
 * (includes/erp/list_export.php): a row built from a made-up record carries
 * its amounts, counts and dates as values, money only while the list is in
 * one currency; and every ERP list screen hands its row to the helper.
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

require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_table.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/list_view_export.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/list_export.php');

// The cells a row of the screen builds: shown text only, as the screens do.
function list_view_export_values_erp_cells(array $keys)
{
	$cells = array();

	foreach ($keys as $key) {
		$cells[$key] = pg_list_cell('shown ' . $key);
	}

	return $cells;
}

function list_view_export_values_erp_export(array $cell)
{
	return $cell['export'] ?? null;
}

function test_list_view_export_values_erp_one_currency()
{
	pg_assert_true(erp_list_one_currency(array('TRY', 'try ', ''), 'TRY'), 'home currency and empty codes are one currency');
	pg_assert_false(erp_list_one_currency(array('TRY', 'EUR'), 'TRY'), 'a foreign row makes the list mixed');
	pg_assert_true(erp_list_one_currency(array(), 'TRY'), 'an empty list is one currency');
}

function test_list_view_export_values_erp_account_balance_keeps_its_sign()
{
	$cells = erp_list_export_account(list_view_export_values_erp_cells(array('name', 'balance', 'direction')), array('balance' => '-125050'));

	pg_assert_same(array('type' => 'money', 'value' => -125050), list_view_export_values_erp_export($cells['balance']), 'balance owed by the shop is negative');
	pg_assert_same(null, list_view_export_values_erp_export($cells['name']), 'the name stays text');
	pg_assert_same('shown balance', $cells['balance']['html'], 'the shown HTML is untouched');

	$written = pg_list_view_export_cell($cells['balance'], array('kind' => 'money'));
	pg_assert_same('-1250.50', $written['v'] ?? null, 'written as -1250.50');
}

function test_list_view_export_values_erp_invoice()
{
	$keys = array('number', 'date', 'due', 'account', 'tax', 'total', 'outstanding', 'actions');
	$invoice = array(
		'status' => 'issued',
		'doc_type' => 'invoice',
		'issue_date' => '2026-12-01',
		'effective_due' => '2026-12-31',
		'tax_total' => '20000',
		'grand_total' => '120000',
	);

	$cells = erp_list_export_invoice(list_view_export_values_erp_cells($keys), $invoice, 45000, true);
	pg_assert_same(array('type' => 'date', 'value' => '2026-12-01'), list_view_export_values_erp_export($cells['date']), 'issue date');
	pg_assert_same(array('type' => 'date', 'value' => '2026-12-31'), list_view_export_values_erp_export($cells['due']), 'due date');
	pg_assert_same(array('type' => 'money', 'value' => 20000), list_view_export_values_erp_export($cells['tax']), 'tax');
	pg_assert_same(array('type' => 'money', 'value' => 120000), list_view_export_values_erp_export($cells['total']), 'total');
	pg_assert_same(array('type' => 'money', 'value' => 45000), list_view_export_values_erp_export($cells['outstanding']), 'outstanding');

	// A list holding a foreign document keeps its amounts as shown text.
	$mixed = erp_list_export_invoice(list_view_export_values_erp_cells($keys), $invoice, 45000, false);
	pg_assert_same(null, list_view_export_values_erp_export($mixed['total']), 'mixed currencies: total stays text');
	pg_assert_same(null, list_view_export_values_erp_export($mixed['outstanding']), 'mixed currencies: outstanding stays text');
	pg_assert_same(array('type' => 'date', 'value' => '2026-12-01'), list_view_export_values_erp_export($mixed['date']), 'mixed currencies: the date is still a date');

	// A draft and a return show no due date: the file holds none either.
	$draft = erp_list_export_invoice(list_view_export_values_erp_cells($keys), array('status' => 'draft') + $invoice, 0, true);
	pg_assert_same(array('type' => 'text', 'value' => ''), list_view_export_values_erp_export($draft['due']), 'a draft has no due date');
	$return = erp_list_export_invoice(list_view_export_values_erp_cells($keys), array('doc_type' => 'return') + $invoice, 0, true);
	pg_assert_same(array('type' => 'text', 'value' => ''), list_view_export_values_erp_export($return['due']), 'a return has no due date');

	// The e-document column is printed only with a provider: a missing cell is not made up.
	pg_assert_false(isset($cells['edoc']), 'no cell added for a column the row lacks');
}

// A return's total has no sign: without the word its row reads, and adds up
// in the file, as one more sale.
function test_list_view_export_values_erp_invoice_return_said()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/settlement.php');

	$text = function ($html) {
		return trim(preg_replace('/\s+/', ' ', strip_tags($html)));
	};

	pg_assert_same('Sales', erp_invoice_direction_html('Sales', 'invoice'), 'an invoice shows its direction alone');
	pg_assert_same('Sales ' . lang('Return'), $text(erp_invoice_direction_html('Sales', 'return')), 'a sales return says so');
	pg_assert_same('Purchase ' . lang('Return'), $text(erp_invoice_direction_html('Purchase', 'return')), 'so does a purchase return');
	pg_assert_contains('&lt;b&gt;', erp_invoice_direction_html('<b>', 'return'), 'the words are escaped');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_invoices.php');
	pg_assert_contains("'direction' => pg_list_cell(erp_invoice_direction_html(", $source, 'the list draws the cell with it');
	pg_assert_contains("array('expr' => 'i.doc_type', 'labels' => array('return' => lang('Return')))", $source, 'the search box finds the word the row shows');
}

function test_list_view_export_values_erp_waybill()
{
	$cells = erp_list_export_waybill(list_view_export_values_erp_cells(array('number', 'date', 'ship_date', 'lines')), array(
		'issue_date' => '2026-11-30',
		'ship_date' => '2026-12-02',
		'line_count' => '7',
	));

	pg_assert_same(array('type' => 'date', 'value' => '2026-11-30'), list_view_export_values_erp_export($cells['date']), 'issue date');
	pg_assert_same(array('type' => 'date', 'value' => '2026-12-02'), list_view_export_values_erp_export($cells['ship_date']), 'shipment date');
	pg_assert_same(array('type' => 'number', 'value' => 7), list_view_export_values_erp_export($cells['lines']), 'line count');

	$no_ship = erp_list_export_waybill(list_view_export_values_erp_cells(array('ship_date')), array('ship_date' => null));
	pg_assert_same(array('type' => 'text', 'value' => ''), list_view_export_values_erp_export($no_ship['ship_date']), 'no shipment date is an empty cell');
}

function test_list_view_export_values_erp_till()
{
	$cells = erp_list_export_till(list_view_export_values_erp_cells(array('name', 'movements', 'balance')), array('balance' => '-5025'), 12, true);
	pg_assert_same(array('type' => 'number', 'value' => 12), list_view_export_values_erp_export($cells['movements']), 'movements');
	pg_assert_same(array('type' => 'money', 'value' => -5025), list_view_export_values_erp_export($cells['balance']), 'an overdrawn till is negative');

	$mixed = erp_list_export_till(list_view_export_values_erp_cells(array('movements', 'balance')), array('balance' => '5025'), 3, false);
	pg_assert_same(null, list_view_export_values_erp_export($mixed['balance']), 'tills in several currencies: balance stays text');
	pg_assert_same(array('type' => 'number', 'value' => 3), list_view_export_values_erp_export($mixed['movements']), 'movements stay a number');
}

function test_list_view_export_values_erp_inbox()
{
	$row = array('issue_date' => '2026-12-05', 'total' => '99990', 'currency' => 'TRY');

	$cells = erp_list_export_inbox(list_view_export_values_erp_cells(array('number', 'date', 'total')), $row, true);
	pg_assert_same(array('type' => 'date', 'value' => '2026-12-05'), list_view_export_values_erp_export($cells['date']), 'document date');
	pg_assert_same(array('type' => 'money', 'value' => 99990), list_view_export_values_erp_export($cells['total']), 'total');

	$mixed = erp_list_export_inbox(list_view_export_values_erp_cells(array('total')), $row, false);
	pg_assert_same(null, list_view_export_values_erp_export($mixed['total']), 'mixed currencies: total stays text');
}

// Every ERP list screen with an amount, count or date column hands its row to
// the helper; the account sync views have none of those columns.
function test_list_view_export_values_erp_screens_use_the_helpers()
{
	$screens = array(
		'includes/fn/erp_account_list.php' => 'erp_list_export_account(',
		'erp_invoices.php' => 'erp_list_export_invoice(',
		'includes/fn/erp_waybill_list.php' => 'erp_list_export_waybill(',
		'erp_cash.php' => 'erp_list_export_till(',
		'erp_inbox.php' => 'erp_list_export_inbox(',
	);

	foreach ($screens as $file => $call) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains("/includes/erp/list_export.php'", $source, $file . ' loads the helpers');
		pg_assert_contains($call, $source, $file . ' gives its row the export values');
	}

	$sync = (string) file_get_contents(PG_FUNCTIONS_DIR . '/erp_account_sync.php');
	pg_assert_false((bool) preg_match("/'kind' => '(money|number|date|datetime)'/", $sync), 'account sync has no typed column');
}

function test_list_view_export_values_erp_stock()
{
	$keys = array('product', 'stock', 'avg_cost', 'last_cost', 'value');
	$row = array('inventory' => '1', 'inventory_quantity' => '12', 'avg_cost' => '2550', 'last_cost' => '2600');

	$cells = erp_list_export_stock(list_view_export_values_erp_cells($keys), $row, 30600);
	pg_assert_same(array('type' => 'number', 'value' => 12), list_view_export_values_erp_export($cells['stock']), 'stock count');
	pg_assert_same(array('type' => 'money', 'value' => 2550), list_view_export_values_erp_export($cells['avg_cost']), 'average cost');
	pg_assert_same(array('type' => 'money', 'value' => 2600), list_view_export_values_erp_export($cells['last_cost']), 'last purchase, without its date line');
	pg_assert_same(array('type' => 'money', 'value' => 30600), list_view_export_values_erp_export($cells['value']), 'stock value');
	pg_assert_same(null, list_view_export_values_erp_export($cells['product']), 'the product stays text');

	// Stock not tracked: "Stock not tracked" and the dash have no figure behind them.
	$untracked = erp_list_export_stock(list_view_export_values_erp_cells($keys), array('inventory' => '0') + $row, 0);
	pg_assert_same(null, list_view_export_values_erp_export($untracked['stock']), 'untracked stock keeps its word');
	pg_assert_same(null, list_view_export_values_erp_export($untracked['value']), 'untracked value keeps its dash');
	pg_assert_same(array('type' => 'money', 'value' => 2550), list_view_export_values_erp_export($untracked['avg_cost']), 'untracked: the cost is still money');
}

function test_list_view_export_values_erp_stock_minimum()
{
	$cells = erp_list_export_stock_minimum(list_view_export_values_erp_cells(array('product', 'stock', 'min_quantity')), array('inventory_quantity' => '3', 'min_quantity' => '10'));
	pg_assert_same(array('type' => 'number', 'value' => 3), list_view_export_values_erp_export($cells['stock']), 'stock, without the Low badge');
	pg_assert_same(array('type' => 'number', 'value' => 10), list_view_export_values_erp_export($cells['min_quantity']), 'minimum');

	$none = erp_list_export_stock_minimum(list_view_export_values_erp_cells(array('stock', 'min_quantity')), array('inventory_quantity' => '0', 'min_quantity' => '0'));
	pg_assert_same(array('type' => 'number', 'value' => 0), list_view_export_values_erp_export($none['stock']), 'no stock is 0');
	pg_assert_same(null, list_view_export_values_erp_export($none['min_quantity']), 'no minimum keeps its dash');
}

function test_list_view_export_values_erp_stock_plan()
{
	$keys = array('product', 'stock', 'units_day', 'days_left', 'runout_day', 'order_by_day', 'quantity', 'state');
	$row = array(
		'state' => 'order_now',
		'inventory_quantity' => '40',
		'units_day' => 2.456,
		'days_left' => 16,
		'runout_day' => '2026-12-26',
		'order_by_day' => '2026-12-19',
		'quantity' => '60',
	);

	$cells = erp_list_export_stock_plan(list_view_export_values_erp_cells($keys), $row);
	pg_assert_same(array('type' => 'number', 'value' => 40), list_view_export_values_erp_export($cells['stock']), 'stock');
	pg_assert_same(array('type' => 'number', 'value' => 2.46), list_view_export_values_erp_export($cells['units_day']), 'units a day as shown, two decimals');
	pg_assert_same(array('type' => 'number', 'value' => 16), list_view_export_values_erp_export($cells['days_left']), 'days left');
	pg_assert_same(array('type' => 'date', 'value' => '2026-12-26'), list_view_export_values_erp_export($cells['runout_day']), 'runs out');
	pg_assert_same(array('type' => 'date', 'value' => '2026-12-19'), list_view_export_values_erp_export($cells['order_by_day']), 'order by date');
	pg_assert_same(array('type' => 'number', 'value' => 60), list_view_export_values_erp_export($cells['quantity']), 'to order');
	pg_assert_same(null, list_view_export_values_erp_export($cells['state']), 'the state stays text');

	// No history: units a day, days left and the days are dashes.
	$none = erp_list_export_stock_plan(list_view_export_values_erp_cells($keys), array('state' => 'no_history', 'units_day' => 0, 'days_left' => null, 'runout_day' => null, 'order_by_day' => null, 'quantity' => 0) + $row);
	pg_assert_same(null, list_view_export_values_erp_export($none['units_day']), 'no history: units a day keeps its dash');
	pg_assert_same(null, list_view_export_values_erp_export($none['days_left']), 'no days left keeps its dash');
	pg_assert_same(null, list_view_export_values_erp_export($none['runout_day']), 'no run-out day keeps its dash');
	pg_assert_same(null, list_view_export_values_erp_export($none['order_by_day']), 'no order-by day keeps its dash');
	pg_assert_same(array('type' => 'number', 'value' => 0), list_view_export_values_erp_export($none['quantity']), 'nothing to order is 0');
}

function test_list_view_export_values_erp_account_price()
{
	$keys = array('product', 'list_price', 'price', 'discount');
	$cells = erp_list_export_account_price(list_view_export_values_erp_cells($keys), array('list_price' => '15000', 'price' => '12000', 'discount_rate' => '12.5'));
	pg_assert_same(array('type' => 'money', 'value' => 15000), list_view_export_values_erp_export($cells['list_price']), 'list price');
	pg_assert_same(array('type' => 'money', 'value' => 12000), list_view_export_values_erp_export($cells['price']), 'account price');
	pg_assert_same(array('type' => 'number', 'value' => 12.5), list_view_export_values_erp_export($cells['discount']), 'discount percent');

	$none = erp_list_export_account_price(list_view_export_values_erp_cells($keys), array('list_price' => '15000', 'price' => '0', 'discount_rate' => '0.000'));
	pg_assert_same(null, list_view_export_values_erp_export($none['price']), 'no account price keeps its dash');
	pg_assert_same(null, list_view_export_values_erp_export($none['discount']), 'no discount keeps its dash');
}

// The ERP lists printed whole with an amount, count or date column beside
// the five above: each screen hands its row to its helper.
function test_list_view_export_values_erp_more_screens_use_the_helpers()
{
	$screens = array(
		'includes/fn/erp_stock_list.php' => 'erp_list_export_stock(',
		'erp_stock_minimums.php' => 'erp_list_export_stock_minimum(',
		'erp_stock_plan.php' => 'erp_list_export_stock_plan(',
		'erp_account_prices.php' => 'erp_list_export_account_price(',
	);

	foreach ($screens as $file => $call) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains("/includes/erp/list_export.php'", $source, $file . ' loads the helpers');
		pg_assert_contains($call, $source, $file . ' gives its row the export values');
	}
}
