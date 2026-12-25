<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a firm that buys abroad in foreign money and sells at home: what
 * a partly paid foreign invoice still asks for in the home currency, the
 * currency a document starts in, the prices a pick wrote when the currency
 * changes, and whose money an account's note names.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/aging.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/storefront.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/expenses.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/over_allocated.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_form.php');

// 1,072.50 USD booked at 44.2360485 and paid but for 0.07 USD at other rates:
// the seven cents are 3.10 in the home currency, whatever the payments' rates
// did. Before, they read 746.02, and an invoice paid at higher rates read 0.
function test_erp_importer_open_part_keeps_the_booked_rate()
{
	pg_assert_same(310, erp_aging_open_base(7, 107250, 4744316, 1), 'seven cents left');
	pg_assert_same(475612, erp_aging_open_base(10398, 103983, 4756253, 1), 'a tenth left');
	pg_assert_same(4744316, erp_aging_open_base(107250, 107250, 4744316, 1), 'nothing paid: the booked total');
	pg_assert_same(4744316, erp_aging_open_base(107251, 107250, 4744316, 1), 'never more than the booked total');
	pg_assert_same(5000, erp_aging_open_base(5000, 12000, 12000, 1), 'a home currency invoice');
	pg_assert_same(0, erp_aging_open_base(0, 12000, 12000, 1), 'nothing open');
	pg_assert_same(0, erp_aging_open_base(10, 0, 0, 1), 'an invoice of 0');
}

// Whole units in a home currency without decimals; a document booked with a
// fraction before keeps hundredths.
function test_erp_importer_open_part_in_a_currency_without_decimals()
{
	pg_assert_same(1944700, erp_aging_open_base(10398, 103983, 19447800, 100), 'whole yen');
	pg_assert_same(1300, erp_aging_open_base(7, 107250, 19694200, 100));
	pg_assert_same(1944749, erp_aging_open_base(10398, 103983, 19448050, 100), 'booked with a fraction');
}

function test_erp_importer_overdue_total_reads_the_same_rule()
{
	$sql = pg_erp_overdue_amount_sql('2026-12-15');

	pg_assert_contains('i.grand_total_base * ', $sql);
	pg_assert_contains("SUM(s.amount), 0) FROM erp_settlements s WHERE s.invoice_id = i.id AND s.doc_date <= '2026-12-15'", $sql, 'what is open in its own currency');
	pg_assert_same(false, strpos($sql, 's.amount_base'), 'not the home figures of the payments');
}

// The balance of an account is the ledger's: an invoice of a paid order leaves
// it by what the ledger still holds of it, not by the figure Aging shows.
function test_erp_importer_paid_order_leaves_the_balance_by_the_ledger()
{
	$position = array('base' => -1500, 'fc' => 1000, 'other' => 0, 'currency' => 'EUR');
	$paid = array(array('currency' => 'EUR', 'exchange_rate' => 30, 'open' => 1000, 'open_base' => 30000, 'open_ledger' => -1500));

	pg_assert_same(array('base' => 0, 'fc' => 0, 'other' => 0, 'currency' => 'EUR'), erp_storefront_paid_orders_off($position, $paid, array()));
}

// A document of an account kept in dollars starts in dollars, while the ERP
// offers them; a currency it does not offer, or none, starts in the home one.
function test_erp_importer_document_starts_in_the_accounts_currency()
{
	$offered = array('TRY', 'USD', 'JPY');

	pg_assert_same('USD', erp_fx_start_currency('USD', $offered, 'TRY'));
	pg_assert_same('JPY', erp_fx_start_currency(' jpy ', $offered, 'TRY'));
	pg_assert_same('TRY', erp_fx_start_currency('CHF', $offered, 'TRY'), 'taken off the ERP\'s list');
	pg_assert_same('TRY', erp_fx_start_currency('', $offered, 'TRY'), 'an account with no currency stored');
	pg_assert_same('EUR', erp_fx_start_currency('USD', array(), 'EUR'), 'foreign currencies switched off');

	foreach (array('add_erp_purchase_order.php', 'add_erp_manual_invoice.php', 'add_erp_quote.php', 'add_erp_receipt.php') as $screen) {
		pg_assert_contains('erp_fx_account_currency(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $screen), $screen);
	}
}

// A filled line's price is a cost in the home currency: an order in another
// one leaves the box empty, not 0.00.
function test_erp_importer_filled_line_leaves_a_foreign_price_to_be_typed()
{
	$row = array('product_id' => 7, 'product_name' => 'Lamp', 'quantity' => 1, 'unit_price' => '', 'picked' => array('id' => 7, 'sku' => 'L'));

	pg_assert_same('', erp_invoice_form_line($row, true)['unit_price']);
	pg_assert_same('599.58', erp_invoice_form_line(array('unit_price' => 59958) + $row, true)['unit_price']);
	pg_assert_same('0.00', erp_invoice_form_line(array('unit_price' => 0) + $row, true)['unit_price']);
	pg_assert_same(array('id' => 7, 'sku' => 'L'), erp_invoice_form_line($row, true)['picked']);
	pg_assert_same(null, erp_invoice_form_line($row, false)['picked'] ?? null, 'never taken from a request');
}

/**
 * Runs an expression against functions of the invoice editor's script.
 *
 * @param string[] $names
 * @param string   $body  JavaScript that leaves its answer in `out`
 * @return array|null  null where Node is not at hand
 */
function erp_importer_editor_run($names, $body)
{
	@exec('node --version 2>&1', $version, $code);

	if ($code !== 0) {
		return null;
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/erp_invoice_editor.js');
	$script = '';

	foreach ($names as $name) {
		$found = preg_match('/^    function ' . $name . '\(.*?^    }$/ms', $source, $match);
		pg_assert_same(1, $found, $name . '() is in the editor script');
		$script .= $match[0] . "\n";
	}

	$file = tempnam(sys_get_temp_dir(), 'pgimp');
	file_put_contents($file, $script . $body . "\nconsole.log(JSON.stringify(out));");
	$lines = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	return json_decode(implode("\n", $lines), true);
}

// 599.58 liras, the last cost a pick wrote, must not become 599.58 dollars.
function test_erp_importer_picked_price_leaves_with_its_currency()
{
	$result = erp_importer_editor_run(array('pickedPriceStands', 'repriceForCurrency'), '
		function line(price, picked, id, product) {
			return { price: { value: price }, dataset: { erpPickPrice: picked }, erpProduct: product,
				querySelector: function () { return { value: String(id) }; } };
		}
		var lamp = { id: 7 };
		var all = [line("599.58", "599.58", 7, lamp), line("12.35", "599.58", 7, lamp), line("599.58", "599.58", 8, lamp), line("15", undefined, 0, undefined)];
		var asked = [];
		function rows() { return all; }
		function field(row) { return row.price; }
		function updateHint() {}
		function applyPricing(row, product, parts) { asked.push(parts); row.price.value = ""; }
		repriceForCurrency();
		var out = { prices: all.map(function (row) { return row.price.value; }), asked: asked };');

	if ($result === null) {
		return;
	}

	pg_assert_same(array('', '12.35', '599.58', '15'), $result['prices'], 'only the price a pick wrote and nobody edited');
	pg_assert_same(array(array('price' => true, 'discount' => false, 'priceOnly' => true)), $result['asked'], 'the discount and the campaign stay');
}

// An opening debt the firm owes a supplier is no money the supplier left on
// the account, nor a customer's opening debt money of the firm's.
function test_erp_importer_opening_debt_is_nobodys_deposit()
{
	pg_assert_same(0, erp_over_allocated_account_held('supplier', true, 121048, 0), 'owed to a supplier from before');
	pg_assert_same(0, erp_over_allocated_account_held('customer', false, 50000, 0), 'owed by a customer from before');
	pg_assert_same(2000, erp_over_allocated_account_held('supplier', true, 121048, 2000), 'money the supplier sent back is named');
	pg_assert_same(836573, erp_over_allocated_account_held('supplier', false, 836573, 0), 'an advance to a supplier');
	pg_assert_same(5000, erp_over_allocated_account_held('customer', true, 5000, 0), 'an opening credit of a customer');
	pg_assert_same(5000, erp_over_allocated_account_held('both', true, 5000, 0), 'an account that is both');
}

// The refusal of a tax that does not fit names it in the expense's currency:
// 3.00 dollars, not 3.00 liras. Another currency's sign is read from the
// store's list, so only the call is looked at for it.
function test_erp_importer_expense_tax_refusal_in_the_expenses_currency()
{
	pg_assert_contains(erp_money_out(1255, false), erp_expense_figures(7533, true, 20, 5000)['error'], 'the home currency when none is named');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/expenses.php');

	pg_assert_true(preg_match('/erp_expense_figures\(\s*\(int\).*?pg_currency_minor_step\(\$currency\),\s*\$currency\s*[,)]/s', $source) === 1, 'the save names the expense\'s currency');
}
