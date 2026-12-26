<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the address a shipping form starts with after a guest signs in
 * (includes/fn/cart_sign_in.php): the one typed for the order as a guest
 * stays, until the account's saved address changes.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_sign_in.php');

function _gta_row($street, $more = array())
{
	return $more + array('id' => 3, 'ship_to_name' => 'myself', 'first_name' => 'Ada', 'last_name' => 'Er', 'address_1' => $street, 'city' => 'Izmir', 'country' => 'TR');
}

function test_guest_address_typed_recipients()
{
	$saved = _gta_row('Old Street 1');
	pg_assert_same(array(3 => pg_guest_address_print($saved)), pg_guest_addresses_typed(array(_gta_row('New Street 9', array('saved' => $saved))), array()), 'typed');
	pg_assert_same(array(3 => ''), pg_guest_addresses_typed(array(_gta_row('New Street 9', array('saved' => null))), array()), 'nothing saved');
	pg_assert_same(array(), pg_guest_addresses_typed(array(_gta_row(' ', array('saved' => $saved))), array()), 'a country alone is no address');

	$link = array(3 => pg_guest_address_print(_gta_row('Their Street 2')));
	pg_assert_same(array(), pg_guest_addresses_typed(array(_gta_row('Their Street 2', array('saved' => $saved))), $link), 'the address of an opened cart');
	pg_assert_same(1, count(pg_guest_addresses_typed(array(_gta_row('New Street 9', array('saved' => $saved))), $link)), 'typed over it');
}

function test_guest_address_stands_until_the_saved_one_changes()
{
	$saved = _gta_row('Old Street 1');
	$cart = array('order_id' => 7, 'guest_addresses' => array('order_id' => 7, 'user_id' => 9, 'recipients' => array(3 => pg_guest_address_print($saved))));

	pg_assert_true(pg_guest_address_stands($cart, 3, 9, $saved), 'the typed address stays');
	pg_assert_false(pg_guest_address_stands($cart, 3, 9, _gta_row('New Street 9')), 'a submitted step or an edit changed the entry');
	pg_assert_false(pg_guest_address_stands($cart, 4, 9, $saved), 'a recipient added after the sign-in');
	pg_assert_false(pg_guest_address_stands($cart, 3, 8, $saved), 'another account');
	pg_assert_false(pg_guest_address_stands(array('order_id' => 8) + $cart, 3, 9, $saved), 'another order');
	pg_assert_false(pg_guest_address_stands(array('order_id' => 7), 3, 9, $saved), 'typed while signed in');
}

function test_guest_order_of_another_person()
{
	pg_assert_false(pg_guest_order_of_another('', 'ada@example.com'), 'no billing details yet');
	pg_assert_false(pg_guest_order_of_another(' Ada@Example.com', 'ada@example.com'));
	pg_assert_true(pg_guest_order_of_another('bora@example.com', 'ada@example.com'));
	pg_assert_false(pg_guest_order_of_another('bora@example.com', ' '), 'an account without an e-mail');
}

// What the checkout form keeps: the lines' and the page's own values stay.
function test_guest_order_checkout_form_without_person()
{
	$value = array('value' => 'x');
	$stays = array('__prefill' => false, 'quantity[5]' => $value, 'payment_method' => $value, 'special_offer_code' => $value, 'notes' => $value,
		'shipping_3_arrival_date' => $value, 'shipping_3_method' => $value, 'order_item_5_quantity_number_1_gift_card_recipient_email_address' => $value);
	$goes = array_fill_keys(array('billing_first_name', 'billing_address_1', 'billing_phone_number', 'billing_email_address', 'shipping_3_last_name',
		'shipping_3_address_1', 'shipping_3_district', 'shipping_12_phone_number', 'tax_number', 'tax_office', 'submit_update', 'submit_purchase_now'), $value);

	pg_assert_same($stays, pg_checkout_form_without_person($goes + $stays));
	pg_assert_same(array(), pg_checkout_form_without_person(null), 'no form yet');
}

// The sign-in with the tables replaced: what the session is left with, and
// what is written.
function _gta_sign_in($order, $typed = null, $account_email = 'ada@example.com')
{
	$code = <<<'PHP'
define('PG_FUNCTIONS_DIR', $argv[1]);
list($order, $typed, $account) = json_decode($argv[2], true);
$GLOBALS['order'] = $order + array('status' => 'incomplete');
$GLOBALS['account'] = $account;
$GLOBALS['written'] = array();
function e($s) { return $s; }
function db($sql) {}
function pg_db_not_keeping($work) { return $work(); }
function db_q($sql, $values = array()) {
	if (strpos($sql, 'FROM address_book') !== false) $GLOBALS['asked'] = $values;
	else $GLOBALS['written'][] = preg_replace('/\s+/', ' ', trim($sql)) . ' ' . json_encode(array_values(array_filter($values)));
	return false;
}
function db_items($sql) { return (strpos($sql, 'FROM address_book') !== false) ? array() : array(array('id' => 3, 'ship_to_name' => 'myself', 'address_1' => 'New Street 9')); }
function db_values($sql) { return array(3); }
function db_value($sql) { return $GLOBALS['order']['lock'] ?? '1'; }
function db_item($sql) { return (strpos($sql, 'FROM orders') !== false) ? $GLOBALS['order'] : array('id' => 9, 'contact_id' => 4, 'email' => $GLOBALS['account']); }
function pg_schema_has($table, $column) { return true; }
function pg_vat_order_ready() { return true; }
function pg_email_address_sql($column, $address) { return $column . " = '" . $address . "'"; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_software_languages() { return array('en' => 'English'); }
function pg_ship_to_district_save($id, $district, $country, $city) { $GLOBALS['written'][] = 'district ' . $id . $district; }
function update_order_item_taxes() { $GLOBALS['written'][] = 'taxes'; }
require PG_FUNCTIONS_DIR . '/includes/fn/cart_link_owner.php';
$form = array('submit_update' => array('value' => '1'), 'billing_first_name' => array('value' => 'Bora'), 'notes' => array('value' => 'x'));
if ($typed !== null) $form['billing_email_address'] = array('value' => $typed);
$_SESSION = array('sessionusername' => 'ada', 'ecommerce' => array('order_id' => 7), 'software' => array('liveforms' => array('express_order' => array($form))));
require PG_FUNCTIONS_DIR . '/connect_user_to_order.php';
connect_user_to_order();
echo json_encode(array('note' => $_SESSION['ecommerce']['guest_addresses'] ?? null, 'asked' => $GLOBALS['asked'] ?? null,
	'form' => array_keys($_SESSION['software']['liveforms']['express_order'][0]), 'written' => $GLOBALS['written']));
PHP;
	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' '
		. escapeshellarg(json_encode(array($order + array('id' => 7, 'user_id' => 0, 'billing_email_address' => ''), $typed, $account_email))) . ' 2>&1', $out);
	$answer = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($answer), implode("\n", $out));
	return is_array($answer) ? $answer : array('note' => null, 'asked' => null, 'form' => null, 'written' => array());
}

function test_guest_address_noted_at_the_sign_in()
{
	$note = array('order_id' => 7, 'user_id' => 9, 'recipients' => array('3' => ''));
	foreach (array(
		'no e-mail' => array(array(), null, 'ada@example.com'),
		'the account\'s, typed in other letters' => array(array(), ' ADA@example.com', 'ada@example.com'),
		'the typed one goes before the row\'s' => array(array('billing_email_address' => 'bora@example.com'), 'ada@example.com', 'ada@example.com'),
		'an account without an e-mail' => array(array('billing_email_address' => 'bora@example.com'), null, ''),
	) as $what => $case) {
		$run = _gta_sign_in($case[0], $case[1], $case[2]);
		pg_assert_same($note, $run['note'], $what);
		pg_assert_same(array('9', 'myself'), $run['asked'], $what);
		pg_assert_true(in_array('billing_first_name', (array)$run['form'], true), $what . ', the form is whole');
		pg_assert_same(array(), $run['written'], $what . ', nothing is written');
	}
}

// Nothing of the order's row fills the emptied form again.
function test_guest_order_of_another_is_emptied_at_the_sign_in()
{
	foreach (array(array(array('billing_email_address' => 'bora@example.com'), null), array(array(), 'bora@example.com')) as $case) {
		$run = _gta_sign_in($case[0], $case[1]);
		pg_assert_same(null, $run['note'], 'the saved address is used');
		pg_assert_same(array('notes'), $run['form']);
		$written = implode("\n", $run['written']);
		foreach (array('billing_first_name = ?', 'billing_email_address = ?', 'tax_exempt = ?', 'vat_id = ?', 'tax_number = ?', 'tax_office = ?', 'po_number = ?') as $column) {
			pg_assert_contains($column, $written);
		}
		pg_assert_contains('ship_to_id = 0', $written, 'the custom billing form');
		pg_assert_same(1, preg_match("/UPDATE ship_tos SET [^\n]*address_1 = ''[^\n]*complete = '0' WHERE id = \\? \\[3\\]/", $written), 'the recipient\'s address');
		pg_assert_same(0, preg_match('/UPDATE ship_tos SET [^\n]*(ship_to_name|arrival_date)/', $written), 'its name and arrival date stay');
		pg_assert_contains('DELETE FROM form_data WHERE ship_to_id = ?', $written, 'the custom shipping form');
		pg_assert_contains('district 3', $written);
		pg_assert_true(strpos($written, 'applied_gift_cards') === false && strpos($written, 'order_items') === false, 'gift cards and lines stay');
		pg_assert_same('taxes', end($run['written']), 'the taxes last');
	}
}

function test_member_signing_in_to_their_own_cart_keeps_the_details()
{
	$run = _gta_sign_in(array('user_id' => 9, 'billing_email_address' => 'office@example.com'), 'office@example.com');
	pg_assert_true(in_array('billing_first_name', (array)$run['form'], true));
	pg_assert_same(array(), $run['written']);
}

// One rule for the shipping forms.
function test_guest_address_one_rule()
{
	foreach (array('get_shipping_address_and_arrival.php', 'get_express_order.php', 'includes/fn/widgets_shipping_address.php', 'includes/fn/widgets_express_order.php') as $file) {
		pg_assert_contains('pg_checkout_saved_address(', file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
	pg_assert_contains('pg_guest_addresses_from_link($order_id);', file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/cart_link_owner.php'));
}

function test_guest_typed_address_an_order_being_paid_is_left_alone()
{
	$order = array('id' => 7, 'user_id' => 0, 'billing_email_address' => 'ada@example.com');

	pg_assert_true(_gta_sign_in($order)['note'] !== null, 'the order becomes the account\'s');
	pg_assert_same(null, _gta_sign_in($order + array('lock' => '0'))['note'], 'another request is paying it');
}
