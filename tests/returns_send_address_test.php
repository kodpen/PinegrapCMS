<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for where a buyer sends an approved return that names no return
 * code (includes/fn/returns.php): which address is told, where it
 * is told, and the note asked for when the site has no address.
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
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/returns.php');

// The default stock location's address comes first, the organization's next.
function test_returns_send_address_which_one()
{
	$locations = array(
		array('id' => 4, 'name' => 'Shop', 'address' => 'Market Street 9', 'enabled' => 1, 'is_default' => 0),
		array('id' => 2, 'name' => 'Warehouse', 'address' => "Dock Road 5\r\n\r\n34000 Istanbul", 'enabled' => 1, 'is_default' => 1),
	);
	$organization = array('name' => 'ACME', 'address_1' => 'Main Street 1', 'address_2' => 'Floor 2', 'city' => 'Ankara', 'state' => '', 'zip_code' => '06000', 'country' => 'Turkey');

	pg_assert_same('Warehouse, Dock Road 5, 34000 Istanbul', pg_return_send_address_of($locations, $organization), 'the default location');

	$locations[1]['address'] = " \n ";
	pg_assert_same('ACME, Main Street 1, Floor 2, 06000 Ankara, Turkey', pg_return_send_address_of($locations, $organization), 'a default location without an address: not another location, the organization');
	pg_assert_same('ACME, Main Street 1, Floor 2, 06000 Ankara, Turkey', pg_return_send_address_of(array(), $organization), 'no locations');

	$organization['address_1'] = '';
	pg_assert_contains('Floor 2', pg_return_send_address_of(array(), $organization), 'the second line alone is an address');

	$organization['address_2'] = ' ';
	pg_assert_same('', pg_return_send_address_of(array(), $organization), 'a city and a country are nowhere to send a parcel');
	pg_assert_same('', pg_return_send_address_of(array(), array()), 'nothing kept');
}

// The address an installation filled in as a sample is nowhere.
function test_returns_send_address_sample()
{
	foreach (array('1234 Any Street', ' 1234 any street ', '1234 bir mahalle ve sokak') as $sample) {
		$organization = array('name' => 'ACME', 'address_1' => $sample, 'address_2' => '', 'city' => 'Anytown', 'country' => 'USA');
		pg_assert_same('', pg_return_send_address_of(array(), $organization), $sample);

		$location = array('id' => 1, 'name' => 'Shop', 'address' => 'Dock Road 5', 'enabled' => 1, 'is_default' => 1);
		pg_assert_same('Shop, Dock Road 5', pg_return_send_address_of(array($location), $organization), 'the location still counts');
	}

	pg_assert_same('ACME, Dock Road 5, Ankara', pg_return_send_address_of(array(), array('name' => 'ACME', 'address_1' => '1234 Any Street', 'address_2' => 'Dock Road 5', 'city' => 'Ankara')), 'a real second line, without the sample');
	pg_assert_contains('12 Any Street', pg_return_send_address_of(array(), array('address_1' => '12 Any Street')), 'a real street of that name');
}

// The mail names the address while there is no code, a carrier or not.
function test_returns_send_address_in_the_mail()
{
	$data = array('status' => 'approved', 'order_number' => '9', 'send_to' => 'Ware <house>, Dock Road 5');

	$mail = pg_return_decision_mail_body($data);
	pg_assert_contains('You can send the goods back now.', $mail);
	pg_assert_contains('Send it to: Ware &lt;house&gt;, Dock Road 5', $mail, 'escaped');

	pg_assert_contains('Send the parcel with Aras Kargo. Send it to: Ware &lt;house&gt;, Dock Road 5', pg_return_decision_mail_body($data + array('carrier' => 'Aras Kargo')), 'a carrier alone');

	foreach (array(array('carrier_code' => 'A1'), array('carrier' => 'Aras Kargo', 'carrier_code' => 'A1')) as $given) {
		pg_assert_false(strpos(pg_return_decision_mail_body($data + $given), 'Send it to') !== false, 'a code stays as it was');
	}

	pg_assert_false(strpos(pg_return_decision_mail_body(array('send_to' => '') + $data), 'Send it to') !== false, 'no address, no empty line');
	pg_assert_false(strpos(pg_return_decision_mail_body(array('status' => 'rejected') + $data), 'Dock Road') !== false, 'a refusal');

	$sender = pg_test_function_source('pg_return_send_decision_mail');
	pg_assert_contains("'send_to'       => pg_return_send_address()", $sender, 'the mail is given the address');
}

// The order page says the same, in every view that asks pg_return_how().
function test_returns_send_address_on_the_order_page()
{
	$return = array('carrier' => '', 'carrier_code' => '', 'send_to' => 'Warehouse, Dock Road 5');

	pg_assert_same(array('text' => 'Your return was approved. You can send the goods back now. Send it to: Warehouse, Dock Road 5.', 'code' => ''), pg_return_how($return));
	pg_assert_same(array('text' => 'Your return was approved. You can send the goods back now.', 'code' => ''), pg_return_how(array('send_to' => '') + $return), 'no address');
	pg_assert_same(array('text' => 'Your return was approved. You can send the goods back now.', 'code' => ''), pg_return_how(array('carrier' => '', 'carrier_code' => '')), 'a row without the address');
	pg_assert_same(array('text' => 'Send the parcel with Aras Kargo. Send it to: Warehouse, Dock Road 5.', 'code' => ''), pg_return_how(array('carrier' => 'Aras Kargo') + $return));
	pg_assert_same(array('text' => 'Give the carrier this return code:', 'code' => 'A1'), pg_return_how(array('carrier_code' => 'A1') + $return));

	pg_assert_contains("\$shown['send_to'] = ", pg_test_function_source('pg_return_customer_view'), 'the order page is given the address');
}

// One rule says when the address is told.
function test_returns_send_address_needed()
{
	pg_assert_true(pg_return_needs_address(' '), 'no code');
	pg_assert_false(pg_return_needs_address('A1'), 'a code');
}

// Without an address, a carrier, a code or a note there is nothing to tell.
function test_returns_send_address_note_needed()
{
	pg_assert_true(pg_return_approval_needs_note(array(), ''), 'nothing at all');
	pg_assert_true(pg_return_approval_needs_note(array('carrier' => ' ', 'carrier_code' => '', 'note' => " \n"), ''), 'only spaces');
	pg_assert_false(pg_return_approval_needs_note(array(), 'Dock Road 5'), 'an address');
	pg_assert_false(pg_return_approval_needs_note(array('note' => 'Bring it to the shop'), ''), 'a note');
	pg_assert_false(pg_return_approval_needs_note(array('carrier' => 'aras'), ''), 'a carrier');
	pg_assert_false(pg_return_approval_needs_note(array('carrier_code' => 'A1'), ''), 'a code');

	// Every approval goes through the staff move: the screen, Approve
	// Selected, the API and the Workspace. It is refused before it moves.
	$source = pg_test_function_source('pg_return_staff_move');
	$check = strpos($source, 'pg_return_approval_needs_note($options, pg_return_send_address())');
	pg_assert_true(($check !== false) && ($check < strpos($source, 'pg_return_move($return_id')), 'checked before the move');
}

// A rehearsal over the API answers what the call would.
function test_returns_send_address_api()
{
	$row = array('id' => 4, 'status' => 'requested');
	$context = array('suggested' => array('carrier' => '', 'carrier_code' => ''), 'codes' => array(), 'send_address' => '');

	$checked = api_return_action_check($row, array('action' => 'approve'), $context);
	pg_assert_same(array(false, 422, 'validation_failed', 'note'), array($checked['ok'], $checked['http'], $checked['code'], $checked['field']), 'nothing to tell');

	$checked = api_return_action_check($row, array('action' => 'approve', 'note' => 'Bring it to the shop'), $context);
	pg_assert_true($checked['ok'], 'a note');

	$checked = api_return_action_check($row, array('action' => 'approve'), array('send_address' => 'Dock Road 5') + $context);
	pg_assert_true($checked['ok'], 'an address');

	$checked = api_return_action_check($row, array('action' => 'approve'), array('suggested' => array('carrier' => 'aras', 'carrier_code' => '')) + $context);
	pg_assert_true($checked['ok'], 'the suggested carrier');
}

// Who pays for the way back stands right after the address: the address closes
// its sentence, once.
function test_returns_send_address_ends_its_sentence()
{
	pg_assert_same(' Send it to: Main warehouse, 12 Harbour road.', pg_return_address_text('', 'Main warehouse, 12 Harbour road'));
	pg_assert_same(' Send it to: Depo, Liman Cad.', pg_return_address_text('', 'Depo, Liman Cad.'), 'its own full stop is not doubled');

	$return = array('carrier' => '', 'carrier_code' => '', 'send_to' => 'Main warehouse, 12 Harbour road', 'shipping' => 'You pay nothing for sending the goods back.');

	pg_assert_contains('12 Harbour road. You pay nothing', pg_return_how($return)['text']);
}
