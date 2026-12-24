<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pure parts of the İşbaşı e-document driver
 * (includes/erp/edoc/isbasi.php): how a line's discount is sent, so that
 * İşbaşı works the line out to the ERP's figure, and how the invoice's
 * description names the order.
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

require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/registry.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/isbasi.php');

// A line with a campaign discount goes with the amount of both discounts
// (the ERP takes the campaign first and the typed rate from what is left);
// a line whose only discount is the typed rate goes with the rate, as
// before; a line without one with neither.
function test_erp_edoc_isbasi_line_discount()
{
	pg_assert_same(array('rate' => 0.0, 'value' => 145.0), erp_edoc_isbasi_line_discount(array('discount_rate' => 5, 'offer_discount_rate' => 10, 'discount_amount' => 14500)), 'campaign and typed discount: the amount');
	pg_assert_same(array('rate' => 0.0, 'value' => 100.0), erp_edoc_isbasi_line_discount(array('discount_rate' => 0, 'offer_discount_rate' => 10, 'discount_amount' => 10000)), 'campaign alone: the amount');
	pg_assert_same(array('rate' => 5.0, 'value' => 0.0), erp_edoc_isbasi_line_discount(array('discount_rate' => 5, 'offer_discount_rate' => 0, 'discount_amount' => 5000)), 'typed rate alone: the rate');
	pg_assert_same(array('rate' => 5.0, 'value' => 0.0), erp_edoc_isbasi_line_discount(array('discount_rate' => 5, 'discount_amount' => 5000)), 'a line without the campaign column');
	pg_assert_same(array('rate' => 0.0, 'value' => 0.0), erp_edoc_isbasi_line_discount(array('discount_rate' => 0, 'discount_amount' => 0)), 'no discount');
	pg_assert_same(array('rate' => 0.0, 'value' => 12.34), erp_edoc_isbasi_line_discount(array('discount_rate' => 0, 'discount_amount' => 1234)), 'an amount typed as such');
}

// An invoice row as erp_edoc_isbasi_send_invoice() hands it to the payload,
// a person's card passed in (no account lookup) and a line with no product
// (no SKU lookup).
function erp_edoc_isbasi_test_description($invoice_overrides)
{
	$invoice = array_merge(array(
		'id' => 9, 'direction' => 'sales', 'doc_type' => 'invoice', 'invoice_type' => 'SATIS',
		'full_number' => 'PGF2026000000009', 'account_id' => 7, 'order_id' => 0,
		'issue_date' => '2026-10-19', 'currency' => 'TRY', 'exchange_rate' => '1.000000', 'is_internet_sale' => 0,
	), $invoice_overrides);

	$party = array(
		'title' => 'Ayşe Yılmaz', 'is_person' => true, 'tax_number' => '', 'tax_office' => '', 'email' => 'ayse@example.com',
		'address' => 'Atatürk Cad. 1', 'postcode' => '34710', 'city' => 'İstanbul', 'district' => 'Kadıköy', 'country_code' => 'TR',
	);

	$lines = array(
		array('product_id' => 0, 'description' => 'Hizmet', 'quantity' => '1.0000', 'unit_price' => 50000, 'discount_rate' => '0.000', 'discount_amount' => 0,
			'tax_rate' => '20.000', 'unit_code' => 'C62', 'withholding_rate' => '0.000', 'withholding_code' => '', 'vat_exemption_code' => ''),
	);

	$payload = erp_edoc_isbasi_invoice_payload($invoice, $lines, array('party' => $party));

	return isset($payload['description']) ? $payload['description'] : 'error: ' . (isset($payload['error']) ? $payload['error'] : '?');
}

// The order is named by the number its buyer and the panel know
// (orders.order_number), not by its row id; an order without a number, and
// an invoice without an order, carry the invoice number alone.
function test_erp_edoc_isbasi_invoice_description_order_number()
{
	$description = erp_edoc_isbasi_test_description(array('order_id' => 438, 'order_number' => '1172'));
	pg_assert_contains('PGF2026000000009 / ', $description);
	pg_assert_contains('1172', $description, 'the order number');
	pg_assert_false(strpos($description, '438') !== false, 'no row id in the description');

	pg_assert_same('PGF2026000000009', erp_edoc_isbasi_test_description(array('order_id' => 438, 'order_number' => '')), 'an order without a number');
	pg_assert_same('PGF2026000000009', erp_edoc_isbasi_test_description(array('order_id' => 438, 'order_number' => '  ')), 'a blank number');
	pg_assert_same('PGF2026000000009', erp_edoc_isbasi_test_description(array('order_id' => 0, 'order_number' => '1172')), 'no order');
	pg_assert_same('PGF2026000000009', erp_edoc_isbasi_test_description(array()), 'no order at all');
}

// A product goes to İşbaşı under PG-<id>, whatever its SKU and its image
// block say. A line with VAT withholding gets a product card of its own,
// named by the code and the rate: İşbaşı reads the withholding from the
// card, and a card keeps what the first line that named it carried.
function test_erp_edoc_isbasi_item_code()
{
	pg_assert_same('', erp_edoc_isbasi_item_code(0), 'a line without a product: no code');
	pg_assert_same('PG-12', erp_edoc_isbasi_item_code(12), 'a product');
	pg_assert_same('PG-12', erp_edoc_isbasi_item_code(12, '624', 0), 'a code without a rate is no withholding');
	pg_assert_same('PG-12-T616-50', erp_edoc_isbasi_item_code(12, '616', '50.000'), 'a product with withholding');
	pg_assert_same('PG-T624-20', erp_edoc_isbasi_item_code(0, '624', 20), 'a line without a product, with withholding');
	pg_assert_same('PG-T650-45.5', erp_edoc_isbasi_item_code(0, '650', 45.5), 'a rate with a fraction');
	pg_assert_true(mb_strlen(erp_edoc_isbasi_item_code(4294967295, '624', 45.55)) <= 50, 'the longest code fits');
}

// An erp_invoice_items row of a product.
function erp_edoc_isbasi_test_line($overrides = array())
{
	return array_merge(array('product_id' => 12, 'description' => 'Kupa', 'quantity' => '2.0000', 'unit_price' => 50000, 'discount_rate' => '0.000', 'discount_amount' => 0,
		'tax_rate' => '20.000', 'unit_code' => 'C62', 'withholding_rate' => '0.000', 'withholding_code' => '', 'vat_exemption_code' => ''), $overrides);
}

// The SKU stands in the line's description, whole, and is not said twice.
function test_erp_edoc_isbasi_line_names_the_sku()
{
	$detail = erp_edoc_isbasi_line_detail(erp_edoc_isbasi_test_line(), 'MUG-1');
	pg_assert_same('PG-12', $detail['productDetail']['itemCode'], 'the code is not the SKU');
	pg_assert_same('MUG-1', $detail['description'], 'the SKU on the line');
	pg_assert_same('Kupa', $detail['name'], 'the name as it stands on the invoice');

	pg_assert_same('', erp_edoc_isbasi_line_detail(erp_edoc_isbasi_test_line(array('description' => 'Kupa MUG-1')), 'MUG-1')['description'], 'an SKU the name already says');

	$long = str_repeat('Şß漢', 30);
	$detail = erp_edoc_isbasi_line_detail(erp_edoc_isbasi_test_line(array('withholding_code' => '624', 'withholding_rate' => '20.000')), $long);
	pg_assert_same($long, $detail['description'], 'a long, non-Latin SKU is whole');
	pg_assert_same('PG-12-T624-20', $detail['productDetail']['itemCode'], 'and touches no code');
	pg_assert_same('624', $detail['productDetail']['withholding']['code']);

	$detail = erp_edoc_isbasi_line_detail(erp_edoc_isbasi_test_line(array('product_id' => 0)));
	pg_assert_same('', $detail['description'], 'a line without a product names none');
	pg_assert_same('', $detail['productDetail']['itemCode']);
}

// products.code is the product's image block (HTML): no driver sends it.
function test_erp_edoc_drivers_never_read_the_image_block_as_a_code()
{
	foreach (array('includes/erp/edoc/isbasi.php', 'includes/erp/edoc/parasut.php', 'includes/fn/parasut.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_true($source !== '', $file);
		pg_assert_same(0, preg_match('/SELECT[^;"]*\bcode\b[^;"]*FROM products\b/', $source), $file . ' selects no products.code');
	}
}

// A provider's code of a product, and the SKU beside a line's text.
function test_erp_edoc_product_code_and_line_sku()
{
	pg_assert_same('PG-7', erp_edoc_product_code('7'));
	pg_assert_same('', erp_edoc_product_code(0));

	pg_assert_same('MUG-1', erp_edoc_line_sku('Mug', ' MUG-1 '));
	pg_assert_same('', erp_edoc_line_sku('Mug (mug-1)', 'MUG-1'), 'whatever its case');
	pg_assert_same('MUG-1', erp_edoc_line_sku('Mug MUG-10', 'MUG-1'), 'part of another code is not it');
	pg_assert_same('', erp_edoc_line_sku('Çay ÇAY/3', 'çay/3'), 'non-ASCII letters');
	pg_assert_same('', erp_edoc_line_sku('Mug', ''));
}

// A product that went out under its image block gets a new card: named until
// it has gone once under its own code.
function test_erp_edoc_isbasi_new_cards_are_named_once()
{
	$line = array('product_id' => 12, 'description' => 'Kupa', 'withholding_code' => '', 'withholding_rate' => '0.000');
	$sent = function ($first, $last, $overrides = array()) use ($line) {
		return array(array_merge($line, array('first_sent' => $first, 'last_sent' => $last), $overrides));
	};

	pg_assert_same(array(), erp_edoc_isbasi_new_cards(array($line), array(), 0), 'never sent: no old card');
	pg_assert_same(array('Kupa'), erp_edoc_isbasi_new_cards(array($line, $line), $sent(100, 200), 0), 'sent before, nothing since the change: once per product');
	pg_assert_same(array('Kupa'), erp_edoc_isbasi_new_cards(array($line), $sent(100, 200), 300), 'other products have gone since');
	pg_assert_same(array(), erp_edoc_isbasi_new_cards(array($line), $sent(100, 300), 300), 'this one has gone since');
	pg_assert_same(array(), erp_edoc_isbasi_new_cards(array($line), $sent(300, 400), 300), 'first sent after the change');
	pg_assert_same(array(), erp_edoc_isbasi_new_cards(array($line), $sent(100, 200, array('withholding_code' => '624', 'withholding_rate' => '20.000')), 300), 'the old card is the withholding one');
}

// An internet-sale invoice with the given carrier, through the payload.
function erp_edoc_isbasi_test_internet_sale($carrier_vkn, $carrier_title)
{
	$invoice = array(
		'id' => 9, 'direction' => 'sales', 'doc_type' => 'invoice', 'invoice_type' => 'SATIS',
		'full_number' => 'PGF2026000000009', 'account_id' => 7, 'order_id' => 0,
		'issue_date' => '2026-10-19', 'currency' => 'TRY', 'exchange_rate' => '1.000000', 'is_internet_sale' => 1,
		'shipment_date' => '2026-10-20', 'payment_date' => '2026-10-18', 'payment_method' => 'KREDIKARTI/BANKAKARTI',
		'web_address' => 'https://example.com', 'carrier_vkn' => $carrier_vkn, 'carrier_title' => $carrier_title,
	);

	$party = array(
		'title' => 'Ayşe Yılmaz', 'is_person' => true, 'tax_number' => '', 'tax_office' => '', 'email' => 'ayse@example.com',
		'address' => 'Atatürk Cad. 1', 'postcode' => '34710', 'city' => 'İstanbul', 'district' => 'Kadıköy', 'country_code' => 'TR',
	);

	$lines = array(
		array('product_id' => 0, 'description' => 'Hizmet', 'quantity' => '1.0000', 'unit_price' => 50000, 'discount_rate' => '0.000', 'discount_amount' => 0,
			'tax_rate' => '20.000', 'unit_code' => 'C62', 'withholding_rate' => '0.000', 'withholding_code' => '', 'vat_exemption_code' => ''),
	);

	return erp_edoc_isbasi_invoice_payload($invoice, $lines, array('party' => $party));
}

// What İşbaşı reads on an internet sale: the payment date as the date alone,
// a company carrier by its title, a person carrier by name and surname.
function test_erp_edoc_isbasi_internet_sale_fields()
{
	$payload = erp_edoc_isbasi_test_internet_sale('9999999994', 'Örnek Kargo A.Ş.');
	pg_assert_same('2026-10-18', $payload['eGovernmentInvoice']['eArchivePaymentDate'] ?? null, 'the payment date alone');
	pg_assert_same(3, $payload['eGovernmentInvoice']['invoiceTypeForEinvoice'] ?? null, 'internet sale');
	pg_assert_same(1, $payload['shipmentAgentItem']['firmType'] ?? null, 'a VKN carrier is a company');
	pg_assert_same('Örnek Kargo A.Ş.', $payload['shipmentAgentItem']['title'] ?? null, 'a company carrier carries its title');

	$payload = erp_edoc_isbasi_test_internet_sale('10000000146', 'Ali Veli');
	pg_assert_same(0, $payload['shipmentAgentItem']['firmType'] ?? null, 'a TCKN carrier is a person');
	pg_assert_same('Ali', $payload['shipmentAgentItem']['name'] ?? null, 'first name');
	pg_assert_same('Veli', $payload['shipmentAgentItem']['surName'] ?? null, 'surname');
	pg_assert_false(isset($payload['shipmentAgentItem']['title']), 'a person carrier goes by name');
}

// A withholding line without a product goes with the card code that names
// its withholding; a plain line beside it keeps none.
function test_erp_edoc_isbasi_withholding_line_item_code()
{
	$invoice = array(
		'id' => 9, 'direction' => 'sales', 'doc_type' => 'invoice', 'invoice_type' => 'TEVKIFAT',
		'full_number' => 'PGF2026000000009', 'account_id' => 7, 'order_id' => 0,
		'issue_date' => '2026-10-19', 'currency' => 'TRY', 'exchange_rate' => '1.000000', 'is_internet_sale' => 0,
	);
	$party = array(
		'title' => 'Örnek Ltd', 'is_person' => false, 'tax_number' => '9999999994', 'tax_office' => 'Kadıköy', 'email' => '',
		'address' => 'Atatürk Cad. 1', 'postcode' => '34710', 'city' => 'İstanbul', 'district' => 'Kadıköy', 'country_code' => 'TR',
	);
	$lines = array(
		array('product_id' => 0, 'description' => 'Taşıma', 'quantity' => '1.0000', 'unit_price' => 50000, 'discount_rate' => '0.000', 'discount_amount' => 0,
			'tax_rate' => '20.000', 'unit_code' => 'C62', 'withholding_rate' => '20.000', 'withholding_code' => '624', 'vat_exemption_code' => ''),
		array('product_id' => 0, 'description' => 'Ambalaj', 'quantity' => '1.0000', 'unit_price' => 1000, 'discount_rate' => '0.000', 'discount_amount' => 0,
			'tax_rate' => '20.000', 'unit_code' => 'C62', 'withholding_rate' => '0.000', 'withholding_code' => '', 'vat_exemption_code' => ''),
	);

	$payload = erp_edoc_isbasi_invoice_payload($invoice, $lines, array('party' => $party));
	pg_assert_same('PG-T624-20', $payload['salesInvoiceDetails'][0]['productDetail']['itemCode'] ?? null, 'the withholding line');
	pg_assert_same(array('code' => '624', 'rateText' => '2/10'), $payload['salesInvoiceDetails'][0]['productDetail']['withholding'] ?? null, 'its withholding');
	pg_assert_same('', $payload['salesInvoiceDetails'][1]['productDetail']['itemCode'] ?? null, 'the plain line');
	pg_assert_same(4, $payload['eGovernmentInvoice']['eGovernmentType'] ?? null, 'TEVKIFAT');
}

// The outgoing e-document list, read when the invoice's own record gave no
// ETTN. When that record could not be read at all (İşbaşı answered 500, say)
// and the list does not carry the document, nothing is known: the question
// fails with İşbaşı's words instead of calling a draft "sent" (which hid the
// hand-over button) or a failed hand-over a success.
function test_erp_edoc_isbasi_poll_list_read()
{
	$out = array('success' => false, 'status' => 'sent', 'gib_uuid' => '', 'gib_number' => '', 'kind' => '', 'message' => '', 'error' => '', 'party' => array());
	$rows = array(
		array('salesInvoiceId' => '1966', 'invoiceId' => 'REE2026000000172', 'uuId' => 'A7E0F552', 'status' => 'Başarıyla tamamlandı'),
	);

	$unread = erp_edoc_isbasi_poll_list_read($out, array(), '1966', '', false, 'Internal Server Error');
	pg_assert_false($unread['success'], 'record unread, list without it: no answer');
	pg_assert_same('Internal Server Error', $unread['error'], 'İşbaşı\'s words');

	$other = erp_edoc_isbasi_poll_list_read($out, array(array('salesInvoiceId' => '7', 'invoiceId' => 'REE1', 'status' => 'Başarılı')), '1966', '', false, 'HTTP 502');
	pg_assert_false($other['success'], 'another document in the list is no answer');

	$found = erp_edoc_isbasi_poll_list_read($out, $rows, '1966', '', false, 'HTTP 502');
	pg_assert_true($found['success'], 'record unread, but the list has it');
	pg_assert_same('accepted', $found['status']);
	pg_assert_same('A7E0F552', $found['gib_uuid']);

	$by_number = erp_edoc_isbasi_poll_list_read($out, array(array('invoiceId' => 'ree2026000000172', 'status' => 'Reddedildi')), '1966', 'REE2026000000172', false, '');
	pg_assert_same('rejected', $by_number['status'], 'matched by the GİB number');

	$draft = array('status' => 'created') + $out;
	$read = erp_edoc_isbasi_poll_list_read($draft, array(), '1966', '', true, '');
	pg_assert_true($read['success'], 'the record was read: its answer stands');
	pg_assert_same('created', $read['status'], 'a draft stays a draft');
}

// İşbaşı writes its states in capitals ("HENÜZ İŞLENMEDİ"), and PCRE folds
// neither the dotted İ to i nor I to the dotless ı: "BAŞARISIZ" read as a
// success and "İPTAL EDİLDİ" as nothing at all. The words are folded to
// plain lower-case letters before they are read.
function test_erp_edoc_isbasi_words_status()
{
	pg_assert_same('error', erp_edoc_isbasi_words_status('BAŞARISIZ'), 'failed, in capitals');
	pg_assert_same('error', erp_edoc_isbasi_words_status('İşlem başarısız'), 'failed, in lower case');
	pg_assert_same('rejected', erp_edoc_isbasi_words_status('İPTAL EDİLDİ'), 'cancelled, in capitals');
	pg_assert_same('rejected', erp_edoc_isbasi_words_status('REDDEDİLDİ'), 'rejected, in capitals');
	pg_assert_same('rejected', erp_edoc_isbasi_words_status('', 'ALICI REDDETTİ'), 'a reject note');
	pg_assert_same('error', erp_edoc_isbasi_words_status('HATALI'), 'in error');
	pg_assert_same('accepted', erp_edoc_isbasi_words_status('BAŞARIYLA TAMAMLANDI'), 'done, in capitals');
	pg_assert_same('accepted', erp_edoc_isbasi_words_status('Kabul edildi'), 'accepted');
	pg_assert_same('', erp_edoc_isbasi_words_status('HENÜZ İŞLENMEDİ'), 'still waiting');
	pg_assert_same('', erp_edoc_isbasi_words_status('İşlem Bekliyor.'), 'still waiting');

	pg_assert_true(erp_edoc_isbasi_words_error('BAŞARISIZ'), 'description: failed, in capitals');
	pg_assert_true(erp_edoc_isbasi_words_error('Hatalı (Sistemdeki kesinti)'), 'description: in error');
	pg_assert_false(erp_edoc_isbasi_words_error('GİB\'E GÖNDERİLECEK'), 'description: waiting');

	$out = array('success' => false, 'status' => 'sent', 'gib_uuid' => '', 'gib_number' => '', 'kind' => '', 'message' => '', 'error' => '', 'party' => array());
	$failed = erp_edoc_isbasi_poll_list_read($out, array(array('salesInvoiceId' => '1966', 'status' => 'BAŞARISIZ')), '1966', '', true, '');
	pg_assert_same('error', $failed['status'], 'the list: a failed document is no accepted one');
}

// An e-Archive invoice İşbaşı has processed and now reports isCancellable
// false is past the cancellation window: the press answers with the way out
// (the consumer's signed return section) instead of sending the operator
// back to İşbaşı's screen, which no longer cancels it. A missing flag, an
// invoice not yet processed, an e-Invoice or a cancelled one is no such answer.
function test_erp_edoc_isbasi_earchive_window_closed()
{
	$base = array('isCancelled' => false, 'isCancellable' => false, 'eGovernmentInvoice' => array('invoiceTypeForEinvoice' => 2, 'eStatus' => 10, 'isSended' => true));

	pg_assert_true(erp_edoc_isbasi_earchive_window_closed($base), 'processed e-Archive, not cancellable: closed');
	pg_assert_true(erp_edoc_isbasi_earchive_window_closed(array('isCancellable' => 'false') + $base), 'flag as text');
	pg_assert_true(erp_edoc_isbasi_earchive_window_closed(array('eGovernmentInvoice' => array('invoiceTypeForEinvoice' => 3, 'eStatus' => 10)) + $base), 'internet sale e-Archive');
	pg_assert_false(erp_edoc_isbasi_earchive_window_closed(array('isCancellable' => true) + $base), 'still cancellable');
	$no_flag = $base;
	unset($no_flag['isCancellable']);
	pg_assert_false(erp_edoc_isbasi_earchive_window_closed($no_flag), 'no flag: nothing is known');
	pg_assert_false(erp_edoc_isbasi_earchive_window_closed(array('eGovernmentInvoice' => array('invoiceTypeForEinvoice' => 2, 'eStatus' => 4)) + $base), 'not processed yet');
	pg_assert_false(erp_edoc_isbasi_earchive_window_closed(array('eGovernmentInvoice' => array('invoiceTypeForEinvoice' => 1, 'eStatus' => 10)) + $base), 'an e-Invoice');
	pg_assert_false(erp_edoc_isbasi_earchive_window_closed(array('isCancelled' => true) + $base), 'cancelled already');
}
