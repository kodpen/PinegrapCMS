<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the delivery note of an order sent to several addresses: it
 * tells which line goes to whom and lists every address.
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

// Every line names its recipient by number and name, so two people with one
// name stay apart; a line that is not shipped names nobody.
function test_erp_waybill_order_lines_name_the_recipient()
{
	$recipients = array(
		_erp_several_addresses_recipient(11, 'Ayşe', 'Yılmaz', 'Gül Sk 1', 'İstanbul'),
		_erp_several_addresses_recipient(12, 'Ayşe', 'Yılmaz', 'Kordon Cd 12', 'İzmir'),
	);
	$read = erp_waybill_order_deliveries(array(
		_erp_several_addresses_item(1, 12, 'Mug'),
		_erp_several_addresses_item(2, 11, 'Basket'),
		_erp_several_addresses_item(3, 0, 'E-book'),
	), $recipients);

	pg_assert_same(array('Mug (2. Ayşe Yılmaz)', 'Basket (1. Ayşe Yılmaz)', 'E-book'), array_column($read['lines'], 'description'));
	pg_assert_same(array(1, 2, 3), array_column($read['lines'], 'product_id'));
	pg_assert_same(2, $read['lines'][0]['quantity']);
	pg_assert_same(11, $read['recipient']['id'], 'the note is addressed to the first recipient');

	$notes = explode("\n", $read['notes']);
	pg_assert_same(lang('The goods on this note go to several addresses:'), $notes[0]);
	pg_assert_same(3, count($notes));
	pg_assert_contains('1. Ayşe Yılmaz, Gül Sk 1 35220', $notes[1]);
	pg_assert_contains('2. Ayşe Yılmaz, Kordon Cd 12 35220', $notes[2]);
	pg_assert_contains('İzmir', $notes[2]);
}

// One address: the note reads as before.
function test_erp_waybill_order_lines_one_recipient()
{
	$read = erp_waybill_order_deliveries(
		array(_erp_several_addresses_item(1, 11, 'Mug'), _erp_several_addresses_item(3, 0, 'E-book')),
		array(_erp_several_addresses_recipient(11, 'Ayşe', 'Yılmaz', 'Gül Sk 1', 'İstanbul')));

	pg_assert_same(array('Mug', 'E-book'), array_column($read['lines'], 'description'));
	pg_assert_same('', $read['notes']);
	pg_assert_same(11, $read['recipient']['id']);

	$read = erp_waybill_order_deliveries(array(_erp_several_addresses_item(1, 0, 'Mug')), array());
	pg_assert_same(null, $read['recipient'], 'an order without a recipient');
	pg_assert_same('', $read['notes']);
}

// A recipient left without a line gets nothing: the note is not addressed to
// them, and they do not make the order one of several addresses.
function test_erp_waybill_order_recipient_without_a_line()
{
	$read = erp_waybill_order_deliveries(array(_erp_several_addresses_item(1, 12, 'Mug')), array(
		_erp_several_addresses_recipient(11, 'Ayşe', 'Yılmaz', 'Gül Sk 1', 'İstanbul'),
		_erp_several_addresses_recipient(12, 'Mehmet', 'Demir', 'Kordon Cd 12', 'İzmir'),
	));

	pg_assert_same(12, $read['recipient']['id']);
	pg_assert_same(array('Mug'), array_column($read['lines'], 'description'));
	pg_assert_same('', $read['notes']);
}

// A long description gives way to the recipient, inside the note's 255
// letters.
function test_erp_waybill_order_line_keeps_the_recipient_of_a_long_name()
{
	$read = erp_waybill_order_deliveries(array(
		_erp_several_addresses_item(1, 11, str_repeat('ş', 300)),
		_erp_several_addresses_item(1, 12, 'Mug'),
	), array(
		_erp_several_addresses_recipient(11, 'Ayşe', 'Yılmaz', 'Gül Sk 1', 'İstanbul'),
		_erp_several_addresses_recipient(12, 'Mehmet', 'Demir', 'Kordon Cd 12', 'İzmir'),
	));

	pg_assert_same(255, mb_strlen($read['lines'][0]['description']));
	pg_assert_same(' (1. Ayşe Yılmaz)', mb_substr($read['lines'][0]['description'], -17));
}

// The note's address holds 255 letters and an order's two lines up to 511:
// the whole address goes into the notes, so no door number is lost.
function test_erp_order_delivery_note_keeps_a_long_address_in_its_notes()
{
	$recipient = array('id' => 11, 'first_name' => 'Ayşe', 'last_name' => 'Yılmaz', 'company' => '',
		'address_1' => str_repeat('Cumhuriyet ', 22) . 'No 12', 'address_2' => 'Gül Apartmanı Daire 17', 'zip_code' => '34710',
		'city' => 'İstanbul', 'state' => '', 'district' => 'Kadıköy', 'country' => 'TR');
	$item = array(_erp_several_addresses_item(1, 11, 'Mug'));

	$read = erp_waybill_order_deliveries($item, array($recipient));
	pg_assert_contains('No 12 Gül Apartmanı Daire 17 34710', $read['notes']);

	$recipient['address_1'] = 'Moda Cad. 12';
	$read = erp_waybill_order_deliveries($item, array($recipient));
	pg_assert_same('', $read['notes'], 'an address that fits is written once');
}
