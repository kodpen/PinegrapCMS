<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a line priced finer than a hundredth on its way out and in: what
 * Paraşüt, İşbaşı, Xero, QuickBooks and the ERP Export files are sent, that
 * each comes to the line's own total without a discount nobody gave, and what
 * an incoming e-invoice's price is kept as. No service is called.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

foreach (array('erp/invoice_manual', 'erp/order_bridge', 'erp/waybills', 'erp/document', 'erp/export', 'erp/edoc/ubl', 'erp/edoc/registry', 'erp/edoc/inbox', 'erp/edoc/isbasi', 'erp/edoc/parasut',
	'fn/accounting_sync_xero', 'fn/accounting_sync_quickbooks') as $erp_fine_price_services_file) {
	require_once(PG_FUNCTIONS_DIR . '/includes/' . $erp_fine_price_services_file . '.php');
}

// A built line as erp_invoice_items holds it: 8,430 words at 0.085 unless
// the test says otherwise.
function erp_fine_price_services_line($more = array())
{
	$built = erp_manual_lines_build(array($more + array('product_id' => 0, 'description' => 'Translation', 'quantity' => 8430, 'unit_code' => 'C62',
		'unit_price' => 9, 'unit_price_fine' => 85000, 'tax_rate' => 20)));
	pg_assert_same('', $built['error']);

	return $built['lines'][0];
}

// Lines of many prices and quantities, every third with a real discount.
function erp_fine_price_services_many()
{
	mt_srand(20261227);
	$lines = array();

	for ($i = 0; $i < 300; $i++) {
		$pair = erp_price_pair(erp_price_from_units(mt_rand(1, 99999) * 100, 6));
		$lines[] = erp_fine_price_services_line(array('quantity' => mt_rand(1, 90000000) / 10000, 'unit_price' => $pair['price'], 'unit_price_fine' => $pair['fine'])
			+ ((($i % 3) === 0) ? array('discount_rate' => 10.0) : array()));
	}

	return $lines;
}

// Paraşüt's own arithmetic over a line's attributes, in kurus.
function erp_fine_price_services_parasut_net($attributes)
{
	$gross = (int) round($attributes['quantity'] * $attributes['unit_price'] * 100);

	return $gross - (($attributes['discount_type'] === 'percentage') ? (int) erp_apply_rate($gross, $attributes['discount_value']) : (int) round($attributes['discount_value'] * 100));
}

function erp_fine_price_services_parasut($lines)
{
	defined('PARASUT_DEFAULT_PRODUCT_ID') or define('PARASUT_DEFAULT_PRODUCT_ID', '99');
	$payload = erp_edoc_parasut_invoice_payload(array('id' => 1, 'full_number' => 'A1', 'issue_date' => '2026-12-26', 'due_date' => '2026-12-26', 'currency' => 'TRY'), $lines, '7');
	pg_assert_same('', (string) ($payload['error'] ?? ''));

	return array_column($payload['data']['relationships']['details']['data'], 'attributes');
}

function test_erp_fine_price_services_parasut()
{
	$sent = erp_fine_price_services_parasut(array(erp_fine_price_services_line()))[0];
	pg_assert_same(array(1.0, 716.55, 0.0), array($sent['quantity'], $sent['unit_price'], (float) $sent['discount_value']), 'one piece at the total, no discount');
	pg_assert_same('Translation (8,430 × 0.085)', $sent['description']);

	$sent = erp_fine_price_services_parasut(array(erp_fine_price_services_line(array('discount_rate' => 10.0))))[0];
	pg_assert_same(array(1.0, 716.55, 'percentage', 10.0), array($sent['quantity'], $sent['unit_price'], $sent['discount_type'], $sent['discount_value']), 'a discount somebody gave stays one');

	// Its rounded price comes to the same total: the pieces stay.
	$sent = erp_fine_price_services_parasut(array(erp_fine_price_services_line(array('quantity' => 1))))[0];
	pg_assert_same(array(1.0, 0.09, 'Translation'), array($sent['quantity'], $sent['unit_price'], $sent['description']));

	foreach (erp_fine_price_services_many() as $line) {
		$sent = erp_fine_price_services_parasut(array($line));
		pg_assert_same(intval($line['line_total'] - $line['discount_amount']), erp_fine_price_services_parasut_net($sent[0]));
	}
}

// The name is cut to make room, never the figures or the SKU.
function test_erp_fine_price_services_long_name()
{
	$sent = erp_fine_price_services_parasut(array(erp_fine_price_services_line(array('description' => str_repeat('ü', 255)))))[0]['description'];
	pg_assert_same(255, mb_strlen($sent));
	pg_assert_same(' (8,430 × 0.085)', mb_substr($sent, -16));
	pg_assert_same('ü (SKU-1)', erp_edoc_parasut_line_text(str_repeat('ü', 255), 'SKU-1', 9));
}

// The lines written and the lines counted agree also where a kurus of VAT
// has to be placed: on the one piece, not on a rounding line.
function test_erp_fine_price_services_parasut_count()
{
	$line = erp_fine_price_services_line(array('quantity' => 24, 'unit_price' => 4, 'unit_price_fine' => 42500));
	pg_assert_same(102, (int) $line['line_total']);
	$lines = array(array('tax_total' => 20) + $line, array('tax_total' => 20) + $line);
	$sent = erp_fine_price_services_parasut($lines);

	pg_assert_same(count($sent), erp_edoc_parasut_detail_count($lines));
	pg_assert_same(203, erp_fine_price_services_parasut_net($sent[0]) + erp_fine_price_services_parasut_net($sent[1]));

	$lines = array(array('tax_total' => 21, 'line_total' => 103) + erp_fine_price_services_line(array('quantity' => 24, 'unit_price' => 4, 'unit_price_fine' => 43000)));
	$lines[] = $lines[0];
	$sent = erp_fine_price_services_parasut($lines);
	pg_assert_same(count($sent), erp_edoc_parasut_detail_count($lines));
}

// The line of one piece goes on another card, so the goods' own card, opened
// by the invoice, starts from what its other lines take out.
function test_erp_fine_price_services_parasut_stock()
{
	$piece = erp_line_at_its_price(array('product_id' => 5) + erp_fine_price_services_line());
	$lines = array($piece, array('product_id' => 6, 'quantity' => 3));
	pg_assert_same(array(5 => 0, 6 => 3), erp_edoc_parasut_own_cards_taken($lines, array(5 => 8430, 6 => 3)));
	pg_assert_same(array(6 => 3), erp_edoc_parasut_own_cards_taken($lines, array(6 => 3)), 'a sale that took nothing');
	pg_assert_same(array(5 => 4), erp_edoc_parasut_own_cards_taken(array($piece, array('product_id' => 5, 'quantity' => 4)), array(5 => 8434)));
}

function test_erp_fine_price_services_isbasi()
{
	$row = array('withholding_rate' => 0, 'withholding_code' => '', 'vat_exemption_code' => '');
	$sent = erp_edoc_isbasi_line_detail(erp_fine_price_services_line(array('product_id' => 12, 'unit_code' => 'KWH')) + $row, 'EN');

	pg_assert_same(array(1.0, 716.55, 0.0, 0.0), array($sent['quantity'], (float) $sent['price'], (float) $sent['discountRate'], (float) $sent['discountValue']));
	pg_assert_same('Translation (8,430 ' . erp_waybill_unit_label('KWH') . ' × 0.085)', $sent['name']);

	// The product's own card keeps its unit and its stock.
	pg_assert_same(array('PG-12-SUM', 'Translation', erp_edoc_isbasi_unit_name('C62')), array($sent['productDetail']['itemCode'], $sent['productDetail']['name'], $sent['productDetail']['unit']));
	pg_assert_same('PG-12-SUM-T624-20', erp_edoc_isbasi_item_code(12, '624', 20, true));

	foreach (erp_fine_price_services_many() as $line) {
		$sent = erp_edoc_isbasi_line_detail($line + $row);
		$gross = (int) round($sent['quantity'] * $sent['price'] * 100);
		$off = ($sent['discountRate'] > 0) ? (int) erp_apply_rate($gross, $sent['discountRate']) : (int) round($sent['discountValue'] * 100);
		pg_assert_same(intval($line['line_total'] - $line['discount_amount']), $gross - $off);
	}
}

function test_erp_fine_price_services_xero()
{
	$types = array(20000 => 'OUTPUT2');
	$send = function ($line, $discounts = true) use ($types) {
		return pg_accounting_sync_xero_line($line, $types, 'acc', '', $discounts);
	};

	$sent = $send(erp_fine_price_services_line());
	pg_assert_same(array('Translation', 8430, 0.085, false), array($sent['Description'], $sent['Quantity'], $sent['UnitAmount'], isset($sent['DiscountAmount'])), 'Xero takes four decimals');
	pg_assert_same('?unitdp=4', pg_accounting_sync_xero_places(array($sent)));
	pg_assert_same('', pg_accounting_sync_xero_places(array(array('UnitAmount' => 8.5), array('UnitAmount' => 0.07), array('UnitAmount' => 1.15))), 'as before without a finer price');

	$sent = $send(erp_fine_price_services_line(array('discount_rate' => 10.0)));
	pg_assert_same(array(8430, 0.085, 71.66), array($sent['Quantity'], $sent['UnitAmount'], $sent['DiscountAmount']));

	// A credit note takes no discount: one piece at what is left.
	$sent = $send(erp_fine_price_services_line(array('discount_rate' => 10.0)), false);
	pg_assert_same(array(1, 644.89, 'Translation (8,430 × 0.085)'), array($sent['Quantity'], $sent['UnitAmount'], $sent['Description']));

	// More decimals than Xero keeps, and a half hundredth it may round down.
	pg_assert_same(array(1, 123.45), array_intersect_key(array_values(array_slice($send(erp_fine_price_services_line(array('quantity' => 10000, 'unit_price' => 1, 'unit_price_fine' => 12345))), 1, 2)), array(0, 1)));
	pg_assert_same(array(1, 0.26), array_values(array_slice($send(erp_fine_price_services_line(array('quantity' => 3))), 1, 2)), '0.255');

	foreach (erp_fine_price_services_many() as $line) {
		foreach (array(true, false) as $discounts) {
			$sent = $send($line, $discounts);
			pg_assert_same(intval($line['line_total'] - $line['discount_amount']), (int) round($sent['Quantity'] * $sent['UnitAmount'] * 100) - (int) round(($sent['DiscountAmount'] ?? 0) * 100));
		}
	}
}

function test_erp_fine_price_services_quickbooks()
{
	$sent = pg_accounting_sync_quickbooks_line(erp_fine_price_services_line(), '1', 'NON');
	pg_assert_same(array('Translation (8,430 × 0.085)', 716.55, 1, 716.55), array($sent['Description'], $sent['Amount'], $sent['SalesItemLineDetail']['Qty'], $sent['SalesItemLineDetail']['UnitPrice']));

	foreach (erp_fine_price_services_many() as $line) {
		$sent = pg_accounting_sync_quickbooks_line($line, '1', 'NON');
		pg_assert_same(intval($line['line_total'] - $line['discount_amount']), (int) round($sent['Amount'] * 100));
		pg_assert_same($sent['Amount'], round($sent['SalesItemLineDetail']['Qty'] * $sent['SalesItemLineDetail']['UnitPrice'], 2));
	}
}

function erp_fine_price_services_invoice($lines)
{
	return array('id' => 1, 'full_number' => 'A1', 'issue_date' => '2026-12-26', 'due_date' => '2026-12-26', 'direction' => 'sales', 'doc_type' => 'invoice', 'status' => 'issued',
		'account_title' => 'Buyer', 'account_tax_number' => '1', 'account_tax_office' => '', 'account_country_code' => 'TR', 'currency' => 'TRY', 'exchange_rate' => 1,
		'subtotal' => 0, 'discount_total' => 0, 'tax_total' => 0, 'grand_total' => 0, 'grand_total_base' => 0, 'paid_total' => 0, 'settled_base' => 0, 'series' => 'A', 'number' => 1, 'lines' => array_map(function ($line) { return $line + array('line_no' => 1); }, $lines));
}

function test_erp_fine_price_services_parasut_sheet()
{
	$profile = array('format' => 'xlsx', 'decimal' => '.', 'date' => 'd.m.Y', 'currency_map' => array());
	$lines = array_merge(array(erp_fine_price_services_line(), erp_fine_price_services_line(array('discount_rate' => 10.0))), erp_fine_price_services_many());
	$rows = erp_export_rows_parasut_invoices(array(erp_fine_price_services_invoice($lines)), $profile);

	pg_assert_same(array('Translation (8,430 × 0.085)', 1, 716.55, ''), array($rows[0][11], $rows[0][14], $rows[0][15], $rows[0][16]));
	pg_assert_same(71.66, $rows[1][16], 'the discount that was given');

	// The sheet read back: quantity x price less the discount is the line.
	foreach ($lines as $index => $line) {
		pg_assert_same(intval($line['line_total'] - $line['discount_amount']), (int) round($rows[$index][14] * $rows[$index][15] * 100) - (int) round((float) $rows[$index][16] * 100));
	}
}

function test_erp_fine_price_services_csv_file()
{
	$lines = array_merge(array(erp_fine_price_services_line(), erp_fine_price_services_line(array('unit_price' => 850, 'unit_price_fine' => 0))), erp_fine_price_services_many());

	foreach (array('.', ',') as $mark) {
		$rows = erp_export_rows_csv_invoices(array(erp_fine_price_services_invoice($lines)), array('format' => 'csv', 'decimal' => $mark, 'date' => 'Y-m-d', 'currency_map' => array()));
		pg_assert_same(array('0' . $mark . '085', '8' . $mark . '50'), array($rows[0][16], $rows[1][16]));

		// Read back, the file gives the same document.
		foreach ($lines as $index => $line) {
			$back = erp_price_pair((string) erp_price_decimal(str_replace($mark, '.', $rows[$index][16])));
			$again = erp_manual_lines_build(array(array('description' => $rows[$index][13], 'quantity' => (float) str_replace($mark, '.', $rows[$index][14]), 'unit_price' => $back['price'],
				'unit_price_fine' => $back['fine'], 'tax_rate' => 20, 'discount_rate' => $line['discount_rate'])))['lines'][0];
			pg_assert_same(array($line['line_total'], $line['discount_amount'], $line['tax_total']), array($again['line_total'], $again['discount_amount'], $again['tax_total']));
		}
	}
}

// Hundredths sent back over a stored line: the rounded price keeps the exact
// one, another is a new price.
function test_erp_fine_price_services_price_coming_back()
{
	$stored = erp_fine_price_services_line();
	pg_assert_same('0.085', erp_price_exact(array('unit_price' => 9) + $stored, 'unit_price'));
	pg_assert_same('0.1', erp_price_exact(array('unit_price' => 10) + $stored, 'unit_price'));
	pg_assert_same(array(), erp_price_fine_of(array('unit_price' => 10) + $stored, 'unit_price'), 'and the fine one is cleared');
	pg_assert_same(71655, erp_manual_lines_build(array(array('unit_price' => 9) + $stored))['lines'][0]['line_total']);
	pg_assert_same(84300, erp_manual_lines_build(array(array('unit_price' => 10) + $stored))['lines'][0]['line_total']);
}

function erp_fine_price_services_incoming($price, $quantity, $net, $discount = 0, $rate = 0, $fine = true)
{
	$read = erp_edoc_inbox_lines(array('lines' => array(array('no' => '1', 'name' => 'Screw', 'description' => '', 'seller_code' => '', 'buyer_code' => '', 'quantity' => $quantity,
		'unit_code' => 'NIU', 'price' => $price, 'line_extension' => $net, 'withholdings' => array(),
		'allowances' => ($discount > 0) ? array(array('charge' => false, 'amount' => $discount, 'rate' => $rate)) : array(),
		'taxes' => array(array('code' => ERP_UBL_VAT_CODE, 'name' => 'KDV', 'rate' => 20, 'amount' => 0, 'exemption_code' => '', 'exemption_reason' => ''))))), $fine);
	$built = erp_manual_lines_build($read['lines']);
	pg_assert_same('', $built['error']);

	return array(count($read['folded']), erp_price_exact($read['lines'][0], 'unit_price'), $read['lines'][0]['quantity'], $built['lines'][0]['line_total'], $built['lines'][0]['discount_amount'], $read['lines'][0]['description']);
}

function test_erp_fine_price_services_incoming_invoice()
{
	pg_assert_same(array(0, '0.085', 8430.0, 71655, 0, 'Screw'), erp_fine_price_services_incoming('0.0850000', 8430, 71655), 'kept as it stands');
	pg_assert_same(array(0, '0.0085', 10000.0, 8500, 0, 'Screw'), erp_fine_price_services_incoming('0.0085', 10000, 8500));
	pg_assert_same(array(0, '0.085', 8430.0, 71655, 7166, 'Screw'), erp_fine_price_services_incoming('0.085', 8430, 64489, 7166, 10), 'with the discount the supplier gave');
	pg_assert_same(array(0, '8.5', 2.0, 1700, 0, 'Screw'), erp_fine_price_services_incoming('8.50', 2, 1700));

	// The total is the document's own, whatever its price comes to.
	pg_assert_same(array(1, '716.5', 1.0, 71650, 0, 'Screw (8430 × 0.085)'), erp_fine_price_services_incoming('0.085', 8430, 71650));
	// Until the site's update has added the column, as before.
	pg_assert_same(array(1, '716.55', 1.0, 71655, 0, 'Screw (8430 × 0.085)'), erp_fine_price_services_incoming('0.085', 8430, 71655, 0, 0, false));
	// Past what a price box takes.
	pg_assert_same(array(1, '1234.5', 1.0, 123450, 0, 'Screw (100000 × 0.012345)'), erp_fine_price_services_incoming('0.012345', 100000, 123450));
}
