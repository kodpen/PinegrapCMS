<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults the bug hunt of pickup at a location fixed
 * (includes/fn/stock_pickup.php and the place its callers print).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Units other checkouts hold at the location are not free for this cart:
// the cart check takes them off (check_inventory()), so the offer must too,
// or a pickup is offered whose lines the submit then cuts.
function test_stock_pickup_hunt_covers_counts_holds()
{
	$needs = array(10 => array('quantity' => 2, 'total' => 9));
	$rows = array(10 => array(7 => 5, 3 => 2));

	pg_assert_true(pg_stock_pickup_covers($needs, $rows, 3, 7), 'nothing held: the shop holds exactly two');
	pg_assert_true(pg_stock_pickup_covers($needs, $rows, 3, 7, array()), 'an empty hold list changes nothing');
	pg_assert_true(!pg_stock_pickup_covers($needs, $rows, 3, 7, array(10 => 1)), 'one of the two held by another cart: not covered');
	pg_assert_true(pg_stock_pickup_covers($needs, $rows, 7, 7, array(10 => 3)), 'five less three held still covers two');
	pg_assert_true(pg_stock_pickup_covers($needs, $rows, 3, 7, array(11 => 4)), 'a hold of another product does not count');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/stock_pickup.php');
	pg_assert_true(strpos($source, 'pg_stock_hold_held_for(array_keys($needs), $location_id, $order_id)') !== false, 'the filter reads the holds at each location for the cart');
}

// An order placed for pickup keeps naming its place after the location is
// turned off: the receipt, the order screen and the shipped mail tell the
// customer where to collect it. The checkout still offers enabled ones only.
function test_stock_pickup_hunt_placed_order_names_a_turned_off_location()
{
	$locations = array(
		array('id' => 3, 'name' => 'Shop', 'address' => '', 'enabled' => 1),
		array('id' => 5, 'name' => 'Closed shop', 'address' => '', 'enabled' => 0),
	);

	pg_assert_same(null, pg_stock_pickup_location_of(5, $locations), 'the checkout: a turned-off location is not offered');
	pg_assert_same('Closed shop', pg_stock_pickup_location_of(5, $locations, false)['name'], 'a placed order: the turned-off location still named');
	pg_assert_same(null, pg_stock_pickup_location_of(99, $locations, false), 'an unknown location is never named');

	$source = function ($relative) {
		return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $relative);
	};

	pg_assert_true(strpos($source('includes/fn/stock_pickup.php'), '$location = pg_stock_pickup_location($method_id, false);') !== false, 'the shipped mail names a turned-off location');
	pg_assert_true(strpos($source('view_order.php'), "pg_stock_pickup_location(\$recipient['shipping_method_id'], false)") !== false, 'the order screen names a turned-off location');

	foreach (array('get_order_receipt.php', 'get_order_receipt_in_plain_text.php') as $file) {
		pg_assert_same(0, substr_count($source($file), "pg_stock_pickup_describe(\$row['shipping_method_id'], \$row['shipping_method_description'])")
			+ substr_count($source($file), "pg_stock_pickup_describe(\$row['shipping_method_id'], \$row['shipping_method_description'], true)")
			+ substr_count($source($file), "pg_stock_pickup_describe(\$pickup_ship_to['shipping_method_id'], \$pickup_ship_to['shipping_method_description'])"), $file . ': every call names a turned-off location');
	}
}

// Files land before the upgrade runs: on a site whose 11.0.162 step has not
// run, shipping_methods has no stock_location_id, and the All Shipping
// Methods list read it unguarded ("Query failed."). Without a database
// pg_schema_has() answers false, the state of such a site.
function test_stock_pickup_hunt_method_list_without_the_column()
{
	$sql = pg_shipping_method_list_sql();

	pg_assert_true(strpos($sql, 'shipping_methods.stock_location_id') === false, 'the column is not read before the step has run');
	pg_assert_true(strpos($sql, "0 AS stock_location_id") !== false, 'every method reads as no pickup');
}

// A pickup method carries no rate (pg_stock_pickup_columns() zeroes every
// one); the list's quick edit locked the base rate but let the weight rates
// and the item rate be typed, so a pickup was charged per unit.
function test_stock_pickup_hunt_quick_edit_locks_every_rate()
{
	$pickup = array('stock_location_id' => 3, 'variable_base_rate' => 0);
	$delivery = array('stock_location_id' => 0, 'variable_base_rate' => 0);

	foreach (array('service', 'realtime_rate', 'base_rate', 'primary_weight_rate', 'secondary_weight_rate', 'item_rate', 'street', 'po_box') as $field) {
		pg_assert_true(pg_shipping_method_quick_locked($pickup, $field) !== '', 'a pickup method keeps ' . $field . ' as text');
		pg_assert_same('', pg_shipping_method_quick_locked($delivery, $field), 'a delivery method changes ' . $field);
	}

	foreach (array('name', 'message', 'code', 'handling', 'transit', 'protected') as $field) {
		pg_assert_same('', pg_shipping_method_quick_locked($pickup, $field), 'a pickup method changes ' . $field);
	}
}
