<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the orders without a ship date: All Orders lists the orders whose
 * units the Shipping Report counts under "No date", for each of the report's
 * statuses, and the report's heading opens that list.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * Orders in an in-memory SQLite copy of the tables. Null without pdo_sqlite.
 */
function _orders_without_ship_date_db()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$db = new PDO('sqlite::memory:');
	$db->exec('CREATE TABLE orders (id INTEGER PRIMARY KEY, order_date INT)');
	$db->exec('CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, quantity INT, shipped_quantity INT, show_shipped_quantity INT)');
	$db->exec('CREATE TABLE ship_tos (id INTEGER PRIMARY KEY, ship_date TEXT)');
	$db->exec('CREATE TABLE shipping_tracking_numbers (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, number TEXT, status TEXT, source TEXT, delivered_at INT DEFAULT 0, status_at INT DEFAULT 0, shipped_at INT DEFAULT 0)');

	// order => its addresses, each: ship date, quantity, shipped quantity
	// (null: none typed), a parcel or not.
	$orders = array(
		1 => array(array('0000-00-00', 2, null, false)),
		2 => array(array('2026-12-20', 2, null, false)),
		3 => array(array('0000-00-00', 3, 1, false)),
		4 => array(array('0000-00-00', 2, null, true)),
		// What waits has a day, what has none is sent.
		5 => array(array('2026-12-20', 1, null, false), array('0000-00-00', 1, 1, false)),
		6 => array(array(null, 1, null, false)),
		7 => array(),
	);

	foreach ($orders as $id => $addresses) {
		$db->prepare('INSERT INTO orders VALUES (?, ?)')->execute(array($id, strtotime('2026-11-0' . $id . ' 12:00:00')));
		$db->prepare('INSERT INTO order_items (order_id, ship_to_id, quantity, shipped_quantity, show_shipped_quantity) VALUES (?, 0, 1, 0, 0)')->execute(array($id));

		foreach ($addresses as $index => $address) {
			$ship_to_id = $id * 10 + $index;
			$db->prepare('INSERT INTO ship_tos VALUES (?, ?)')->execute(array($ship_to_id, $address[0]));
			$db->prepare('INSERT INTO order_items (order_id, ship_to_id, quantity, shipped_quantity, show_shipped_quantity) VALUES (?, ?, ?, ?, ?)')
				->execute(array($id, $ship_to_id, $address[1], (int) $address[2], ($address[2] === null) ? 0 : 1));

			if ($address[3]) {
				$db->prepare("INSERT INTO shipping_tracking_numbers (order_id, ship_to_id, number, status, source) VALUES (?, ?, 'N1', 'in_transit', 'panel')")->execute(array($id, $ship_to_id));
			}
		}
	}

	return $db;
}

function test_orders_without_ship_date_are_those_the_report_counts()
{
	$db = _orders_without_ship_date_db();

	if ($db === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$sent = pg_order_line_shipped_units_sql(true);
	$lines = $db->query("SELECT order_items.order_id, order_items.quantity, $sent AS shipped_quantity, ship_tos.ship_date, 1 AS live_product_id, 'P' AS name, '' AS short_description
		FROM order_items INNER JOIN ship_tos ON ship_tos.id = order_items.ship_to_id")->fetchAll(PDO::FETCH_ASSOC);
	$expected = array('any' => array(1, 3, 4, 5, 6), 'unshipped' => array(1, 3, 6), 'shipped' => array(3, 4, 5));

	foreach ($expected as $status => $ids) {
		$counted = array();

		foreach ($lines as $line) {
			list(, $totals) = pg_shipping_report_count(array($line), array('2026-12-24'), $status);

			if ($totals['no_date'] > 0) {
				$counted[(int) $line['order_id']] = (int) $line['order_id'];
			}
		}

		pg_assert_same($ids, array_values($counted), $status . ': the orders behind the column');

		$list = $db->query('SELECT orders.id FROM orders WHERE ' . pg_order_list_no_ship_date_sql($status, true) . ' ORDER BY orders.id');
		pg_assert_true($list !== false, $status . ': the filter runs');
		pg_assert_same($ids, array_map('intval', $list->fetchAll(PDO::FETCH_COLUMN)), $status . ': the orders of the list');
	}

	pg_assert_same(pg_order_list_no_ship_date_sql('any', true), pg_order_list_no_ship_date_sql("x' OR 1=1 --", true), 'an unknown status is none');
}

// The heading's link spans the order dates of the orders counted.
function test_orders_without_ship_date_link_period()
{
	$line = function ($order_day, $ship_date) {
		return array('order_date' => (string) strtotime($order_day . ' 23:30:00'), 'ship_date' => $ship_date);
	};

	pg_assert_same(array('2024-02-29', '2026-12-24'), pg_shipping_report_no_date_bounds(array(
		$line('2026-12-24', '0000-00-00'),
		$line('2020-01-01', '2020-01-02'),
		$line('2024-02-29', null),
		$line('2025-06-01', ''),
	)), 'a dated order does not widen it');
	pg_assert_same(null, pg_shipping_report_no_date_bounds(array($line('2020-01-01', '2020-01-02'))), 'none without a date');
}

function test_orders_without_ship_date_is_a_date_type()
{
	pg_assert_same('no_ship_date', pg_order_list_date_type('no_ship_date', true, true));
	pg_assert_same('no_ship_date', pg_order_list_date_type('no_ship_date', true, false), 'needs no parcel column');
	pg_assert_same('order_date', pg_order_list_date_type('no_ship_date', false, true), 'the advanced filters closed');

	$list = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php');
	pg_assert_contains("if (\$date_type === 'no_ship_date') {", $list, 'the list keeps them');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_orders.php');
	pg_assert_contains('<option value="no_ship_date"', $screen, 'All Orders offers it');

	$report = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_shipping_report.php');
	pg_assert_contains('date_type=no_ship_date', $report, 'the heading opens them');
	pg_assert_contains('MIN(order_date) AS first_order_date, MAX(order_date) AS last_order_date', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/shipping_report.php'), 'over their order dates');
}
