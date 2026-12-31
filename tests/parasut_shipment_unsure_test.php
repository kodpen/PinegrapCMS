<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the order screen's E-Shipment after a create that got no
 * answer (includes/fn/parasut.php): the unsure mark kept on
 * orders.parasut_shipment_id, the search of the buyer's shipment documents
 * of that day before the next write, the order screen's badge, and the
 * refusals of Create Invoice and the ERP's Paraşüt send while the mark is
 * there.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/clock_turn.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/accounts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/registry.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/edoc/parasut.php');

/**
 * The source of one function of a file, from its declaration to the next.
 *
 * @param string $file      Path under PG_FUNCTIONS_DIR
 * @param string $function
 * @return string
 */
function parasut_shipment_unsure_test_source($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . $file);
	$start = strpos($source, 'function ' . $function . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\nfunction ", (int) $start + 1);

	return ($end === false) ? substr($source, (int) $start) : substr($source, (int) $start, $end - (int) $start);
}

/**
 * One outgoing shipment document as GET shipment_documents lists it.
 *
 * @param string $id
 * @param array  $attributes  Laid over the order's description and day
 * @param string $contact_id
 * @return array
 */
function parasut_shipment_unsure_test_listed($id, $attributes = array(), $contact_id = '7001')
{
	return array(
		'id' => $id,
		'type' => 'shipment_documents',
		'attributes' => array_merge(array('description' => lang('Order') . ' #1180', 'issue_date' => '2026-10-22', 'inflow' => false), $attributes),
		'relationships' => array('contact' => array('data' => array('type' => 'contacts', 'id' => $contact_id))),
	);
}

/**
 * The order's shipment body as the press builds it: order #1180 of 2026-10-22.
 *
 * @return array
 */
function parasut_shipment_unsure_test_payload()
{
	return parasut_order_shipment_body(array('order_number' => '1180', 'order_date' => mktime(12, 0, 0, 10, 22, 2026)), '7001', array());
}

// The mark is the bare one Create Invoice leaves; a document's id is not.
function test_parasut_order_shipment_unsure_reads_the_mark()
{
	pg_assert_true(parasut_order_shipment_unsure(ERP_EDOC_PARASUT_UNSURE));
	pg_assert_true(parasut_order_shipment_unsure(' ' . ERP_EDOC_PARASUT_UNSURE . ' '));
	pg_assert_false(parasut_order_shipment_unsure(''));
	pg_assert_false(parasut_order_shipment_unsure('51234'));
	pg_assert_false(parasut_order_shipment_unsure(null));
}

// What the column keeps after the POST: the id, nothing after Paraşüt's
// refusal (a 4xx wrote nothing), the mark when the answer leaves it open.
function test_parasut_order_shipment_id_after_create()
{
	pg_assert_same('51234', parasut_order_shipment_id_after_create(array('http_code' => 201, 'body' => array('data' => array('id' => '51234')))));
	pg_assert_same('', parasut_order_shipment_id_after_create(array('http_code' => 422, 'body' => array('errors' => array(array('title' => 'Geçersiz'))))));
	pg_assert_same('', parasut_order_shipment_id_after_create(array('http_code' => 429, 'body' => null)));
	pg_assert_same(ERP_EDOC_PARASUT_UNSURE, parasut_order_shipment_id_after_create(array('http_code' => 0, 'body' => null, 'error' => 'Operation timed out')));
	pg_assert_same(ERP_EDOC_PARASUT_UNSURE, parasut_order_shipment_id_after_create(array('http_code' => 502, 'body' => null)));
	pg_assert_same(ERP_EDOC_PARASUT_UNSURE, parasut_order_shipment_id_after_create(array('http_code' => 201, 'body' => array('data' => array()))));
}

// The body carries the order's description and day: the search reads them.
function test_parasut_order_shipment_body()
{
	$body = parasut_order_shipment_body(array('order_number' => '1180', 'order_date' => mktime(12, 0, 0, 10, 22, 2026)), '7001', array(array('type' => 'stock_movements')));

	pg_assert_same('shipment_documents', $body['data']['type']);
	pg_assert_same(lang('Order') . ' #1180', $body['data']['attributes']['description']);
	pg_assert_same('2026-10-22', $body['data']['attributes']['issue_date']);
	pg_assert_false($body['data']['attributes']['inflow'], 'outgoing');
	pg_assert_same('7001', $body['data']['relationships']['contact']['data']['id']);
	pg_assert_same(1, count($body['data']['relationships']['stock_movements']['data']));

	list($day, $today) = pg_test_in_one(PG_TEST_ONE_DAY, function () {
		return array(date('Y-m-d'), parasut_order_shipment_body(array('order_number' => '1', 'order_date' => 0), '7001', array()));
	});
	pg_assert_same($day, $today['data']['attributes']['issue_date'], 'no order date: today');
}

// Only the order's outgoing document of that day and buyer matches; a stock
// seed (incoming), another order, another day or another buyer does not.
function test_parasut_order_shipment_matches()
{
	$body = array('data' => array(
		parasut_shipment_unsure_test_listed('9001'),
		parasut_shipment_unsure_test_listed('9002', array('inflow' => true)),
		parasut_shipment_unsure_test_listed('9003', array('description' => lang('Order') . ' #1181')),
		parasut_shipment_unsure_test_listed('9004', array('issue_date' => '2026-10-23')),
		parasut_shipment_unsure_test_listed('9005', array(), '7002'),
		'not a record',
		array('attributes' => array()),
	));

	pg_assert_same(array('9001'), array_map('strval', array_keys(parasut_order_shipment_matches($body, parasut_shipment_unsure_test_payload(), '7001'))));

	$no_contact = parasut_shipment_unsure_test_listed('9006');
	unset($no_contact['relationships']);
	pg_assert_same(array('9006'), array_map('strval', array_keys(parasut_order_shipment_matches(array('data' => array($no_contact)), parasut_shipment_unsure_test_payload(), '7001'))), 'a contact not listed is kept in');
}

// The search asks for the buyer's documents of the day, newest first, page
// by page, and matches every item itself.
function test_parasut_order_shipment_find_reads_the_contact_s_documents_of_the_day()
{
	$asked = array();
	$get = function ($path) use (&$asked) {
		$asked[] = $path;
		return array('http_code' => 200, 'raw' => '{}', 'body' => array(
			'data' => (count($asked) === 2) ? array(parasut_shipment_unsure_test_listed('9001')) : array(parasut_shipment_unsure_test_listed('8990', array('description' => lang('Order') . ' #1179'))),
			'meta' => array('total_pages' => 3),
		));
	};

	$found = parasut_order_shipment_find(parasut_shipment_unsure_test_payload(), '7001', $get);

	pg_assert_same('', $found['error']);
	pg_assert_same(array('9001'), array_map('strval', array_keys($found['records'])), 'found on the second page');
	pg_assert_same(3, count($asked), 'every page read');
	pg_assert_contains('/shipment_documents?filter[contact_id]=7001&filter[issue_date]=2026-10-22&sort=-id', $asked[0]);
	pg_assert_contains('&page[number]=2&page[size]=' . ERP_EDOC_PARASUT_PAGE_SIZE, $asked[1]);
}

// None found is an answer (the press then writes the document); a page
// Paraşüt does not answer, or pages left unread with nothing matched, is
// not, and the mark stays.
function test_parasut_order_shipment_find_tells_none_from_unknown()
{
	$none = parasut_order_shipment_find(parasut_shipment_unsure_test_payload(), '7001', function ($path) {
		return array('http_code' => 200, 'raw' => '{}', 'body' => array('data' => array(), 'meta' => array('total_pages' => 1)));
	});
	pg_assert_same(array('records' => array(), 'error' => ''), $none, 'none written');

	$timeout = parasut_order_shipment_find(parasut_shipment_unsure_test_payload(), '7001', function ($path) {
		return array('http_code' => 0, 'body' => null, 'raw' => '', 'curl_error' => 'Operation timed out after 30001 milliseconds');
	});
	pg_assert_same(array(), $timeout['records']);
	pg_assert_contains('Operation timed out', $timeout['error'], 'no answer to the search');

	$refused = parasut_order_shipment_find(parasut_shipment_unsure_test_payload(), '7001', function ($path) {
		return array('http_code' => 400, 'body' => array('errors' => array(array('title' => 'Bad filter'))), 'raw' => '{}');
	});
	pg_assert_true($refused['error'] !== '', 'a refused search');

	$pages = 0;
	$crowded = parasut_order_shipment_find(parasut_shipment_unsure_test_payload(), '7001', function ($path) use (&$pages) {
		$pages++;
		return array('http_code' => 200, 'raw' => '{}', 'body' => array('data' => array(), 'meta' => array('total_pages' => 999)));
	});
	pg_assert_same((int) ERP_EDOC_PARASUT_FIND_PAGES, $pages, 'stops at the page limit');
	pg_assert_true($crowded['error'] !== '', 'pages left unread');
}

// The order screen's badge: "Sent" with the id, a warning for the mark, never
// the mark shown as an id; nothing for an order with no document.
function test_parasut_order_shipment_status_badge()
{
	$sent = parasut_order_shipment_status_badge('51234');
	pg_assert_contains(lang('Sent') . '</span>', $sent);
	pg_assert_contains(lang('Parasut ID') . ': 51234', $sent);
	pg_assert_contains('ms-1', parasut_order_shipment_status_badge('51234', true));

	foreach (array(false, true) as $in_button) {
		$unsure = parasut_order_shipment_status_badge(ERP_EDOC_PARASUT_UNSURE, $in_button);
		pg_assert_contains('theme-warning', $unsure);
		pg_assert_contains(h(lang('Check Paraşüt')), $unsure);
		pg_assert_false(strpos($unsure, lang('Sent') . '</span>') !== false, 'never Sent');
		pg_assert_false(strpos($unsure, lang('Parasut ID')) !== false, 'the mark is no id');
	}

	pg_assert_same('', parasut_order_shipment_status_badge(''));
}

// Create Invoice and the ERP's send refuse while the mark is there, and
// say nothing otherwise.
function test_parasut_shipment_unsure_refusals()
{
	pg_assert_same('', parasut_order_shipment_unsure_refusal(''));
	pg_assert_same('', parasut_order_shipment_unsure_refusal('51234'));
	pg_assert_contains('E-Shipment', parasut_order_shipment_unsure_refusal(ERP_EDOC_PARASUT_UNSURE));

	pg_assert_same('', erp_edoc_parasut_legacy_shipment_refusal(''));
	pg_assert_same('', erp_edoc_parasut_legacy_shipment_refusal('51234'));
	pg_assert_contains('E-Shipment', erp_edoc_parasut_legacy_shipment_refusal(ERP_EDOC_PARASUT_UNSURE));
	pg_assert_same(array(), erp_edoc_parasut_order_shipment_ids(array('order_id' => 5, 'order_shipment_id' => ERP_EDOC_PARASUT_UNSURE)), 'the mark names no document');
}

// E-Shipment marks the order before the POST, keeps the mark only for an
// unsure answer, and with the mark searches before any stock is seeded or
// any document written; a kept mark is never read as a record.
function test_parasut_create_shipment_marks_and_searches()
{
	$body = parasut_shipment_unsure_test_source('/includes/fn/parasut.php', '_parasut_create_shipment_claimed');
	$mark = strpos($body, "parasut_shipment_id = '\" . escape(ERP_EDOC_PARASUT_UNSURE)");
	$post = strpos($body, "_parasut_request('POST'");
	$after = strpos($body, 'parasut_order_shipment_id_after_create($result)');
	$search = strpos($body, '$found = parasut_order_shipment_find(');
	$contact = strpos($body, 'parasut_sync_contact(');

	pg_assert_true(($mark !== false) && ($post !== false) && ($mark < $post), 'marked before the POST');
	pg_assert_true(($after !== false) && ($post < $after), 'the answer read after');
	pg_assert_contains('if ($shipment_id !== ERP_EDOC_PARASUT_UNSURE) {', $body);
	pg_assert_true(($search !== false) && ($contact < $search), 'searched with the buyer card');

	foreach (array('$warehouse_result = parasut_ensure_default_warehouse(', '$sync = parasut_sync_product(', '$ensure = parasut_ensure_product_stock_tracking(') as $call) {
		pg_assert_true($search < strpos($body, $call), 'searched before ' . $call);
	}

	pg_assert_contains("if ((\$existing_shipment_id !== '') && !\$shipment_unsure) {", $body);
}

// Create Invoice refuses the mark before its token and any write; the
// ERP's send refuses it before the buyer's card.
function test_parasut_shipment_unsure_refused_before_any_write()
{
	$invoice = parasut_shipment_unsure_test_source('/includes/fn/parasut.php', '_parasut_create_invoice_claimed');
	$refusal = strpos($invoice, 'parasut_order_shipment_unsure_refusal(');
	pg_assert_true(($refusal !== false) && ($refusal < strpos($invoice, 'parasut_get_token()')), 'Create Invoice: before the token');

	$send = parasut_shipment_unsure_test_source('/includes/erp/edoc/parasut.php', 'erp_edoc_parasut_send_invoice');
	$refusal = strpos($send, 'erp_edoc_parasut_legacy_shipment_refusal(');
	$contact = strpos($send, 'erp_edoc_parasut_contact_for(');
	pg_assert_true(($refusal !== false) && ($contact !== false) && ($refusal < $contact), 'ERP send: before the buyer card');
}
