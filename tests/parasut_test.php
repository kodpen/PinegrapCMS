<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the pure helpers of the Paraşüt client (includes/fn/parasut.php):
 * the authorization page address, the owner stamp of the sealed token, the
 * reading of the /v4/me answer, the words of a refusal and the query of the
 * e-invoice inbox's lists; and, read from the source, E-Shipment on an order
 * whose shipment document is already in Paraşüt.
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

// The authorization page names the client, the out-of-band redirect and the
// code response type; without a client id there is nothing to open.
function test_parasut_authorize_url_names_client_and_oob_redirect()
{
	$url = parasut_authorize_url('Lk-abc_123');

	pg_assert_same('https://api.parasut.com/oauth/authorize?', substr($url, 0, 40));
	pg_assert_contains('client_id=Lk-abc_123', $url);
	pg_assert_contains('redirect_uri=urn%3Aietf%3Awg%3Aoauth%3A2.0%3Aoob', $url);
	pg_assert_contains('response_type=code', $url);
	pg_assert_same('', parasut_authorize_url(''));
	pg_assert_same('', parasut_authorize_url('   '));
}

// The owner stamp follows the three values it is given; a change in any one
// of them is another owner, so a token kept for one account is never
// offered to another.
function test_parasut_token_owner_changes_with_company_client_and_user()
{
	$owner = _parasut_token_owner('123', 'client-a', 'a@example.com');

	pg_assert_same(32, strlen($owner));
	pg_assert_same($owner, _parasut_token_owner('123', 'client-a', 'a@example.com'));
	pg_assert_true($owner !== _parasut_token_owner('124', 'client-a', 'a@example.com'));
	pg_assert_true($owner !== _parasut_token_owner('123', 'client-b', 'a@example.com'));
	pg_assert_true($owner !== _parasut_token_owner('123', 'client-a', ''));
}

// /v4/me with the companies included: the user's e-mail and name, every
// company the relationship lists, named from the included records.
function test_parasut_me_parse_reads_user_and_companies()
{
	$body = array(
		'data' => array(
			'id' => '55',
			'type' => 'users',
			'attributes' => array('name' => 'Ayşe Yılmaz', 'email' => 'ayse@example.com', 'is_confirmed' => true),
			'relationships' => array(
				'companies' => array('data' => array(
					array('id' => '1001', 'type' => 'companies'),
					array('id' => '1002', 'type' => 'companies'),
				)),
				'profile' => array('data' => array('id' => '7', 'type' => 'profiles')),
			),
		),
		'included' => array(
			array('id' => '1001', 'type' => 'companies', 'attributes' => array('name' => 'Demo Şirket A.Ş.')),
			array('id' => '7', 'type' => 'profiles', 'attributes' => array()),
		),
	);

	$me = _parasut_me_parse($body);

	pg_assert_same('ayse@example.com', $me['email']);
	pg_assert_same('Ayşe Yılmaz', $me['name']);
	pg_assert_same(array('1001' => 'Demo Şirket A.Ş.', '1002' => ''), $me['companies']);
}

// An answer with no relationships or included records still reads, with no
// companies and empty strings - never a notice.
function test_parasut_me_parse_tolerates_a_bare_answer()
{
	$me = _parasut_me_parse(array('data' => array('id' => '1', 'type' => 'users')));

	pg_assert_same('', $me['email']);
	pg_assert_same('', $me['name']);
	pg_assert_same(array(), $me['companies']);

	$me = _parasut_me_parse(null);

	pg_assert_same(array(), $me['companies']);
}

// Ten requests fit in any ten seconds; the eleventh waits until the oldest
// of the last ten has left the window.
function test_parasut_throttle_wait_keeps_ten_in_ten_seconds()
{
	pg_assert_same(0.0, parasut_throttle_wait(array(), 100.0, 10, 10.0));
	pg_assert_same(0.0, parasut_throttle_wait(array_fill(0, 9, 99.0), 100.0, 10, 10.0));

	$stamps = array(91.0, 92.0, 93.0, 94.0, 95.0, 96.0, 97.0, 98.0, 99.0, 99.5);
	pg_assert_same(1.0, parasut_throttle_wait($stamps, 100.0, 10, 10.0));

	// Requests older than the window do not count.
	pg_assert_same(0.0, parasut_throttle_wait(array(80.0, 85.0, 89.0), 100.0, 3, 10.0));
	pg_assert_same(3.5, parasut_throttle_wait(array(93.5, 95.0, 99.0), 100.0, 3, 10.0));
}

// The card's status line: not connected, or how, as whom, which company and
// since when.
function test_parasut_connection_line()
{
	$none = parasut_connection_line(array('connected' => false));
	pg_assert_same('secondary', $none['tone']);

	$line = parasut_connection_line(array(
		'connected' => true, 'grant' => 'code', 'email' => 'a@example.com',
		'company_name' => 'Deneme Ltd.', 'connected_at' => mktime(17, 39, 0, 10, 19, 2026),
	));
	pg_assert_same('success', $line['tone']);
	// The connection time follows the site's date order and clock and the
	// person's zone, like every other stored time in the panel.
	pg_assert_contains('a@example.com · Deneme Ltd. · ' . get_absolute_time(array('timestamp' => mktime(17, 39, 0, 10, 19, 2026), 'format' => 'plain_text')), $line['text']);
	pg_assert_same(false, strpos($line['text'], '19.10.2026'), 'no fixed d.m.Y date');

	$bare = parasut_connection_line(array('connected' => true, 'grant' => 'password', 'email' => '', 'company_name' => '', 'connected_at' => 0));
	pg_assert_same(false, strpos($bare['text'], ' · '));
}

// An empty company box keeps the saved number (the page drawn before Connect
// holds an empty box); another number replaces it.
function test_parasut_company_id_for_save()
{
	pg_assert_same('830533', parasut_company_id_for_save('', '830533'));
	pg_assert_same('830533', parasut_company_id_for_save('  ', '830533'));
	pg_assert_same('830533', parasut_company_id_for_save(null, '830533'));
	pg_assert_same('830533', parasut_company_id_for_save(array('x'), '830533'));
	pg_assert_same('115', parasut_company_id_for_save(' 115 ', '830533'));
	pg_assert_same('', parasut_company_id_for_save('', ''));
}

// The order screen's own Paraşüt buttons give way only when the ERP is on
// and an e-document provider takes its invoices to GİB.
function test_parasut_order_documents_in_erp()
{
	pg_assert_true(_parasut_order_documents_in_erp(true, true));
	pg_assert_false(_parasut_order_documents_in_erp(true, false));
	pg_assert_false(_parasut_order_documents_in_erp(false, true));
	pg_assert_false(_parasut_order_documents_in_erp(false, false));
}

// A refusal reads in Paraşüt's own words: the title before the detail, once
// when Paraşüt repeats the detail as the title (its e-Archive answer).
function test_parasut_extract_error_says_a_repeated_title_once()
{
	$said = 'Bu firmaya ait aktif bir e-Arşiv entegrasyonu bulunmamaktadır.';

	pg_assert_same($said, _parasut_extract_error(array('http_code' => 422, 'body' => array('errors' => array(array('source' => array('pointer' => '/data/attributes/base'), 'title' => $said, 'detail' => $said))))));
	pg_assert_same('Record was not found: SalesInvoice-1', _parasut_extract_error(array('http_code' => 404, 'body' => array('errors' => array(array('title' => 'Record was not found', 'detail' => 'SalesInvoice-1'))))));
	pg_assert_same('Müşteri/tedarikçi ismi doldurulmalı | Eksik', _parasut_extract_error(array('http_code' => 422, 'body' => array('errors' => array(array('detail' => 'Müşteri/tedarikçi ismi doldurulmalı'), array('title' => 'Eksik'))))));
	pg_assert_same('Geçersiz', _parasut_extract_error(array('http_code' => 422, 'body' => array('errors' => array('Geçersiz')))));
	pg_assert_same('HTTP 500', _parasut_extract_error(array('http_code' => 500, 'body' => null)));
}

// E-Shipment needs the buyer's VKN/TCKN. Under custom_field_1/2 it is the
// order's field, the number the shipment's buyer card is opened with, and the
// refusal names that field as the order screen labels it; under "do not use"
// (the default) and tax_number it is the number the order goes by.
function test_parasut_shipment_identity_refusal_reads_the_configured_field()
{
	$number_missing = lang('The order has no VKN/TCKN and neither does its contact. Add a tax number to the order before creating a document.');
	$order = array('custom_field_1' => '10000000146', 'custom_field_2' => ' 1234567890 ');
	$empty = array('custom_field_1' => '  ', 'custom_field_2' => '');

	pg_assert_same('', _parasut_shipment_identity_refusal('do not use', $empty, '1234567890'));
	pg_assert_same('', _parasut_shipment_identity_refusal('tax_number', $empty, '1234567890'));
	pg_assert_same($number_missing, _parasut_shipment_identity_refusal('do not use', $order, ''));
	pg_assert_same($number_missing, _parasut_shipment_identity_refusal('tax_number', $order, ' '));

	pg_assert_same('', _parasut_shipment_identity_refusal('custom_field_1', $order, ''));
	pg_assert_same('', _parasut_shipment_identity_refusal('custom_field_2', $order, ''));

	$custom_1 = _parasut_shipment_identity_refusal('custom_field_1', $empty, '1234567890');
	pg_assert_contains(lang('Custom Field') . ' #1', $custom_1);
	pg_assert_false(strpos($custom_1, 'custom_field_1') !== false);
	pg_assert_false(strpos($custom_1, $number_missing) !== false);
	pg_assert_contains(lang('Custom Field') . ' #2', _parasut_shipment_identity_refusal('custom_field_2', array(), '1234567890'));
}

// The order screen's E-Shipment check gives the helper the order row and the
// number the order goes by, so each setting is judged by its own field.
function test_parasut_view_order_shipment_check_passes_the_order_and_the_contact_number()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order.php');
	$start = strpos($source, "if (isset(\$_POST['parasut_action']))");
	$end = strpos($source, "if (\$parasut_action === 'invoice')", (int) $start);
	pg_assert_true(($start !== false) && ($end !== false));
	$handler = substr($source, (int) $start, (int) $end - (int) $start);

	pg_assert_contains('_parasut_shipment_identity_refusal(', $handler);
	pg_assert_contains('$parasut_order,', $handler);
	pg_assert_contains("pg_order_tax((int) \$order_id, (int) \$parasut_contact_id)['tax_number']", $handler);

	// The screen skips the identity check for an order that keeps a shipment
	// id: parasut_create_shipment() reads that document first, refuses a
	// second one while Paraşüt holds it, and asks for the VKN/TCKN itself
	// when it clears one deleted there. The unsure mark of an unanswered
	// try is no document: the press may write one, so the number is asked.
	pg_assert_contains("&& (((string) (\$parasut_order['parasut_shipment_id'] ?? '') === '') || parasut_order_shipment_unsure(\$parasut_order['parasut_shipment_id']))", $handler);
}

// E-Shipment on an order that already holds a Paraşüt shipment id reads that
// document first (a GET with a token of its own) and, while Paraşüt holds it,
// refuses a second one before anything is written: every shipment_documents
// create takes the goods out of Paraşüt's stock again.
function test_parasut_create_shipment_refuses_an_order_already_sent()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/parasut.php');
	$start = strpos($source, 'function _parasut_create_shipment_claimed(');
	pg_assert_true($start !== false, 'parasut_create_shipment() is found');

	$end = strpos($source, "\nfunction ", (int) $start + 1);
	$body = ($end === false) ? substr($source, (int) $start) : substr($source, (int) $start, $end - (int) $start);

	$guard = strpos($body, "\$existing_shipment_id = trim((string) (\$order['parasut_shipment_id'] ?? ''));");
	$read = strpos($body, "\$stored = _parasut_stored_record_check('shipment_documents', \$existing_shipment_id);");
	$refused = strpos($body, "'This order already has a shipment document in Paraşüt (ID: {var:1}), so a second one was not created.'");

	pg_assert_true(($guard !== false) && ($read !== false) && ($guard < $read), 'the stored shipment id is read at Paraşüt');
	pg_assert_true(($refused !== false) && ($read < $refused), 'a document still there is refused after the read');

	// The read takes its own token; the press asks for one again only after the refusal.
	$check_start = strpos($source, 'function _parasut_stored_record_check(');
	$check_end = ($check_start === false) ? false : strpos($source, "\nfunction ", (int) $check_start + 1);
	$check = (($check_start !== false) && ($check_end !== false)) ? substr($source, (int) $check_start, (int) $check_end - (int) $check_start) : '';
	pg_assert_contains('parasut_get_token()', $check);

	foreach (array('_parasut_order_forget_record(', 'parasut_get_token()', 'parasut_sync_contact(', 'parasut_ensure_default_warehouse(', 'parasut_ensure_product_stock_tracking(', "_parasut_request('POST'", 'db("UPDATE orders') as $call) {
		$at = strpos($body, $call);
		pg_assert_true(($refused !== false) && ($at !== false) && ($refused < $at), 'refused before ' . $call);
	}
}

// The list reads of the e-invoice inbox send the date range with the range
// operators Paraşüt takes (eq, lt, gt, gteq, lteq, not_eq): gte and lte were
// answered 400 "'gte' is not a valid operator", so every date filter of the
// inbox showed an error over an empty table.
function test_parasut_list_params_send_the_date_range_as_gteq_and_lteq()
{
	pg_assert_same(array(
		'page[number]' => 2,
		'page[size]' => 25,
		'sort' => '-issue_date',
		'include' => 'supplier',
		'filter[issue_date][gteq]' => '2026-10-01',
		'filter[issue_date][lteq]' => '2026-10-31',
		'filter[supplier_id]' => '1074055945',
		'filter[item_type]' => 'purchase_bill',
	), parasut_list_params(array(
		'start_date' => '2026-10-01',
		'end_date' => '2026-10-31',
		'contact_id' => '1074055945',
		'item_type' => 'purchase_bill',
	), 2, 25, 'supplier', 'supplier_id'));

	$start_only = parasut_list_params(array('start_date' => '2026-10-01'), 1, 25, 'contact', 'contact_id');
	pg_assert_same('2026-10-01', $start_only['filter[issue_date][gteq]'] ?? null);
	pg_assert_false(array_key_exists('filter[issue_date][lteq]', $start_only), 'no end without an end date');
	pg_assert_same('contact', $start_only['include']);

	$end_only = parasut_list_params(array('end_date' => '2026-10-31'), 1, 25, 'contact', 'contact_id');
	pg_assert_same('2026-10-31', $end_only['filter[issue_date][lteq]'] ?? null);
	pg_assert_false(array_key_exists('filter[issue_date][gteq]', $end_only), 'no start without a start date');

	foreach (array($start_only, $end_only) as $params) {
		pg_assert_false(array_key_exists('filter[issue_date][gte]', $params), 'no gte operator');
		pg_assert_false(array_key_exists('filter[issue_date][lte]', $params), 'no lte operator');
	}

	pg_assert_same(
		'page%5Bnumber%5D=1&page%5Bsize%5D=25&sort=-issue_date&include=contact&filter%5Bissue_date%5D%5Bgteq%5D=2026-10-01',
		http_build_query($start_only)
	);
}

// A date that is not a calendar day written Y-m-d is left out: Paraşüt
// answers 400 "'issue_date' is not a date" for anything else.
function test_parasut_list_params_leave_out_a_date_parasut_would_refuse()
{
	foreach (array('', '01.10.2026', '2026-10-1', '2026-13-01', '2026-02-30', '2026-10-01..2026-10-31', array('2026-10-01')) as $value) {
		$params = parasut_list_params(array('start_date' => $value, 'end_date' => $value), 1, 25, 'supplier', 'supplier_id');
		pg_assert_false(array_key_exists('filter[issue_date][gteq]', $params), 'start left out: ' . json_encode($value));
		pg_assert_false(array_key_exists('filter[issue_date][lteq]', $params), 'end left out: ' . json_encode($value));
	}

	$params = parasut_list_params(array('start_date' => ' 2024-02-29 '), 1, 25, 'supplier', 'supplier_id');
	pg_assert_same('2024-02-29', $params['filter[issue_date][gteq]'] ?? null, 'a leap day is a day');
}

// Both list reads of the inbox build their query with that helper.
function test_parasut_list_reads_build_their_query_with_the_helper()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/parasut.php');

	foreach (array(
		'parasut_list_purchase_bills' => "parasut_list_params(\$filters, \$page, \$per_page, 'supplier', 'supplier_id')",
		'parasut_list_sales_invoices' => "parasut_list_params(\$filters, \$page, \$per_page, 'contact', 'contact_id')",
	) as $function => $call) {
		$start = strpos($source, 'function ' . $function . '(');
		pg_assert_true($start !== false, $function . '() is found');

		$end = strpos($source, "\n}\n", (int) $start);
		$body = ($end === false) ? substr($source, (int) $start) : substr($source, (int) $start, $end - (int) $start);

		pg_assert_contains($call, $body);
		pg_assert_false(strpos($body, '[gte]') !== false, $function . ' sends no gte operator');
		pg_assert_false(strpos($body, '[lte]') !== false, $function . ' sends no lte operator');
	}
}
