<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the tax of money paid on the customer's behalf: none on a sales
 * line, the supplier's own on a purchase line, never in the input tax, and a
 * marked product set to no tax by every way of writing it.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/withholding.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/on_behalf.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_manual.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/accountant.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/vat_report.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_on_behalf.php');

function erp_on_behalf_tax_line($net, $rate, $marked, $change = array())
{
	$tax = (int) round($net * $rate / 100);
	$tax2 = (int) ($change['tax2_amount'] ?? 0);

	return $change + array('line_total' => $net, 'discount_amount' => 0, 'tax_rate' => $rate, 'tax_total' => $tax + $tax2,
		'tax2_rate' => 0, 'tax2_amount' => 0, 'withholding_code' => '', 'withholding_rate' => 0, 'withholding_amount' => 0, 'on_behalf' => $marked ? 1 : 0);
}

function erp_on_behalf_tax_document($id, $direction, $currency = 'TRY', $rate = 1)
{
	return array('id' => $id, 'direction' => $direction, 'currency' => $currency, 'exchange_rate' => $rate, 'grand_total' => 0, 'grand_total_base' => 0, 'withholding_total' => 0);
}

// The paper has to equal the supplier's, so its tax stays as typed.
function test_erp_on_behalf_purchase_line_keeps_the_suppliers_tax()
{
	$line = array('product_id' => 0, 'description' => 'Port fee', 'quantity' => 1, 'unit_code' => 'C62', 'unit_price' => 10000,
		'offer_id' => 0, 'offer_discount_rate' => 0, 'discount_rate' => 0, 'tax_rate' => 20, 'withholding_code' => '', 'withholding_rate' => 0, 'on_behalf' => 1);

	pg_assert_same($line, erp_on_behalf_line($line, 'purchase'));
	pg_assert_same(0, erp_on_behalf_line($line)['tax_rate']);

	$purchase = erp_manual_lines_build(array($line), 1, 'purchase');
	pg_assert_same(array(1, 2000), array((int) $purchase['lines'][0]['on_behalf'], (int) $purchase['lines'][0]['tax_total']));
	pg_assert_same(12000, (int) $purchase['totals']['grand_total']);

	$sales = erp_manual_lines_build(array($line), 1, 'sales');
	pg_assert_same(10000, (int) $sales['totals']['grand_total']);
}

// A writer that can hold a purchase says which side it is on.
function test_erp_on_behalf_every_builder_of_a_purchase_names_the_side()
{
	foreach (array(
		'includes/erp/invoice_manual.php' => 2,
		'includes/erp/api_documents.php' => 2,
		'includes/erp/purchase_orders.php' => 1,
		'includes/erp/edoc/inbox.php' => 1,
	) as $file => $count) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same($count, preg_match_all('/= erp_manual_lines_build\(.*(\[\'direction\'\]|\'purchase\')\);/', $source), $file);
		pg_assert_same($count, preg_match_all('/= erp_manual_lines_build\(/', $source), $file . ' has no other call');
	}
}

function test_erp_on_behalf_purchase_tax_is_no_input_tax()
{
	$lines = array(erp_on_behalf_tax_line(10000, 20, false), erp_on_behalf_tax_line(5000, 20, true, array('tax2_rate' => 5, 'tax2_amount' => 250)));

	$bucket = erp_vat_bucket();
	$left_out = erp_vat_add_document($bucket, 'purchase', erp_on_behalf_tax_document(1, 'purchase'), $lines);

	pg_assert_same(array('vat' => 1000, 'tax2' => 250), $left_out);
	pg_assert_same(array('purchase|vat|20.000'), array_keys($bucket['vat']));
	pg_assert_same(array(10000, 2000), array($bucket['vat']['purchase|vat|20.000']['net'], $bucket['vat']['purchase|vat|20.000']['tax_amount']));
	pg_assert_same(1250, array_sum(array_column($bucket['on_behalf'], 'tax_amount')));

	// A sales line, and a line without the mark's column, are read as before.
	$bucket = erp_vat_bucket();
	$plain = erp_on_behalf_tax_line(10000, 20, false);
	unset($plain['on_behalf']);
	pg_assert_same(array('vat' => 0, 'tax2' => 0), erp_vat_add_document($bucket, 'purchase', erp_on_behalf_tax_document(2, 'purchase'), array($plain)));
	pg_assert_same(2000, $bucket['vat']['purchase|vat|20.000']['tax_amount']);
	pg_assert_same(array(), $bucket['on_behalf']);
}

// The store declares what it withheld from the supplier whoever the line is for.
function test_erp_on_behalf_purchase_withholding_stays_declared()
{
	$bucket = erp_vat_bucket();
	erp_vat_add_document($bucket, 'purchase', erp_on_behalf_tax_document(1, 'purchase'), array(
		erp_on_behalf_tax_line(10000, 20, true, array('withholding_code' => '615', 'withholding_rate' => 50, 'withholding_amount' => 1000))));

	pg_assert_same(array(), $bucket['vat']);
	pg_assert_same(1000, array_sum(array_column($bucket['withholding'], 'amount')));
}

// A foreign purchase given back in pieces: what the pieces' rounding leaves
// goes where the marked line itself went.
function test_erp_on_behalf_return_rest_of_a_marked_line_is_no_input_tax()
{
	$rate = '1.1';
	$document = function ($id) use ($rate) {
		return erp_on_behalf_tax_document($id, 'purchase', 'XEU', $rate);
	};
	$piece = erp_on_behalf_tax_line(333, 20, true);
	$lines = array(
		1 => array(erp_on_behalf_tax_line(999, 0, true, array('tax_rate' => 20, 'tax_total' => 3 * $piece['tax_total']))),
		2 => array($piece), 3 => array($piece), 4 => array($piece),
	);

	$rest = erp_vat_return_rest($document(1), array($document(2), $document(3), $document(4)), $lines);
	pg_assert_same(4, $rest['id']);
	pg_assert_same(array(), $rest['vat']);
	pg_assert_true(!empty($rest['on_behalf']), 'the rest of the marked line');

	$bucket = erp_vat_bucket();
	$whole = erp_vat_add_document($bucket, 'purchase', $document(1), $lines[1]);
	$back = 0;
	foreach (array(2, 3, 4) as $id) {
		$return = $document($id) + (($id === 4) ? array('return_rest' => $rest) : array());
		$back += erp_vat_add_document($bucket, 'purchase_return', $return, $lines[$id])['vat'];
	}
	pg_assert_same($whole['vat'], $back, 'the returns give the whole tax back');
	pg_assert_same(array(), $bucket['vat']);
}

function test_erp_on_behalf_vat_readers_ask_for_the_mark()
{
	$accountant = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/accountant.php');
	$report = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/vat_report.php');

	pg_assert_contains("0 AS on_behalf", $accountant);
	pg_assert_contains("\$summary['purchase_return']['vat'] - \$paid_on_vat;", $accountant);
	pg_assert_contains("\$figures['vat_base'] -= \$paid_on['vat'];", $report);
	pg_assert_contains("id, direction, parent_invoice_id", $report);
}

// Paid for the customer, so its tax is never taken back, whatever was sent.
function test_erp_on_behalf_expense_is_never_deductible()
{
	pg_assert_same(array('tax_deductible' => 0, 'on_behalf' => 1), erp_on_behalf_expense_columns(array('tax_deductible' => 1), 1));
	pg_assert_same(array('tax_deductible' => 1, 'on_behalf' => 0), erp_on_behalf_expense_columns(array('tax_deductible' => 1), 0));
	pg_assert_same(array('tax_deductible' => 0, 'on_behalf' => 0), erp_on_behalf_expense_columns(array('tax_deductible' => 0), 0));
	pg_assert_contains('erp_on_behalf_expense_columns(', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/expenses.php'));
}

function test_product_on_behalf_untax_statement()
{
	$sql = pg_products_on_behalf_untax_sql(array(5, '7', 0, 5), true);

	pg_assert_contains("taxable = '0'", $sql);
	pg_assert_contains('tax_rate = NULL', $sql);
	pg_assert_contains("tax_class = 'standard'", $sql);
	pg_assert_contains('id IN (5,7)', $sql);
	pg_assert_contains("on_behalf = '1'", $sql);
	pg_assert_same(false, strpos(pg_products_on_behalf_untax_sql(array(5), false), 'tax_class'));
	pg_assert_same('', pg_products_on_behalf_untax_sql(array(0), true));
}

// What a write is told: only one that marks the product or sends it a tax.
function test_product_on_behalf_tax_note()
{
	pg_assert_true(pg_product_on_behalf_note(array('on_behalf' => '1'), false) !== '');
	pg_assert_same('', pg_product_on_behalf_note(array('on_behalf' => '1'), true), 'marked already and no tax sent');
	pg_assert_true(pg_product_on_behalf_note(array('tax_rate' => 20), true) !== '');
	pg_assert_true(pg_product_on_behalf_note(array('taxable' => '1'), true) !== '');
	pg_assert_same('', pg_product_on_behalf_note(array('taxable' => '0', 'tax_rate' => null), true));
	pg_assert_same('', pg_product_on_behalf_note(array('on_behalf' => '0', 'tax_rate' => 20), true), 'the mark taken off');
	pg_assert_same('', pg_product_on_behalf_note(array('tax_rate' => 20), false));
}

function test_product_on_behalf_every_writer_of_the_tax_unsets_it()
{
	foreach (array(
		'product_builder.php' => 2,
		'import_products.php' => 2,
		'edit_products.php' => 1,
		'includes/explorer/handle_products_bulk.php' => 1,
		'includes/api/resources/products.php' => 1,
		'includes/workspace/changes.php' => 1,
	) as $file => $count) {
		pg_assert_same($count, substr_count(pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), 'pg_products_on_behalf_untax('), $file);
	}
}

// A rate typed on a sold line that ends up marked is named in the answer,
// whether the line said the mark or its product or stored line gave it.
function test_erp_on_behalf_dropped_rates_are_named()
{
	$typed = array(
		array('description' => 'Port fee', 'tax_rate' => 20, 'tax2_rate' => '1.5', 'on_behalf' => true),
		array('description' => 'Own work', 'tax_rate' => 20),
		array('product_id' => 7, 'tax_rate' => '10', 'withholding_code' => '615', 'withholding_rate' => 50),
		array('product_id' => 7, 'tax_rate' => null, 'withholding_code' => ''),
		array('description' => 'Duty', 'tax_rate' => 0, 'on_behalf' => true),
	);
	$lines = array(array('on_behalf' => 1), array('on_behalf' => 0), array('on_behalf' => 1), array('on_behalf' => 1), array('on_behalf' => 1));

	$notes = erp_on_behalf_dropped($typed, $lines);

	pg_assert_same(2, count($notes));
	pg_assert_contains('lines[0] ', $notes[0]);
	pg_assert_contains('tax_rate 20, tax2_rate 1.5', $notes[0]);
	pg_assert_contains('lines[2] ', $notes[1]);
	pg_assert_contains('tax_rate 10, withholding_code 615, withholding_rate 50', $notes[1]);

	// A purchase keeps what was typed, so nothing is left out.
	pg_assert_same(array(), erp_on_behalf_dropped($typed, $lines, 'purchase'));

	// Lines left out on the way keep the sender's own numbers.
	$notes = erp_on_behalf_dropped(array(3 => $typed[0]), array(array('on_behalf' => 1)));
	pg_assert_contains('lines[3] ', $notes[0]);
}

// The warning is noted before a rehearsal stops, by every route that takes a
// sales line with a rate.
function test_erp_on_behalf_every_sales_line_route_names_a_dropped_rate()
{
	foreach (array(
		'includes/erp/api_documents.php' => 2,
		'includes/erp/api_quote_templates.php' => 1,
	) as $file => $count) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same($count, preg_match_all('/\$dropped = erp_on_behalf_dropped\(.*\);\s+if \(!empty\(\$dropped\)\) \{\s+api_answer_warnings\(\$dropped\);/', $source), $file);
	}

	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/api_quote_templates.php');
	$save = strpos($source, 'function erp_api_quote_templates_save(');
	pg_assert_true(strpos($source, 'erp_on_behalf_dropped(', $save) < strpos($source, 'api_dry_run_stop(', $save));
}

// A quote an application proposes to a person is read the same way.
function test_erp_on_behalf_proposed_quote_names_a_dropped_rate()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api_proposals.php');

	$changes = array(
		array('type' => 'task', 'fields' => array('title' => 'x')),
		array('type' => 'erp_quote', 'fields' => array('lines' => array(
			array('description' => 'Own work', 'tax_rate' => 20),
			array('description' => 'Port fee', 'tax_rate' => 20, 'on_behalf' => true),
		))),
	);
	$rows = array(
		array('type' => 'task', 'fields' => array(array('name' => 'title', 'from' => null, 'to' => 'x'))),
		array('type' => 'erp_quote', 'fields' => array(array('name' => 'lines', 'from' => null, 'to' => array(array('tax_rate' => 20.0), array('tax_rate' => 0.0, 'on_behalf' => true))))),
	);

	$notes = ws_api_proposal_dropped_rates($changes, $rows);
	pg_assert_same(1, count($notes));
	pg_assert_contains('changes[1].fields.lines[1] ', $notes[0]);
	pg_assert_contains('tax_rate 20', $notes[0]);
	pg_assert_contains('api_answer_warnings(ws_api_proposal_dropped_rates(', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/workspace/api_proposals.php'));
}
