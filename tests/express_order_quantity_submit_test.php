<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a quantity changed on the express order page and sent with
 * "Complete Order" (pg_express_order_quantities_changed(),
 * includes/fn/widgets_express_order.php): the order is not placed with the
 * old quantity, the page comes back with the new one and its total.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function express_order_quantity_submit_test_items()
{
	return array(
		array('id' => 11, 'quantity' => 1),
		array('id' => 12, 'quantity' => 2),
	);
}

// The quantities as stored, or none posted: the order goes on.
function test_express_order_quantity_submit_unchanged()
{
	$items = express_order_quantity_submit_test_items();
	$separators = array('decimal' => ',', 'thousands' => '.');

	pg_assert_false(pg_express_order_quantities_changed($items, array('11' => '1', '12' => '2'), $separators), 'same quantities');
	pg_assert_false(pg_express_order_quantities_changed($items, array('11' => ' 1 '), $separators), 'a box left out keeps its line');
	pg_assert_false(pg_express_order_quantities_changed($items, null, $separators), 'no quantity boxes');
	pg_assert_false(pg_express_order_quantities_changed($items, '3', $separators), 'a single value is no list');
	pg_assert_false(pg_express_order_quantities_changed($items, array('99' => '5'), $separators), 'a line no longer in the cart');
	pg_assert_false(pg_express_order_quantities_changed($items, array('11' => array('3')), $separators), 'a list in a box leaves the line as it is');
}

// A new quantity, 0 or a box that holds no whole number stops the submit:
// the update writes it (or marks the box) and the visitor sees the total.
function test_express_order_quantity_submit_changed()
{
	$items = express_order_quantity_submit_test_items();
	$separators = array('decimal' => ',', 'thousands' => '.');

	pg_assert_true(pg_express_order_quantities_changed($items, array('11' => '3', '12' => '2'), $separators), 'a raised quantity');
	pg_assert_true(pg_express_order_quantities_changed($items, array('12' => '0'), $separators), 'a line taken out');
	pg_assert_true(pg_express_order_quantities_changed($items, array('11' => '2,5'), $separators), 'no whole number');
}
