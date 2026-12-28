<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The query of the Shipping Report (includes/fn/shipping_report.php): run on
 * an in-memory SQLite copy of the tables it gives the figures the lines give
 * one by one, and it keeps the shape that makes it cheap on a big shop.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping_report.php');

/**
 * Orders of every kind: open, cancelled and complete ones, lines sent, part
 * sent, waiting, refunded and returned, deleted products, addresses with no
 * ship date. Null without pdo_sqlite.
 */
function _shipping_report_sum_db()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$concat = function () {
		return implode('', func_get_args());
	};
	$driver_class = 'Pdo\\Sqlite';

	if (class_exists($driver_class)) {
		$db = new $driver_class('sqlite::memory:');
		$db->createFunction('CONCAT', $concat);
		$db->createFunction('UNIX_TIMESTAMP', 'strtotime');
	} else {
		$db = new PDO('sqlite::memory:');
		$db->sqliteCreateFunction('CONCAT', $concat);
		$db->sqliteCreateFunction('UNIX_TIMESTAMP', 'strtotime');
	}

	$db->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, status TEXT, order_date INT)');
	$db->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT, short_description TEXT)');
	$db->exec('CREATE TABLE ship_tos (id INTEGER PRIMARY KEY, ship_date TEXT)');
	$db->exec('CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, product_id INT, product_name TEXT, quantity INT, shipped_quantity INT, show_shipped_quantity INT)');
	$db->exec('CREATE TABLE shipping_tracking_numbers (order_id INT, ship_to_id INT, number TEXT, status TEXT, source TEXT, delivered_at INT, shipped_at INT, created_at INT)');
	$db->exec('CREATE TABLE order_refunds (order_id INT, refund_type TEXT, notes TEXT, created_at TEXT)');
	$db->exec('CREATE TABLE order_returns (id INTEGER PRIMARY KEY, order_id INT, refunded_at INT, refund_amount INT)');
	$db->exec('CREATE TABLE order_return_items (return_id INT, order_item_id INT, quantity INT)');

	$add = function ($table, array $values) use ($db) {
		$db->prepare('INSERT INTO ' . $table . ' VALUES (' . implode(', ', array_fill(0, count($values), '?')) . ')')->execute($values);
	};

	foreach (array(1 => 'Vase', 2 => 'apple', 3 => 'Bowl', 4 => 'cup') as $id => $name) {
		$add('products', array($id, $name, ($id === 2) ? '' : 'Test good'));
	}

	$dates = array('2026-12-25', '2026-12-26', '0000-00-00', '2025-03-04', '2024-01-02', '2031-05-06', '2026-12-27', '2026-12-24');
	$line_id = 0;

	for ($id = 1; $id <= 400; $id++) {
		$placed = 1700000000 + ($id * 100000);
		$add('orders', array($id, ($id % 17 === 0) ? 'incomplete' : (($id % 19 === 0) ? 'cancelled' : (($id % 5) ? 'complete' : 'exported')), $placed));
		$add('ship_tos', array($id, $dates[($id * 5) % 8]));

		if ($id % 3) {
			$add('shipping_tracking_numbers', array($id, $id, ($id % 23) ? 'TEST' . $id : ' ', ($id % 7) ? 'delivered' : 'created', ($id % 2) ? 'panel' : 'carrier', 0, 0, $placed + 200000));
		}

		for ($n = 0; $n <= $id % 3; $n++) {
			$line_id++;
			$product = ($id + $n) % 6;
			$quantity = ($id * ($n + 1)) % 5;
			$typed = ($id % 6 === 0);
			$add('order_items', array($line_id, $id, ($id % 29 === 0) ? 0 : $id, $product, ($product % 5) ? 'Old name' : (($id % 2) ? 'Gone' : 'gone'), $quantity, $typed ? $id % 4 : 0, ($typed || ($id % 31 === 0)) ? 1 : 0));

			if (($id % 4 === 1) && ($n === 0)) {
				$add('order_refunds', array($id, ($id % 8 === 1) ? 'refund' : 'void', 'test lines:' . $line_id . '=' . (1 + ($id % 3)) . '.', date('Y-m-d H:i:s', $placed + (($id % 16 === 1) ? 100000 : 300000))));
			}

			if (($id % 7 === 2) && ($n === 0)) {
				$add('order_returns', array($id, $id, ($id % 14 === 2) ? $placed + 400000 : 0, ($id % 28 === 2) ? 500 : 0));
				$add('order_return_items', array($id, $line_id, 1 + ($id % 2)));
			}
		}
	}

	return $db;
}

/** The rows of a query, SQLite's words in place of MySQL's. */
function _shipping_report_sum_rows($db, $sql)
{
	$sql = str_replace(array('STRAIGHT_JOIN', 'AS BINARY)', 'LIMIT 18446744073709551615'), array('INNER JOIN', 'AS BLOB)', 'LIMIT 1000000'), $sql);
	$st = $db->query($sql);
	pg_assert_true($st !== false, 'the query runs');

	return $st ? $st->fetchAll(PDO::FETCH_ASSOC) : array();
}

/**
 * The units sent and still to send of every line, worked out once and read
 * back by the line's id in place of the two long expressions, whose depth
 * inside the report's query is past what SQLite's parser takes.
 */
function _shipping_report_sum_short($db, array $long)
{
	$short = array();

	foreach ($long as $name => $sql) {
		if (!$db->query("SELECT name FROM sqlite_master WHERE name = 'worked_" . $name . "'")->fetch()) {
			$db->exec('CREATE TABLE worked_' . $name . ' AS SELECT order_items.id, ' . $sql . ' AS units FROM order_items');
			$db->exec('CREATE UNIQUE INDEX worked_' . $name . '_id ON worked_' . $name . ' (id)');
		}

		$short[$sql] = '(SELECT worked.units FROM worked_' . $name . ' AS worked WHERE worked.id = order_items.id)';
	}

	return $short;
}

function test_shipping_report_sum_gives_what_the_lines_give()
{
	$db = _shipping_report_sum_db();

	if ($db === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$shipped = pg_order_line_shipped_units_sql(true, true);
	$to_send = pg_order_item_units_to_send_sql(true, true);
	$short = _shipping_report_sum_short($db, array('shipped' => $shipped, 'to_send' => $to_send));
	$kept = array('unshipped' => $to_send . ' > 0', 'shipped' => $shipped . ' > 0', 'any' => '((' . $shipped . ' > 0) OR (' . $to_send . ' > 0))');

	foreach ($kept as $status => $where) {
		$lines = _shipping_report_sum_rows($db, "SELECT order_items.quantity, " . $shipped . " AS shipped_quantity, " . $to_send . " AS units_to_send,
				order_items.product_id, order_items.product_name, products.id AS live_product_id, products.name, products.short_description, orders.order_date, ship_tos.ship_date
			FROM order_items
			INNER JOIN orders ON orders.id = order_items.order_id
			INNER JOIN ship_tos ON ship_tos.id = order_items.ship_to_id
			LEFT JOIN products ON products.id = order_items.product_id
			WHERE order_items.ship_to_id <> 0 AND orders.status IN ('complete', 'exported') AND " . $where);

		foreach (array(array('2026-12-25', '2026-12-26'), array('2025-03-04', '2025-03-04'), array('2032-01-01', '2032-01-03')) as $period) {
			$dates = array();

			for ($day = $period[0]; $day <= $period[1]; $day = date('Y-m-d', strtotime($day . ' +1 day'))) {
				$dates[] = $day;
			}

			$sums = _shipping_report_sum_rows($db, strtr(pg_shipping_report_sql($status, $period[0], $period[1], true, true), $short));
			$name = $status . ' ' . $period[0];
			list($products, $totals) = pg_shipping_report_count($lines, $dates, $status);
			list($sum_products, $sum_totals) = pg_shipping_report_count($sums, $dates, $status);
			ksort($products);
			ksort($sum_products);

			pg_assert_true($totals['total'] > 50, $name . ': the sample has units');
			pg_assert_same(json_encode($totals), json_encode($sum_totals), $name . ': the Grand Total row');
			pg_assert_same(json_encode($products), json_encode($sum_products), $name . ': the product rows');
			pg_assert_same(pg_shipping_report_link_bounds($lines, $period[0], $period[1]), pg_shipping_report_link_bounds($sums, $period[0], $period[1]), $name . ': the days the headings open');
			pg_assert_same(pg_shipping_report_no_date_bounds($lines), pg_shipping_report_no_date_bounds($sums), $name . ': the orders "No date" opens');
			pg_assert_true(count($sums) < count($lines), $name . ': sums, not lines');
		}
	}
}

// Read line by line, "Any" brought every line of the shop's history to PHP
// and asked the refunds and returns of each one several times.
function test_shipping_report_sum_keeps_its_shape()
{
	$screen = pg_test_read_source(PG_FUNCTIONS_DIR . '/view_shipping_report.php');
	pg_assert_contains('pg_shipping_report_sql(', $screen, 'the screen reads the sums');
	pg_assert_true(strpos($screen, 'FROM order_items') === false, 'and no lines of its own');

	$set = '(order_items.order_id, order_items.ship_to_id) ';
	$sql = pg_shipping_report_sql('unshipped', '2026-12-25', '2027-01-07', true, true);
	pg_assert_contains($set . 'NOT IN (SELECT left_parcel.order_id, left_parcel.ship_to_id FROM', $sql, 'the parcels are read once as a set');
	pg_assert_same(1, preg_match('/FROM \(SELECT [^()]* FROM order_items\s+WHERE .* LIMIT 18446744073709551615\) AS order_items\s+STRAIGHT_JOIN orders/s', $sql), 'the waiting lines are picked before their orders are read');

	$sql = pg_shipping_report_sql('any', '2026-12-25', '2027-01-07', true, true);
	pg_assert_same(1, substr_count($sql, ' UNION ALL '), 'the untouched lines apart from the touched');
	$plain = substr($sql, 0, (int) strpos($sql, ' UNION ALL '));
	pg_assert_true(strpos($plain, 'shipping_tracking_numbers') === false, 'both sides together are the line: no parcel is asked');
	pg_assert_same(2, substr_count($plain, 'order_items.order_id NOT IN (SELECT'), 'refunds and returns are read once each, as sets');
	pg_assert_true(strpos($plain, 'GROUP BY product_id, CAST(product_name AS BINARY), report_column') !== false, 'the database adds up');

	$sql = pg_shipping_report_sql('shipped', '2026-12-25', '2027-01-07', false, false);
	pg_assert_true(strpos($sql, 'order_refunds') === false && strpos($sql, 'order_returns') === false, 'nothing is asked of tables that are not there');
}
