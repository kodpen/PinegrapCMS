<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the units an address that sent a part still holds on the shelf
 * when a short pick's count is set (pg_pack_held_rows()): the stock count's
 * read with the address beside it, run on an in-memory SQLite copy of the
 * tables, and the count it leaves on sale.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_count_held.php');

// What the addresses of these orders hold of product 4. An order is its
// orders row's status, paid_at and location; its line's quantity, taken,
// whether a shipped quantity was typed, that quantity and the units refunded;
// and whether a parcel left. $set: units of product 4 in one of the line.
function _pack_held_part_sent(array $orders, $set = 0)
{
	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, status TEXT, type TEXT, order_date INT, paid_at INT, stock_location_id INT)');
	$db->exec('CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, product_id INT, quantity INT, stock_taken INT, show_shipped_quantity INT, shipped_quantity INT)');
	$db->exec('CREATE TABLE order_item_components (id INTEGER PRIMARY KEY, order_item_id INT, product_id INT, quantity INT, stock_taken INT)');
	$db->exec('CREATE TABLE shipping_tracking_numbers (order_id INT, ship_to_id INT, number TEXT, source TEXT, status TEXT, delivered_at INT)');
	$units = array();

	foreach ($orders as $i => $order) {
		$id = $i + 1;
		list($status, $paid, $location, $quantity, $taken, $typed, $shipped, $refunded, $left) = $order;
		$db->exec("INSERT INTO orders VALUES (" . $id . ", '" . $status . "', 'online', 500, " . $paid . ", " . $location . ")");
		$db->exec("INSERT INTO order_items VALUES (" . $id . ", " . $id . ", " . (100 + $id) . ", " . ($set ? 90 : 4) . ", " . $quantity . ", " . ($set ? 0 : $taken) . ", " . $typed . ", " . $shipped . ")");

		if ($set) {
			$db->exec('INSERT INTO order_item_components VALUES (' . $id . ', ' . $id . ', 4, ' . $set . ', ' . $taken . ')');
		}

		if ($left) {
			$db->exec('INSERT INTO shipping_tracking_numbers VALUES (' . $id . ', ' . (100 + $id) . ", 'T1', 'manual', 'created', 0)");
		}

		$units[$id] = pg_units_to_send(array('type' => 'online', 'order_date' => 500), array(array('id' => $id, 'quantity' => $quantity,
			'shipped_quantity' => $shipped, 'show_shipped_quantity' => $typed, 'tracked' => (bool) $left, 'refunded' => $refunded, 'returned' => 0)), 600, 90);
	}

	$rows = $db->query(pg_stock_count_held_sql(array(4), 100, array('ready' => '(orders.paid_at > 0)', 'active' => '',
		'left' => pg_shipment_left_shop_sql('parcel', true),
		'columns' => ', order_items.ship_to_id, orders.stock_location_id')))->fetchAll(PDO::FETCH_ASSOC);

	return pg_pack_held_of(pg_stock_count_held_rows($rows, $units))[4] ?? array();
}

function _pack_held_count(array $order, $shelf, $set = 0)
{
	return pg_pack_count_after($shelf, pg_pack_held_units(_pack_held_part_sent(array($order), $set), $order[2], 999, 0));
}

function test_pack_held_units_of_an_address_that_sent_a_part()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	pg_assert_same(0, _pack_held_count(array('complete', 9, 0, 10, 10, 0, 0, 0, false), 10), 'nothing sent: all ten are held');
	pg_assert_same(0, _pack_held_count(array('complete', 9, 0, 10, 10, 1, 6, 0, true), 4), 'six sent: the four on the shelf are not for sale');
	pg_assert_same(2, _pack_held_count(array('complete', 9, 0, 10, 10, 1, 6, 0, true), 6), 'two more are the shop\'s own');
	pg_assert_same(4, _pack_held_count(array('complete', 9, 0, 10, 10, 1, 10, 0, true), 4), 'all sent: nothing is held');
	pg_assert_same(4, _pack_held_count(array('complete', 9, 0, 10, 10, 0, 0, 0, true), 4), 'all sent by a number alone');
	pg_assert_same(4, _pack_held_count(array('complete', 9, 0, 10, 6, 1, 6, 0, true), 4), 'the rest was never taken from the stock');
	pg_assert_same(2, _pack_held_count(array('complete', 9, 0, 10, 8, 1, 6, 0, true), 4), 'two of the rest came in');
	pg_assert_same(4, _pack_held_count(array('complete', 9, 0, 10, 0, 1, 6, 0, false), 4), 'sold untracked');
	pg_assert_same(0, _pack_held_count(array('complete', 9, 0, 10, 'NULL', 1, 6, 0, false), 4), 'nothing recorded: the quantity');
	pg_assert_same(1, _pack_held_count(array('complete', 9, 0, 10, 10, 1, 6, 1, true), 4), 'one refunded before it was sent is free');
	pg_assert_same(4, _pack_held_count(array('cancelled', 9, 0, 10, 10, 1, 6, 0, true), 4), 'cancelled');
	pg_assert_same(0, _pack_held_count(array('complete', 9, 0, 5, 10, 1, 3, 0, true), 4, 2), 'three of five sets of two sent');
}

function test_pack_held_units_one_row_an_address()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$rows = _pack_held_part_sent(array(
		array('complete', 9, 1, 10, 10, 1, 6, 0, true),
		array('complete', 9, 2, 5, 5, 1, 2, 0, true),
		array('complete', 0, 1, 7, 7, 0, 0, 0, false),
	));

	pg_assert_same(array(array('ship_to_id' => 101, 'location_id' => pg_pick_location_of(1), 'units' => 4), array('ship_to_id' => 102, 'location_id' => pg_pick_location_of(2), 'units' => 3),
		array('ship_to_id' => 103, 'location_id' => pg_pick_location_of(1), 'units' => 7)), $rows, 'each address with its rest and its order\'s location, the unpaid one too');
}

function test_pack_held_rows_read_by_the_stock_counts_rule()
{
	$source = pg_test_function_source('pg_pack_held_rows');

	pg_assert_contains('pg_stock_count_held_read(', $source, 'one read');
	pg_assert_contains('pg_orders_units_to_send(', $source, 'one reader of what left');
	pg_assert_same(false, strpos($source, 'shipped_quantity'), 'no rule of its own about what left');
}
