<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The recipient of a cart line stays right: a line whose product no longer
 * ships leaves its recipient (includes/fn/cart_product_changes.php), and the
 * shopper is one recipient whatever language the cart was opened in
 * (includes/fn/cart_own_recipient.php). Also the up-sell button of an offer
 * whose page is gone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

foreach (array('cart_product_changes', 'cart_own_recipient') as $cart_recipient_test_module) {
	if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/' . $cart_recipient_test_module . '.php')) {
		require_once(PG_FUNCTIONS_DIR . '/includes/fn/' . $cart_recipient_test_module . '.php');
	}
}

// The body of a function in a file.
function cart_recipient_test_function($file, $name)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file));
	$start = strpos($source, 'function ' . $name . '(');
	$end = ($start !== false) ? strpos($source, "\n}\n", $start) : false;

	return ($end !== false) ? substr($source, $start, $end - $start) : '';
}

function test_cart_recipient_line_that_no_longer_ships_leaves()
{
	pg_assert_true(pg_cart_line_leaves_recipient(true, '0', '12'), 'it stopped shipping');
	pg_assert_false(pg_cart_line_leaves_recipient(true, '1', '12'), 'it ships');
	pg_assert_false(pg_cart_line_leaves_recipient(true, '0', '0'), 'it goes to nobody already');
	pg_assert_false(pg_cart_line_leaves_recipient(true, null, '12'), 'a deleted product is a gone line');
	pg_assert_false(pg_cart_line_leaves_recipient(false, '0', '12'), 'the shop ships nothing');
}

// A page opened beside the payment service's page must not change the order
// the shopper is paying; what they send from the cart or checkout ends the wait.
function test_cart_recipient_waits_for_a_payment()
{
	$waiting = array('payment_state' => array('stripe' => array('order_id' => 7)));

	pg_assert_true(pg_cart_payment_waits($waiting, 'GET', false), 'a page looked at while the payment is open');
	pg_assert_false(pg_cart_payment_waits($waiting, 'POST', false), 'the shopper goes on from the cart');
	pg_assert_true(pg_cart_payment_waits(array(), 'POST', true), 'the payment service sends the shopper back');
	pg_assert_false(pg_cart_payment_waits(array(), 'GET', false), 'no payment');
	pg_assert_false(pg_cart_payment_waits(array('payment_state' => array()), 'GET', false), 'none left');
	pg_assert_false(pg_cart_payment_waits(null, 'GET', false), 'no cart');
}

function test_cart_recipient_unshipped_line_is_told_once()
{
	$session = $_SESSION ?? null;
	$_SESSION = array('ecommerce' => array('order_id' => 7));

	pg_cart_unshipped_line_keep(7, array('product_name' => 'B1', 'short_description' => 'Book <b>'));
	pg_cart_unshipped_line_keep(7, array('product_name' => 'B1', 'short_description' => 'Book <b>'));
	pg_cart_unshipped_line_keep(7, array('product_name' => 'B2', 'short_description' => ''));

	$notices = pg_cart_unshipped_line_notices(7);
	pg_assert_same(2, count($notices), 'each product once');
	pg_assert_contains('Book &lt;b&gt;', $notices[0], 'by its name, escaped');
	pg_assert_contains('B2', $notices[1], 'by its item code');
	pg_assert_same(array(), pg_cart_unshipped_line_notices(7), 'told once');

	pg_cart_unshipped_line_keep(7, array('product_name' => 'B1'));
	pg_assert_same(array(), pg_cart_unshipped_line_notices(8), 'not on another cart');

	$_SESSION = $session;
}

function test_cart_recipient_unshipped_line_callers()
{
	$prices = cart_recipient_test_function('includes/fn/ecommerce.php', 'update_order_item_prices');
	pg_assert_contains('pg_cart_take_unshipped_lines(', $prices, 'when the cart is priced');
	pg_assert_true(strpos($prices, 'pg_cart_take_unshipped_lines(') > strpos($prices, 'SET price = ?'), 'after the prices the shipping is worked out from');

	$check = cart_recipient_test_function('includes/fn/ecommerce.php', 'check_quantity');
	pg_assert_contains('pg_cart_take_unshipped_lines(', $check, 'the check every cart page and the submit start with');
	pg_assert_contains('pg_cart_unshipped_line_notices(', $check, 'and says so');

	// The answers of the line's product form stay with the line when its
	// recipient goes, and both ways out settle the recipient the same way.
	$take = cart_recipient_test_function('includes/fn/cart_product_changes.php', 'pg_cart_take_unshipped_lines');
	pg_assert_true(strpos($take, 'UPDATE form_data') !== false && strpos($take, 'UPDATE form_data') < strpos($take, 'pg_ship_to_after_line_left('), 'the form answers first');
	pg_assert_true(strpos($take, 'pg_ship_to_has_paid_line(') > strpos($take, 'pg_ship_to_after_line_left('), 'a free gift left alone goes, or the submit refuses the order for it');
	pg_assert_contains('pg_ship_to_after_line_left(', cart_recipient_test_function('includes/fn/ecommerce.php', 'remove_order_item'), 'a removed line too');
}

function test_cart_recipient_own_words()
{
	$words = pg_own_recipient_words();

	foreach (array('myself', 'kendime', 'mich selbst', 'moi-même', 'a mí mismo') as $word) {
		pg_assert_true(in_array($word, $words, true), $word . ' is the shopper');
		pg_assert_true(pg_own_recipient_is($word), $word . ' is the shopper');
	}

	pg_assert_true(pg_own_recipient_is('Myself'), 'in any case');

	// "Me" is "Ben" in Turkish, and Ben is a person.
	foreach (array('Me', 'Ben', 'Moi', 'Ich', 'Yo', 'Kendim', 'Myself Jr', '', 'Ayşe') as $name) {
		pg_assert_false(pg_own_recipient_is($name), '"' . $name . '" is a person');
	}
}

function test_cart_recipient_own_recipient_is_found_in_any_language()
{
	$rows = array(
		array('id' => '3', 'ship_to_name' => 'Ben'),
		array('id' => '4', 'ship_to_name' => 'kendime'),
		array('id' => '5', 'ship_to_name' => 'myself'),
	);

	pg_assert_same(5, pg_own_recipient_pick($rows, 'myself'), 'the one of the page\'s language first');
	pg_assert_same(4, pg_own_recipient_pick($rows, 'kendime'), 'in Turkish');
	pg_assert_same(4, pg_own_recipient_pick($rows, 'mich selbst'), 'else the first of another language');
	pg_assert_same(0, pg_own_recipient_pick(array($rows[0]), 'myself'), 'a person is not the shopper');
	pg_assert_same(0, pg_own_recipient_pick(array(), 'myself'), 'none');

	pg_assert_same(lang('myself'), pg_ship_to_name_for_add('kendime', ''), 'a pick list drawn in the other language');
	pg_assert_same('Ben', pg_ship_to_name_for_add('', 'Ben'), 'a typed name');

	pg_assert_contains('pg_own_recipient_pick(', cart_recipient_test_function('includes/fn/ecommerce.php', 'pg_ship_to_find_id'), 'before a new one is opened');
	pg_assert_contains('pg_ship_to_find_id(', cart_recipient_test_function('includes/fn/ecommerce.php', 'pg_single_recipient_ship_to_id'), 'an offer\'s gift asks the same');
	pg_assert_contains('pg_own_recipient_is(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_shipping_address_and_arrival.php'), 'the billing address box');
	pg_assert_contains('pg_own_recipient_is(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/myself_upsell.php'), 'the "for myself too" offer');
}

function test_cart_recipient_same_as_billing_box()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_shipping_address.php');

	pg_assert_true(pg_sa_offers_same_as_billing(true, array('kendime', 'Ayşe'), 'kendime', false), 'the shopper');
	pg_assert_false(pg_sa_offers_same_as_billing(true, array('kendime', 'Ayşe'), 'Ayşe', false), 'another person beside the shopper');
	pg_assert_true(pg_sa_offers_same_as_billing(true, array('Ayşe'), 'Ayşe', false), 'no recipient is the shopper');
}

// The up-sell button led to an error page when its page lay in the Recycle
// Bin and to the home page when it was deleted.
function test_cart_recipient_upsell_button_page()
{
	$offers = cart_recipient_test_function('includes/fn/ecommerce.php', 'apply_offers_to_cart');
	$live = strpos($offers, "pg_live_page_name(\$upsell_offer['upsell_action_page_id'])");
	pg_assert_true($live !== false && $live < strrpos($offers, "'upsell_offers' => \$upsell_offers"), 'no button to a page that is gone');
}
