<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the location a cart is counted at while no shipping method is
 * chosen (includes/fn/stock_pickup.php): a pickup place that covers the cart
 * alone when the default location does not, and the deliveries hidden then.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Answers pg_stock_pickup_covers() for a cart, warehouse 7 being the default.
function stock_pickup_cart_test_covers($needs, $rows, $held = array())
{
	return function ($location_id) use ($needs, $rows, $held) {
		return pg_stock_pickup_covers($needs, $rows, $location_id, 7, $held[$location_id] ?? array());
	};
}

function test_stock_pickup_cart_counts_at_a_place_that_covers_alone()
{
	$one = array(10 => array('quantity' => 1, 'total' => 3));
	$two = array(10 => array('quantity' => 2, 'total' => 4));

	pg_assert_same(3, pg_stock_pickup_pick_place(7, array(3), stock_pickup_cart_test_covers($one, array(10 => array(7 => 0, 3 => 3)))), 'warehouse 0, store 3: counted at the store');
	pg_assert_same(3, pg_stock_pickup_pick_place(7, array(3), stock_pickup_cart_test_covers($two, array(10 => array(7 => 1, 3 => 3)))), 'warehouse 1, store 3, two pieces: not cut to one');
	pg_assert_same(7, pg_stock_pickup_pick_place(7, array(3), stock_pickup_cart_test_covers($two, array(10 => array(7 => 2, 3 => 3)))), 'the warehouse covers: nothing changes');
	pg_assert_same(7, pg_stock_pickup_pick_place(7, array(), stock_pickup_cart_test_covers($one, array(10 => array(7 => 0, 3 => 3)))), 'the only place is closed: counted as before');
	pg_assert_same(4, pg_stock_pickup_pick_place(7, array(3, 4), stock_pickup_cart_test_covers($two, array(10 => array(3 => 1, 4 => 2)))), 'the second place covers alone');
}

function test_stock_pickup_cart_never_adds_locations_up()
{
	$needs = array(10 => array('quantity' => 4, 'total' => 6));

	pg_assert_same(7, pg_stock_pickup_pick_place(7, array(3, 4), stock_pickup_cart_test_covers($needs, array(10 => array(7 => 1, 3 => 3, 4 => 2)))), 'six in all, no place has four');

	$needs = array(10 => array('quantity' => 1, 'total' => 3), 11 => array('quantity' => 1, 'total' => 5));
	pg_assert_same(7, pg_stock_pickup_pick_place(7, array(3), stock_pickup_cart_test_covers($needs, array(10 => array(3 => 3), 11 => array(7 => 5)))), 'a place that covers one line of two does not cover the cart');
}

function test_stock_pickup_cart_place_less_held_units()
{
	$needs = array(10 => array('quantity' => 2, 'total' => 3));
	$rows = array(10 => array(7 => 0, 3 => 3));

	pg_assert_same(3, pg_stock_pickup_pick_place(7, array(3), stock_pickup_cart_test_covers($needs, $rows, array(3 => array(10 => 1)))), 'one held: two are left');
	pg_assert_same(7, pg_stock_pickup_pick_place(7, array(3), stock_pickup_cart_test_covers($needs, $rows, array(3 => array(10 => 2)))), 'two held: the place does not cover');
}

function test_stock_pickup_cart_counts_a_set_by_its_parts()
{
	$part = function ($id, $quantity) {
		return array('product_id' => $id, 'quantity' => $quantity, 'inventory' => '1', 'backorder' => '0', 'inventory_quantity' => 4);
	};
	$needs = pg_stock_pickup_line_needs(array(
		array('product_id' => 50, 'quantity' => 1, 'inventory' => '0', 'backorder' => '0', 'inventory_quantity' => 0, 'components' => array($part(10, 2), $part(11, 1))),
		$part(10, 1),
	));

	pg_assert_same(3, pg_stock_pickup_pick_place(7, array(3), stock_pickup_cart_test_covers($needs, array(10 => array(7 => 1, 3 => 3), 11 => array(3 => 1)))), 'the store holds the parts and the piece bought alone');
	pg_assert_same(7, pg_stock_pickup_pick_place(7, array(3), stock_pickup_cart_test_covers($needs, array(10 => array(7 => 1, 3 => 2), 11 => array(3 => 1)))), 'one short for the piece bought alone');
}

function test_stock_pickup_delivery_is_hidden_when_it_would_cut_the_cart()
{
	$needs = array(10 => array('quantity' => 1, 'total' => 3));
	$covers = stock_pickup_cart_test_covers($needs, array(10 => array(7 => 0, 3 => 3)));

	pg_assert_true(!pg_stock_pickup_delivery_fits(3, 7, $covers), 'counted at the store, a delivery would leave from the empty warehouse');
	pg_assert_true(pg_stock_pickup_delivery_fits(3, 3, $covers), 'another recipient collects at the store: the order leaves from there');
	pg_assert_true(pg_stock_pickup_delivery_fits(7, 7, $covers), 'no place covers, or a delivery is chosen: as before');
	pg_assert_true(pg_stock_pickup_delivery_fits(3, 7, stock_pickup_cart_test_covers($needs, array(10 => array(7 => 1, 3 => 3)))), 'the warehouse covers: both are offered');
}

// Two stores that each hold the whole cart: the shopper picks either one. A
// third holds one piece of the two, a fourth is closed.
function test_stock_pickup_offers_every_place_that_covers_alone()
{
	$covers = stock_pickup_cart_test_covers(array(10 => array('quantity' => 2, 'total' => 9)), array(10 => array(7 => 0, 3 => 3, 4 => 2, 5 => 1, 6 => 3)));
	$locations = array(
		array('id' => 7, 'enabled' => 1),
		array('id' => 3, 'enabled' => 1),
		array('id' => 4, 'enabled' => 1),
		array('id' => 5, 'enabled' => 1),
		array('id' => 6, 'enabled' => 0),
	);
	$delivery_fits = function () use ($covers) {
		return pg_stock_pickup_delivery_fits(pg_stock_pickup_pick_place(7, array(3, 4, 5), $covers), 7, $covers);
	};
	$methods = array(1, 23, 24, 25, 26);
	$map = array(23 => 3, 24 => 4, 25 => 5, 26 => 6);

	pg_assert_same(array(1 => 23, 2 => 24), pg_stock_pickup_methods_offered($methods, $map, $locations, $covers, $delivery_fits), 'both stores that cover alone, no delivery, no place that is short or closed');

	$covers = stock_pickup_cart_test_covers(array(10 => array('quantity' => 2, 'total' => 9)), array(10 => array(7 => 2, 3 => 3, 4 => 2)));
	pg_assert_same(array(0 => 1, 1 => 23, 2 => 24), pg_stock_pickup_methods_offered($methods, $map, $locations, $covers, function () use ($covers) {
		return pg_stock_pickup_delivery_fits(pg_stock_pickup_pick_place(7, array(3, 4), $covers), 7, $covers);
	}), 'the warehouse covers too: the delivery comes back');
}

// Both cart checks take the location from the one helper; completion and the
// stock holds keep reading the order's own.
function test_stock_pickup_cart_location_callers()
{
	$source = function ($relative) {
		return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $relative);
	};

	pg_assert_contains('$stock_location_id = pg_stock_pickup_cart_location($cart_order_id);', $source('includes/fn/ecommerce.php'), 'check_inventory()');
	pg_assert_contains('$location_id = pg_stock_pickup_cart_location((int) $order_id);', $source('includes/fn/bundles.php'), 'pg_bundle_check_inventory()');
	pg_assert_contains('pg_stock_hold_location(pg_stock_order_location($order_id))', $source('includes/fn/stock_holds.php'), 'the holds');
	pg_assert_contains('$location_id = pg_stock_order_location($order_id);', $source('includes/fn/stock_sales.php'), 'completion');
	pg_assert_same(2, substr_count($source('get_shipping_method.php'), "(int) \$_GET['ship_to_id']);\n"), 'both layouts name the recipient that chooses');
	pg_assert_same(2, substr_count($source('shipping.php'), '(int) $ship_to_id)'), 'the list and the check too');
}
