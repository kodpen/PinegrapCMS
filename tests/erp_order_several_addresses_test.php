<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the delivery notes of an order sent to several addresses
 * (includes/erp/waybills.php): each address takes a note of its own with the
 * lines that go there, and no goods are on two notes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/accounts.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/waybills.php');

function _erp_several_addresses_recipient($id, $first, $last, $address, $city, $company = '')
{
	return array('id' => $id, 'ship_to_name' => $first, 'first_name' => $first, 'last_name' => $last, 'company' => $company,
		'address_1' => $address, 'address_2' => '', 'district' => '', 'city' => $city, 'state' => '', 'zip_code' => '35220', 'country' => 'TR');
}

function _erp_several_addresses_item($product_id, $ship_to_id, $name)
{
	return array('product_id' => $product_id, 'ship_to_id' => $ship_to_id, 'product_name' => $name, 'short_description' => '', 'quantity' => 2);
}

function _erp_several_addresses_two()
{
	return array(
		_erp_several_addresses_recipient(11, 'Ayşe', 'Yılmaz', 'Gül Sk 1', 'İstanbul'),
		_erp_several_addresses_recipient(12, 'Mehmet', 'Demir', 'Kordon Cd 12', 'İzmir'),
	);
}

// The note of an address holds that address's lines only, without a name
// after them; a line that is not shipped is on none.
function test_erp_waybill_order_lines_of_one_address()
{
	$items = array(
		_erp_several_addresses_item(1, 12, 'Mug'),
		_erp_several_addresses_item(2, 11, 'Basket'),
		_erp_several_addresses_item(3, 0, 'E-book'),
		_erp_several_addresses_item(4, 12, 'Plate'),
	);

	$read = erp_waybill_order_deliveries($items, _erp_several_addresses_two(), 12);
	pg_assert_same('', $read['code']);
	pg_assert_same('', $read['error']);
	pg_assert_same(array('Mug', 'Plate'), array_column($read['lines'], 'description'));
	pg_assert_same(array(1, 4), array_column($read['lines'], 'product_id'));
	pg_assert_same(2, $read['lines'][0]['quantity']);
	pg_assert_same(12, $read['recipient']['id']);

	$read = erp_waybill_order_deliveries($items, _erp_several_addresses_two(), 11);
	pg_assert_same(array('Basket'), array_column($read['lines'], 'description'));
	pg_assert_same(11, $read['recipient']['id']);
}

// Several addresses and none named: no note, rather than one that says that
// all the goods go to the first.
function test_erp_waybill_order_of_several_addresses_wants_one()
{
	$items = array(_erp_several_addresses_item(1, 12, 'Mug'), _erp_several_addresses_item(2, 11, 'Basket'));

	$read = erp_waybill_order_deliveries($items, _erp_several_addresses_two());
	pg_assert_same('ship_to_required', $read['code']);
	pg_assert_true($read['error'] !== '');
	pg_assert_same(array(), $read['lines']);
	pg_assert_same(null, $read['recipient']);

	foreach (array(99 => 'an address of another order', 13 => 'an address without a line') as $id => $what) {
		$read = erp_waybill_order_deliveries($items, array_merge(_erp_several_addresses_two(), array(
			_erp_several_addresses_recipient(13, 'Can', 'Ak', 'Lale Sk 3', 'Bursa'))), $id);
		pg_assert_same('ship_to_unknown', $read['code'], $what);
		pg_assert_same(array(), $read['lines'], $what);
	}
}

// One address is filled by itself; an address no line goes to does not make
// the order one of several.
function test_erp_waybill_order_of_one_address()
{
	$read = erp_waybill_order_deliveries(
		array(_erp_several_addresses_item(1, 12, 'Mug'), _erp_several_addresses_item(3, 0, 'E-book')), _erp_several_addresses_two());

	pg_assert_same('', $read['code']);
	pg_assert_same(array('Mug'), array_column($read['lines'], 'description'));
	pg_assert_same(12, $read['recipient']['id']);
}

// No line has an address (a counter sale, a store without shipping, an order
// brought in without one): one note for the whole order, with every line and
// no recipient, so the account's card is the address. A recipient's row
// without an address, as an old counter sale has, does not make one.
function test_erp_waybill_order_without_an_address_takes_one_note()
{
	$blank = _erp_several_addresses_recipient(14, 'myself', '', '', '');
	$blank['zip_code'] = '';

	foreach (array(
		'no recipient' => array(array(), 0),
		'recipients no line goes to' => array(_erp_several_addresses_two(), 0),
		'a recipient without an address' => array(array($blank), 14),
	) as $what => $case) {
		$read = erp_waybill_order_deliveries(array(_erp_several_addresses_item(1, $case[1], 'Mug'), _erp_several_addresses_item(3, 0, 'E-book')), $case[0]);
		pg_assert_same('', $read['code'], $what);
		pg_assert_same('', $read['error'], $what);
		pg_assert_same(array('Mug', 'E-book'), array_column($read['lines'], 'description'), $what);
		pg_assert_same(null, $read['recipient'], $what);
	}

	$read = erp_waybill_order_deliveries(array(_erp_several_addresses_item(1, 0, 'Mug')), array(), 12);
	pg_assert_same('ship_to_unknown', $read['code'], 'an address named for an order that has none');
}

// A recipient without an address beside one with an address keeps its goods
// on a note of its own: they are on no other.
function test_erp_waybill_order_blank_recipient_beside_an_address()
{
	$blank = _erp_several_addresses_recipient(14, 'myself', '', '', '');
	$blank['zip_code'] = '';
	$recipients = array(_erp_several_addresses_two()[0], $blank);
	$items = array(_erp_several_addresses_item(1, 11, 'Mug'), _erp_several_addresses_item(2, 14, 'Basket'));

	pg_assert_same('ship_to_required', erp_waybill_order_deliveries($items, $recipients)['code']);
	pg_assert_same(array('Basket'), array_column(erp_waybill_order_deliveries($items, $recipients, 14)['lines'], 'description'));
}

function test_erp_waybill_order_without_items()
{
	$read = erp_waybill_order_deliveries(array(), array());
	pg_assert_same('no_items', $read['code']);
	pg_assert_true($read['error'] !== '');
	pg_assert_same(array(), $read['lines']);
}

// The readers and the writer take an order's note without a recipient: the
// note is bound to no address, also when it is written from the invoice.
function test_erp_waybill_whole_order_note_is_bound_to_no_address()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/waybills.php');

	pg_assert_same(3, substr_count($source, "['recipient']['id'] ?? 0)"), 'the reader (note and carrier) and the writer');

	$from = strpos($source, 'function erp_waybill_data_from_invoice(');
	pg_assert_contains('erp_waybill_data_from_order((int) $invoice[\'order_id\']', substr($source, $from, strpos($source, "\n}\n", $from) - $from));
}

// One open note for each address; an earlier note for the whole order holds
// every address until it is cancelled.
function test_erp_waybill_address_note()
{
	$first = array('id' => '5', 'full_number' => 'PGFS1', 'status' => 'issued', 'ship_to_id' => '11');
	$whole = array('id' => '4', 'full_number' => 'PGFS0', 'status' => 'issued', 'ship_to_id' => '0');

	pg_assert_same(null, erp_waybill_address_note(array(), 11), 'no note yet');
	pg_assert_same($first, erp_waybill_address_note(array($first), 11), 'the address has one');
	pg_assert_same(null, erp_waybill_address_note(array($first), 12), 'the other address has none');
	pg_assert_same($whole, erp_waybill_address_note(array($whole), 12), 'the whole order has one');
	pg_assert_same($whole, erp_waybill_address_note(array($first, $whole), 0), 'asked for the whole order\'s note alone');
	pg_assert_same(null, erp_waybill_address_note(array($first), 0));
	pg_assert_same(array('id' => 3), erp_waybill_address_note(array(array('id' => 3)), 12), 'a row read before the upgrade is for the whole order');
}

// The order's one invoice takes the notes of all its addresses; a note tied
// to it that is not the order's own is still the only one.
function test_erp_waybill_invoice_of_an_order_takes_every_address()
{
	$notes = array(array('id' => 5, 'full_number' => 'PGFS1', 'order_id' => '7'), array('id' => 6, 'full_number' => 'PGFS2', 'order_id' => '0'));

	pg_assert_same(array(6), array_column(erp_waybill_invoice_other_notes($notes, 7, 7), 'id'));
	pg_assert_same(array(5, 6), array_column(erp_waybill_invoice_other_notes($notes, 0, 0), 'id'), 'a typed invoice takes one note');
	pg_assert_same(array(5, 6), array_column(erp_waybill_invoice_other_notes($notes, 7, 8), 'id'), 'another order\'s invoice');
}

// The note's address holds 255 characters; the whole of a longer one goes
// into the notes, before what was written there, and once.
function test_erp_waybill_long_address_goes_into_the_notes()
{
	$long = str_repeat('ş', 250) . ' No: 14/3';

	pg_assert_same('Call first', erp_waybill_long_address_notes('Gül Sk 1', 'Call first'), 'a short one stays out');
	pg_assert_same('', erp_waybill_long_address_notes(str_repeat('ş', 255), ''), 'one that just fits');

	$notes = erp_waybill_long_address_notes($long, 'Call first');
	pg_assert_contains($long, $notes);
	pg_assert_contains("\nCall first", $notes);
	pg_assert_same($notes, erp_waybill_long_address_notes($long, $notes), 'written once');
	pg_assert_contains($long, erp_waybill_long_address_notes($long, str_repeat('n', 5000)), 'long notes do not push it out');
	pg_assert_same(5000, mb_strlen(erp_waybill_long_address_notes($long, str_repeat('n', 5000))));
}

// The writer resolves the address and looks for its note before a number is
// taken, and writes the address on the row and on that recipient alone.
function test_erp_waybill_writer_keeps_the_address()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/waybills.php');

	$from = strpos($source, 'function erp_waybill_create_locked(');
	$body = substr($source, $from, strpos($source, "\n}\n", $from) - $from);
	$number = strpos($body, 'erp_next_number(');
	foreach (array('erp_waybill_order_address(', 'erp_waybill_address_note(', 'erp_waybill_invoice_other_notes(') as $call) {
		$at = strpos($body, $call);
		pg_assert_true(($at !== false) && ($at < $number), $call . ' before the number');
	}
	pg_assert_contains("ship_to_id = '", $body);

	$from = strpos($source, 'function erp_waybill_write_back(');
	$body = substr($source, $from, strpos($source, "\n}\n", $from) - $from);
	pg_assert_contains("['ship_to_id']", $body, 'the ship date goes onto the note\'s own address');
}

// The API takes the address, names it when it is missing and shows it.
function test_erp_waybill_api_ship_to_id()
{
	$create = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/api_stock.php');
	pg_assert_contains("api_fail(422, 'ship_to_required'", $create);

	$from = strpos($registry = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/api.php'), "'erp.waybills.create'");
	pg_assert_contains("'name' => 'ship_to_id'", substr($registry, $from, strpos($registry, "'erp.waybills.cancel'", $from) - $from));

	$resource = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/api_resources.php');
	pg_assert_contains("'ship_to_id' => (int) (\$row['ship_to_id'] ?? 0)", $resource);
	pg_assert_contains("'ship_to_id' => 'integer'", $resource);
}

// A gift of money is no goods: its line is on no note, wherever the order
// goes, and an order of nothing but gifts takes none.
function test_erp_waybill_donation_is_on_no_note()
{
	$gift = function ($ship_to_id) {
		return array('product_selection_type' => 'donation') + _erp_several_addresses_item(9, $ship_to_id, 'Donation');
	};
	$recipients = _erp_several_addresses_two();
	$lines = function ($read) {
		return array_column($read['lines'], 'description');
	};

	foreach (array(array(array($gift(0)), array()), array(array($gift(11)), $recipients), array(array($gift(11), $gift(0)), $recipients)) as $case) {
		$read = erp_waybill_order_deliveries($case[0], $case[1]);
		pg_assert_same('no_goods', $read['code']);
		pg_assert_same(array(), $read['lines']);
		pg_assert_true($read['error'] !== '');
	}

	// Beside goods the goods go alone, without an address and with one.
	pg_assert_same(array('Mug'), $lines(erp_waybill_order_deliveries(array($gift(0), _erp_several_addresses_item(1, 0, 'Mug')), array())));
	pg_assert_same(array('Mug'), $lines(erp_waybill_order_deliveries(array($gift(11), _erp_several_addresses_item(1, 11, 'Mug')), $recipients)));

	// An address only a gift is bound to asks for no note of its own.
	$read = erp_waybill_order_deliveries(array($gift(12), _erp_several_addresses_item(1, 11, 'Mug')), $recipients);
	pg_assert_same('', $read['code']);
	pg_assert_same(11, $read['recipient']['id']);

	// Every other line stays: an e-book of an order without an address.
	pg_assert_same(array('E-book'), $lines(erp_waybill_order_deliveries(array(_erp_several_addresses_item(3, 0, 'E-book')), array())));
}

// The order, the invoice of no order, the documents card and the API.
function test_erp_waybill_donation_at_every_door()
{
	pg_assert_contains('products.selection_type AS product_selection_type', pg_test_function_source('erp_waybill_order_address'));

	$invoice = pg_test_function_source('erp_waybill_data_from_invoice');
	pg_assert_contains('AS product_selection_type', $invoice);
	pg_assert_contains('erp_waybill_goods(', $invoice);

	pg_assert_contains("['code'] === 'no_goods'", pg_test_function_source('erp_order_flow_state'));
	pg_assert_contains("api_fail(409, 'no_goods'", pg_test_function_source('erp_api_waybills_create'));
	pg_assert_contains('409 no_goods', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/api.php'));
}
