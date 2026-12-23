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
}

// The sign-in with the tables replaced: what the session is left with.
function test_guest_address_noted_at_the_sign_in()
{
	$code = <<<'PHP'
define('PG_FUNCTIONS_DIR', $argv[1]);
$GLOBALS['order'] = json_decode($argv[2], true);
function e($s) { return $s; }
function db($sql) {}
function db_q($sql, $values) { $GLOBALS['asked'] = $values; return false; }
function db_items($sql) { return array(array('id' => 3, 'ship_to_name' => 'myself', 'address_1' => 'New Street 9')); }
function db_item($sql) {
	if (strpos($sql, 'FROM orders') !== false) return $GLOBALS['order'];
	return array('id' => 9, 'contact_id' => 4, 'email' => 'ada@example.com');
}
$_SESSION = array('sessionusername' => 'ada', 'ecommerce' => array('order_id' => 7));
require PG_FUNCTIONS_DIR . '/connect_user_to_order.php';
connect_user_to_order();
echo json_encode(array($_SESSION['ecommerce']['guest_addresses'] ?? null, $GLOBALS['asked'] ?? null));
PHP;
	$run = function ($order) use ($code) {
		$out = array();
		exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR) . ' ' . escapeshellarg(json_encode($order)) . ' 2>&1', $out);
		return json_decode(implode("\n", $out), true);
	};
	$note = array('order_id' => 7, 'user_id' => 9, 'recipients' => array('3' => ''));
	pg_assert_same(array($note, array('9', 'myself')), $run(array('id' => 7, 'user_id' => 0, 'billing_email_address' => '')), 'the guest\'s own, beside the account\'s entry of the name');
	pg_assert_same(array(null, null), $run(array('id' => 7, 'user_id' => 0, 'billing_email_address' => 'bora@example.com')), 'somebody else\'s order');
	pg_assert_same(array(null, null), $run(array('id' => 7, 'user_id' => 9, 'billing_email_address' => '')), 'an order of the account');
}

// One rule for the shipping forms.
function test_guest_address_one_rule()
{
	foreach (array('get_shipping_address_and_arrival.php', 'get_express_order.php', 'includes/fn/widgets_shipping_address.php', 'includes/fn/widgets_express_order.php') as $file) {
		pg_assert_contains('pg_checkout_saved_address(', file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
	pg_assert_contains('pg_guest_addresses_from_link($order_id);', file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/cart_link_owner.php'));
}
