<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A contact's new phone number: which bookings and waiting requests of the
 * account take it (includes/fn/contact_details_moved.php), and who asks.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/contact_details_moved.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/contact_details_moved.php');
}

function test_contact_details_moved_reads_only_a_number_that_was_replaced()
{
	$before = array('mobile_phone' => '0532 111 22 33', 'home_phone' => '0212 555 00 11', 'business_phone' => '');
	$is = function ($after) use ($before) {
		return pg_contact_phone_changes($before, $after + $before);
	};

	pg_assert_same(array(array('0532 111 22 33', '0555 999 88 77')), $is(array('mobile_phone' => ' 0555 999 88 77 ')), 'the new number of the same box');
	pg_assert_same(array(), $is(array('mobile_phone' => '+90 532 111 22 33')), 'the same number written another way');
	pg_assert_same(array(), $is(array('mobile_phone' => '')), 'a number taken out has no successor');
	pg_assert_same(array(), $is(array('mobile_phone' => 'none')), 'nor has one replaced by no number');
	pg_assert_same(array(), $is(array('business_phone' => '0555 999 88 77')), 'a number added replaces none');
	pg_assert_same(array(), $is(array('mobile_phone' => '0555 999 88 77', 'business_phone' => '0532 111 22 33')), 'a number still theirs in another box stays');
	pg_assert_same(array(), pg_contact_phone_changes(array(), $before), 'no contact before');
	pg_assert_same(array(), pg_contact_phone_changes($before, array()), 'a contact that is gone');
}

function test_contact_details_moved_gives_the_successor_of_the_same_number()
{
	$changes = array(array('0532 111 22 33', '0555 999 88 77'));

	pg_assert_same('0555 999 88 77', pg_phone_successor('+905321112233', $changes), 'however the booking has it');
	pg_assert_same('', pg_phone_successor('0533 111 22 33', $changes), 'a booking made with another number keeps it');
	pg_assert_same('', pg_phone_successor('', $changes), 'a booking without a number gets none');
}

function test_contact_details_moved_is_asked_where_a_person_changes_the_number()
{
	foreach (array(
		'includes/fn/member_profile.php' => 'pg_contact_details_moved($contact_id, $before);',
		'edit_contact.php' => 'pg_contact_details_moved((int) $contact_id, $audit_before);',
		'includes/fn/contact_list_edit.php' => 'pg_contact_details_moved($contact_id, $audit_before);',
		'includes/api/resources/customers.php' => 'pg_contact_details_moved($id, $audit_before);',
		'includes/workspace/changes.php' => "pg_contact_details_moved((int) \$record['id'], \$left_before[(int) \$record['id']] ?? array());",
	) as $file => $call) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_true(strpos($source, $call) !== false, $file);
	}
}

// The checkout fills its form from the cart first and writes the form back to
// the contact: a cart begun before the change gave the contact the old
// details again, and the receipt went to the old address.
function test_contact_details_moved_change_a_cart_that_holds_the_old_ones()
{
	$cart = array('billing_first_name' => 'Ayse', 'billing_last_name' => 'Walk', 'billing_email_address' => 'Ayse@firm.example', 'billing_phone_number' => '+905321112233');
	$before = array('first_name' => 'Ayse', 'last_name' => 'Walk', 'email_address' => 'ayse@firm.example', 'mobile_phone' => '0532 111 22 33');
	$after = array('first_name' => 'Ayse', 'last_name' => 'Nieuw', 'email_address' => 'ayse@home.example', 'mobile_phone' => '0555 999 88 77');

	pg_assert_same(array('billing_email_address' => 'ayse@home.example', 'billing_phone_number' => '0555 999 88 77', 'billing_first_name' => 'Ayse', 'billing_last_name' => 'Nieuw'),
		pg_cart_billing_moved($cart, $before, $after), 'each detail that is the old one');
	pg_assert_same(array(), pg_cart_billing_moved($cart, $before, $before), 'nothing changed');
	pg_assert_same(array(), pg_cart_billing_moved(array('billing_first_name' => 'Can', 'billing_last_name' => 'Walk', 'billing_email_address' => 'can@firm.example', 'billing_phone_number' => '0533 111 22 33'), $before, $after), 'details typed for somebody else stay');
	pg_assert_same(array(), pg_cart_billing_moved(array_fill_keys(array_keys($cart), ''), $before, $after), 'a cart without details is filled by the checkout');
	pg_assert_same(array(), pg_cart_billing_moved($cart, $before, array('first_name' => '', 'last_name' => '', 'email_address' => '', 'mobile_phone' => '')), 'an emptied box has no successor');
}

// A cart whose payment has started keeps its billing details, and a change of
// address asks no payment service: the answer could complete the order.
function test_contact_details_moved_leave_a_cart_whose_payment_started()
{
	$source = (string) preg_replace('/\s+/', ' ', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/contact_details_moved.php'));
	$asked = strpos($source, "(pg_payment_earlier_driver(\$order) === '')");
	$write = strpos($source, 'UPDATE orders');

	pg_assert_true(($asked !== false) && ($write !== false) && ($asked < $write), 'the write comes after the check');
	pg_assert_true(strpos($source, 'pg_order_under_payment((int)') === false, 'no payment is asked about');
	pg_assert_contains("pg_carts_take_details(array((int) \$user_id), array('email_address' => \$old), array('email_address' => \$new));", (string) preg_replace('/\s+/', ' ', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/email_address_moved.php')), 'an account\'s new address');
}
