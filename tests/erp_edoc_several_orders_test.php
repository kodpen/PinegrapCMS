<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an invoice of several orders as an e-document
 * (includes/erp/edoc/order_facts.php and the two drivers): what the document
 * says of its orders, the shipment documents it names, the stock it takes,
 * the total it keeps at Paraşüt on random orders; and for the order screen's
 * buttons and the export for parasut.com on an order that shares an invoice.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/prices_with_tax_parasut_test.php');
require_once(__DIR__ . '/helpers/php_run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/registry.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/isbasi.php');

// One of erp_edoc_with_orders()'s rows.
function erp_edoc_several_orders_test_row($id, $overrides = array())
{
	return array_merge(array(
		'id' => $id, 'number' => (string) (1000 + $id), 'date' => '2026-12-2' . ($id % 10), 'shipment_id' => '', 'parasut_invoice_id' => '',
		'goods' => true, 'internet' => true, 'payment_date' => '2026-12-2' . ($id % 10), 'shipment_date' => '2026-12-2' . ($id % 10),
	), $overrides);
}

// An invoice of the given orders, as erp_edoc_with_orders() hands it on.
function erp_edoc_several_orders_test_invoice($rows, $overrides = array())
{
	return array_merge(array(
		'id' => 9, 'direction' => 'sales', 'doc_type' => 'invoice', 'invoice_type' => 'SATIS', 'full_number' => 'PGF2026000000009', 'account_id' => 7,
		'order_id' => 0, 'issue_date' => '2026-12-28', 'due_date' => '2026-12-28', 'currency' => 'TRY', 'exchange_rate' => '1.000000', 'notes' => '',
		'is_internet_sale' => 0, 'payment_method' => '', 'payment_date' => '0000-00-00', 'shipment_date' => '0000-00-00', 'web_address' => '',
		'carrier_title' => '', 'carrier_vkn' => '', 'stock_taken' => array(), 'order_facts' => $rows,
	), $overrides);
}

function erp_edoc_several_orders_test_line($order_id, $overrides = array())
{
	return array_merge(array(
		'order_id' => $order_id, 'product_id' => 0, 'description' => 'Kupa', 'quantity' => '1.0000', 'unit_price' => 5000, 'line_total' => 5000,
		'discount_rate' => '0.000', 'discount_amount' => 0, 'tax_rate' => '20.000', 'tax_total' => 1000, 'tax2_amount' => 0, 'unit_code' => 'C62',
		'withholding_rate' => '0.000', 'withholding_code' => '', 'vat_exemption_code' => '',
	), $overrides);
}

// One order's words are the ones sent before; several orders are all named,
// and numbers that would not fit whole are counted instead of cut.
function test_erp_edoc_several_orders_description()
{
	$one = array('order_id' => 5, 'order_number' => '1180', 'full_number' => 'PGF1');
	pg_assert_same('PGF1 / ' . lang(array('string' => 'Order #{var:1}', 'vars' => '1180')), erp_edoc_document_description($one));
	pg_assert_same('PGF1', erp_edoc_document_description(array('order_id' => 5, 'order_number' => '', 'full_number' => 'PGF1')), 'an order without a number');
	pg_assert_same('PGF1', erp_edoc_document_description(array('order_id' => 0, 'order_number' => '1180', 'full_number' => 'PGF1')), 'typed');

	$rows = array(erp_edoc_several_orders_test_row(1), erp_edoc_several_orders_test_row(2), erp_edoc_several_orders_test_row(3));
	$invoice = erp_edoc_several_orders_test_invoice($rows);
	pg_assert_same('PGF2026000000009 / ' . lang(array('string' => 'Orders {var:1}', 'vars' => '#1001, #1002, #1003')), erp_edoc_document_description($invoice));
	pg_assert_same(erp_edoc_document_description($invoice), erp_edoc_parasut_invoice_description($invoice), 'Paraşüt says the same');
	pg_assert_same(
		erp_edoc_document_description(array('order_id' => 1, 'order_number' => '1001', 'full_number' => 'PGF2026000000009')),
		erp_edoc_document_description(erp_edoc_several_orders_test_invoice(array($rows[0]))),
		'one order named by its lines alone'
	);

	$many = array();

	for ($id = 1; $id <= 50; $id++) {
		$many[] = erp_edoc_several_orders_test_row($id, array('number' => (string) (100000 + $id)));
	}

	$text = erp_edoc_document_description(erp_edoc_several_orders_test_invoice($many));
	pg_assert_true(mb_strlen($text) <= 255, 'fits the field');
	preg_match_all('/#(\d+)/', $text, $named);
	pg_assert_true(count($named[1]) > 10, 'most of what fits is named');
	pg_assert_same(array_slice(array_column($many, 'number'), 0, count($named[1])), $named[1], 'no number is cut');
	pg_assert_contains((string) (50 - count($named[1])), $text, 'the rest are counted');
}

// Paraşüt's order_no and order_date hold one order: several leave them out.
function test_erp_edoc_several_orders_payload_names_no_single_order()
{
	$lines = array(erp_edoc_several_orders_test_line(1), erp_edoc_several_orders_test_line(2));
	$several = erp_edoc_parasut_invoice_payload(erp_edoc_several_orders_test_invoice(array(erp_edoc_several_orders_test_row(1), erp_edoc_several_orders_test_row(2))), $lines, '55');
	$sent = $several['data']['attributes'];
	pg_assert_false(isset($sent['order_no']) || isset($sent['order_date']), 'neither is sent');
	pg_assert_contains('#1001, #1002', $sent['description']);

	$one = erp_edoc_parasut_invoice_payload(erp_edoc_several_orders_test_invoice(array(erp_edoc_several_orders_test_row(1))), $lines, '55');
	pg_assert_same(array('1001', '2026-12-21'), array($one['data']['attributes']['order_no'], $one['data']['attributes']['order_date']), 'one order');
	$header = erp_edoc_several_orders_test_invoice(array(), array('order_id' => 1, 'order_number' => '1001', 'order_date' => '2026-12-21'));
	unset($header['order_facts']);
	pg_assert_same($one, erp_edoc_parasut_invoice_payload($header, $lines, '55'), 'the body a header that names the order gives');
}

// The orders' shipment documents are all named and the invoice goes without
// shipment; an order with goods and no document beside them refuses.
function test_erp_edoc_several_orders_shipment_documents()
{
	$lines = array(erp_edoc_several_orders_test_line(1), erp_edoc_several_orders_test_line(2));
	$shipped = array(erp_edoc_several_orders_test_row(1, array('shipment_id' => '501')), erp_edoc_several_orders_test_row(2, array('shipment_id' => '502')));
	$payload = erp_edoc_parasut_invoice_payload(erp_edoc_several_orders_test_invoice($shipped), $lines, '55');
	pg_assert_same(false, $payload['data']['attributes']['shipment_included']);
	pg_assert_same(array(array('type' => 'shipment_documents', 'id' => '501'), array('type' => 'shipment_documents', 'id' => '502')), $payload['data']['relationships']['shipment_documents']['data']);
	pg_assert_same(array('501', '502'), erp_edoc_parasut_kept_ids(erp_edoc_several_orders_test_invoice($shipped), array())['ShipmentDocument']);

	$shipped[1]['shipment_id'] = '';
	$payload = erp_edoc_parasut_invoice_payload(erp_edoc_several_orders_test_invoice($shipped), $lines, '55');
	pg_assert_contains('#1002', $payload['error'] ?? '', 'the order without one is named');
	pg_assert_false(strpos($payload['error'] ?? '', '#1001') !== false, 'the shipped one is not');

	$shipped[1]['goods'] = false;
	$payload = erp_edoc_parasut_invoice_payload(erp_edoc_several_orders_test_invoice($shipped), $lines, '55');
	pg_assert_same(array(array('type' => 'shipment_documents', 'id' => '501')), $payload['data']['relationships']['shipment_documents']['data'] ?? null, 'an order with no counted stock needs none');

	$plain = erp_edoc_parasut_invoice_payload(erp_edoc_several_orders_test_invoice(array(erp_edoc_several_orders_test_row(1), erp_edoc_several_orders_test_row(2))), $lines, '55');
	pg_assert_false(isset($plain['data']['attributes']['shipment_included']), 'none shipped: with the shipment');
}

// Each order answers for its own lines: goods an order never took out of
// Pinegrap's count are not put back for it.
function test_erp_edoc_several_orders_stock_taken()
{
	$read = function ($what, $id) {
		return array(
			1 => array('id' => 1, 'status' => 'complete', 'inventory_restored' => 0),
			2 => array('id' => 2, 'status' => 'incomplete', 'inventory_restored' => 0),
			3 => array('id' => 3, 'status' => 'complete', 'inventory_restored' => 0),
		)[$id] ?? array();
	};
	$lines = array(
		erp_edoc_several_orders_test_line(1, array('product_id' => 7, 'quantity' => '2.0000')),
		erp_edoc_several_orders_test_line(2, array('product_id' => 7, 'quantity' => '5.0000')),
		erp_edoc_several_orders_test_line(3, array('product_id' => 7, 'quantity' => '1.0000')),
		erp_edoc_several_orders_test_line(3, array('product_id' => 9, 'quantity' => '4.0000')),
	);
	$rows = array(erp_edoc_several_orders_test_row(1), erp_edoc_several_orders_test_row(2), erp_edoc_several_orders_test_row(3));
	$invoice = erp_edoc_several_orders_test_invoice($rows);
	unset($invoice['stock_taken']);
	pg_assert_same(array(7 => 3, 9 => 4), parasut_invoice_stock_taken($invoice, $lines, $read));

	$invoice['order_facts'][0]['shipment_id'] = '501';
	pg_assert_same(array(), parasut_invoice_stock_taken($invoice, $lines, $read), 'without shipment nothing moves');
}

// The one payment day and dispatch day of the document are the last of the
// orders'; a day one of them lacks leaves the field to the issue date.
function test_erp_edoc_several_orders_sale_facts()
{
	pg_assert_same('2026-12-24', erp_edoc_last_day(array('2026-12-21', '2026-12-24', '2026-12-22')));
	pg_assert_same('', erp_edoc_last_day(array('2026-12-21', '0000-00-00')));
	pg_assert_same('', erp_edoc_last_day(array('2026-12-21', '')));
	pg_assert_same('', erp_edoc_last_day(array()));

	$rows = array(erp_edoc_several_orders_test_row(1), erp_edoc_several_orders_test_row(4), erp_edoc_several_orders_test_row(2));
	$facts = erp_edoc_orders_sale_facts(erp_edoc_several_orders_test_invoice($rows, array('is_internet_sale' => 1)));
	pg_assert_same(array('2026-12-24', '2026-12-24', 'DIGER'), array($facts['payment_date'], $facts['shipment_date'], $facts['payment_method']));

	$said = array('is_internet_sale' => 1, 'payment_date' => '2026-12-20', 'shipment_date' => '2026-12-19', 'payment_method' => 'EFT/HAVALE');
	$facts = erp_edoc_orders_sale_facts(erp_edoc_several_orders_test_invoice($rows, $said));

	foreach ($said as $field => $value) {
		pg_assert_same($value, $facts[$field], 'what the header holds stays: ' . $field);
	}

	$rows[1]['payment_date'] = '0000-00-00';
	$facts = erp_edoc_orders_sale_facts(erp_edoc_several_orders_test_invoice($rows, array('is_internet_sale' => 1)));
	pg_assert_same('0000-00-00', $facts['payment_date'], 'one day not known');

	foreach (array(erp_edoc_several_orders_test_invoice($rows), erp_edoc_several_orders_test_invoice(array($rows[0]), array('is_internet_sale' => 1)), array('order_id' => 5, 'is_internet_sale' => 1)) as $label => $invoice) {
		pg_assert_same($invoice, erp_edoc_orders_sale_facts($invoice), 'unchanged ' . $label);
	}

	$payload = erp_edoc_isbasi_invoice_payload(erp_edoc_orders_sale_facts(erp_edoc_several_orders_test_invoice(array_slice($rows, 0, 1) + array(1 => erp_edoc_several_orders_test_row(3)), array(
		'is_internet_sale' => 1, 'web_address' => 'https://example.com', 'carrier_vkn' => '9999999994', 'carrier_title' => 'Örnek Kargo A.Ş.',
	))), array(erp_edoc_several_orders_test_line(1), erp_edoc_several_orders_test_line(3)), array('party' => array(
		'title' => 'Ayşe Yılmaz', 'is_person' => true, 'tax_number' => '', 'tax_office' => '', 'email' => 'ayse@example.com',
		'address' => 'Atatürk Cad. 1', 'postcode' => '34710', 'city' => 'İstanbul', 'district' => 'Kadıköy', 'country_code' => 'TR',
	)));
	pg_assert_same('2026-12-23', $payload['eGovernmentInvoice']['eArchivePaymentDate'] ?? null, 'İşbaşı reads the last payment day');
	pg_assert_contains('#1001, #1003', json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'İşbaşı is told both orders');
}

// The carrier belongs to the shipment whose day the document states: name and
// number go together, a day nobody shipped on names no carrier, and one the
// invoice holds, a person's or its orders' own, goes first.
function test_erp_edoc_several_orders_carrier()
{
	$row = function ($id, $title, $vkn, $overrides = array()) {
		return erp_edoc_several_orders_test_row($id, $overrides + array('carrier_title' => $title, 'carrier_vkn' => $vkn));
	};
	$read = function ($rows, $header = array()) {
		$facts = erp_edoc_orders_sale_facts(erp_edoc_several_orders_test_invoice($rows, $header + array('is_internet_sale' => 1, 'web_address' => 'https://example.com')));

		return array($facts['shipment_date'], $facts['carrier_title'], $facts['carrier_vkn'], $facts['carriers_differ'] ?? '');
	};
	$first = array('Birinci Kargo', '9999999994');
	$last = array('İkinci Kargo', '1111111114');
	$both = 'Birinci Kargo (9999999994), İkinci Kargo (1111111114)';
	$rows = array($row(1, $first[0], $first[1]), $row(4, $last[0], $last[1]), $row(2, $first[0], $first[1]));

	pg_assert_same(array('2026-12-24', $last[0], $last[1], ''), $read($rows), 'the last shipment is the second order\'s');
	pg_assert_same(array('2026-12-22', $first[0], $first[1], ''), $read($rows, array('shipment_date' => '2026-12-22')), 'the day the invoice holds');
	pg_assert_same(array('2026-12-23', '', '', $both), $read($rows, array('shipment_date' => '2026-12-23')), 'a day of none of them');
	pg_assert_same(array('2026-12-24', 'Elle Kargo', '', ''), $read($rows, array('carrier_title' => 'Elle Kargo')), 'a name written by hand gets no other\'s number');
	pg_assert_same(array('2026-12-24', $first[0], $first[1], ''), $read($rows, array('carrier_title' => $first[0], 'carrier_vkn' => $first[1])), 'written by hand');

	// Three orders of different days, one of them not shipped: the issue date.
	$waiting = $rows;
	$waiting[2] = $row(2, $first[0], $first[1], array('shipment_date' => '0000-00-00'));
	pg_assert_same(array('0000-00-00', '', '', $both), $read($waiting), 'no carrier beside a day that is not its own');

	// Two carriers on the last day.
	$same_day = array($rows[0], $rows[1], $row(3, $first[0], $first[1], array('shipment_date' => '2026-12-24')));
	pg_assert_same(array('2026-12-24', '', '', $both), $read($same_day));
	$same_day[2] = $row(3, $last[0], $last[1], array('shipment_date' => '2026-12-24'));
	pg_assert_same(array('2026-12-24', $last[0], $last[1], ''), $read($same_day), 'both of the last day by one carrier');
	$same_day[2] = $row(3, '', '', array('shipment_date' => '2026-12-24'));
	pg_assert_same(array('2026-12-24', '', '', $both), $read($same_day), 'the carrier of one of the last day is not known');
	pg_assert_same(array('2026-12-22', '', '', ''), $read(array($row(1, '', ''), $row(2, '', ''))), 'none known: missing as for one order');

	// Both drivers name what is missing, and which carriers they are.
	foreach (array('parasut', 'isbasi') as $driver) {
		$missing = 'erp_edoc_' . $driver . '_document_missing';
		$invoice = erp_edoc_orders_sale_facts(erp_edoc_several_orders_test_invoice($rows, array('is_internet_sale' => 1, 'web_address' => 'https://example.com')));
		pg_assert_same(array(), $missing($invoice, 'earchive'), $driver);
		$invoice = erp_edoc_orders_sale_facts(erp_edoc_several_orders_test_invoice($waiting, array('is_internet_sale' => 1, 'web_address' => 'https://example.com')));
		pg_assert_same(array('carrier_title', 'carrier_vkn'), array_keys($missing($invoice, 'earchive')), $driver);
		pg_assert_contains($both, $missing($invoice, 'earchive')['carrier_title'], $driver);
		$invoice = erp_edoc_several_orders_test_invoice(array(), array('is_internet_sale' => 1, 'web_address' => 'https://example.com'));
		pg_assert_same(lang('Carrier'), $missing($invoice, 'earchive')['carrier_title'], $driver . ' as before');
	}
}

// Every reader of what is missing (the invoice's screen, the Workspace, the
// API, the send) is told of the orders' facts, not of the header alone.
function test_erp_edoc_several_orders_facts_reach_every_reader()
{
	$service = file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/edoc/service.php');
	$start = strpos($service, 'function erp_edoc_invoice_document_missing(');
	$body = substr($service, $start, strpos($service, "\n}\n", $start) - $start);
	pg_assert_true(strpos($body, 'erp_edoc_orders_sale_facts(') < strpos($body, "erp_edoc_call('document_missing'"));
	pg_assert_contains('erp_edoc_orders_sale_facts(', $body);

	$driver = file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/edoc/parasut.php');
	$facts = strpos($driver, '$invoice = erp_edoc_orders_sale_facts($invoice);');
	pg_assert_true(($facts !== false) && ($facts < strpos($driver, '$document_missing = erp_edoc_parasut_document_missing($invoice);')));
}

function test_erp_edoc_several_orders_mixed_sales_refuse()
{
	$both = array(erp_edoc_several_orders_test_row(1), erp_edoc_several_orders_test_row(2, array('internet' => false)));
	$mixed = erp_edoc_several_orders_test_invoice($both);
	pg_assert_true(erp_edoc_orders_mixed_refusal($mixed, 'earchive') !== '');
	pg_assert_true(erp_edoc_orders_mixed_refusal($mixed, '') !== '', 'not known yet');
	pg_assert_same('', erp_edoc_orders_mixed_refusal($mixed, 'einvoice'), 'an e-Invoice states none of it');
	$both[1]['internet'] = true;
	pg_assert_same('', erp_edoc_orders_mixed_refusal(erp_edoc_several_orders_test_invoice($both), 'earchive'));
	pg_assert_same('', erp_edoc_orders_mixed_refusal(array('order_id' => 5), 'earchive'), 'one order');
}

// A record the order screen wrote for one of the orders is held against that
// order's own part of the invoice.
function test_erp_edoc_several_orders_part_of_one_order()
{
	$invoice = erp_edoc_several_orders_test_invoice(array(erp_edoc_several_orders_test_row(1), erp_edoc_several_orders_test_row(2)));
	$lines = array(
		erp_edoc_several_orders_test_line(1),
		erp_edoc_several_orders_test_line(2, array('discount_amount' => 500, 'tax_total' => 900)),
		erp_edoc_several_orders_test_line(1, array('line_total' => 1000, 'unit_price' => 1000, 'tax_total' => 200)),
	);
	pg_assert_same(7200, erp_edoc_parasut_order_part($invoice, $lines, 1)['grand_total']);
	pg_assert_same(5400, erp_edoc_parasut_order_part($invoice, $lines, 2)['grand_total']);

	$row = erp_edoc_several_orders_test_row(2);
	pg_assert_same('No.', erp_edoc_order_said($row, 1, 'No.'), 'one order: the sentence alone');
	pg_assert_same(lang(array('string' => 'Order #{var:1}: {var:2}', 'vars' => array('1002', 'No.'))), erp_edoc_order_said($row, 2, 'No.'));
}

// Random orders put on one invoice (mixed rates, both price kinds, discounts,
// shipping): the ERP's total is the sum of the orders', and Paraşüt reaches
// it or the kurus under it that the invoice says it is lower.
function test_erp_edoc_several_orders_total_on_random_invoices()
{
	mt_srand(20261231);
	$refused = 0;
	$by_rate = function ($lines) {
		$rates = array();

		foreach ($lines as $line) {
			$rates[number_format((float) $line['tax_rate'], 3, '.', '')][] = $line;
		}

		return $rates;
	};

	for ($run = 0; $run < 400; $run++) {
		$include = $run % 2;
		$lines = array();
		$sum = 0;

		for ($count = mt_rand(2, 50), $order = 0; $order < $count; $order++) {
			$rows = array();

			for ($of = mt_rand(1, 4); $of > 0; $of--) {
				$rows[] = array(mt_rand(1, 20000), mt_rand(1, 5), array(0, 1, 10, 20)[mt_rand(0, 3)]);
			}

			$subtotal = array_sum(array_map(function ($row) {
				return $row[0] * $row[1];
			}, $rows));
			$built = prices_with_tax_parasut_test_order($rows, $include, mt_rand(0, 2) ? 0 : mt_rand(1, max(1, intdiv($subtotal, 4))), array('shipping' => mt_rand(0, 1) ? mt_rand(100, 6000) : 0));
			$one = erp_order_lines($built[0], $built[1], true, true);
			$lines = array_merge($lines, $one['lines']);

			if (!$include) {
				pg_assert_same(array(), erp_edoc_parasut_vat_shift(array_map('erp_line_at_its_price', $one['lines']))['refusal'], 'alone it goes as it is');
			}

			$sum += $one['totals']['grand_total'];
		}

		$lines = array_map('erp_line_at_its_price', $lines);
		$refused += (erp_edoc_parasut_vat_shift($lines)['refusal'] !== array()) ? 1 : 0;
		$lowered = erp_edoc_parasut_lowered_lines($lines);
		pg_assert_same(array(), erp_edoc_parasut_vat_shift($lowered['lines'])['refusal'], 'run ' . $run . ' goes');
		pg_assert_same($sum - $lowered['left'], prices_with_tax_parasut_test_total($lowered['lines']), 'run ' . $run . ' total');
		$sent = $by_rate($lowered['lines']);

		foreach ($by_rate($lines) as $rate => $of_rate) {
			$owed = 0;

			foreach ($of_rate as $line) {
				$owed += (int) $line['line_total'] - (int) ($line['discount_amount'] ?? 0) + (int) $line['tax_total'];
			}

			$less = $owed - prices_with_tax_parasut_test_total($sent[$rate]);
			pg_assert_true(($less === 0) || ($less === 1), 'run ' . $run . ' at ' . $rate . '%: never up, never more than one kurus down');
		}
	}

	pg_assert_true($refused > 0, 'some totals cannot be reached as they are');
	pg_assert_true(erp_edoc_parasut_goes_lower(array(1, 2)), 'several orders go lower');
	pg_assert_false(erp_edoc_parasut_goes_lower(array()), 'a typed invoice does not');
}

// The order screen's record of a shared invoice: it speaks before the invoice
// has gone anywhere, and Create Invoice refuses.
function test_erp_edoc_several_orders_order_screen()
{
	$row = array('full_number' => 'PGF9', 'edoc_provider' => '', 'edoc_external_id' => '', 'parasut_invoice_id' => '', 'edoc_status' => '');
	$record = parasut_order_erp_invoice_record($row);
	pg_assert_same($record, parasut_order_erp_invoice_shared($record, $row, 1), 'one order: as it was');

	$shared = parasut_order_erp_invoice_shared($record, $row, 3);
	pg_assert_same(array('state' => 'shared', 'id' => '', 'number' => 'PGF9', 'edoc_status' => '', 'shared' => true), $shared);
	$order = array('status' => 'complete', 'parasut_invoice_id' => '');
	pg_assert_contains('PGF9', parasut_order_press_refusal($order, 'invoice', $shared));
	pg_assert_same('', parasut_order_press_refusal($order, 'shipment', $shared), 'E-Shipment stays the order\'s own');
	pg_assert_contains('PGF9', parasut_order_invoice_row_badge('', false, $shared));

	$sent = array('state' => 'parasut', 'id' => '77', 'number' => 'PGF9', 'edoc_status' => 'sent');
	pg_assert_same($sent + array('shared' => true), parasut_order_erp_invoice_shared($sent, $row, 2), 'one that went keeps its state');

	$export = file_get_contents(PG_FUNCTIONS_DIR . '/edit_orders.php');
	$at = strpos($export, "case 'export_orders_for_parasut':");
	$skip = strpos($export, "if (!empty(\$parasut_erp_invoice['shared']))", $at);
	pg_assert_true(($skip !== false) && ($skip < strpos($export, '$parasut_order_ids[] =', $at)), 'the export leaves it out before it is counted');
	pg_assert_contains('#1 (PGF9), #2 (PGF9)', parasut_export_shared_text(array('#1 (PGF9)', '#2 (PGF9)')));
	pg_assert_contains('5', parasut_export_shared_text(array_fill(0, 15, '#1 (PGF9)')));
}

// The reader itself: a typed invoice and one whose header names its order
// ask as before, several orders get a row each.
function test_erp_edoc_several_orders_are_read()
{
	$out = pg_test_php_run('
define("PG_ERP_ENTRY", true);
define("PG_FUNCTIONS_DIR", $pg_dir);
$pdo = new PDO("sqlite::memory:");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
function pg_schema_has($table, $name = null) { return true; }
function lang($text) { return is_array($text) ? $text["string"] : $text; }
function db_items($sql) { return $GLOBALS["pdo"]->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_values($sql) { return $GLOBALS["pdo"]->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
function db_value($sql) { $rows = db_values($sql); return $rows ? $rows[0] : ""; }
function erp_order_internet_sale($order) { return array("is_internet_sale" => ($order["type"] === "phone") ? 0 : 1); }
function erp_order_payment_date($order) { return ((int) $order["paid_at"] > 0) ? date("Y-m-d", (int) $order["paid_at"]) : "0000-00-00"; }
$pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, order_number TEXT, order_date INT, parasut_shipment_id TEXT, parasut_invoice_id TEXT, type TEXT, paid_at INT, payment_method TEXT, transaction_id TEXT)");
$pdo->exec("CREATE TABLE products (id INTEGER PRIMARY KEY, inventory INT)");
$pdo->exec("CREATE TABLE erp_invoice_items (id INTEGER PRIMARY KEY, invoice_id INT, line_no INT, order_id INT)");
$day = mktime(12, 0, 0, 12, 25, 2026);
foreach (array(array(5, "1005", $day, "501", "", "", $day), array(6, "1006", $day + 86400, "", "77", "phone", 0)) as $order) {
	$pdo->prepare("INSERT INTO orders VALUES (?, ?, ?, ?, ?, ?, ?, \'\', \'\')")->execute($order);
}
$pdo->exec("INSERT INTO products VALUES (7, 1), (8, 0)");
$pdo->exec("INSERT INTO erp_invoice_items VALUES (1, 9, 1, 6), (2, 9, 2, 5)");
require $pg_dir . "/includes/erp/edoc/order_facts.php";
$lines = array(array("order_id" => 6, "product_id" => 8), array("order_id" => 5, "product_id" => 7));
$out["typed"] = erp_edoc_with_orders(array("id" => 1, "order_id" => 0), array(array("order_id" => 0, "product_id" => 7)));
$out["one"] = erp_edoc_with_orders(array("id" => 2, "order_id" => 5), array(array("order_id" => 0, "product_id" => 7)));
$out["given"] = erp_edoc_with_orders(array("id" => 2, "order_id" => 5, "order_number" => "given"), array());
$out["several"] = erp_edoc_with_orders(array("id" => 9, "order_id" => 0), $lines)["order_facts"];
$out["asked"] = array_column(erp_edoc_with_orders(array("id" => 9, "order_id" => 0))["order_facts"], "number");
require $pg_dir . "/includes/erp/invoice_ship_date.php";
function erp_order_shipment($order_id)
{
	return ($order_id === 6) ? array("shipment_date" => "2026-12-26", "carrier_title" => "Kargo A", "carrier_vkn" => "1") : array("shipment_date" => "0000-00-00", "carrier_title" => "", "carrier_vkn" => "");
}
$pdo->exec("CREATE TABLE erp_waybills (id INTEGER PRIMARY KEY, order_id INT, ship_date TEXT, carrier_title TEXT, carrier_vkn TEXT, status TEXT)");
$noted = function () {
	$facts = erp_edoc_orders_sale_facts(erp_edoc_with_orders(array("id" => 9, "order_id" => 0, "is_internet_sale" => 1)));

	return array($facts["shipment_date"], $facts["carrier_title"] ?? "", $facts["carrier_vkn"] ?? "");
};
$pdo->exec("INSERT INTO erp_waybills VALUES (1, 5, \'2026-12-29\', \'Kargo C\', \'3\', \'cancelled\')");
$out["cancelled note"] = $noted();
$pdo->exec("INSERT INTO erp_waybills VALUES (2, 5, \'2026-12-27\', \'Kargo B\', \'2\', \'issued\'), (3, 6, \'2026-12-30\', \'Kargo C\', \'3\', \'issued\')");
$out["note"] = $noted();
echo json_encode($out);');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('id' => 1, 'order_id' => 0), $out['typed']);
	pg_assert_same(array('id' => 2, 'order_id' => 5, 'order_number' => '1005', 'order_date' => '2026-12-25', 'order_shipment_id' => '501', 'order_parasut_invoice_id' => ''), $out['one']);
	pg_assert_same('given', $out['given']['order_number'], 'what the caller has stays');
	pg_assert_same(array(
		array('id' => 6, 'number' => '1006', 'date' => '2026-12-26', 'shipment_id' => '', 'parasut_invoice_id' => '77', 'goods' => false, 'internet' => false, 'payment_date' => '0000-00-00'),
		array('id' => 5, 'number' => '1005', 'date' => '2026-12-25', 'shipment_id' => '501', 'parasut_invoice_id' => '', 'goods' => true, 'internet' => true, 'payment_date' => '2026-12-25'),
	), $out['several']);
	pg_assert_same(array('1006', '1005'), $out['asked'], 'without the lines the database is asked');
	pg_assert_same('0000-00-00', $out['cancelled note'][0], 'a cancelled delivery note states no day');
	pg_assert_same(array('2026-12-27', 'Kargo B', '2'), $out['note'], 'a day only its delivery note holds; an order\'s own goes before its note\'s');
}
