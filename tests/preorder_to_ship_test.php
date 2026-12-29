<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for advance orders in the quick filter "To ship"
 * (pg_order_list_quick_sql()), which the dashboard's lane, the greeting, the
 * menu count and the orders list all read: an address whose every line waits
 * for its pre-order day is left out by the condition the pick waves use, run
 * on an in-memory SQLite copy of the tables.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _preorder_to_ship_kept($code, $today, $preorder_known = true)
{
	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$db->exec('CREATE TABLE products (id INT, inventory INT, inventory_quantity INT, preorder INT, preorder_date TEXT)');
	$db->exec('CREATE TABLE orders (id INT, status TEXT, payment_method TEXT, transaction_id TEXT, paid_at INT, total INT, order_date INT)');
	$db->exec('CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, product_id INT, quantity INT, shipped_quantity INT, show_shipped_quantity INT, preorder_date TEXT)');
	$db->exec('CREATE TABLE shipping_tracking_numbers (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, number TEXT, status TEXT, source TEXT, delivered_at INT DEFAULT 0, status_at INT DEFAULT 0, shipped_at INT DEFAULT 0)');
	// 1 comes out on 1 March, 2 ships from stock, 3's stock came early.
	$db->exec("INSERT INTO products VALUES (1, 1, 0, 1, '2027-03-01'), (2, 1, 9, 0, NULL), (3, 1, 5, 1, '2027-03-01')");

	$orders = array(
		'advance' => array(11 => array(1)),
		'one line ready' => array(21 => array(1, 2)),
		'one address ready' => array(31 => array(1), 32 => array(2)),
		'stock came early' => array(41 => array(3)),
		'from stock' => array(51 => array(2)),
		'two advance addresses' => array(61 => array(1), 62 => array(1)),
		'one address sent' => array(71 => array(1), 72 => array(-2)),
	);
	$names = array_keys($orders);

	foreach ($names as $index => $name) {
		$id = $index + 1;
		$db->exec("INSERT INTO orders VALUES ($id, 'complete', 'Credit/Debit Card', '', 1, 1000, 1000)");
		foreach ($orders[$name] as $address => $products) {
			foreach ($products as $product) {
				$sent = ($product < 0) ? 1 : 0;
				$product = abs($product);
				$date = ($product === 2) ? 'NULL' : "'2027-03-01'";
				$db->exec("INSERT INTO order_items (order_id, ship_to_id, product_id, quantity, shipped_quantity, show_shipped_quantity, preorder_date) VALUES ($id, $address, $product, 1, $sent, $sent, $date)");
			}
		}
	}

	$sql = pg_order_list_quick_sql($code, $today, true, true, false, false, false, false, $preorder_known);

	$kept = $db->query('SELECT id FROM orders WHERE ' . $sql . ' ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);

	// The menu asks the same of each line.
	if ($code === 'to_ship') {
		$by_line = pg_order_list_quick_sql('to_ship_line', $today, true, true, false, false, false, false, $preorder_known);
		pg_assert_same($kept, $db->query('SELECT DISTINCT orders.id FROM order_items AS a LEFT JOIN orders ON orders.id = a.order_id WHERE ' . $by_line . ' ORDER BY orders.id')->fetchAll(PDO::FETCH_COLUMN), 'by its lines');
	}

	return array_map(function ($id) use ($names) {
		return $names[$id - 1];
	}, $kept);
}

function test_preorder_to_ship_leaves_advance_orders_out()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$all = array('advance', 'one line ready', 'one address ready', 'stock came early', 'from stock', 'two advance addresses', 'one address sent');

	pg_assert_same(array('one line ready', 'one address ready', 'stock came early', 'from stock'), _preorder_to_ship_kept('to_ship', '2027-02-01'), 'before the day');
	pg_assert_same($all, _preorder_to_ship_kept('to_ship', '2027-03-01'), 'on the day all of them are to ship');
	pg_assert_same($all, _preorder_to_ship_kept('to_ship', '2027-02-01', false), 'before the upgrade, as before');

	// An advance order is not sent either: the advanced filter still finds it.
	pg_assert_same($all, _preorder_to_ship_kept('unshipped', '2027-02-01'));
	pg_assert_same(array(), _preorder_to_ship_kept('shipped', '2027-02-01'), 'one address sent and one waiting is not Shipped');
}

// The lane and the greeting count by that filter, and call an order late from
// the day it could be sent, not from the day it was placed.
function test_preorder_to_ship_late_counts_from_the_day()
{
	foreach (array('pg_dashboard_ops_shipping_summary', 'pg_dashboard_ops_shipments') as $name) {
		pg_assert_contains('pg_preorder_order_waiting_since_sql(', _preorder_to_ship_source('/includes/dashboard/widgets/widget_9.php', $name), $name);
	}
	pg_assert_contains('pg_preorder_order_waiting_since_sql(', pg_test_function_source('pg_order_to_ship_since'));
	foreach (array('pg_dashboard_ops_units_to_send', 'pg_dashboard_ops_shipping_summary') as $name) {
		pg_assert_contains('pg_dashboard_ops_not_advance_sql(', _preorder_to_ship_source('/includes/dashboard/widgets/widget_9.php', $name), $name . ': its units are not packages to send');
	}
}

function _preorder_to_ship_source($file, $name)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . $file);
	$start = strpos($source, 'function ' . $name . '(');

	return ($start === false) ? '' : substr($source, $start, (int) strpos($source, "\n}\n", $start) - $start);
}
