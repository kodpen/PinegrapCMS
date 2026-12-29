<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Sells, refunds by lines where a story says so, cancels, restores and cancels again over an SQLite database held in
 * memory, with the real modules that count and write the stock of a cancelled
 * order. Prints the stock after each step as JSON after @@RESULT@@. The
 * modules are read into a namespace where the stand-ins below take the place
 * of the database helpers.
 *
 * Not a test file: tests/order_cancel_stock_test.php runs it as a process of
 * its own; tests/order_refund_stock_test.php for the stories with refunds.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgOrderCancelStock;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');
date_default_timezone_set('Europe/Istanbul');

define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');

class db { public static $con = null; public static $changed = 0; public static $before = 0; public static $log = array(); }

// PHP 8.4 gave SQLite a class of its own; 8.5 deprecates PDO's method.
$refunded = array();
$sqlite = class_exists('Pdo\\Sqlite') ? 'Pdo\\Sqlite' : 'PDO';
$pdo = new $sqlite('sqlite::memory:');
$pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);

foreach (array(
	'GREATEST' => 'max',
	'LEAST' => 'min',
	'LAST_INSERT_ID' => function ($value) { return db::$before = $value; },
	'UNIX_TIMESTAMP' => function () { return time(); },
	'IF' => function ($test, $yes, $no) { return $test ? $yes : $no; },
) as $name => $body) {
	$pdo->{($sqlite === 'PDO') ? 'sqliteCreateFunction' : 'createFunction'}($name, $body);
}

function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_log_lang($text) { return is_array($text) ? str_replace(array('{var:1}', '{var:2}'), $text['vars'], $text['string']) : $text; }
function e($text) { return str_replace("'", "''", (string) $text); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function db($sql) { global $pdo; db::$changed = (int) $pdo->exec($sql); return true; }
function db_items($sql) { global $pdo; return $pdo->query($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_values($sql) { return array_map(function ($row) { return reset($row); }, db_items($sql)); }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function mysqli_affected_rows($con) { return db::$changed; }
function mysqli_insert_id($con) { return db::$before; }
function log_activity($text, $user = '') { db::$log[] = $text; }
function create_notification($row) {}
function pg_product_pair_name($name, $short) { return $name; }

// The tables hold every column but the parcels' and preorders' own.
function pg_schema_has($table, $column = '')
{
	return in_array($table, array('order_items', 'order_item_components', 'product_bundle_items', 'products', 'order_returns', 'order_return_items'), true)
		&& in_array($column, array('', 'stock_taken', 'stock_returned', 'bundle', 'fit_quantity', 'fit_location_id'), true);
}

function pg_product_stock_changed($product_id) {}
// No other order waits here (tests/stock_waiting_test.php).
function pg_stock_give_waiting($product_id, $before) { return 0; }

// function_exists() asks for the global name.
eval('function pg_schema_has($table, $column = "") { return PgOrderCancelStock\\pg_schema_has($table, $column); }');

foreach (array('stock_sales', 'stock_locations', 'bundles', 'returns_stock', 'stock_put_back_note', 'units_to_send', 'order_cancel_stock', 'order_refund_stock') as $module) {
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
	$source = preg_replace('/^\s*require_once\(.*\);\s*$/m', '', $source);
	eval('namespace PgOrderCancelStock; ?>' . $source);
}

// What the other modules answer for an order with no refund.
define('PG_PICK_WAITING_DAYS', 90);
define('PG_PREORDER_ORDER_DAYS', 365);
function pg_order_item_active_sql() { return ''; }
function pg_order_item_preorder_ready() { return false; }
function pg_returns_ready() { return true; }
function pg_pack_orders_loose(array $order_ids) { return array(); }
function pg_catalog_bin_ready() { return false; }
function pg_shipment_rows_ready() { return true; }
function pg_shipment_statuses() { return array('created', 'in_transit', 'delivered'); }
// Order id => line id => units the order screen's refunds gave back.
function pg_credit_points_orders_counted(array $order_ids) { return array_intersect_key($GLOBALS['refunded'], array_flip($order_ids)); }
function pg_order_cancel_lock($order_id) { return empty($GLOBALS['locked']); }
function pg_order_cancel_unlock($order_id) {}
function pg_order_log_number(array $order) { return (string) $order['order_number']; }

$pdo->exec("CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT, short_description TEXT DEFAULT '', inventory INTEGER, bundle INTEGER DEFAULT 0, inventory_quantity INTEGER,
	out_of_stock INTEGER DEFAULT 0, out_of_stock_timestamp INTEGER DEFAULT 0, timestamp INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, order_number INTEGER, type TEXT, order_date INTEGER, status TEXT DEFAULT 'cancelled', stock_location_id INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INTEGER, ship_to_id INTEGER, product_id INTEGER, quantity INTEGER, shipped_quantity INTEGER, show_shipped_quantity INTEGER,
	stock_taken INTEGER, stock_returned INTEGER)");
$pdo->exec("CREATE TABLE order_item_components (id INTEGER PRIMARY KEY, order_id INTEGER, order_item_id INTEGER, product_id INTEGER, quantity INTEGER, stock_taken INTEGER, stock_returned INTEGER)");
$pdo->exec("CREATE TABLE shipping_tracking_numbers (id INTEGER PRIMARY KEY, order_id INTEGER, ship_to_id INTEGER, number TEXT, status TEXT, source TEXT, delivered_at INTEGER, shipped_at INTEGER, created_at INTEGER)");
$pdo->exec("CREATE TABLE order_returns (id INTEGER PRIMARY KEY, order_id INTEGER, status TEXT, received_at INTEGER, refunded_at INTEGER)");
$pdo->exec("CREATE TABLE order_return_items (id INTEGER PRIMARY KEY, return_id INTEGER, order_item_id INTEGER, quantity INTEGER, fit_quantity INTEGER, fit_location_id INTEGER DEFAULT 0)");

const LAMP = 1;
const BOX = 2;
const CARD = 3;
const SET = 4;

$pdo->exec("INSERT INTO products (id, name, inventory, bundle, inventory_quantity) VALUES (1, 'Lamp', 1, 0, 0), (2, 'Box', 1, 0, 0), (3, 'Card', 0, 0, 0), (4, 'Set', 0, 1, 0)");

/**
 * One order sold, cancelled, cancelled again, restored and cancelled once more.
 *
 * $case: stock (lamps, boxes) after the sale; lines of product, quantity,
 * shipped (null: nothing typed), taken, parts (product, in one set, taken);
 * number (its address has a parcel that left), type, days (its age), settled
 * (units of the first line a return put into stock), here and sent (what the
 * cancel is told), refunds (lists of the line's place and its units, put:
 * what the refund is told, whole: it leaves nothing, locked: a cancel runs at
 * the same moment). Answers the offer, and the stock after each step.
 */
function play(array $case)
{
	static $order_id = 0;

	$order_id++;
	list($lamps, $boxes) = $case['stock'];
	db("UPDATE products SET out_of_stock = 0, inventory_quantity = CASE id WHEN 1 THEN " . $lamps . " WHEN 2 THEN " . $boxes . " ELSE 0 END");
	db("INSERT INTO orders (id, order_number, type, order_date) VALUES (" . $order_id . ", " . (1000 + $order_id) . ", '" . ($case['type'] ?? 'online') . "', " . (time() - 86400 * ($case['days'] ?? 1)) . ")");

	foreach ($case['lines'] as $at => $line) {
		$line_id = $order_id * 100 + $at;
		list($product, $quantity, $shipped, $taken) = $line;
		db("INSERT INTO order_items VALUES (" . $line_id . ", " . $order_id . ", 7, " . $product . ", " . $quantity . ", " . (int) $shipped . ", " . (($shipped === null) ? 0 : 1) . ", " . (($taken === null) ? 'NULL' : $taken) . ", NULL)");

		foreach ($line[4] ?? array() as $part) {
			db("INSERT INTO order_item_components (order_id, order_item_id, product_id, quantity, stock_taken) VALUES (" . $order_id . ", " . $line_id . ", " . $part[0] . ", " . $part[1] . ", " . $part[2] . ")");
		}
	}

	if (!empty($case['number'])) {
		db("INSERT INTO shipping_tracking_numbers (order_id, ship_to_id, number, status, source, delivered_at, shipped_at, created_at) VALUES (" . $order_id . ", 7, 'TR1', 'in_transit', 'panel', 0, " . time() . ", " . time() . ")");
	}

	if (!empty($case['settled'])) {
		db("INSERT INTO order_returns VALUES (" . $order_id . ", " . $order_id . ", 'received', " . time() . ", 0)");
		db("INSERT INTO order_return_items (return_id, order_item_id, quantity, fit_quantity) VALUES (" . $order_id . ", " . ($order_id * 100) . ", " . $case['settled'] . ", " . $case['settled'] . ")");
	}

	$stock = function () {
		return array_map('intval', db_values("SELECT inventory_quantity FROM products WHERE id IN (1, 2) ORDER BY id"));
	};
	$cancel = function () use ($case, $order_id) {
		return pg_order_cancel_stock_back($order_id, $case['here'] ?? null, $case['sent'] ?? false, 'cancel');
	};
	$out = array();

	if (isset($case['refunds'])) {
		db("UPDATE orders SET status = '" . ($case['status'] ?? 'complete') . "' WHERE id = " . $order_id);
		$order = array('total' => 1000, 'refunded_amount' => 0) + db_item("SELECT * FROM orders WHERE id = " . $order_id);
		$GLOBALS['locked'] = !empty($case['locked']);

		foreach ($case['refunds'] as $refund) {
			$line_id = $order_id * 100 + $refund[0];
			$units = array($line_id => $refund[1]);
			$out['refund offers'][] = pg_order_refund_stock_offer(array('order' => $order, 'units' => $units, 'cents' => empty($case['whole']) ? 1 : 1000));
			$GLOBALS['refunded'][$order_id][$line_id]['screen'] = ($GLOBALS['refunded'][$order_id][$line_id]['screen'] ?? 0) + $refund[1];
			$out['refunds'][] = ($case['put'] ?? true) ? pg_order_refund_stock_back($order, $units) : 0;
		}

		$out['refunded'] = $stock();
		$out['log'] = db::$log;
		db::$log = array();
		db("UPDATE orders SET status = 'cancelled' WHERE id = " . $order_id);
	}

	$out['offer'] = pg_order_cancel_stock_offer($order_id);
	$out['units'] = $cancel();
	$out['cancelled'] = $stock();
	$out['again'] = pg_order_stock_again_units($order_id);
	$out['restored'] = pg_order_stock_take_again($order_id, 'panel');
	$out['after restore'] = $stock();
	$cancel();
	$out['cancelled again'] = $stock();

	return $out;
}

$cases = json_decode((string) stream_get_contents(STDIN), true);
$result = array();

foreach ($cases as $name => $case) {
	$result[$name] = play($case);
}

echo '@@RESULT@@' . json_encode($result);
