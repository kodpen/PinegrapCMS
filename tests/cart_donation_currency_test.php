<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a donation amount posted back from the cart while the visitor
 * sees prices in another currency than the base (pg_cart_typed_base_minor()
 * in includes/fn/market_cart.php): the box is filled with the stored amount
 * converted and rounded to cents, so the same figure posted back keeps the
 * stored amount instead of dividing the rounded figure back into base.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// 10.00 TRY shown at 0.02857 USD per TRY is 0.29 USD; dividing 0.29 back
// gave 10.15 TRY, so any cart update (a quantity, a coupon) raised the gift.
function test_cart_donation_unchanged_box_keeps_the_amount()
{
	pg_assert_same(1000, pg_cart_typed_base_minor(0.29, 0.02857, 1000), 'the figure shown, posted back');
	pg_assert_same(1000, pg_cart_typed_base_minor(0.29, '0.02857', '1000'), 'as read from the database');
	pg_assert_same(123456, pg_cart_typed_base_minor(1146.41, 0.92860, 123456), 'a larger amount at a rate near 1');
}

function test_cart_donation_changed_box_is_converted()
{
	pg_assert_same(1050, pg_cart_typed_base_minor(0.30, 0.02857, 1000), 'a new figure is divided back into base');
	pg_assert_same(1050, pg_cart_typed_base_minor(0.30, 0.02857), 'no stored amount (a new line)');
	pg_assert_same(2500, pg_cart_typed_base_minor(25, 1, 1000), 'the base currency');
	pg_assert_same(2500, pg_cart_typed_base_minor(25, 0, 1000), 'no rate counts as the base');
	pg_assert_same(0, pg_cart_typed_base_minor(0, 0.02857, 1000), 'a cleared box removes the line');
}

// The three cart handlers pass the line's stored amount.
function test_cart_donation_handlers_pass_the_stored_amount()
{
	$root = dirname(__DIR__) . '/pinegrap/';

	pg_assert_contains("pg_market_cart_typed_minor(\$donation_amount, \$order_item['price'])", file_get_contents($root . 'shopping_cart.php'), 'shopping_cart.php');
	pg_assert_contains("pg_market_cart_typed_minor(\$donation_amount, \$order_item['price'])", file_get_contents($root . 'express_order.php'), 'express_order.php');
	pg_assert_contains('pg_market_cart_typed_minor($amount, $owns[\'price\'])', file_get_contents($root . 'includes/fn/cart_posted_lines.php'), 'the designed cart');
}
