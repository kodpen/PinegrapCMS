<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Proceed to Checkout" of a cart built with the visual editor
 * (cart_action.php, submit_checkout). The cart page checked the quantities,
 * the stock and the event places when it was drawn; the press did not check
 * them again, so a product that sold out while the page was open went through
 * the address, shipping and billing steps and was taken off at the payment.
 * The classic cart checks them on the press and stays on the cart.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_cart_action_checkout_checks_the_cart_again()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/cart_action.php');

	$offers = strrpos($source, 'apply_offers_to_cart();');
	$quantity = strpos($source, 'check_quantity($lf);', (int) $offers);
	$inventory = strpos($source, 'check_inventory($lf);', (int) $offers);
	$reservations = strpos($source, 'check_reservations($lf);', (int) $offers);
	$redirect = strpos($source, "\$checkout_to = isset(\$_POST['checkout_to'])", (int) $offers);

	pg_assert_true($quantity !== false && $quantity > $offers, 'the quantity limits, once the cart is priced');
	pg_assert_true($inventory !== false && $inventory > $quantity, 'then the stock');
	pg_assert_true($reservations !== false && $reservations > $inventory, 'then the event places');
	pg_assert_true($redirect !== false && $redirect > $reservations, 'all before the checkout page is chosen');
}

function test_cart_action_checkout_stays_on_the_cart_after_a_notice()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/cart_action.php');

	pg_assert_contains('if ($checkout && $oid > 0 && !$lf->check_form_errors() && !$lf->check_form_notices()) {', $source, 'a cut or removed line is read on the cart');
}
