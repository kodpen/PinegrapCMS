<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks a few hundred drawn counter sales, and some named ones, whether they
 * hold goods to hand over: once with the condition of All Orders
 * (pg_counter_order_ready_sql()), once with the lines View Order reads
 * (pg_counter_handover_lines()), over the same in-memory SQLite tables, and
 * prints both answers as JSON. A process of its own, because the SQL asks the
 * schema what it holds and the test runner has none.
 * Usage: php counter_order_ready_run.php
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('ERP_ENABLED', false);
define('ECOMMERCE_SHIPPING', true);
define('BASE_CURRENCY_CODE', 'USD');
define('BASE_CURRENCY_SYMBOL', '$');
date_default_timezone_set('UTC');

require __DIR__ . '/sqlite.php';

class S { public static $db; }

// Refunds by lines and proofs are left out: beside the bundles their SQL is
// deeper than SQLite's parser goes, and tests of their own read them.
function pg_schema_has($table, $column = null)
{
	return !in_array($table, array('order_item_proofs', 'order_gift_cards', 'order_packs', 'subscriptions', 'product_stock', 'stock_locations'), true)
		&& !in_array($column, array('saved_for_later', 'stock_location_id', 'unsent_quantity', 'product_title', 'exchange_order_id'), true);
}

function e($text) { return str_replace("'", "''", (string) $text); }
function escape($text) { return e($text); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function db_items($sql) { return S::$db->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : array(); }
function db_value($sql) { return (string) current(db_item($sql) ?: array('')); }

foreach (array('bundles', 'product_bins', 'ecommerce', 'store_credit_points', 'output', 'preorder', 'returns', 'shipping', 'stock_locations', 'stock_sales', 'stock_web', 'subscriptions', 'order_list', 'units_to_send', 'pack_line_state', 'counter_handover') as $module) {
	require_once PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php';
}

S::$db = pg_test_sqlite(array(
	'CONCAT' => function () { return implode('', func_get_args()); },
	'IF' => function ($condition, $yes, $no) { return $condition ? $yes : $no; },
	'UNIX_TIMESTAMP' => 'strtotime',
	'GREATEST' => 'max',
	'LEAST' => 'min',
));

foreach (array(
	'CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT, short_description TEXT, inventory INT, inventory_quantity INT DEFAULT 0, shippable INT DEFAULT 1, preorder INT DEFAULT 0, preorder_date TEXT, bundle INT DEFAULT 0)',
	'CREATE TABLE product_bundle_items (bundle_product_id INT, product_id INT, quantity INT)',
	'CREATE TABLE orders (id INTEGER PRIMARY KEY, status TEXT, type TEXT, order_date INT)',
	"CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT DEFAULT 0, product_id INT, product_name TEXT DEFAULT 'P', quantity INT, price INT DEFAULT 100, shipped_quantity INT DEFAULT 0, show_shipped_quantity INT DEFAULT 1, stock_taken INT, stock_returned INT, preorder_date TEXT, recurring_payment_period TEXT DEFAULT '', recurring_start_date TEXT DEFAULT '')",
	'CREATE TABLE order_item_components (id INTEGER PRIMARY KEY, order_item_id INT, product_id INT, quantity INT, stock_taken INT, stock_returned INT)',
	'CREATE TABLE order_refunds (id INTEGER PRIMARY KEY, order_id INT, refund_type TEXT, notes TEXT)',
	'CREATE TABLE order_returns (id INTEGER PRIMARY KEY, order_id INT, refunded_at INT, refund_amount INT DEFAULT 1)',
	'CREATE TABLE order_return_items (return_id INT, order_item_id INT, quantity INT)',
	'CREATE TABLE shipping_tracking_numbers (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, number TEXT, source TEXT, status TEXT, shipped_at INT DEFAULT 0, delivered_at INT DEFAULT 0, status_at INT DEFAULT 0, created_at INT DEFAULT 0)',
) as $sql) {
	S::$db->exec($sql);
}

$put = function ($table, array $row) {
	S::$db->prepare('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
	return (int) S::$db->lastInsertId();
};
$soon = date('Y-m-d', time() + 20 * 86400);
$past = date('Y-m-d', time() - 5 * 86400);

// 1 is on pre-order, 2 is out and 3 was never on one; 4 to 6 the same with no
// stock kept; 7 has units on sale before its day; 8 is a service.
foreach (array(1 => array(1, 0, 1, $soon), 2 => array(1, 0, 1, $past), 3 => array(1, 0, 0, null), 4 => array(0, 0, 1, $soon), 5 => array(0, 0, 1, $past), 6 => array(0, 0, 0, null), 7 => array(1, 3, 1, $soon)) as $id => $row) {
	$put('products', array('id' => $id, 'name' => 'P' . $id, 'short_description' => 'Product ' . $id, 'inventory' => $row[0], 'inventory_quantity' => $row[1], 'preorder' => $row[2], 'preorder_date' => $row[3]));
}
$put('products', array('id' => 8, 'name' => 'P8', 'short_description' => 'Service', 'inventory' => 0, 'shippable' => 0, 'preorder' => 1, 'preorder_date' => $soon));

$names = array();
$sale = function ($name, array $lines, array $order = array()) use ($put, &$names, $soon) {
	$id = $put('orders', $order + array('status' => 'complete', 'type' => 'local', 'order_date' => time() - 86400));
	$names[$id] = $name;

	foreach ($lines as $line) {
		$parts = $line['parts'] ?? array();
		$back = $line['back'] ?? 0;
		unset($line['parts'], $line['back']);
		$line_id = $put('order_items', $line + array('order_id' => $id, 'product_id' => 1, 'quantity' => 3, 'stock_taken' => 0, 'preorder_date' => $soon));

		foreach ($parts as $part) {
			$put('order_item_components', array('order_item_id' => $line_id, 'product_id' => $part[0], 'quantity' => $part[1], 'stock_taken' => $part[2]));
		}

		if ($back > 0) {
			$put('order_return_items', array('return_id' => $put('order_returns', array('order_id' => $id, 'refunded_at' => 1)), 'order_item_id' => $line_id, 'quantity' => $back));
		}
	}
};

$sale('nothing came in', array(array()));
$sale('all came in', array(array('stock_taken' => 3)));
$sale('one of three came in', array(array('stock_taken' => 1)));
$sale('one came in and was handed over', array(array('stock_taken' => 1, 'shipped_quantity' => 1)));
$sale('handed over whole', array(array('stock_taken' => 3, 'shipped_quantity' => 3)));
$sale('one of two lines came in', array(array(), array('product_id' => 2, 'stock_taken' => 2)));
$sale('refunded whole', array(array('stock_taken' => 3, 'back' => 3)));
$sale('no stock kept, not out', array(array('product_id' => 4)));
$sale('no stock kept, out', array(array('product_id' => 5)));
$sale('set, every component here for one', array(array('product_id' => 6, 'parts' => array(array(1, 2, 2), array(3, 1, 3)))));
$sale('set, a component too few', array(array('product_id' => 6, 'parts' => array(array(1, 2, 1), array(3, 1, 3)))));
$sale('handed over with the sale', array(array('stock_taken' => 3, 'show_shipped_quantity' => 0)));
$sale('no pre-order', array(array('product_id' => 3, 'stock_taken' => 1, 'preorder_date' => null)));
$sale('cancelled', array(array('stock_taken' => 3)), array('status' => 'cancelled'));
$sale('a site order', array(array('stock_taken' => 3)), array('type' => 'online'));

mt_srand(23660);

for ($n = 1; $n <= 600; $n++) {
	$lines = array();

	for ($at = mt_rand(1, 2); $at > 0; $at--) {
		$quantity = mt_rand(1, 4);
		$line = array('product_id' => mt_rand(1, 9), 'quantity' => $quantity, 'shipped_quantity' => mt_rand(0, 2) ? 0 : mt_rand(0, $quantity),
			'stock_taken' => mt_rand(0, 9) ? mt_rand(0, $quantity) : null, 'back' => mt_rand(0, 3) ? 0 : mt_rand(1, $quantity));

		for ($part = mt_rand(0, 1) * mt_rand(1, 3); $part > 0; $part--) {
			$each = mt_rand(1, 3);
			$line['parts'][] = array(mt_rand(1, 9), $each, mt_rand(0, 9) ? min($each * $quantity, mt_rand(0, $each * $quantity + 2)) : null);
		}

		$lines[] = $line;
	}

	$sale('drawn ' . $n, $lines);
}

$listed = array_column(db_items('SELECT orders.id FROM orders WHERE ' . pg_counter_order_ready_sql(pg_preorder_today()) . ' ORDER BY orders.id'), 'id');
$shown = array();

foreach (array_keys($names) as $id) {
	// The list's condition asks the type of the sale, as View Order does.
	if ((db_value('SELECT type FROM orders WHERE id = ' . $id) === 'local') && array_filter(array_column(pg_counter_handover_lines($id), 'ready'))) {
		$shown[] = $id;
	}
}

$named = function (array $ids) use ($names) {
	return array_values(array_map(function ($id) use ($names) {
		return $names[(int) $id];
	}, $ids));
};

echo json_encode(array('listed' => $named($listed), 'shown' => $named($shown), 'asked' => count($names)));
