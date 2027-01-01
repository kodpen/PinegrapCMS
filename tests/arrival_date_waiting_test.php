<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An address that asked for its goods on a later day (Requested Arrival Date)
 * counts from that day, as a pre-order does: what is still to send of it, the
 * lines a shelf count and incoming goods are read over, and the question that
 * widens the pick waves to a year of orders.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

require_once(PG_FUNCTIONS_DIR . '/includes/fn/preorder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pick_waves.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_moves.php');

/**
 * @param string[] $statements
 * @return PDO|null null where the runner has no SQLite
 */
function arrival_date_waiting_db(array $statements)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$db = new PDO('sqlite::memory:');
	$db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

	foreach ($statements as $statement) {
		$db->exec($statement);
	}

	return $db;
}

// 20 April, noon; the 90 days began on 20 January.
function arrival_date_waiting_now()
{
	return mktime(12, 0, 0, 4, 20, 2027);
}

// Forty yews in stock, ordered on 10 January for a day the buyer chose.
function test_arrival_date_waiting_units_count_from_the_day()
{
	$now = arrival_date_waiting_now();
	$state = function ($order_date, $day, $more = array()) use ($now) {
		$line = pg_units_to_send(array('type' => 'online', 'order_date' => $order_date), array($more + array('id' => 1, 'ship_to_id' => 7, 'quantity' => 40, 'shipped_quantity' => 0, 'arrival_date' => $day)), $now, 90)[1];

		return array($line['to_send'], $line['known']);
	};
	$january = mktime(12, 0, 0, 1, 10, 2027);

	pg_assert_same(array(40, true), $state($january, '2027-04-30'), 'wanted in ten days');
	pg_assert_same(array(40, true), $state($january, '2027-01-20'), 'the last day that counts');
	pg_assert_same(array(0, false), $state($january, '2027-01-19'), 'wanted longer ago than that');
	pg_assert_same(array(40, true), $state($january, '2028-01-30'), 'wanted more than a year ahead');
	pg_assert_same(array(0, false), $state(mktime(12, 0, 0, 4, 19, 2026), '2027-04-30'), 'placed more than a year ago');

	foreach (array('', null, '0000-00-00') as $none) {
		pg_assert_same(array(0, false), $state($january, $none), 'no day asked for: ' . json_encode($none));
		pg_assert_same(array(40, true), $state($now - 86400, $none), 'a new order without one');
	}

	pg_assert_same(array(40, true), $state($january, '2027-04-30', array('preorder_date' => '2027-01-12')), 'a pre-order long out, wanted later');
	pg_assert_same(array(40, true), $state($january, '2027-01-12', array('preorder_date' => '2027-04-30')), 'a later pre-order');
	pg_assert_same(array(0, false), $state($january, '2027-01-12', array('preorder_date' => '2027-01-14')), 'both long past');
	pg_assert_same(array(0, true), $state($january, '2027-04-30', array('tracked' => true)), 'sent already');
}

// Each address of an order has its own day.
function test_arrival_date_waiting_addresses_apart()
{
	$lines = array(
		array('id' => 1, 'ship_to_id' => 7, 'quantity' => 3, 'arrival_date' => '2027-04-30'),
		array('id' => 2, 'ship_to_id' => 8, 'quantity' => 4, 'arrival_date' => '0000-00-00'),
		array('id' => 3, 'ship_to_id' => 0, 'quantity' => 5, 'arrival_date' => ''),
	);
	$units = pg_units_to_send(array('type' => 'online', 'order_date' => mktime(12, 0, 0, 1, 10, 2027)), $lines, arrival_date_waiting_now(), 90);

	pg_assert_same(array(1 => 3, 2 => 0, 3 => 0), array_map(function ($line) { return $line['to_send']; }, $units));
}

// The lines a shelf count's held units and the goods that come in are read
// over, with and without the pre-order columns.
function test_arrival_date_waiting_lines_are_read()
{
	$january = mktime(12, 0, 0, 1, 10, 2027);
	$db = arrival_date_waiting_db(array(
		'CREATE TABLE orders (id INT, order_date INT)',
		'CREATE TABLE order_items (id INT, order_id INT, ship_to_id INT, product_id INT, preorder_date TEXT)',
		'CREATE TABLE order_item_components (order_item_id INT, product_id INT)',
		'CREATE TABLE products (id INT, preorder_date TEXT)',
		'CREATE TABLE ship_tos (id INT, arrival_date TEXT)',
		'INSERT INTO orders VALUES (1, ' . $january . '), (2, ' . mktime(12, 0, 0, 4, 19, 2026) . '), (3, ' . mktime(12, 0, 0, 4, 1, 2027) . ')',
		"INSERT INTO ship_tos VALUES (11, '2027-04-30'), (12, '0000-00-00'), (13, '2027-01-20'), (14, '2027-01-19'), (21, '2027-04-30'), (31, '0000-00-00')",
		'INSERT INTO order_items VALUES (1, 1, 11, 1, NULL), (2, 1, 12, 1, NULL), (3, 1, 13, 1, NULL), (4, 1, 14, 1, NULL), (5, 1, 0, 1, NULL), (6, 2, 21, 1, NULL), (7, 3, 31, 1, NULL)',
	));

	if ($db === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	foreach (array(true, false) as $ready) {
		pg_assert_same(array(1, 3, 7), array_map('intval', $db->query('SELECT oi.id FROM orders o JOIN order_items oi ON oi.order_id = o.id WHERE '
			. pg_preorder_line_recent_sql(90, arrival_date_waiting_now(), 'o', 'oi', $ready, true) . ' ORDER BY oi.id')->fetchAll(PDO::FETCH_COLUMN)), $ready ? 'beside the pre-orders' : 'before the upgrade');
	}
}

// The question the pick waves ask before they look through a year of orders.
function test_arrival_date_waiting_is_asked_first()
{
	$january = mktime(12, 0, 0, 1, 10, 2027);
	$db = arrival_date_waiting_db(array(
		'CREATE TABLE orders (id INT, status TEXT, order_date INT)',
		'CREATE TABLE ship_tos (id INT, order_id INT, arrival_date TEXT)',
	));

	if ($db === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	// SQLite joins in the order written without being told.
	$sql = str_replace('STRAIGHT_JOIN', 'INNER JOIN', pg_arrival_day_lately_sql(90, arrival_date_waiting_now()));
	$found = function ($order_date, $day, $status = 'complete') use ($db, $sql) {
		$db->exec('DELETE FROM orders');
		$db->exec('DELETE FROM ship_tos');
		$db->exec("INSERT INTO orders VALUES (1, '" . $status . "', " . (int) $order_date . ")");
		$db->exec("INSERT INTO ship_tos VALUES (1, 1, '" . $day . "')");

		return (bool) $db->query($sql)->fetchColumn();
	};

	pg_assert_true($found($january, '2027-04-30'), 'ordered in January for the end of April');
	pg_assert_true($found($january, '2027-01-20', 'exported'), 'the last day that counts');
	pg_assert_false($found($january, '2027-01-19'), 'wanted longer ago');
	pg_assert_false($found($january, '0000-00-00'), 'no day asked for');
	pg_assert_false($found($january, '2027-04-30', 'cancelled'), 'a cancelled order');
	pg_assert_false($found(mktime(12, 0, 0, 4, 1, 2027), '2027-04-30'), 'a recent order is found by its own date');
	pg_assert_false($found(mktime(12, 0, 0, 4, 19, 2026), '2027-04-30'), 'older than the year looked back');
}

// The readers of whole lists ask that question, and the condition itself is
// written in one place.
function test_arrival_date_waiting_readers()
{
	foreach (array('pg_pick_waiting_addresses', 'pg_stock_locations_held') as $name) {
		pg_assert_contains('pg_arrival_day_lately(', pg_test_function_source($name), $name);
	}

	foreach (array('pg_pick_waiting_addresses', 'pg_orders_units_to_send', 'pg_preorder_line_recent_sql', 'pg_arrival_day_lately_sql') as $name) {
		pg_assert_contains('pg_arrival_day_recent_sql(', pg_test_function_source($name), $name);
	}
}
