<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the minimum and maximum quantity check of a cart line
 * (pg_cart_line_quantity_limit(), used by check_quantity()). A line an offer
 * placed (an 'add product' gift) carries the offer's quantity, which
 * apply_offers_to_cart() writes back on every cart pass; check_quantity()
 * raised it to the product's minimum or cut it to its maximum, so the
 * shopper got extra free units, or checkout bounced between the two and
 * the order never went through.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A line the shopper bought is held to the product's limits.
function test_cart_line_quantity_limit_shopper_line()
{
	pg_assert_same(array('quantity' => 3, 'kind' => 'fixed'), pg_cart_line_quantity_limit(1, 3, 3, 0), 'fixed quantity');
	pg_assert_same(array('quantity' => 2, 'kind' => 'minimum'), pg_cart_line_quantity_limit(1, 2, 0, 0), 'raised to the minimum');
	pg_assert_same(array('quantity' => 5, 'kind' => 'maximum'), pg_cart_line_quantity_limit(9, 0, 5, 0), 'cut to the maximum');
	pg_assert_same(array('quantity' => 4, 'kind' => ''), pg_cart_line_quantity_limit(4, 2, 5, 0), 'inside the limits');
	pg_assert_same(array('quantity' => 7, 'kind' => ''), pg_cart_line_quantity_limit(7, 0, 0, 0), 'no limits');
}

// A gift line keeps the quantity its offer gives.
function test_cart_line_quantity_limit_offer_gift_line_untouched()
{
	pg_assert_same(array('quantity' => 1, 'kind' => ''), pg_cart_line_quantity_limit(1, 2, 0, 1), 'gift below the minimum');
	pg_assert_same(array('quantity' => 3, 'kind' => ''), pg_cart_line_quantity_limit(3, 0, 2, 1), 'gift above the maximum');
	pg_assert_same(array('quantity' => 1, 'kind' => ''), pg_cart_line_quantity_limit(1, 3, 3, '1'), 'gift beside a fixed quantity');
}

// check_quantity() reads the added_by_offer flag and asks the rule.
function test_check_quantity_uses_the_line_rule()
{
	$src = pg_test_function_source('check_quantity');
	pg_assert_contains('order_items.added_by_offer', $src, 'check_quantity() reads the gift flag');
	pg_assert_contains('pg_cart_line_quantity_limit(', $src, 'check_quantity() asks the line rule');
}
