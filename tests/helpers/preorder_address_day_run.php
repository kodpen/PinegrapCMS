<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The day a waiting address is told by, over an in-memory SQLite database:
 * address by address (pg_preorder_address_dates()), as a list
 * (pg_preorder_address_moved_sql()), in the Shipping Report and in the order
 * list its headings open. Prints the answers as JSON. A process of its own,
 * because the SQL asks the schema what it holds and the test runner has none.
 *
 * Not a test file.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
set_error_handler(function ($severity, $message, $file, $line) {
	throw new ErrorException($message, 0, $severity, $file, $line);
});

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
require __DIR__ . '/sqlite.php';

$asked = array();

function run_query($sql)
{
	global $pdo, $asked;

	$asked[] = $sql;

	return $pdo->query(str_replace(array('STRAIGHT_JOIN', 'AS BINARY)', 'LIMIT 18446744073709551615'), array('INNER JOIN', 'AS BLOB)', 'LIMIT 1000000'), $sql));
}

function e($value) { return str_replace("'", "''", (string) $value); }
function escape($value) { return e($value); }
function pg_schema_has($table, $column = null) { return !in_array($table, array('order_refunds', 'order_returns'), true); }
function db_items($sql) { return run_query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_value($sql) { $value = run_query($sql)->fetchColumn(); return ($value === false) ? null : $value; }
function pg_order_item_active_sql($table = 'order_items') { return ' AND ' . $table . '.saved_for_later = 0'; }
function pg_returns_ready() { return false; }
function pg_shipment_rows_ready() { return true; }
function pg_shipment_statuses() { return array('created', 'in_transit', 'delivered'); }
function pg_stock_web_sql($table) { return $table . '.inventory_quantity'; }

require PG_FUNCTIONS_DIR . '/includes/fn/order_list.php';
require PG_FUNCTIONS_DIR . '/includes/fn/preorder.php';
require PG_FUNCTIONS_DIR . '/includes/fn/shipping_report.php';

$pdo = pg_test_sqlite(array(
	'CONCAT' => function () { return implode('', func_get_args()); },
	'GREATEST' => 'max',
	'LEAST' => 'min',
));

foreach (array(
	'CREATE TABLE products (id INT, name TEXT, short_description TEXT, bundle INT, inventory INT, inventory_quantity INT, preorder INT, preorder_date TEXT)',
	'CREATE TABLE orders (id INT, status TEXT, order_date INT)',
	'CREATE TABLE ship_tos (id INT, order_id INT, ship_date TEXT, delivery_date TEXT)',
	'CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, product_id INT, product_name TEXT, quantity INT, shipped_quantity INT, show_shipped_quantity INT, stock_taken INT, stock_returned INT, preorder_date TEXT, saved_for_later INT DEFAULT 0)',
	'CREATE TABLE order_item_components (order_item_id INT, product_id INT, quantity INT, stock_taken INT, stock_returned INT)',
	'CREATE TABLE shipping_tracking_numbers (order_id INT, ship_to_id INT, number TEXT, status TEXT, source TEXT, delivered_at INT)',
) as $sql) {
	$pdo->exec($sql);
}

// 1 put off from 20 January to 10 March, 2 from stock, 3 a set of 1 and 5,
// 4 moved earlier from 20 March to 15 February, 5 put off to 1 April,
// 6 never moved, 7 taken off by hand.
foreach (array(
	array(1, 0, 0, 1, '2027-03-10'), array(2, 0, 50, 0, null), array(3, 1, 0, 0, null), array(4, 0, 0, 1, '2027-02-15'),
	array(5, 0, 0, 1, '2027-04-01'), array(6, 0, 0, 1, '2027-03-05'), array(7, 0, 0, 0, null),
) as $product) {
	$pdo->prepare("INSERT INTO products VALUES (?, 'P' || ?, '', ?, 1, ?, ?, ?)")->execute(array($product[0], $product[0], $product[1], $product[2], $product[3], $product[4]));
}

// Each address: its ship and delivery date, then its lines: product, the day
// it was sold with, quantity, sent (null: nothing typed), units given; then
// whether a parcel left.
$addresses = array(
	'put off' => array('2027-01-20', '2027-01-26', array(array(1, '2027-01-20', 1, null, 0)), false),
	'put off, no delivery day' => array('2027-01-20', '0000-00-00', array(array(1, '2027-01-20', 1, null, 0)), false),
	'put off, no ship date' => array('0000-00-00', '0000-00-00', array(array(1, '2027-01-20', 1, null, 0)), false),
	'never moved' => array('2027-03-08', '2027-03-12', array(array(6, '2027-03-05', 1, null, 0)), false),
	'moved earlier' => array('2027-03-22', '2027-03-26', array(array(4, '2027-03-20', 2, null, 0)), false),
	'a later day typed' => array('2027-03-25', '2027-03-30', array(array(1, '2027-01-20', 1, null, 0)), false),
	'from stock' => array('2027-01-18', '2027-01-22', array(array(2, null, 3, null, 3)), false),
	'stock beside it' => array('2027-01-18', '2027-01-26', array(array(2, null, 1, null, 1), array(1, '2027-01-20', 1, null, 0)), false),
	'stock beside it was sent' => array('2027-01-18', '2027-01-26', array(array(2, null, 4, 4, 4), array(1, '2027-01-20', 1, null, 0)), false),
	'the goods were given' => array('2027-01-20', '2027-01-26', array(array(1, '2027-01-20', 1, null, 1)), false),
	'a part was given' => array('2027-01-20', '2027-01-26', array(array(1, '2027-01-20', 5, null, 2)), false),
	'a part was sent' => array('2027-01-20', '2027-01-26', array(array(1, '2027-01-20', 5, 2, 2)), false),
	'a parcel stands for it' => array('2027-01-20', '2027-01-26', array(array(1, '2027-01-20', 1, null, 0)), true),
	'set, the later part' => array('2027-01-20', '2027-01-26', array(array(3, '2027-01-20', 1, null, 0)), false),
	'taken off by hand' => array('2027-01-20', '2027-01-26', array(array(7, '2027-01-20', 1, null, 0)), false),
	'cancelled' => array('2027-01-20', '2027-01-26', array(array(1, '2027-01-20', 9, null, 0)), false, 'cancelled'),
);
$ids = array();
$id = 0;

foreach ($addresses as $name => $address) {
	$id++;
	$ids[$id] = $name;
	$pdo->exec("INSERT INTO orders VALUES ($id, '" . ($address[4] ?? 'complete') . "', 1)");
	$pdo->exec("INSERT INTO ship_tos VALUES ($id, $id, '{$address[0]}', '{$address[1]}')");

	foreach ($address[2] as $line) {
		$pdo->prepare("INSERT INTO order_items (order_id, ship_to_id, product_id, product_name, quantity, shipped_quantity, show_shipped_quantity, stock_taken, preorder_date) VALUES (?, ?, ?, '', ?, ?, ?, ?, ?)")
			->execute(array($id, $id, $line[0], $line[2], (int) $line[3], ($line[3] === null) ? 0 : 1, $line[4], $line[1]));

		if ($line[0] === 3) {
			$item = (int) $pdo->lastInsertId();
			$pdo->exec("INSERT INTO order_item_components VALUES ($item, 1, 1, 0, NULL), ($item, 5, 1, 0, NULL)");
		}
	}

	if ($address[3]) {
		$pdo->exec("INSERT INTO shipping_tracking_numbers VALUES ($id, $id, 'N1', 'in_transit', 'panel', 0)");
	}
}

$today = '2027-02-01';
$stored = $pdo->query('SELECT * FROM ship_tos ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$moved = pg_preorder_address_moved_sql($today);
$answer = array('dates' => array(), 'moved' => array(), 'report' => array(), 'lists' => array());

foreach ($stored as $ship_to) {
	$dates = pg_preorder_address_dates($ship_to['ship_date'], $ship_to['delivery_date'], pg_preorder_address_wait($ship_to['id'], $today));
	$answer['dates'][$ids[$ship_to['id']]] = array($dates['ship_date'], $dates['delivery_date'], $dates['estimated']);
}

foreach (db_items($moved) as $row) {
	$answer['moved'][$ids[$row['ship_to_id']]] = $row['day'];
}

// The report's columns from 1 to 14 February, and from each column's period
// the orders its heading opens.
foreach (array('unshipped', 'any', 'shipped') as $status) {
	foreach (db_items(pg_shipping_report_sql($status, '2027-02-01', '2027-02-14', true, false, ($status === 'shipped') ? null : $moved)) as $row) {
		$column = ($row['ship_date'] === '0000-00-00') ? 'no_date' : (($row['ship_date'] < '2027-02-01') ? 'before' : 'after');
		$answer['report'][$status][$column] = ($answer['report'][$status][$column] ?? 0) + (int) $row['units'];
	}

	foreach (array('before' => array('2020-01-01', '2027-01-31'), 'after' => array('2027-02-15', '2030-01-01')) as $column => $period) {
		$answer['lists'][$status][$column] = array();

		foreach (db_items("SELECT ship_tos.id FROM ship_tos INNER JOIN orders ON orders.id = ship_tos.order_id AND orders.status = 'complete'
			WHERE " . pg_preorder_ship_date_between_sql($period[0], $period[1], $status === 'unshipped', $moved) . ' ORDER BY ship_tos.id') as $row) {
			$answer['lists'][$status][$column][] = $ids[$row['id']];
		}
	}
}

$answer['kept'] = ($stored === $pdo->query('SELECT * FROM ship_tos ORDER BY id')->fetchAll(PDO::FETCH_ASSOC));

// Without a pre-order that runs nothing but one short question is asked.
$pdo->exec('UPDATE products SET preorder = 0');
$asked = array();
$answer['idle'] = array(pg_preorder_address_moved_sql($today), count($asked), pg_preorder_ship_date_between_sql('2027-01-01', '2027-01-31', false, ''));

echo json_encode($answer);
