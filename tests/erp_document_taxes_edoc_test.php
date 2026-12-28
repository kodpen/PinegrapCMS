<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What an e-document provider is given for an order's invoice, up to the point
 * of sending: Paraşüt's sales invoice and its e-Fatura and e-Arşiv requests,
 * and İşbaşı's invoice. A Turkish shop's order at 20% and 10%, with a
 * discount and shipping, is held byte for byte against
 * tests/fixtures/erp_document_taxes_edoc.json, written before a document kept
 * the names of its taxes; the same order sold under two names gives the same.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

foreach (array('tax_inside', 'ecommerce', 'order_currency', 'order_discount_donation', 'charges_untaxed', 'parasut') as $module) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
}

foreach (array('money', 'products', 'order_bridge', 'document', 'edoc/registry', 'edoc/service', 'edoc/parasut', 'edoc/isbasi') as $module) {
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/' . $module . '.php');
}

if (!defined('PARASUT_DEFAULT_PRODUCT_ID')) {
	define('PARASUT_DEFAULT_PRODUCT_ID', '9001');
}

// The invoice's lines, as erp_order_lines() makes them of the order.
function erp_document_taxes_edoc_lines()
{
	$item = array('product_id' => 0, 'short_description' => '', 'product_tax_rate' => null, 'ship_to_id' => 0);
	$order = array('id' => 0, 'discount' => 1500, 'shipping' => 2990, 'surcharge' => 0, 'installment_charges' => 0, 'tax' => 4229, 'currency_code' => 'TRY');

	return erp_order_lines($order, array(
		array('id' => 1, 'product_name' => 'Ürün 1', 'quantity' => 2, 'price' => 10000, 'tax_total' => 4000, 'tax_rate' => '20.000') + $item,
		array('id' => 2, 'product_name' => 'Ürün 2', 'quantity' => 1, 'price' => 4990, 'tax_total' => 499, 'tax_rate' => '10.000') + $item,
	), true, true);
}

// The documents, one JSON text each; the rows as the database gives them back.
function erp_document_taxes_edoc_documents(array $built, array $more = array())
{
	$rows = array();

	foreach ($built['lines'] as $index => $line) {
		unset($line['order_item_id']);
		$rows[] = array_map('strval', $line) + array('id' => (string) ($index + 1), 'tax2_rate' => '0.000', 'tax2_amount' => '0', 'discount_rate' => '0.000',
			'vat_exemption_code' => '', 'withholding_code' => '', 'withholding_rate' => '0.000', 'withholding_amount' => '0') + ($more[$index] ?? array());
	}

	$invoice = array('id' => '42', 'direction' => 'sales', 'doc_type' => 'invoice', 'invoice_type' => 'SATIS', 'full_number' => 'PGF2026000000042', 'account_id' => '7',
		'order_id' => '0', 'order_number' => '', 'issue_date' => '2026-12-25', 'due_date' => '2026-12-25', 'currency' => 'TRY', 'exchange_rate' => '1.00000000', 'withholding_total' => '0', 'tax2_total' => '0',
		'is_internet_sale' => '1', 'payment_method' => 'KREDIKARTI/BANKAKARTI', 'payment_date' => '2026-12-20', 'shipment_date' => '2026-12-21', 'carrier_title' => 'Kargo A.Ş.', 'carrier_vkn' => '1234567808',
		'web_address' => 'https://example.com', 'edoc_scenario' => 'basic', 'notes' => '') + array_map('strval', $built['totals']);
	$party = array('title' => 'Deneme Ticaret A.Ş.', 'is_person' => false, 'tax_number' => '1234567808', 'tax_office' => 'Konak', 'email' => 'muhasebe@example.com', 'phone' => '0232 000 00 00',
		'address' => 'Cumhuriyet Bulvarı 1', 'district' => 'Konak', 'city' => 'İzmir', 'country_code' => 'TR', 'postcode' => '35210');

	return array_map('json_encode', array(
		'parasut' => erp_edoc_parasut_invoice_payload($invoice, $rows, '555'),
		'parasut_einvoice' => erp_edoc_parasut_edoc_attributes($invoice, $rows, 'einvoice', 'urn:mail:defaultpk@example.com'),
		'parasut_earchive' => erp_edoc_parasut_edoc_attributes($invoice, $rows, 'earchive', ''),
		'isbasi' => erp_edoc_isbasi_invoice_payload($invoice, $rows, array('party' => $party)),
	));
}

function test_edoc_documents_of_a_turkish_order_are_what_they_were()
{
	$built = erp_document_taxes_edoc_lines();
	pg_assert_same(4, count($built['lines']), 'the goods and the shipping at both rates');

	$documents = erp_document_taxes_edoc_documents($built);
	$kept = json_decode((string) file_get_contents(__DIR__ . '/fixtures/erp_document_taxes_edoc.json'), true);
	pg_assert_same(array_keys((array) $kept), array_keys($documents));

	foreach ($documents as $name => $text) {
		pg_assert_false(strpos($text, '"error"'), $name . ' is built: ' . $text);
		pg_assert_same($kept[$name] ?? null, $text, $name);
	}
}

function test_edoc_documents_do_not_know_the_names_of_the_taxes()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/document_taxes.php');

	$built = erp_document_taxes_edoc_lines();
	$parts = array();

	foreach (array(1 => array(4000, 20), 2 => array(499, 10)) as $id => $line) {
		foreach (pg_tax_parts_split($line[0], array(array('name' => 'Vergi A', 'rate' => 12), array('name' => 'Vergi B', 'rate' => 8)), $line[1]) as $part) {
			$parts[] = array('order_item_id' => $id) + $part;
		}
	}

	$taxes = erp_order_invoice_taxes($parts, $built['lines']);
	pg_assert_same(4, count($taxes), 'every line has its names');
	pg_assert_same($built['totals']['tax_total'], array_sum(array_column(erp_document_taxes($taxes, $built['totals']['tax_total']), 'amount')));

	$named = array_map(function ($of_line) { return array('taxes' => $of_line); }, $taxes);
	pg_assert_same(erp_document_taxes_edoc_documents($built), erp_document_taxes_edoc_documents($built, $named));
}
