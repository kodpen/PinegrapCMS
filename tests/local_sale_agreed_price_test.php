<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The price of a counter line for the account the sale is made to
 * (local_sale_line_price(), includes/fn/local_order.php): the account's
 * agreed price when it is lower than the list price.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/price_lists.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/storefront.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/local_order.php');

function local_sale_agreed_line($with = array())
{
	return $with + array('price' => 10000, 'list_price' => 10000, 'selection_type' => 'checkbox', 'gift_card' => 0, 'added_by_offer' => 0, 'offer_id' => 0);
}

function local_sale_agreed_terms($price, $rate = 0)
{
	return array('price' => $price, 'discount_rate' => $rate, 'source' => 'product');
}

function test_local_sale_agreed_price_of_the_account()
{
	// No setting is read: the store's own switch plays no part at the counter.
	pg_assert_same(array('price' => 8000, 'agreed' => true), local_sale_line_price(local_sale_agreed_line(), local_sale_agreed_terms(8000)), 'the account\'s own price');
	pg_assert_same(array('price' => 9000, 'agreed' => true), local_sale_line_price(local_sale_agreed_line(), local_sale_agreed_terms(0, 10)), 'the product\'s discount');
	pg_assert_same(array('price' => 9000, 'agreed' => true), local_sale_line_price(local_sale_agreed_line(), erp_account_price_terms_pick(array('entries' => array(), 'discount_rate' => 10.0), 7)), 'the account\'s general discount');
}

function test_local_sale_agreed_price_dearer_than_the_list_is_left_out()
{
	pg_assert_same(array('price' => 10000, 'agreed' => false), local_sale_line_price(local_sale_agreed_line(), local_sale_agreed_terms(12000)), 'the list price stands');
}

function test_local_sale_agreed_price_needs_an_account()
{
	pg_assert_same(array('price' => 10000, 'agreed' => false), local_sale_line_price(local_sale_agreed_line(array('price' => 8000)), null), 'the customer was taken off: the list price again');
}

function test_local_sale_agreed_price_leaves_a_donation_and_an_offer_line()
{
	$terms = local_sale_agreed_terms(8000);

	pg_assert_same(array('price' => 2500, 'agreed' => false), local_sale_line_price(local_sale_agreed_line(array('price' => 2500, 'list_price' => 0, 'selection_type' => 'donation')), $terms), 'the amount given');
	pg_assert_same(array('price' => 10000, 'agreed' => false), local_sale_line_price(local_sale_agreed_line(array('price' => 2500, 'selection_type' => 'donation')), $terms), 'a donation with a price sells at it');
	pg_assert_same(array('price' => 0, 'agreed' => false), local_sale_line_price(local_sale_agreed_line(array('price' => 0, 'added_by_offer' => 1)), $terms), 'a line an offer added');
	pg_assert_same(array('price' => 9500, 'agreed' => false), local_sale_line_price(local_sale_agreed_line(array('price' => 9500, 'offer_id' => 3)), $terms), 'a line an offer changed');
	pg_assert_same(array('price' => 10000, 'agreed' => false), local_sale_line_price(local_sale_agreed_line(array('gift_card' => 1)), $terms), 'a gift card sells at its face value');
}

function test_local_sale_agreed_price_of_a_product_that_is_gone()
{
	pg_assert_same(array('price' => 7000, 'agreed' => false), local_sale_line_price(local_sale_agreed_line(array('price' => 7000, 'list_price' => null)), local_sale_agreed_terms(100)), 'the line keeps its price');
}

function test_local_sale_agreed_price_account_that_buys()
{
	$account = array('id' => 5, 'kind' => 'customer', 'status' => 'active');

	pg_assert_same(true, local_sale_account_buys($account, 9), 'an active customer');
	pg_assert_same(true, local_sale_account_buys(array('kind' => 'both') + $account, 9), 'a customer that is a supplier too');
	pg_assert_same(false, local_sale_account_buys(array('kind' => 'supplier') + $account, 9), 'a supplier only');
	pg_assert_same(false, local_sale_account_buys(array('status' => 'passive') + $account, 9), 'an account that is not active');
	pg_assert_same(false, local_sale_account_buys($account, 5), 'the walk-in account');
	pg_assert_same(false, local_sale_account_buys(null, 9), 'no account');
}

// Both ways of selling name the account to the shared completion, which prices
// the lines again: one that names none would put the list price back.
function test_local_sale_agreed_price_account_reaches_the_completion()
{
	$sale = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/local_sale.php');
	$order = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/local_order.php');
	$api = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/orders_create.php');

	pg_assert_contains("\$input['price_account_id'] = local_sale_price_account()", $sale, 'the counter names the account');
	pg_assert_contains("local_sale_lines(\$order_id, (int) (\$input['price_account_id'] ?? 0), \$tax_exempt)", $order, 'the completion prices for it');
	pg_assert_contains("'price_account_id' => \$price_account_id", $api, 'POST /orders names the account');
}
