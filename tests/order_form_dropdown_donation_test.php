<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a donation ordered through the order form's drop-down layout
 * (order_form.php): the cart follows the visitor's market before the line
 * is priced, and a donation with no price (its amount is typed elsewhere)
 * is refused instead of being written as a line of amount 0.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The drop-down layout's branch of the handler.
function _order_form_dropdown_donation_branch()
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/order_form.php'));
	$start = strpos($source, "case 'drop-down selection':");
	return ($start === false) ? '' : substr($source, $start);
}

// pg_market_cart_sync() runs before pg_market_cart_price(), as on the
// product page: add_order_item() syncs only after the amount is fixed, and
// a donation line keeps its amount.
function test_order_form_dropdown_donation_syncs_market_first()
{
	$branch = _order_form_dropdown_donation_branch();
	$sync = strpos($branch, 'pg_market_cart_sync();');
	$price = strpos($branch, '$donation_amount = pg_market_cart_price(');
	pg_assert_true($sync !== false, 'the cart follows the market');
	pg_assert_true($price !== false, 'the donation is priced');
	pg_assert_true($sync !== false && $price !== false && $sync < $price, 'the sync comes first');
}

// A donation whose price is 0 is refused before add_order_item().
function test_order_form_dropdown_donation_zero_refused()
{
	$branch = _order_form_dropdown_donation_branch();
	$guard = strpos($branch, 'if ($donation_amount <= 0) {');
	$add = strpos($branch, 'add_order_item($liveform');
	pg_assert_true($guard !== false, 'a zero amount is checked');
	pg_assert_true($guard !== false && $add !== false && $guard < $add, 'before the line is added');
}
