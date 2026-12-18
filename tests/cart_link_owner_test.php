<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for whose account a cart becomes when it is opened through its
 * saved-cart link (?r=): the signed-in opener's, or no account for a guest.
 * The order used to stay on the account that built the cart, which then saw
 * the buyer's billing details in its order history and View Order.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_link_owner.php');

// A signed-in opener takes the order over; the same account on another
// device writes nothing.
function test_cart_link_owner_signed_in_opener()
{
	pg_assert_same(array('user_id' => 7, 'contact_id' => 70), pg_cart_link_owner(array('user_id' => 3, 'contact_id' => 30), true, false, 7, 70));
	pg_assert_same(array('user_id' => 7, 'contact_id' => 0), pg_cart_link_owner(array('user_id' => 0, 'contact_id' => 0), true, false, '7', null));
	pg_assert_same(null, pg_cart_link_owner(array('user_id' => '3', 'contact_id' => '30'), true, false, 3, 30));
	pg_assert_same(null, pg_cart_link_owner(array('user_id' => '3', 'contact_id' => '0'), true, false, '3', null));
}

// A guest opener leaves the order with no account; a guest cart stays so.
function test_cart_link_owner_guest_opener()
{
	pg_assert_same(array('user_id' => 0, 'contact_id' => 0), pg_cart_link_owner(array('user_id' => 3, 'contact_id' => 30), false, false, '', ''));
	pg_assert_same(array('user_id' => 0, 'contact_id' => 0), pg_cart_link_owner(array('user_id' => 0, 'contact_id' => 30), false, false, '', ''));
	pg_assert_same(null, pg_cart_link_owner(array('user_id' => '0', 'contact_id' => '0'), false, false, '', ''));
}

// Staff ghosting a customer act as that customer: the order is not moved,
// as initialize_order() does not rebind it either.
function test_cart_link_owner_ghost_keeps_owner()
{
	pg_assert_same(null, pg_cart_link_owner(array('user_id' => 3, 'contact_id' => 30), true, true, 7, 70));
}

// A builder completing their own cart after someone else opened the link gets
// it back: the checkout's initialize_order() rebinds a session order to the
// signed-in visitor, and the pages that open a link call the take-over.
function test_cart_link_owner_wired_into_both_entry_points()
{
	$ecommerce = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	pg_assert_true(strpos($ecommerce, "db_q(\"UPDATE orders SET user_id = ?, contact_id = ? WHERE id = ?\"") !== false, 'initialize_order() rebinds a session order');

	$retrieve = file_get_contents(PG_FUNCTIONS_DIR . '/retrieve_order.php');
	pg_assert_true(strpos($retrieve, 'pg_cart_link_take_over(') !== false, 'retrieve_order() takes the order over');

	$widget = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_express_order.php');
	pg_assert_true(strpos($widget, 'pg_cart_link_take_over(') !== false, 'the designer widgets take the order over');
}

// An opened link clears the billing details whoever filled the cart before
// left on the row, on every checkout screen: the designer cart and express
// order widgets kept them and prefilled the builder's name, address, phone
// and e-mail for the opener, who then sent them with their own order.
function test_cart_link_reset_columns_cover_the_prefilled_billing_fields()
{
	$columns = function_exists('pg_cart_link_reset_columns') ? pg_cart_link_reset_columns() : array();

	foreach (array('billing_salutation', 'billing_first_name', 'billing_last_name', 'billing_company',
		'billing_address_1', 'billing_address_2', 'billing_city', 'billing_state', 'billing_zip_code',
		'billing_country', 'billing_phone_number', 'billing_fax_number', 'billing_email_address',
		'referral_source_code') as $column) {
		pg_assert_same('', $columns[$column] ?? null, $column . ' is cleared');
	}

	pg_assert_same('0', $columns['billing_complete'] ?? null, 'the billing step is open again');
	pg_assert_same('0', $columns['billing_address_verified'] ?? null, 'the verified address is not kept');
}

function test_cart_link_reset_billing_wired_into_both_entry_points()
{
	$retrieve = file_get_contents(PG_FUNCTIONS_DIR . '/retrieve_order.php');
	pg_assert_true(strpos($retrieve, 'pg_cart_link_reset_billing(') !== false, 'retrieve_order() clears the billing details');

	$widget = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_express_order.php');
	pg_assert_true(strpos($widget, 'pg_cart_link_reset_billing(') !== false, 'the designer widgets clear the billing details');
}

// A left-cart message's link opened on a classic cart or express order page
// counts as the cart coming back, as on the designer widgets: the classic
// pages recorded no restore, so Recovered carts showed fewer carts coming
// back and the touch never got its click.
function test_cart_link_classic_pages_record_the_restore()
{
	$retrieve = file_get_contents(PG_FUNCTIONS_DIR . '/retrieve_order.php');
	pg_assert_true(strpos($retrieve, 'pg_cart_recovery_restored(') !== false, 'retrieve_order() marks the touch restored');
}

// The visit that opened the link is the cart's: a campaign code it came with
// replaces the order's, an empty one keeps the earlier code; the UTM fields
// move together, only when the visit carries a source.
function test_cart_link_visit_columns()
{
	$utm = array('utm_source' => 'mail', 'utm_medium' => 'email', 'utm_campaign' => 'cart', 'utm_term' => '', 'utm_content' => 'button');
	$columns = function_exists('pg_cart_link_visit_columns') ? pg_cart_link_visit_columns('SPRING', $utm) : null;

	pg_assert_same(array('tracking_code' => 'SPRING') + $utm, $columns, 'code and UTM written');
	pg_assert_same(array(), function_exists('pg_cart_link_visit_columns') ? pg_cart_link_visit_columns('', array('utm_source' => '')) : null, 'nothing new: nothing written');
	pg_assert_same(array('tracking_code' => 'X'), function_exists('pg_cart_link_visit_columns') ? pg_cart_link_visit_columns('X', array()) : null, 'no UTM source: the UTM fields stay');
}

// Both entry points record the visit (the order's address, campaign code and
// UTM, the visit's "order retrieved"): the designer cart and express order
// widgets wrote none of it, so a cart restored there from the reminder
// e-mail kept the builder's address and the visit report missed it.
function test_cart_link_visit_wired_into_both_entry_points()
{
	$retrieve = file_get_contents(PG_FUNCTIONS_DIR . '/retrieve_order.php');
	pg_assert_true(strpos($retrieve, 'pg_cart_link_record_visit(') !== false, 'retrieve_order() records the visit');

	$widget = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_express_order.php');
	pg_assert_true(strpos($widget, 'pg_cart_link_record_visit(') !== false, 'the designer widgets record the visit');
}
