<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the units a stock count keeps beside the stock
 * (includes/fn/stock_count_held.php): which orders hold them, the read run on
 * an in-memory SQLite copy of the tables, and what the count then leaves for
 * orders placed, paid, sent or cancelled around the scan.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_count_held.php');

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/stock_counts.php');

// The rows the read gives for products 4 and 5 of the store in $db.
function _stock_count_held_rows(PDO $db)
{
	$result = $db->query(pg_stock_count_held_sql(array(4, '5', 0), 100, array(
		'ready' => '(orders.paid_at > 0 OR orders.total = 0)',
		'active' => ' AND (order_items.saved_for_later = 0)',
		'left' => pg_shipment_left_shop_sql('parcel', true),
		'counter' => pg_counter_line_waits_sql('order_items', 'orders', true),
	)));

	return $result ? $result->fetchAll(PDO::FETCH_ASSOC) : array();
}

// The store: orders, their lines (id, order, address, product, quantity,
// taken, typed, shipped, saved for later), a bundle's parts and the parcels.
function _stock_count_held_store()
{
	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, status TEXT, type TEXT, order_date INT, paid_at INT, total INT)');
	$db->exec('CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, product_id INT, quantity INT, stock_taken INT, show_shipped_quantity INT, shipped_quantity INT, saved_for_later INT, preorder_date TEXT)');
	$db->exec('CREATE TABLE order_item_components (id INTEGER PRIMARY KEY, order_item_id INT, product_id INT, quantity INT, stock_taken INT)');
	$db->exec('CREATE TABLE shipping_tracking_numbers (order_id INT, ship_to_id INT, number TEXT, source TEXT, status TEXT, delivered_at INT)');

	foreach (array("1, 'complete', 'online', 500, 9, 100", "2, 'complete', 'online', 500, 0, 100", "3, 'incomplete', 'online', 500, 0, 100", "4, 'cancelled', 'online', 500, 0, 100",
		"5, 'complete', 'local', 500, 0, 100", "6, 'exported', 'online', 500, 0, 100", "7, 'complete', 'online', 50, 0, 100") as $order) {
		$db->exec('INSERT INTO orders VALUES (' . $order . ')');
	}

	foreach (array('1,1,11,4,3,3,0,0,0', '2,2,12,4,2,2,0,0,0', '3,3,13,4,9,NULL,0,0,0', '4,4,14,4,9,9,0,0,0', '5,5,0,4,9,9,0,0,0',
		'6,6,0,4,4,4,0,0,0', '7,7,17,4,9,9,0,0,0', '8,1,11,4,9,9,0,0,1', '9,1,18,4,5,5,0,0,0', '10,2,12,4,5,5,1,2,0', '11,2,12,4,6,6,1,6,0', '12,2,12,90,2,NULL,0,0,0',
		"13,5,0,4,5,3,1,0,0,'2030-01-01'", "14,5,0,4,5,5,1,5,0,'2030-01-01'", "15,5,0,4,5,5,0,0,0,'2030-01-01'") as $line) {
		$db->exec('INSERT INTO order_items VALUES (' . $line . ((substr_count($line, ',') === 8) ? ',NULL' : '') . ')');
	}

	// Line 12 is two bundles of three of product 4 and one of product 5.
	$db->exec('INSERT INTO order_item_components VALUES (1, 12, 4, 3, 6), (2, 12, 5, 1, 0)');
	$db->exec("INSERT INTO shipping_tracking_numbers VALUES (1, 18, 'AB1', 'manual', 'created', 0), (2, 12, 'CD2', 'carrier', 'created', 0)");

	return $db;
}

function test_stock_count_held_read_runs()
{
	pg_assert_same('', pg_stock_count_held_sql(array(0), 0, array('ready' => '1', 'active' => '', 'left' => '1')), 'no product, no read');

	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$seen = array();

	foreach (_stock_count_held_rows(_stock_count_held_store()) as $row) {
		$seen[] = $row['order_item_id'] . ': product ' . $row['product_id'] . ', ' . $row['taken'] . ' by ' . $row['per_unit'] . ((int) $row['paying'] ? ', paying' : ', sending');
	}

	sort($seen);
	pg_assert_same(array('10: product 4, 5 by 1, paying', '12: product 4, 6 by 3, paying', '12: product 5, 0 by 1, paying', '13: product 4, 3 by 1, paying', '1: product 4, 3 by 1, sending', '2: product 4, 2 by 1, paying', '6: product 4, 4 by 1, paying'), $seen,
		'the unpaid order, the one without an address and the bundle\'s parts are read; a cart, a cancelled, a counter sale but its waiting pre-order, an old, a saved and a sent line are not');
}

function test_stock_count_held_units_of_a_line()
{
	pg_assert_same(3, pg_stock_count_held_units(3, 1, array('sent' => 0, 'to_send' => 3)), 'nothing sent');
	pg_assert_same(3, pg_stock_count_held_units(5, 1, array('sent' => 2, 'to_send' => 3)), 'the rest of a half sent line');
	pg_assert_same(6, pg_stock_count_held_units(6, 3, array('sent' => 0, 'to_send' => 2)), 'two bundles of three');
	pg_assert_same(2, pg_stock_count_held_units(5, 1, array('sent' => 0, 'to_send' => 2)), 'three given back before sending are free');
	pg_assert_same(0, pg_stock_count_held_units(0, 1, array('sent' => 0, 'to_send' => 3)), 'a sale that took nothing holds nothing');
	pg_assert_same(1, pg_stock_count_held_units(3, 1, array('sent' => 2, 'to_send' => 3)), 'a sale that took a part: what is left of it');
	pg_assert_same(0, pg_stock_count_held_units(3, 1, array()), 'a line nothing is known of');
}

function test_stock_count_held_adds_up_by_product_and_kind()
{
	$row = function ($product, $order, $line, $taken, $paying, $per_unit = 1) {
		return array('product_id' => (string) $product, 'order_id' => (string) $order, 'order_item_id' => (string) $line, 'taken' => (string) $taken, 'per_unit' => (string) $per_unit, 'paying' => (string) $paying);
	};
	$state = array('sent' => 0, 'to_send' => 5);

	pg_assert_same(array(4 => array('sending' => 3, 'paying' => 8), 5 => array('sending' => 0, 'paying' => 1)),
		pg_stock_count_held_of(array($row(4, 1, 1, 3, 0), $row(4, 2, 2, 2, 1), $row(4, 2, 3, 6, 1, 3), $row(5, 2, 3, 1, 1)), array(1 => array(1 => $state), 2 => array(2 => $state, 3 => $state))),
		'both kinds, a variant\'s own figure and a bundle\'s parts');
}

// Ten on the shelf, four of them for a bank transfer order placed before the
// scan: stock 6, kept 6 + 4.
function test_stock_count_leaves_the_units_of_an_unpaid_order()
{
	$kept = 6 + 4;

	pg_assert_same(6, erp_stock_count_target(10, $kept, 6), 'waiting still, or paid between the scan and the apply: neither moves the stock');
	pg_assert_same(10, erp_stock_count_target(10, $kept, 10), 'cancelled in between: its four come back once');
	pg_assert_same(3, erp_stock_count_target(10, $kept, 3), 'another of three placed in between is taken off once');
	pg_assert_same(5, erp_stock_count_target(9, $kept, 6), 'a missing piece is still found');
}

function test_stock_count_held_set_parts_in_a_parcel_that_left()
{
	$row = array('product_id' => 82, 'order_id' => 5, 'order_item_id' => 1, 'per_unit' => 2, 'taken' => 6, 'paying' => 0);
	$units = array(5 => array(1 => array('sent' => 2, 'to_send' => 1)));

	pg_assert_same(2, pg_stock_count_held_of(array($row), $units)[82]['sending']);
	pg_assert_same(0, pg_stock_count_held_of(array($row), $units, array(1 => array(82 => 2)))[82]['sending']);
}
