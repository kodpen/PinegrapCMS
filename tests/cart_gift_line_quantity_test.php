<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the rule that a quantity sent from a cart screen does not change
 * a gift line (pg_cart_line_takes_posted_quantity()): a line an offer placed
 * (order_items.added_by_offer 1) keeps the quantity the offer gives; a 0
 * still takes it out of the cart (the gift is then recorded as refused). A
 * line the shopper added takes every posted quantity.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A line the shopper added takes the posted quantity, 0 and an unreadable box included.
function test_cart_gift_line_quantity_shopper_line()
{
	pg_assert_true(pg_cart_line_takes_posted_quantity(3, 0), 'new quantity');
	pg_assert_true(pg_cart_line_takes_posted_quantity(0, 0), 'zero removes');
	pg_assert_true(pg_cart_line_takes_posted_quantity(null, '0'), 'an unreadable box is still answered');
}

// A gift line keeps its quantity whatever figure is posted for it.
function test_cart_gift_line_quantity_gift_line_kept()
{
	pg_assert_false(pg_cart_line_takes_posted_quantity(2, 1), 'raised');
	pg_assert_false(pg_cart_line_takes_posted_quantity(1, '1'), 'same figure');
	pg_assert_false(pg_cart_line_takes_posted_quantity(5, '1'), 'stored as a string');
	pg_assert_false(pg_cart_line_takes_posted_quantity(null, 1), 'unreadable box ignored');
}

// A 0 on a gift line still takes it out of the cart.
function test_cart_gift_line_quantity_gift_line_removed()
{
	pg_assert_true(pg_cart_line_takes_posted_quantity(0, 1), 'zero removes a gift line');
	pg_assert_true(pg_cart_line_takes_posted_quantity(0, '1'), 'zero removes, flag as a string');
}

// "Complete Order" is not held back by a figure posted for a gift line.
function test_cart_gift_line_quantity_express_order_not_changed()
{
	$items = array(
		array('id' => 11, 'quantity' => 1, 'added_by_offer' => 0),
		array('id' => 12, 'quantity' => 1, 'added_by_offer' => 1),
	);
	$sep = array('decimal' => '.', 'thousands' => ',');
	pg_assert_false(pg_express_order_quantities_changed($items, array('11' => '1', '12' => '4'), $sep), 'gift figure ignored');
	pg_assert_true(pg_express_order_quantities_changed($items, array('11' => '1', '12' => '0'), $sep), 'gift set to 0');
	pg_assert_true(pg_express_order_quantities_changed($items, array('11' => '2', '12' => '1'), $sep), 'shopper line changed');
}
