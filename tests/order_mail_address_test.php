<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the address an e-mail about a placed order goes to
 * (includes/fn/order_mail_address.php): the contact's of today, else the
 * order's, and when the contact is no longer the one who ordered.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/order_mail_address.php';
require_once(__DIR__ . '/helpers/source_reader.php');

function order_mail_address_test_row($more = array())
{
	return $more + array(
		'type' => '',
		'user_id' => 7,
		'order_date' => 1700000000,
		'billing_email_address' => 'old@example.test',
		'contact_email_address' => 'new@example.test',
		'account_id' => 7,
		'account_created' => 1600000000,
	);
}

function test_order_mail_address_follows_the_customer()
{
	pg_assert_same('new@example.test', pg_order_mail_address_of(order_mail_address_test_row()), 'the account that ordered');
	pg_assert_same('new@example.test', pg_order_mail_address_of(order_mail_address_test_row(array('user_id' => 0, 'account_id' => null, 'account_created' => null))), 'a guest whose contact staff corrected');
	pg_assert_same('new@example.test', pg_order_mail_address_of(order_mail_address_test_row(array('type' => 'local', 'user_id' => 3))), 'a counter sale: the order holds the cashier, the customer had an account');
}

function test_order_mail_address_falls_back_to_the_order()
{
	foreach (array('', '  ', null, 'no address') as $contact) {
		pg_assert_same('old@example.test', pg_order_mail_address_of(order_mail_address_test_row(array('contact_email_address' => $contact))));
	}

	pg_assert_same('', pg_order_mail_address_of(order_mail_address_test_row(array('contact_email_address' => '', 'billing_email_address' => 'none'))), 'neither is an address');
	pg_assert_same('new@example.test', pg_order_mail_address_of(order_mail_address_test_row(array('billing_email_address' => '', 'contact_email_address' => ' new@example.test '))), 'the order has none');
}

// The contact has to be the order's own customer.
function test_order_mail_address_of_the_orders_own_customer()
{
	$guest = array('user_id' => 0, 'account_id' => 9);

	pg_assert_same('old@example.test', pg_order_mail_address_of(order_mail_address_test_row($guest + array('account_created' => 1700000001))), 'opened after the order');
	pg_assert_same('old@example.test', pg_order_mail_address_of(order_mail_address_test_row($guest + array('account_created' => 0))), 'not known when');
	pg_assert_same('old@example.test', pg_order_mail_address_of(order_mail_address_test_row(array('account_id' => 9, 'account_created' => 1700000001))), 'another account than the one that ordered');
	pg_assert_same('', pg_order_mail_address_of(order_mail_address_test_row($guest + array('account_created' => 0, 'billing_email_address' => ''))), 'no address of its own');
}

// A marketplace's relay address belongs to the one order it was made for.
function test_order_mail_address_marketplace_keeps_the_orders()
{
	pg_assert_same('old@example.test', pg_order_mail_address_of(order_mail_address_test_row(array('type' => 'marketplace'))));
}

// Staff picked the contact at the till: an account it got later is the buyer's.
function test_order_mail_address_counter_sale_follows_its_contact()
{
	$row = order_mail_address_test_row(array('type' => 'local', 'user_id' => 3, 'billing_email_address' => null, 'account_created' => 1700000001));

	pg_assert_same('new@example.test', pg_order_mail_address_of($row));
	pg_assert_same('', pg_order_mail_address_of(array('contact_email_address' => null) + $row), 'a walk-in sale, an erased contact');
}

// The mails of a return, a cancellation and its store credit ask the one
// function, and so do the screens that name the address.
function test_order_mail_address_asked_by_mails_and_screens()
{
	foreach (array('includes/fn/returns.php', 'includes/fn/ecommerce.php', 'includes/fn/store_credit_refunds.php', 'view_return.php', 'add_return.php') as $file) {
		pg_assert_contains('pg_order_mail_address(', pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}
