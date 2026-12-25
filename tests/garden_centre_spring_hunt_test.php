<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a shop that sells plants months before their season: an advance
 * order older than the days the lists look back, a pre-order ended by hand,
 * goods that came early and are given to their orders, the estimated dates of
 * an advance order, and the day its legal documents name.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_count_held.php');

/**
 * An SQLite database with these tables, or null where the runner has none.
 *
 * @param string[] $statements
 * @return PDO|null
 */
function garden_centre_db(array $statements)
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

// The plants came and the shop took the pre-order off Edit Product: the
// product keeps no day, the order lines do, and the lists still look back a
// year for them.
function test_garden_centre_pre_order_ended_by_hand_is_still_looked_for()
{
	$now = mktime(12, 0, 0, 4, 20, 2027);
	$sql = pg_preorder_lines_out_sql(90, 90, $now);
	$old = mktime(12, 0, 0, 1, 5, 2027);
	$db = garden_centre_db(array(
		'CREATE TABLE orders (id INT, status TEXT, order_date INT)',
		'CREATE TABLE order_items (order_id INT, preorder_date TEXT)',
	));

	if ($db === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$found = function ($order_date, $day, $status = 'complete') use ($db, $sql) {
		$db->exec('DELETE FROM orders');
		$db->exec('DELETE FROM order_items');
		$db->exec("INSERT INTO orders VALUES (1, '" . $status . "', " . (int) $order_date . ")");
		$db->exec("INSERT INTO order_items VALUES (1, " . (($day === null) ? 'NULL' : "'" . $day . "'") . ")");

		return (bool) $db->query($sql)->fetchColumn();
	};

	pg_assert_true($found($old, '2027-04-10'), 'sold in January for April');
	pg_assert_false($found($old, null), 'an old order from stock');
	pg_assert_false($found($old, '2027-01-10'), 'its day passed long ago');
	pg_assert_false($found($old, '2027-04-10', 'cancelled'), 'a cancelled order');
	pg_assert_false($found(mktime(12, 0, 0, 3, 5, 2027), '2027-04-10'), 'a recent order is found by its own date');
	pg_assert_false($found(mktime(12, 0, 0, 1, 5, 2026), '2027-04-10'), 'older than the year looked back');

	foreach (array('pg_preorder_order_days', 'pg_preorder_order_waiting_since_sql') as $name) {
		pg_assert_contains('pg_preorder_out_lately(', pg_test_function_source($name), $name);
	}
}

// Nothing recorded on an order of January: its hydrangeas, out since
// 10 April, wait to be sent; what it bought from stock is not known any more.
function test_garden_centre_advance_line_waits_from_its_own_day()
{
	$now = mktime(12, 0, 0, 4, 20, 2027);
	$line = array('id' => 1, 'quantity' => 2, 'shipped_quantity' => 0);
	$state = function ($order_date, $day) use ($line, $now) {
		return pg_units_to_send(array('type' => 'online', 'order_date' => $order_date), array($line + array('preorder_date' => $day)), $now, 90)[1];
	};
	$january = mktime(12, 0, 0, 1, 5, 2027);

	pg_assert_same(array(2, true), array($state($january, '2027-04-10')['to_send'], $state($january, '2027-04-10')['known']), 'out ten days ago');
	pg_assert_same(2, $state($january, '2027-05-10')['to_send'], 'not out yet');
	pg_assert_same(0, $state($january, null)['to_send'], 'bought from stock');
	pg_assert_same(0, $state($january, '2027-01-10')['to_send'], 'out a hundred days ago');
	pg_assert_same(0, $state(mktime(12, 0, 0, 1, 5, 2026), '2027-04-10')['to_send'], 'placed more than a year ago');
	pg_assert_contains('order_items.preorder_date', pg_test_function_source('pg_orders_units_to_send'), 'the read brings the day');
}

// Which lines the stock that comes in is given to, a shelf count's held units
// and the packed boxes' units are read over.
function test_garden_centre_old_advance_lines_are_read()
{
	$now = mktime(12, 0, 0, 4, 20, 2027);
	$db = garden_centre_db(array(
		'CREATE TABLE orders (id INT, order_date INT)',
		'CREATE TABLE order_items (order_id INT, preorder_date TEXT)',
		'INSERT INTO orders VALUES (1, ' . mktime(12, 0, 0, 1, 5, 2027) . '), (2, ' . mktime(12, 0, 0, 1, 5, 2027) . '), (3, ' . mktime(12, 0, 0, 3, 5, 2027) . '), (4, ' . mktime(12, 0, 0, 1, 5, 2026) . ')',
		"INSERT INTO order_items VALUES (1, '2027-04-10'), (2, NULL), (3, NULL), (4, '2027-04-10')",
	));

	foreach (array('pg_stock_waiting_lines', 'pg_stock_count_held', 'pg_pack_held_rows') as $name) {
		pg_assert_contains('pg_preorder_line_recent_sql(', pg_test_function_source($name), $name);
	}

	if ($db === null) {
		return;
	}

	$ids = function ($ready) use ($db, $now) {
		return array_map('intval', $db->query('SELECT o.id FROM orders o JOIN order_items oi ON oi.order_id = o.id WHERE '
			. pg_preorder_line_recent_sql(90, $now, 'o', 'oi', $ready) . ' ORDER BY o.id')->fetchAll(PDO::FETCH_COLUMN));
	};

	pg_assert_same(array(1, 3), $ids(true), 'the advance order of January and the recent one');
	pg_assert_same(array(3), $ids(false), 'before the upgrade the order date alone');
}
