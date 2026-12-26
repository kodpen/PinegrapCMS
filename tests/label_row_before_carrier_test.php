<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the row a shipping label has before its carrier label service is
 * asked: a label that may have been bought is always on record, so no run
 * asks for it again, a refusal leaves nothing behind, and nothing takes the
 * waiting row for a label.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/label_row_before_carrier.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');

use pg_label_row as l;

// An answer of the service, or null where PHP has no SQLite.
function _label_row_start($kind)
{
	$answers = array(
		'made' => array('success' => true, 'reference' => 'SHP-1', 'tracking_number' => 'TR12345678', 'barcode' => 'B1'),
		'refused' => array('success' => false, 'error' => 'No such district.'),
		'unclear' => array('success' => false, 'unclear' => true, 'error' => 'Timeout.'),
	);

	if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return false;
	}

	l\start($answers[$kind]);

	return true;
}

function test_label_row_stands_while_the_service_is_asked()
{
	if (!_label_row_start('made')) {
		return;
	}

	$result = l\ask();
	$standing = l\db::$standing;

	pg_assert_same(1, count($standing), 'the row is there before the answer');
	pg_assert_same(array('asked', '', 5, 7, 3), array($standing[0]['state'], $standing[0]['number'], (int) $standing[0]['order_id'], (int) $standing[0]['ship_to_id'], (int) $standing[0]['user_id']));
	pg_assert_same(1, preg_match('/^asked-[0-9a-f]{16}$/', $standing[0]['reference']), 'under a reference of its own');

	$rows = l\rows();
	pg_assert_true($result['ok']);
	pg_assert_same(1, count($rows), 'filled in, not written a second time');
	pg_assert_same(array('active', 'SHP-1', 'TR12345678', 'B1'), array($rows[0]['state'], $rows[0]['reference'], $rows[0]['number'], $rows[0]['barcode']));
	pg_assert_same((int) $rows[0]['id'], $result['id']);
	pg_assert_same(array(array('cost', $result['id']), array('parcel', 'TR12345678')), l\db::$recorded);
}

function test_label_row_not_written_nothing_is_asked()
{
	if (!_label_row_start('made')) {
		return;
	}

	l\db::$refuse = '/^\s*INSERT/';
	$result = l\ask();

	pg_assert_same(0, l\db::$asked, 'the service is not asked');
	pg_assert_same(array(false, 'not_recorded', false), array($result['ok'], $result['code'], $result['unclear']));
	pg_assert_contains(lang('No label was asked for, because its record could not be written. Nothing was charged. Try again later.'), $result['error']);

	// The automatic run says so once and ends: the next address would fare
	// the same.
	pg_assert_same('stop', l\automatic());
	pg_assert_same(1, count(l\db::$log));
	pg_assert_same(array(503, 'service_unavailable', 'x'), api_order_label_refusal(array('code' => 'not_recorded', 'error' => 'x')));
}

function test_label_row_refused_leaves_no_row()
{
	if (!_label_row_start('refused')) {
		return;
	}

	$result = l\ask();
	pg_assert_same(array(false, '', false), array($result['ok'], $result['code'], $result['unclear']));
	pg_assert_same(array(), l\rows());

	// The automatic run keeps its own mark, as before.
	pg_assert_same('failed', l\automatic());
	pg_assert_same(array('failed'), array_column(l\rows(), 'state'));
}

function test_label_row_unclear_stands_and_is_not_asked_again()
{
	if (!_label_row_start('unclear')) {
		return;
	}

	pg_assert_same('failed', l\automatic());
	pg_assert_same(array('asked'), array_column(l\rows(), 'state'), 'one row, and no failed one beside it');

	pg_assert_same('', l\automatic(), 'the next run passes it over');
	pg_assert_same(1, l\db::$asked);

	// Somebody looked and goes on: the old row is history.
	l\pg_shipment_label_asked_settle(7, false);
	l\db::$answer = array('success' => true, 'reference' => 'SHP-2', 'tracking_number' => 'TR22345678');
	pg_assert_true(l\ask()['ok']);
	pg_assert_same(array('failed', 'active'), array_column(l\rows(), 'state'));
	pg_assert_same('', l\pg_shipment_label_create_check(7)['code'], 'and no longer in the way');
}

function test_label_row_cut_in_the_middle_stands()
{
	if (!_label_row_start('made')) {
		return;
	}

	l\db::$answer = new RuntimeException('killed');

	try {
		l\automatic();
	} catch (RuntimeException $cut) {
	}

	pg_assert_same(array('asked'), array_column(l\rows(), 'state'));
	pg_assert_same('', l\automatic(), 'the next run does not ask');
	pg_assert_same(1, l\db::$asked);
}

// The label is made and its row cannot be filled in: the number and the
// reference are in the log and in the answer, and nobody asks again.
function test_label_row_not_filled_is_told()
{
	if (!_label_row_start('made')) {
		return;
	}

	l\db::$refuse = "/^UPDATE shipment_labels SET `order_id`/";
	$result = l\ask();

	pg_assert_same(array(false, 'not_filled', true), array($result['ok'], $result['code'], $result['unclear']));

	foreach (array('TR12345678', 'SHP-1') as $kept) {
		pg_assert_contains($kept, $result['error']);
		pg_assert_contains($kept, implode("\n", l\db::$log));
	}

	pg_assert_contains('1005', implode("\n", l\db::$log), 'with the order');
	pg_assert_same(array('asked'), array_column(l\rows(), 'state'));
	pg_assert_same('', l\automatic());
	pg_assert_same(1, l\db::$asked);
	pg_assert_same(array(409, 'label_unclear', 'x'), api_order_label_refusal(array('code' => 'not_filled', 'unclear' => true, 'error' => 'x')));

	_label_row_start('made');
	l\db::$refuse = "/^UPDATE shipment_labels SET `order_id`/";
	pg_assert_same('stop', l\automatic(), 'the run pays for no second label it cannot record');
}

// Each kind of label looks at its own row: an outbound one, one of the order
// screen, one of a return request.
function test_label_row_each_kind_has_its_own()
{
	if (!_label_row_start('unclear')) {
		return;
	}

	l\ask(3, true, 12);
	pg_assert_same(null, l\pg_shipment_label_asked_row(7, false));
	pg_assert_same(null, l\pg_shipment_label_asked_row(7, true));
	pg_assert_same('12', (string) l\pg_shipment_label_asked_row(7, true, 12)['order_return_id']);

	$rows = l\rows();
	$drivers = array('geliver' => array('aras'));
	$return = array('id' => 12, 'status' => 'approved', 'carrier' => 'aras');
	$plan = pg_shipment_label_return_plan($return, $rows, $drivers);
	pg_assert_same('', $plan['driver'], 'the request is not asked for again');
	pg_assert_true($plan['error'] !== '');
	pg_assert_same('geliver', pg_shipment_label_return_plan($return, $rows, $drivers, true)['driver'], 'until somebody looked');
	pg_assert_same('geliver', pg_shipment_label_return_plan(array('id' => 13) + $return, $rows, $drivers)['driver'], 'another request is not barred');
	pg_assert_same(null, pg_shipment_label_customer_pick($rows), 'the customer is handed nothing');
	pg_assert_same(array(), pg_shipment_label_print_selection(array(array('is_return' => 0) + $rows[0]), array(5)), 'nothing is printed');
}

function test_label_row_is_no_label()
{
	$row = array('state' => 'asked', 'driver' => 'geliver', 'label_removed_at' => 0, 'label_file' => '');
	$document = pg_shipment_label_document($row);

	pg_assert_false($document['ok']);
	pg_assert_true($document['error'] !== '');
	pg_assert_true(in_array('asked', pg_shipment_label_states(), true));

	// The order screen's question carries the yes, for a return label too.
	pg_assert_same('confirm_unclear', pg_shipment_label_confirm_names()['asked_before']);

	foreach (array('create-7', 'return-7') as $request) {
		$form = pg_shipment_label_confirm_markup(array('request' => $request, 'question' => 'x', 'confirm' => array('confirm_unclear')), '', '');
		pg_assert_contains('name="confirm_unclear" value="1"', $form);
		pg_assert_contains('value="' . $request . '"', $form);
	}

	$refusal = api_order_label_refusal(array('code' => 'asked_before', 'error' => 'x'));
	pg_assert_same(array(409, 'label_unclear'), array($refusal[0], $refusal[1]));
	pg_assert_contains('confirm_unclear', $refusal[2]);
}

// A run ends when a try says so.
function test_label_row_walk_stops()
{
	$tried = 0;
	$out = pg_shipment_label_auto_walk(function () {
		return array(array('paid_at' => 1, 'ship_to_id' => 1), array('paid_at' => 1, 'ship_to_id' => 2));
	}, function () use (&$tried) {
		$tried++;
		return 'stop';
	}, 10, 2, 500);

	pg_assert_same(1, $tried);
	pg_assert_same(array('created' => 0, 'failed' => 0), $out);
}

// The check is asked by every way in, and the yes only counts for a person.
function test_label_row_every_door_passes_the_check()
{
	pg_assert_contains('pg_shipment_label_asked_refusal(pg_shipment_label_asked_row((int) $ship_to[\'id\'], $return))', pg_test_function_source('pg_shipment_label_create_check'));
	pg_assert_contains('pg_shipment_label_create((int) $ship_to_id, $user_id)', pg_test_function_source('pg_shipment_label_bulk_create'), 'the bulk run gives no yes');
	pg_assert_contains('pg_shipment_label_create((int) $candidate[\'ship_to_id\'], 0)', pg_test_function_source('pg_shipment_label_auto_try'), 'nor does the automatic one');
}
