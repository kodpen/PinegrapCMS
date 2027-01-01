<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a nursery whose customers order in January what is lifted in
 * April: goods in stock that wait beside a pre-order for the same address,
 * and the return invoices an order shows of an invoice it shares.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/pick_waves.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_waiting.php');

// 30 maples for April and 50 yews in stock for one address, ordered in
// January: the yews wait as long as the maples, and no other address's do.
function test_plant_nursery_goods_beside_a_pre_order_wait_with_it()
{
	$now = mktime(12, 0, 0, 4, 20, 2027);
	$units = function ($order_date, array $lines) use ($now) {
		foreach ($lines as $i => $line) {
			$lines[$i] = $line + array('id' => $i + 1, 'quantity' => 50, 'shipped_quantity' => 0);
		}

		return array_map(function ($line) {
			return array($line['to_send'], $line['known']);
		}, array_values(pg_units_to_send(array('type' => 'online', 'order_date' => $order_date), $lines, $now, 90)));
	};
	$january = mktime(12, 0, 0, 1, 5, 2027);
	$maples = array('ship_to_id' => 7, 'quantity' => 30, 'preorder_date' => '2027-04-10');

	pg_assert_same(array(array(30, true), array(50, true)), $units($january, array($maples, array('ship_to_id' => 7))), 'the yews of the same address');
	pg_assert_same(array(array(30, true), array(0, false)), $units($january, array($maples, array('ship_to_id' => 8))), 'not those of another one');
	pg_assert_same(array(array(30, true), array(0, false)), $units($january, array(array('ship_to_id' => 0) + $maples, array('ship_to_id' => 0))), 'lines on no address are not beside each other');
	pg_assert_same(array(array(0, false), array(0, false)), $units($january, array(array('preorder_date' => '2027-01-10') + $maples, array('ship_to_id' => 7))), 'the pre-order came out long ago');
	pg_assert_same(array(array(30, true), array(50, true)), $units($january, array(array('preorder_date' => '2027-01-10', 'moved' => 1) + $maples, array('ship_to_id' => 7))), 'it was put off since');
	pg_assert_same(array(array(0, false), array(0, false)), $units(mktime(12, 0, 0, 1, 5, 2026), array($maples, array('ship_to_id' => 7))), 'more than a year ago');
	pg_assert_same(array(array(0, true), array(50, true)), $units($january, array(array('shipped_quantity' => 30, 'show_shipped_quantity' => 1) + $maples, array('ship_to_id' => 7))), 'the maples left alone: the yews are still to send');
}

// The goods that come in and the units a shelf count holds are read by SQL,
// over the same lines.
function test_plant_nursery_goods_beside_a_pre_order_are_read()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$now = mktime(12, 0, 0, 4, 20, 2027);
	$january = mktime(12, 0, 0, 1, 5, 2027);
	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

	foreach (array(
		'CREATE TABLE orders (id INT, order_date INT)',
		'CREATE TABLE order_items (id INT, order_id INT, ship_to_id INT, product_id INT, preorder_date TEXT)',
		'CREATE TABLE order_item_components (order_item_id INT, product_id INT)',
		'CREATE TABLE products (id INT, preorder_date TEXT)',
		"INSERT INTO products VALUES (1, '2027-04-10'), (2, NULL), (3, '2027-01-10')",
		'INSERT INTO orders VALUES (1, ' . $january . '), (2, ' . $january . '), (3, ' . mktime(12, 0, 0, 1, 5, 2026) . ')',
		// Order 1: maples and yews for address 7, yews for 8, a service.
		"INSERT INTO order_items VALUES (1, 1, 7, 1, '2027-04-10'), (2, 1, 7, 2, NULL), (3, 1, 8, 2, NULL), (4, 1, 0, 2, NULL)",
		// Order 2: sold for January and put off to April since; order 3 is too old.
		"INSERT INTO order_items VALUES (5, 2, 9, 1, '2027-01-10'), (6, 2, 9, 2, NULL), (7, 3, 10, 1, '2027-04-10'), (8, 3, 10, 2, NULL)",
	) as $statement) {
		$db->exec($statement);
	}

	$lines = function ($ready) use ($db, $now) {
		return array_map('intval', $db->query('SELECT oi.id FROM orders o JOIN order_items oi ON oi.order_id = o.id WHERE '
			. pg_preorder_line_recent_sql(90, $now, 'o', 'oi', $ready, true) . ' ORDER BY oi.id')->fetchAll(PDO::FETCH_COLUMN));
	};

	pg_assert_same(array(1, 2, 5, 6), $lines(true), 'the pre-orders and what waits beside them');
	pg_assert_same(array(), $lines(false), 'before the upgrade the order date alone');
}
