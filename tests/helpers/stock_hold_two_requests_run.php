<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Two requests of one visit pay the same order: runs what each leaves of the
 * order's stock hold, in an SQLite copy of the table, and prints the units held
 * after each step as JSON.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');

require __DIR__ . '/sqlite.php';

$GLOBALS['pdo'] = pg_test_sqlite();
$GLOBALS['pdo']->exec('CREATE TABLE stock_holds (order_id INT, product_id INT, location_id INT, quantity INT, expires_at INT, created_at INT)');

function pg_schema_has($table, $column = null)
{
	return true;
}

function pg_db_not_keeping($work)
{
	return $work();
}

function db($sql)
{
	$GLOBALS['pdo']->exec($sql);
}

function db_value($sql)
{
	return $GLOBALS['pdo']->query($sql)->fetchColumn();
}

function hold($order_id, $units, $minutes = 15)
{
	db('INSERT INTO stock_holds VALUES (' . $order_id . ', 7, 0, ' . $units . ', ' . (time() + $minutes * 60) . ', ' . time() . ')');
}

function held($order_id)
{
	return (int) db_value('SELECT SUM(quantity) FROM stock_holds WHERE order_id = ' . $order_id);
}

require PG_FUNCTIONS_DIR . '/includes/fn/stock_holds.php';

$steps = array();
$note = function ($step) use (&$steps) {
	$steps[$step] = held(42);
};

// Another order's units are nobody's business here.
hold(42, 1);
hold(43, 5);

// The second request finds the order's lock taken, and its shopper is back at
// the cart while the first one still waits for the service.
pg_stock_hold_unclear(42, true);
pg_stock_hold_release_left(42);
$note('second came in between');

// The first request is refused for good (submit_order.php).
pg_stock_hold_unclear(42, false);
pg_stock_hold_release(42);
$note('first refused');

// A payment nobody knows the result of, then one that was only left.
hold(42, 1);
pg_stock_hold_unclear(42, true);
pg_stock_hold_release_left(42);
$note('unclear');
pg_stock_hold_release_left(43);
$note('another cart opened');
pg_stock_hold_unclear(42, false);
pg_stock_hold_release_left(42);
$note('left');

// Its time over, the mark keeps nothing.
hold(42, 1, -1);
pg_stock_hold_unclear(42, true);
pg_stock_hold_release_left(42);
$note('ran out');

echo json_encode(array('steps' => $steps, 'other' => held(43)));
