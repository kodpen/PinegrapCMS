<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the invoice of a shop that charges no tax
 * (erp_invoices.no_tax_charged, includes/erp/document_taxes.php): when the
 * mark is written, that a return takes its invoice's, and that the paper and
 * the screens of a marked invoice name no VAT and no rate while every other
 * invoice reads as before.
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

foreach (array('money', 'products', 'rules', 'document', 'document_taxes') as $module) {
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/' . $module . '.php');
}

function erp_no_tax_line_for_test(array $more = array())
{
	return $more + array('tax_rate' => '0.000', 'tax_total' => 0, 'tax2_rate' => 0, 'tax2_amount' => 0, 'vat_exemption_code' => '');
}

function erp_no_tax_absent_for_test($needle, $haystack, $label)
{
	pg_assert_same(false, strpos((string) $haystack, $needle), $label);
}

// The body of a function, up to its closing brace.
function erp_no_tax_body_for_test($file, $name)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
	$from = strpos($source, 'function ' . $name . '(');
	pg_assert_true($from !== false, $name . ' is there');

	return substr($source, (int) $from, (int) strpos($source, "\n}\n", (int) $from) - (int) $from);
}

// A document as erp_invoice_document_data() answers it, the part these tests read.
function erp_no_tax_data_for_test()
{
	return array(
		'seller' => array('title' => 'Shop'),
		'account' => array('title' => 'Buyer'),
		'invoice' => array('title' => 'INVOICE', 'full_number' => 'PGF1', 'is_foreign' => false),
		'lines' => array(
			array('no' => 1, 'description' => 'Mug', 'quantity' => '2', 'unit_price' => 'P5.00', 'base' => 'B10.00', 'tax_rate' => 'R0%', 'tax' => 'T0.00', 'total' => 'S10.00'),
			array('no' => 2, 'description' => 'Post', 'quantity' => '1', 'unit_price' => 'P3.00', 'base' => 'B3.00', 'tax_rate' => 'R0%', 'tax' => 'T0.00', 'total' => 'S3.00',
				'is_on_behalf' => true, 'on_behalf_first' => true, 'on_behalf_last' => true),
		),
		'on_behalf' => array('count' => 1, 'base' => 'B3.00', 'tax' => 'T0.00', 'total' => 'S3.00'),
		'totals' => array('taxes' => array(), 'has_one_tax' => false, 'subtotal' => 'S13.00', 'tax_total' => 'T0.00', 'grand_total' => 'S13.00'),
		'label' => array('taxable_amount' => 'L_taxable', 'vat' => 'L_vat', 'vat_amount' => 'L_vat_amount', 'vat_total' => 'L_vat_total', 'total' => 'L_total',
			'subtotal' => 'L_subtotal', 'grand_total' => 'L_grand', 'no_lines' => 'L_none'),
		'language' => 'en',
		'paper' => 'A4',
	);
}

function erp_no_tax_body_of_paper_for_test($html)
{
	return (string) substr((string) $html, (int) strpos((string) $html, '<body'));
}

function test_erp_no_tax_mark_asks_the_setting_the_store_and_every_line()
{
	$free = array(erp_no_tax_line_for_test(), erp_no_tax_line_for_test());

	pg_assert_true(erp_no_tax_charged_at_issue(false, false, $free), 'Tax off and no line taxed');
	pg_assert_false(erp_no_tax_charged_at_issue(true, false, $free), 'zero-rated goods of a shop that charges VAT');
	pg_assert_false(erp_no_tax_charged_at_issue(false, true, $free), 'a store with Turkish documents');
	pg_assert_false(erp_no_tax_charged_at_issue(false, false, array()), 'no lines');

	foreach (array(
		'a taxed line' => array('tax_rate' => '20.000', 'tax_total' => 100),
		'a rate on a line that costs nothing' => array('tax_rate' => '20.000'),
		'a tax without its rate' => array('tax_total' => 1),
		'a second tax' => array('tax2_rate' => 5),
		'an exemption code' => array('vat_exemption_code' => '351'),
		'an order line whose reason is kept' => array('tax_reason' => 'zone_zero'),
	) as $what => $line) {
		pg_assert_false(erp_no_tax_charged_at_issue(false, false, array_merge($free, array(erp_no_tax_line_for_test($line)))), $what);
	}

	pg_assert_false(erp_no_tax_charged_at_issue(false, false, $free, 'VAT reverse charge'), 'a note that says why no tax was charged');
}

function test_erp_no_tax_mark_is_read_from_the_row_alone()
{
	pg_assert_true(erp_no_tax_charged(array('no_tax_charged' => '1')), 'marked');
	pg_assert_false(erp_no_tax_charged(array('no_tax_charged' => '0')), 'not marked');
	pg_assert_false(erp_no_tax_charged(array()), 'before the column is there');
	pg_assert_same('', erp_no_tax_charged_sql(true), 'nothing is written before the column is there');
}

function test_erp_no_tax_mark_is_written_where_an_invoice_is_issued()
{
	$order = erp_no_tax_body_for_test('includes/erp/order_bridge.php', 'erp_invoice_from_order_locked');
	pg_assert_contains('erp_no_tax_charged_at_issue(pg_tax_switched_on(), erp_turkish_features()', $order, 'an order\'s invoice');
	pg_assert_contains("'no_tax_charged' => \$no_tax_charged,", $order, 'handed to the row\'s writer');

	$several = erp_no_tax_body_for_test('includes/erp/invoice_from_orders.php', 'erp_invoice_from_orders_locked');
	pg_assert_contains("'no_tax_charged' => erp_no_tax_charged_at_issue(pg_tax_switched_on(), erp_turkish_features()", $several, 'an invoice for several orders');

	$row = erp_no_tax_body_for_test('includes/erp/order_bridge.php', 'erp_order_invoice_write');
	pg_assert_contains("erp_no_tax_charged_sql(\$head['no_tax_charged'])", $row, 'in the row of both');

	$typed = erp_no_tax_body_for_test('includes/erp/invoice_manual.php', 'erp_invoice_issue');
	pg_assert_contains('erp_no_tax_charged_at_issue(pg_tax_switched_on(), erp_turkish_features()', $typed, 'a typed invoice');
	pg_assert_contains("(\$direction === 'sales')\n        && erp_no_tax_charged_at_issue(", $typed, 'a supplier\'s bill never');

	$return = erp_no_tax_body_for_test('includes/erp/returns.php', 'erp_invoice_return');
	pg_assert_contains('erp_no_tax_charged_sql(erp_no_tax_charged($parent))', $return, 'a return takes its invoice\'s');
	erp_no_tax_absent_for_test('pg_tax_switched_on', $return, 'never today\'s setting');

	erp_no_tax_absent_for_test('no_tax_charged', erp_no_tax_body_for_test('includes/erp/invoice_manual.php', 'erp_invoice_draft_save'), 'a draft has none');
}

function test_erp_no_tax_paper_names_no_tax()
{
	$data = erp_document_data_without_tax(erp_no_tax_data_for_test());
	$html = erp_no_tax_body_of_paper_for_test(erp_template_render(erp_invoice_default_template(), $data));

	foreach (array('L_taxable', 'L_vat', 'R0%', 'T0.00', 'B10.00', 'B3.00') as $word) {
		erp_no_tax_absent_for_test($word, $html, $word . ' is not on the paper');
	}

	pg_assert_same(6, substr_count($html, '</th>'), 'six columns');
	pg_assert_contains('S10.00', $html, 'the line\'s total stays');
	pg_assert_same(1, substr_count($html, '>S10.00<'), 'and reads once');
	pg_assert_contains('L_grand', $html, 'the grand total stays');
	erp_no_tax_absent_for_test('L_subtotal', substr($html, (int) strpos($html, '<table class="totals">')), 'and is not printed a second time as the subtotal');

	$data = erp_no_tax_data_for_test();
	$data['totals']['subtotal'] = 'S15.00';
	$html = erp_template_render(erp_invoice_default_template(), erp_document_data_without_tax($data));
	pg_assert_contains('L_subtotal', $html, 'a discount keeps both sums');
	pg_assert_contains('colspan="6"', $html, 'the group\'s heading spans what is left');
}

function test_erp_no_tax_paper_of_every_other_invoice_keeps_its_tax()
{
	$html = erp_no_tax_body_of_paper_for_test(erp_template_render(erp_invoice_default_template(), erp_no_tax_data_for_test()));

	foreach (array('L_subtotal', 'L_taxable', 'L_vat', 'L_vat_amount', 'L_vat_total', 'R0%', 'T0.00', 'B10.00', 'S10.00') as $word) {
		pg_assert_contains($word, $html, $word . ' stays');
	}

	pg_assert_contains('colspan="9"', $html, 'nine columns');
}

// A template a shop saved knows nothing of the mark: its columns stand, empty.
function test_erp_no_tax_paper_of_a_saved_template_names_no_tax()
{
	$saved = '<table><tr><th>{{label.taxable_amount}}</th><th>{{label.vat}}</th><th>{{label.vat_amount}}</th></tr>'
		. '{{#lines}}<tr><td>{{base}}</td><td>{{tax_rate}}</td><td>{{tax}}</td><td>{{total}}</td></tr>{{/lines}}</table>'
		. '{{#totals.tax_total}}<p>TAX ROW</p>{{/totals.tax_total}}{{^totals.has_one_tax}}<p>{{label.vat_total}} {{totals.tax_total}}</p>{{/totals.has_one_tax}}';
	$html = erp_template_render($saved, erp_document_data_without_tax(erp_no_tax_data_for_test()));

	foreach (array('L_taxable', 'L_vat', 'R0%', 'T0.00', 'TAX ROW', '{{') as $word) {
		erp_no_tax_absent_for_test($word, $html, $word . ' is not on the paper');
	}

	pg_assert_contains('<td>B10.00</td><td></td><td></td><td>S10.00</td>', $html, 'its columns keep their places');
}

function test_erp_no_tax_screens_ask_the_mark()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_erp_invoice.php');
	pg_assert_contains('$no_tax_charged = erp_no_tax_charged($invoice);', $screen, 'the invoice screen');
	pg_assert_contains('erp_no_tax_charged($invoice)', erp_no_tax_body_for_test('includes/erp/drawer.php', 'erp_drawer_invoice'), 'the quick look');
	pg_assert_contains('erp_document_data_without_tax(', erp_no_tax_body_for_test('includes/erp/document.php', 'erp_invoice_document_data'), 'the paper');
}
