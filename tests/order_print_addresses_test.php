<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the customer's printed invoice of an order sent to several
 * addresses: every address is printed, numbered, with its own parcels, and
 * each line names the one it goes to (pg_order_print_addresses()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _order_print_addresses_row($id, $first, $last, $address, $city)
{
	return array('id' => $id, 'first_name' => $first, 'last_name' => $last, 'company' => '', 'phone_number' => '',
		'address_1' => $address, 'address_2' => '', 'district' => '', 'city' => $city, 'state' => '', 'zip_code' => '', 'country' => '');
}

// Three addresses, two of them to people with one name: each is there under
// its own number, with its own parcels only.
function test_order_print_addresses_every_recipient()
{
	$printed = pg_order_print_addresses(array(
		_order_print_addresses_row(11, 'Ayşe', 'Yılmaz', 'Gül Sk 1', 'İstanbul'),
		_order_print_addresses_row(12, 'Ayşe', 'Yılmaz', 'Kordon Cd 12', 'İzmir'),
		_order_print_addresses_row(13, 'Zeynep', 'Kaya', 'Çınar Sk 5', 'Muğla'),
	), array(
		array('ship_to_id' => 12, 'number' => ' B1 '),
		array('ship_to_id' => 11, 'number' => 'A1'),
		array('ship_to_id' => 12, 'number' => 'B2'),
	));

	pg_assert_same(array(11, 12, 13), array_keys($printed['addresses']));
	pg_assert_same(array('Ayşe Yılmaz', 'Kordon Cd 12', 'İzmir'), $printed['addresses'][12]['lines']);
	pg_assert_same(lang('Shipping Address') . ' 1', $printed['addresses'][11]['heading']);
	pg_assert_same(lang('Shipping Address') . ' 2: Ayşe Yılmaz', $printed['addresses'][12]['line_label'], 'two people with one name are told apart');
	pg_assert_same(array('A1'), $printed['addresses'][11]['parcels']);
	pg_assert_same(array('B1', 'B2'), $printed['addresses'][12]['parcels']);
	pg_assert_same(array(), $printed['addresses'][13]['parcels']);
	pg_assert_same(array(), $printed['parcels'], 'no parcel is printed apart from its address');
}

// One address stays as it was: no number, no name under the lines, the
// parcels in the row below the totals.
function test_order_print_addresses_one_recipient()
{
	$printed = pg_order_print_addresses(
		array(_order_print_addresses_row(11, 'Ayşe', 'Yılmaz', 'Gül Sk 1', 'İstanbul')),
		array(array('ship_to_id' => 11, 'number' => 'A1')));

	pg_assert_same(lang('Shipping Address'), $printed['addresses'][11]['heading']);
	pg_assert_same('', $printed['addresses'][11]['line_label']);
	pg_assert_same(array(), $printed['addresses'][11]['parcels']);
	pg_assert_same(array('A1'), $printed['parcels']);
}

// A parcel of an address that is not printed is not lost, and an order
// without an address has none.
function test_order_print_addresses_parcel_without_a_printed_address()
{
	$printed = pg_order_print_addresses(array(
		_order_print_addresses_row(11, 'Ayşe', 'Yılmaz', 'Gül Sk 1', 'İstanbul'),
		_order_print_addresses_row(12, '', '', 'Kordon Cd 12', 'İzmir'),
	), array(array('ship_to_id' => 99, 'number' => 'C1')));

	pg_assert_same(array('C1'), $printed['parcels']);
	pg_assert_same(lang('Shipping Address') . ' 2', $printed['addresses'][12]['line_label'], 'a recipient without a name is known by the number');

	$printed = pg_order_print_addresses(array(), array());
	pg_assert_same(array('addresses' => array(), 'parcels' => array()), $printed);
}

// The page prints from the helper and knows which address a line goes to.
function test_order_print_addresses_on_the_page()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/order_invoice_print.php');

	pg_assert_contains('pg_order_print_addresses(', $source);
	pg_assert_contains('oi.ship_to_id', $source);
	pg_assert_same(2, substr_count($source, "\$line_address(\$it)"), 'both tables name the address of a line');
}
