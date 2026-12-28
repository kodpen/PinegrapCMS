<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for money paid on the customer's behalf in the reports: a marked line
 * is no sale, a marked purchase line or expense no cost, and both stand in
 * one row under the sales (includes/erp/profit_on_behalf.php). Every figure
 * is worked out by hand; helpers/erp_gift_card_profit_run.php runs the shops.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_profit_view.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/profit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/api.php');

const ERP_ON_BEHALF_TEST_FEE = 1;
const ERP_ON_BEHALF_TEST_DUTY = 2;

// The reports of a firm that sells its work (1) and passes a duty on (2);
// null where the run is not possible.
function erp_on_behalf_test_firm($tables)
{
	if (!function_exists('exec') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	$firm = $tables + array(
		'base' => 'TRY',
		'marked' => true,
		'products' => array(
			array('id' => ERP_ON_BEHALF_TEST_FEE, 'name' => 'fee', 'short_description' => 'Fee', 'tax_rate' => 20, 'inventory' => 0, 'shippable' => 0, 'on_behalf' => 0),
			array('id' => ERP_ON_BEHALF_TEST_DUTY, 'name' => 'duty', 'short_description' => 'Duty', 'tax_rate' => 0, 'inventory' => 0, 'shippable' => 0, 'on_behalf' => 1),
		),
		'erp_expense_categories' => array(array('id' => 1, 'name' => 'Rent'), array('id' => 2, 'name' => 'Court fees')),
		'erp_accounts' => array(array('id' => 1, 'title' => 'Client')),
	);

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/erp_gift_card_profit_run.php') . ' ' . escapeshellarg(json_encode($firm)) . ' 2>&1', $lines);
	$figures = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($figures), 'the run answers: ' . mb_substr(implode(' ', $lines), 0, 600));

	return is_array($figures) ? $figures : null;
}

function erp_on_behalf_test_document($id, $total, $changes = array())
{
	return $changes + array('id' => $id, 'issue_date' => '2026-03-1' . $id, 'currency' => 'TRY', 'exchange_rate' => 1, 'grand_total' => $total,
		'grand_total_base' => (int) round($total * ($changes['exchange_rate'] ?? 1)), 'account_id' => 1, 'account_title' => 'Client');
}

// A line of the firm's work, with 20 % tax.
function erp_on_behalf_test_fee($id, $invoice_id, $net, $tax, $changes = array())
{
	return $changes + array('id' => $id, 'invoice_id' => $invoice_id, 'line_no' => $id, 'product_id' => ERP_ON_BEHALF_TEST_FEE, 'line_total' => $net, 'tax_rate' => 20, 'tax_total' => $tax);
}

// A line passed on, without tax unless told.
function erp_on_behalf_test_duty($id, $invoice_id, $net, $changes = array())
{
	return $changes + array('id' => $id, 'invoice_id' => $invoice_id, 'line_no' => $id, 'product_id' => ERP_ON_BEHALF_TEST_DUTY, 'line_total' => $net, 'on_behalf' => 1);
}

function erp_on_behalf_test_expense($id, $net, $tax, $changes = array())
{
	return $changes + array('id' => $id, 'expense_date' => '2026-03-05', 'net_base' => $net, 'tax_base' => $tax, 'total_base' => $net + $tax, 'tax_rate' => ($tax > 0) ? 20 : 0);
}

function erp_on_behalf_test_set($count, $invoiced, $paid, $left)
{
	return array('count' => $count, 'invoiced' => $invoiced, 'paid' => $paid, 'left' => $left);
}

function erp_on_behalf_test_totals($revenue, $purchases, $expenses, $net)
{
	return array('revenue' => $revenue, 'cogs' => 0, 'purchase_costs' => $purchases, 'expenses' => $expenses, 'net' => $net);
}

// A fee of 5,000.00 with 1,000.00 tax and a court fee of 1,200.00 on one
// invoice; the court was paid 1,200.00, the rent is 800.00 and 160.00 tax.
// Sales 5,000, not 6,200; costs 800, not 2,000; profit 4,200.
function test_erp_on_behalf_reports_a_month()
{
	$run = erp_on_behalf_test_firm(array(
		'erp_invoices' => array(erp_on_behalf_test_document(1, 720000)),
		'erp_invoice_items' => array(erp_on_behalf_test_fee(1, 1, 500000, 100000), erp_on_behalf_test_duty(2, 1, 120000)),
		'erp_expenses' => array(
			erp_on_behalf_test_expense(1, 80000, 16000),
			erp_on_behalf_test_expense(2, 120000, 0, array('category_id' => 2, 'on_behalf' => 1)),
		),
	));

	if ($run === null) {
		return;
	}

	$figures = $run['marked'];
	pg_assert_same(erp_on_behalf_test_totals(500000, 0, 80000, 420000), $figures['totals']);
	pg_assert_same(erp_on_behalf_test_set(2, 120000, 120000, 0), $figures['set']);
	pg_assert_same(array('Rent' => 80000), $figures['expenses'], 'a category of nothing else has no row');
	pg_assert_same(array(array('sales', 20, 500000, 100000), array('expense', 20, 80000, 16000)), $figures['vat']['rates'], 'no sales at 0 %');
	pg_assert_same(array(array('sales', 0, 120000, 0), array('expense', 0, 120000, 0)), $figures['vat']['on_behalf']);
	pg_assert_same(84000, $figures['vat']['totals']['difference']);
}

// A port bill of 300.00 and 60.00 tax, by a purchase, and a notary's 100.00
// and 20.00 tax, by an expense: paid on is 480.00, and none of the 80.00 tax
// is deducted or counted as a cost. Nothing is invoiced yet: paid ahead.
function test_erp_on_behalf_reports_paid_on_with_its_tax()
{
	$run = erp_on_behalf_test_firm(array(
		'erp_invoices' => array(erp_on_behalf_test_document(1, 60000, array('direction' => 'purchase'))),
		'erp_invoice_items' => array(
			erp_on_behalf_test_duty(1, 1, 30000, array('product_id' => 0, 'tax_rate' => 20, 'tax_total' => 6000)),
			erp_on_behalf_test_fee(2, 1, 20000, 4000, array('product_id' => 0)),
		),
		'erp_expenses' => array(
			erp_on_behalf_test_expense(1, 10000, 2000, array('category_id' => 2, 'on_behalf' => 1)),
			erp_on_behalf_test_expense(2, 5000, 1000, array('category_id' => 2)),
			erp_on_behalf_test_expense(3, 9999, 0, array('category_id' => 2, 'on_behalf' => 1, 'status' => 'cancelled')),
		),
	));

	if ($run === null) {
		return;
	}

	$figures = $run['marked'];
	pg_assert_same(erp_on_behalf_test_totals(0, 20000, 5000, -25000), $figures['totals']);
	pg_assert_same(erp_on_behalf_test_set(2, 0, 48000, -48000), $figures['set']);
	pg_assert_same(array('Court fees' => 5000), $figures['expenses']);
	pg_assert_same(array(array('purchase', 20, 20000, 4000), array('expense', 20, 5000, 1000)), $figures['vat']['rates']);
	pg_assert_same(array(array('purchase', 20, 30000, 6000), array('expense', 20, 10000, 2000)), $figures['vat']['on_behalf']);
	pg_assert_same(array(6000, 2000), array($figures['vat']['purchase_tax'], $figures['vat']['expense_tax']));
	pg_assert_same(5000, $figures['vat']['totals']['deductible'], '40.00 and 10.00, none of the 80.00');
	pg_assert_same(0, $figures['vat']['totals']['expense_not_deductible'], 'nor is it a tax the firm bears');
}

// The expense list of a month: rent 960.00 with 160.00 tax taken back and a
// notary's 120.00 passed on. 1,080.00 was spent, but it cost the firm 800.00,
// as Profit and loss says; the list tells the 120.00 apart.
function test_erp_on_behalf_reports_the_expense_list_counts_no_cost()
{
	$expense = array('count' => 1, 'net' => 80000, 'tax' => 16000, 'deductible_tax' => 16000, 'total' => 96000, 'cost' => 80000, 'unpaid' => 0);
	$passed = array('count' => 1, 'net' => 10000, 'tax' => 2000, 'deductible_tax' => 0, 'total' => 12000, 'cost' => 12000, 'unpaid' => 0);
	$totals = array(
		'categories' => array(array('category_id' => 1) + $expense, array('category_id' => 2) + $passed),
		'total' => array('count' => 2, 'net' => 90000, 'tax' => 18000, 'deductible_tax' => 16000, 'total' => 108000, 'cost' => 92000, 'unpaid' => 0),
	);

	$figures = erp_profit_on_behalf_expense_list($totals, array('count' => 1, 'paid' => 12000, 'months' => array('2026-03' => 12000), 'categories' => array(2 => $passed)));
	pg_assert_same(80000, $figures['cost']);
	pg_assert_contains(erp_money_out(12000), $figures['note']);

	$figures = erp_profit_on_behalf_expense_list($totals, array('count' => 0, 'paid' => 0, 'months' => array(), 'categories' => array()));
	pg_assert_same(array('cost' => 92000, 'note' => ''), $figures, 'without a marked expense the list is as it was');

	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/erp_expenses.php');
	pg_assert_contains("\$money(\$own['cost'])", $screen, 'the card Cost to the business');
	pg_assert_contains("\$own['note']", $screen, 'the card Spent in the period');
}

// Why an expense's tax is not taken back, the same words in the list's
// workbook and the accountant's.
function test_erp_on_behalf_reports_the_workbook_says_why_no_tax_is_taken_back()
{
	pg_assert_same(lang('Yes'), erp_on_behalf_tax_back_words(array('tax_deductible' => '1', 'on_behalf' => '0')));
	pg_assert_same(lang('No'), erp_on_behalf_tax_back_words(array('tax_deductible' => '0')));
	pg_assert_same(lang('No, paid on the customer\'s behalf'), erp_on_behalf_tax_back_words(array('tax_deductible' => '0', 'on_behalf' => '1')));

	foreach (array('/erp_expenses.php', '/includes/erp/accountant.php') as $file) {
		pg_assert_contains('erp_on_behalf_tax_back_words($expense)', pg_test_read_source(PG_FUNCTIONS_DIR . $file), $file);
	}
}

// 1,200.00 was passed on and 400.00 of it given back, with half of a fee of
// 5,000.00; the authority gave 400.00 of its 1,200.00 back too.
function test_erp_on_behalf_reports_returns()
{
	$run = erp_on_behalf_test_firm(array(
		'erp_invoices' => array(
			erp_on_behalf_test_document(1, 720000),
			erp_on_behalf_test_document(2, 340000, array('doc_type' => 'return', 'parent_invoice_id' => 1)),
			erp_on_behalf_test_document(3, 120000, array('direction' => 'purchase')),
			erp_on_behalf_test_document(4, 40000, array('direction' => 'purchase', 'doc_type' => 'return', 'parent_invoice_id' => 3)),
		),
		'erp_invoice_items' => array(
			erp_on_behalf_test_fee(1, 1, 500000, 100000),
			erp_on_behalf_test_duty(2, 1, 120000),
			erp_on_behalf_test_fee(3, 2, 250000, 50000, array('parent_line_id' => 1)),
			erp_on_behalf_test_duty(4, 2, 40000, array('parent_line_id' => 2)),
			erp_on_behalf_test_duty(5, 3, 120000, array('product_id' => 0)),
			erp_on_behalf_test_duty(6, 4, 40000, array('product_id' => 0, 'parent_line_id' => 5)),
		),
	));

	if ($run === null) {
		return;
	}

	pg_assert_same(erp_on_behalf_test_totals(250000, 0, 0, 250000), $run['marked']['totals']);
	pg_assert_same(erp_on_behalf_test_set(4, 80000, 80000, 0), $run['marked']['set']);
	pg_assert_same(array(array('sales', 20, 500000, 100000), array('sales_return', 20, 250000, 50000)), $run['marked']['vat']['rates']);
	pg_assert_same(50000, $run['marked']['vat']['totals']['calculated']);
}

// At 1.10 a fee of 1,000.00 and 200.00 tax is 1,100.00 and 220.00, a duty of
// 300.00 is 330.00; at 1.20 a purchase of 250.00 and 50.00 tax is 360.00.
function test_erp_on_behalf_reports_foreign_currency()
{
	$run = erp_on_behalf_test_firm(array(
		'erp_invoices' => array(
			erp_on_behalf_test_document(1, 150000, array('currency' => 'XEU', 'exchange_rate' => 1.1)),
			erp_on_behalf_test_document(2, 30000, array('currency' => 'XEU', 'exchange_rate' => 1.2, 'direction' => 'purchase')),
		),
		'erp_invoice_items' => array(
			erp_on_behalf_test_fee(1, 1, 100000, 20000),
			erp_on_behalf_test_duty(2, 1, 30000),
			erp_on_behalf_test_duty(3, 2, 25000, array('product_id' => 0, 'tax_rate' => 20, 'tax_total' => 5000)),
		),
	));

	if ($run === null) {
		return;
	}

	pg_assert_same(erp_on_behalf_test_totals(110000, 0, 0, 110000), $run['marked']['totals']);
	pg_assert_same(erp_on_behalf_test_set(2, 33000, 36000, -3000), $run['marked']['set']);
	pg_assert_same(array(array('sales', 20, 110000, 22000)), $run['marked']['vat']['rates']);
}

// 2 x 10.04 at 1.10 is 22.09, given back twice 11.04: the unit left over
// goes with the money passed on, not into sales or costs. The bought side has
// 2 x 10.04 with 2 x 2.01 tax: 24.10 x 1.10 = 26.51, twice 13.26 back.
function test_erp_on_behalf_reports_foreign_returns_cancel_out()
{
	$foreign = array('currency' => 'XEU', 'exchange_rate' => 1.1);
	$back = $foreign + array('doc_type' => 'return');
	$bought = array('product_id' => 0, 'tax_rate' => 20, 'tax_total' => 201);
	$run = erp_on_behalf_test_firm(array(
		'erp_invoices' => array(
			erp_on_behalf_test_document(1, 2008, $foreign),
			erp_on_behalf_test_document(2, 1004, $back + array('parent_invoice_id' => 1)),
			erp_on_behalf_test_document(3, 1004, $back + array('parent_invoice_id' => 1)),
			erp_on_behalf_test_document(4, 2410, $foreign + array('direction' => 'purchase')),
			erp_on_behalf_test_document(5, 1205, $back + array('direction' => 'purchase', 'parent_invoice_id' => 4)),
			erp_on_behalf_test_document(6, 1205, $back + array('direction' => 'purchase', 'parent_invoice_id' => 4)),
		),
		'erp_invoice_items' => array(
			erp_on_behalf_test_duty(1, 1, 2008, array('quantity' => 2)),
			erp_on_behalf_test_duty(2, 2, 1004, array('parent_line_id' => 1)),
			erp_on_behalf_test_duty(3, 3, 1004, array('parent_line_id' => 1)),
			erp_on_behalf_test_duty(4, 4, 2008, array('quantity' => 2, 'tax_total' => 402) + $bought),
			erp_on_behalf_test_duty(5, 5, 1004, array('parent_line_id' => 4) + $bought),
			erp_on_behalf_test_duty(6, 6, 1004, array('parent_line_id' => 4) + $bought),
		),
	));

	if ($run === null) {
		return;
	}

	pg_assert_same(erp_on_behalf_test_totals(0, 0, 0, 0), $run['marked']['totals']);
	pg_assert_same(erp_on_behalf_test_set(6, 0, 0, 0), $run['marked']['set']);
}

// 10 % off the whole document: a fee of 1,000.00 is 900.00 and 180.00 tax, a
// duty of 500.00 is 450.00.
function test_erp_on_behalf_reports_document_discount()
{
	$run = erp_on_behalf_test_firm(array(
		'erp_invoices' => array(erp_on_behalf_test_document(1, 153000)),
		'erp_invoice_items' => array(
			erp_on_behalf_test_fee(1, 1, 100000, 18000, array('discount_amount' => 10000)),
			erp_on_behalf_test_duty(2, 1, 50000, array('discount_amount' => 5000)),
		),
	));

	if ($run === null) {
		return;
	}

	pg_assert_same(erp_on_behalf_test_totals(90000, 0, 0, 90000), $run['marked']['totals']);
	pg_assert_same(erp_on_behalf_test_set(1, 45000, 0, 45000), $run['marked']['set']);
	pg_assert_same(array(array('sales', 0, 45000, 0)), $run['marked']['vat']['on_behalf']);
}

// Half of the 200.00 tax is withheld by the buyer of a fee of 1,000.00; the
// duty of 400.00 beside it is neither withheld nor lowered. Of a purchase
// passed on, 300.00 and 60.00 tax, half the tax goes to the state in place of
// the supplier: 360.00 was paid all the same.
function test_erp_on_behalf_reports_withholding()
{
	$withheld = array('withholding_code' => '624', 'withholding_rate' => 50);
	$run = erp_on_behalf_test_firm(array(
		'erp_invoices' => array(
			erp_on_behalf_test_document(1, 150000, array('withholding_total' => 10000)),
			erp_on_behalf_test_document(2, 33000, array('withholding_total' => 3000, 'direction' => 'purchase')),
		),
		'erp_invoice_items' => array(
			erp_on_behalf_test_fee(1, 1, 100000, 20000, array('withholding_amount' => 10000) + $withheld),
			erp_on_behalf_test_duty(2, 1, 40000),
			erp_on_behalf_test_duty(3, 2, 30000, array('product_id' => 0, 'tax_rate' => 20, 'tax_total' => 6000, 'withholding_amount' => 3000) + $withheld),
		),
	));

	if ($run === null) {
		return;
	}

	pg_assert_same(erp_on_behalf_test_totals(100000, 0, 0, 100000), $run['marked']['totals']);
	pg_assert_same(erp_on_behalf_test_set(2, 40000, 36000, 4000), $run['marked']['set']);
	pg_assert_same(array(array('sales', 20, 100000, 20000)), $run['marked']['vat']['rates']);
	pg_assert_same(10000, $run['marked']['vat']['withheld']);
}

// A line passed on at no price is in the row's count and changes no figure.
function test_erp_on_behalf_reports_price_zero()
{
	$run = erp_on_behalf_test_firm(array(
		'erp_invoices' => array(erp_on_behalf_test_document(1, 120000), erp_on_behalf_test_document(2, 0)),
		'erp_invoice_items' => array(erp_on_behalf_test_fee(1, 1, 100000, 20000), erp_on_behalf_test_duty(2, 1, 0), erp_on_behalf_test_duty(3, 2, 0)),
		'orders' => array(array('id' => 1, 'order_number' => 101, 'order_date' => strtotime('2026-03-01 12:00:00 UTC'), 'total' => 0)),
		'order_items' => array(array('id' => 11, 'order_id' => 1, 'product_id' => ERP_ON_BEHALF_TEST_DUTY, 'price' => 0)),
	));

	if ($run === null) {
		return;
	}

	pg_assert_same(erp_on_behalf_test_totals(100000, 0, 0, 100000), $run['marked']['totals']);
	pg_assert_same(erp_on_behalf_test_set(3, 0, 0, 0), $run['marked']['set']);
}

// Prices with the tax inside: work of 120.00 holds 20.00 tax, a duty of 50.00
// none. The order is a sale of 100.00, in every report.
function test_erp_on_behalf_reports_order_with_tax_inside()
{
	$run = erp_on_behalf_test_firm(array(
		'orders' => array(array('id' => 1, 'order_number' => 101, 'order_date' => strtotime('2026-03-01 12:00:00 UTC'), 'subtotal' => 17000, 'tax' => 2000, 'total' => 17000, 'prices_include_tax' => 1)),
		'order_items' => array(
			array('id' => 11, 'order_id' => 1, 'product_id' => ERP_ON_BEHALF_TEST_FEE, 'price' => 12000, 'tax_total' => 2000, 'tax_rate' => 20),
			array('id' => 12, 'order_id' => 1, 'product_id' => ERP_ON_BEHALF_TEST_DUTY, 'price' => 5000),
		),
	));

	if ($run === null) {
		return;
	}

	pg_assert_same(10000, $run['marked']['totals']['revenue']);
	pg_assert_same(erp_on_behalf_test_set(1, 5000, 0, 5000), $run['marked']['set']);
	pg_assert_same(10000, $run['order'][1][0], "the order's own profit");
	pg_assert_same(array(1 => 10000), array_map('current', $run['profitability']));
	pg_assert_same(array('count' => 1, 'invoiced' => 5000), $run['marked']['profitability']);
}

// The same product was sold with tax on one order and without on another: the
// order that charged tax on it sold it.
function test_erp_on_behalf_reports_order_that_charged_tax()
{
	$order = array('order_date' => strtotime('2026-03-01 12:00:00 UTC'));
	$run = erp_on_behalf_test_firm(array(
		'orders' => array(array('id' => 1, 'order_number' => 101, 'subtotal' => 5000, 'tax' => 1000, 'total' => 6000) + $order, array('id' => 2, 'order_number' => 102, 'subtotal' => 5000, 'total' => 5000) + $order),
		'order_items' => array(
			array('id' => 11, 'order_id' => 1, 'product_id' => ERP_ON_BEHALF_TEST_DUTY, 'price' => 5000, 'tax_total' => 1000, 'tax_rate' => 20),
			array('id' => 12, 'order_id' => 2, 'product_id' => ERP_ON_BEHALF_TEST_DUTY, 'price' => 5000),
		),
	));

	if ($run === null) {
		return;
	}

	pg_assert_same(5000, $run['marked']['totals']['revenue']);
	pg_assert_same(erp_on_behalf_test_set(1, 5000, 0, 5000), $run['marked']['set']);
	pg_assert_same(array(5000, 0), array($run['order'][1][0], $run['order'][2][0]));
}

// Both orders are invoiced. The product is marked today; the first invoice
// was made before, and its line stays a sale.
function test_erp_on_behalf_reports_invoiced_order_keeps_its_mark()
{
	$order = array('order_date' => strtotime('2026-03-01 12:00:00 UTC'), 'subtotal' => 15000, 'tax' => 2000, 'total' => 17000);
	$items = array();

	foreach (array(1, 2) as $id) {
		$items[] = array('id' => $id * 10 + 1, 'order_id' => $id, 'product_id' => ERP_ON_BEHALF_TEST_FEE, 'price' => 10000, 'tax_total' => 2000, 'tax_rate' => 20);
		$items[] = array('id' => $id * 10 + 2, 'order_id' => $id, 'product_id' => ERP_ON_BEHALF_TEST_DUTY, 'price' => 5000);
	}

	$run = erp_on_behalf_test_firm(array(
		'orders' => array(array('id' => 1, 'order_number' => 101, 'erp_invoice_id' => 1) + $order, array('id' => 2, 'order_number' => 102, 'erp_invoice_id' => 2) + $order),
		'order_items' => $items,
		'erp_invoices' => array(erp_on_behalf_test_document(1, 17000, array('order_id' => 1)), erp_on_behalf_test_document(2, 17000, array('order_id' => 2))),
		'erp_invoice_items' => array(
			erp_on_behalf_test_fee(1, 1, 10000, 2000), erp_on_behalf_test_duty(2, 1, 5000, array('on_behalf' => 0)),
			erp_on_behalf_test_fee(3, 2, 10000, 2000), erp_on_behalf_test_duty(4, 2, 5000),
		),
	));

	if ($run === null) {
		return;
	}

	pg_assert_same(array(15000, 10000), array($run['order'][1][0], $run['order'][2][0]));
	pg_assert_same(25000, $run['marked']['totals']['revenue']);
	pg_assert_same(erp_on_behalf_test_set(1, 5000, 0, 5000), $run['marked']['set']);
	pg_assert_same(array('count' => 1, 'invoiced' => 5000), $run['marked']['profitability']);
}

// An order of 100.00 work, 20.00 tax and a duty of 50.00 with $refunded given back.
function erp_on_behalf_test_refund($refunded, $tables = array())
{
	return erp_on_behalf_test_firm($tables + array(
		'orders' => array(array('id' => 1, 'order_number' => 101, 'order_date' => strtotime('2026-03-01 12:00:00 UTC'), 'subtotal' => 15000, 'tax' => 2000, 'total' => 17000, 'refunded_amount' => $refunded)),
		'order_items' => array(
			array('id' => 11, 'order_id' => 1, 'product_id' => ERP_ON_BEHALF_TEST_FEE, 'price' => 10000, 'tax_total' => 2000, 'tax_rate' => 20),
			array('id' => 12, 'order_id' => 1, 'product_id' => ERP_ON_BEHALF_TEST_DUTY, 'price' => 5000),
		),
	));
}

function test_erp_on_behalf_reports_order_refunds()
{
	// The duty alone came back: the sale stays whole.
	$run = erp_on_behalf_test_refund(5000, array(
		'order_returns' => array(array('id' => 7, 'order_id' => 1, 'received_at' => strtotime('2026-03-02 12:00:00 UTC'))),
		'order_return_items' => array(array('id' => 1, 'return_id' => 7, 'order_item_id' => 12, 'quantity' => 1)),
		'order_refunds' => array(array('id' => 1, 'order_id' => 1, 'amount_cents' => 5000, 'refund_type' => 'return', 'notes' => 'Return request #7')),
	));

	if ($run === null) {
		return;
	}

	pg_assert_same(10000, $run['marked']['totals']['revenue']);
	pg_assert_same(erp_on_behalf_test_set(1, 0, 0, 0), $run['marked']['set']);
	pg_assert_same(10000, $run['order'][1][2], 'the order made what the work made');
	pg_assert_same(0, $run['marked']['profitability']['invoiced']);

	// 12.00 of the work came back, 10.00 without its tax: the duty stays whole.
	$run = erp_on_behalf_test_refund(1200, array(
		'order_returns' => array(array('id' => 7, 'order_id' => 1, 'received_at' => strtotime('2026-03-02 12:00:00 UTC'))),
		'order_return_items' => array(array('id' => 1, 'return_id' => 7, 'order_item_id' => 11, 'quantity' => 1)),
		'order_refunds' => array(array('id' => 1, 'order_id' => 1, 'amount_cents' => 1200, 'refund_type' => 'return', 'notes' => 'Return request #7')),
	));
	pg_assert_same(9000, $run['marked']['totals']['revenue']);
	pg_assert_same(erp_on_behalf_test_set(1, 5000, 0, 5000), $run['marked']['set']);
	pg_assert_same(9000, $run['order'][1][2]);

	// Half of everything, and no line named: half of the work and of the duty.
	$run = erp_on_behalf_test_refund(8500);
	pg_assert_same(5000, $run['marked']['totals']['revenue']);
	pg_assert_same(erp_on_behalf_test_set(1, 2500, 0, 2500), $run['marked']['set']);
	pg_assert_same(5000, $run['order'][1][2]);

	// Everything went back: nothing is sold and nothing is left to pay on.
	$run = erp_on_behalf_test_refund(17000);
	pg_assert_same(0, $run['marked']['totals']['revenue']);
	pg_assert_same(erp_on_behalf_test_set(1, 0, 0, 0), $run['marked']['set']);
	pg_assert_same(0, $run['order'][1][2], 'and the order made nothing');
}

function test_erp_on_behalf_reports_left_never_has_a_minus()
{
	$left = function ($invoiced, $paid) {
		return erp_profit_on_behalf_left(erp_profit_on_behalf_finish(array('count' => 1, 'invoiced' => $invoiced, 'paid' => $paid)));
	};

	pg_assert_same(array('label' => 'Still to pay on', 'amount' => 3000), $left(5000, 2000));
	pg_assert_same(array('label' => 'Paid ahead', 'amount' => 3000), $left(2000, 5000));
	pg_assert_same(array('label' => 'Still to pay on', 'amount' => 0), $left(5000, 5000));
}

// The basis of an order's kept profit changes with its marked lines and stays
// as it was without any: no order is worked out again for nothing.
function test_erp_on_behalf_reports_basis_of_an_order()
{
	$order = array('status' => 'complete', 'total' => '17000', 'refunded_amount' => '0');
	$before = erp_order_profit_basis($order);

	pg_assert_same($before, erp_order_profit_basis($order + array('on_behalf_items' => array())));
	pg_assert_true($before !== erp_order_profit_basis($order + array('on_behalf_items' => array(12))));
}

// A duty of 50.00 was sold on an order. The same month 300.00 and 60.00 tax
// was paid for somebody else: nothing ties it to this order, so its card and
// Profitability stay as they were, and only Profit and loss is paid ahead.
function test_erp_on_behalf_reports_card_knows_no_purchase_of_another()
{
	$order = array(
		'card' => 1,
		'orders' => array(array('id' => 1, 'order_number' => 101, 'order_date' => strtotime('2026-03-01 12:00:00 UTC'), 'subtotal' => 15000, 'tax' => 2000, 'total' => 17000)),
		'order_items' => array(
			array('id' => 11, 'order_id' => 1, 'product_id' => ERP_ON_BEHALF_TEST_FEE, 'price' => 10000, 'tax_total' => 2000, 'tax_rate' => 20),
			array('id' => 12, 'order_id' => 1, 'product_id' => ERP_ON_BEHALF_TEST_DUTY, 'price' => 5000),
		),
		'erp_product_costs' => array(array('product_id' => ERP_ON_BEHALF_TEST_FEE, 'avg_cost' => 4000, 'last_cost' => 4000)),
	);
	$alone = erp_on_behalf_test_firm($order);

	if ($alone === null) {
		return;
	}

	$beside = erp_on_behalf_test_firm($order + array(
		'erp_invoices' => array(erp_on_behalf_test_document(1, 36000, array('direction' => 'purchase'))),
		'erp_invoice_items' => array(erp_on_behalf_test_duty(1, 1, 30000, array('product_id' => 0, 'tax_rate' => 20, 'tax_total' => 6000))),
	));

	pg_assert_true(strpos($alone['card'], "Paid on the customer's behalf") !== false, 'the card has the row: ' . $alone['card']);
	pg_assert_true(strpos($alone['card'], 'Paid ahead') === false, 'and never pays ahead');
	pg_assert_same($alone['card'], $beside['card']);
	pg_assert_same(array('count' => 1, 'invoiced' => 5000), $beside['marked']['profitability']);
	pg_assert_same(erp_on_behalf_test_set(1, 5000, 0, 5000), $alone['marked']['set']);
	pg_assert_same(erp_on_behalf_test_set(2, 5000, 36000, -31000), $beside['marked']['set']);

	// The work was sold at 100.00 and cost 40.00 on the order: the product's
	// own margin says the same 60 %, and the duty has none.
	pg_assert_same(array(10000, 4000, 6000), array_slice($alone['order'][1], 0, 3));
	pg_assert_same(60.0, (float) $alone['margins'][ERP_ON_BEHALF_TEST_FEE]['margin']);
	pg_assert_same(null, $alone['margins'][ERP_ON_BEHALF_TEST_DUTY]);
}

// A year read in one block of months has the documents, with every figure, of
// its twelve months read alone: a foreign invoice given back over two months,
// a cancelled return, a purchase and an expense among them.
function test_erp_on_behalf_reports_a_year_is_its_months()
{
	$foreign = array('currency' => 'EUR', 'exchange_rate' => 41.237);
	$back = $foreign + array('doc_type' => 'return', 'parent_invoice_id' => 1);
	$run = erp_on_behalf_test_firm(array(
		'erp_invoices' => array(
			erp_on_behalf_test_document(1, 12396, $foreign + array('issue_date' => '2026-01-31')),
			erp_on_behalf_test_document(2, 60000, array('issue_date' => '2026-02-01', 'direction' => 'purchase')),
			erp_on_behalf_test_document(3, 4132, $back + array('issue_date' => '2026-02-28')),
			erp_on_behalf_test_document(4, 8264, $back + array('issue_date' => '2026-05-01', 'status' => 'cancelled')),
			erp_on_behalf_test_document(5, 8264, $back + array('issue_date' => '2026-07-15')),
			erp_on_behalf_test_document(6, 24000, array('issue_date' => '2026-12-31', 'status' => 'cancelled')),
			erp_on_behalf_test_document(7, 24000, array('issue_date' => '2026-12-31', 'status' => 'draft')),
			erp_on_behalf_test_document(8, 24000, array('issue_date' => '2026-12-31', 'status' => 'paid')),
		),
		'erp_invoice_items' => array(
			erp_on_behalf_test_fee(1, 1, 10330, 2066), erp_on_behalf_test_fee(2, 2, 50000, 10000, array('product_id' => 0)),
			erp_on_behalf_test_fee(3, 3, 3443, 689, array('parent_line_id' => 1)), erp_on_behalf_test_fee(4, 4, 6887, 1377, array('parent_line_id' => 1)),
			erp_on_behalf_test_fee(5, 5, 6887, 1377, array('parent_line_id' => 1)), erp_on_behalf_test_fee(6, 6, 20000, 4000),
			erp_on_behalf_test_fee(7, 7, 20000, 4000), erp_on_behalf_test_fee(8, 8, 20000, 4000),
		),
		'erp_expenses' => array(erp_on_behalf_test_expense(1, 80000, 16000)),
	));

	if ($run === null) {
		return;
	}

	pg_assert_true(count($run['vat_year']) >= 5, 'the year has its documents: ' . count($run['vat_year']));

	$sorted = function ($documents) {
		$texts = array_map('json_encode', $documents);
		sort($texts);
		return $texts;
	};
	pg_assert_same($sorted($run['vat_by_month']), $sorted($run['vat_year']));
}

// The answer for an order without a mark: what it was, and the new field at 0.
function test_erp_on_behalf_reports_order_profit_api()
{
	$profit = array('channel' => 'web', 'state' => 'final', 'stale' => 0, 'revenue' => 10000, 'cost_product' => 4000, 'cost_payment' => 0,
		'cost_marketplace' => 0, 'cost_shipping' => 0, 'cost_other' => 0, 'net' => 6000, 'margin' => 60, 'computed_at' => 0);
	$plain = erp_api_order_profit_present(1, $profit, array());
	$marked = erp_api_order_profit_present(1, $profit + array('on_behalf_invoiced' => 5000), array());

	pg_assert_same(0, $plain['on_behalf_invoiced']);
	pg_assert_same(5000, $marked['on_behalf_invoiced']);
	unset($plain['on_behalf_invoiced'], $marked['on_behalf_invoiced']);
	pg_assert_same($plain, $marked, 'no other field moves');
	pg_assert_same(array(10000, 4000, 6000), array($plain['revenue'], $plain['cost_product'], $plain['net']));
	pg_assert_same(null, erp_api_order_profit_present(1, false, array())['on_behalf_invoiced'], 'not worked out yet');
}
