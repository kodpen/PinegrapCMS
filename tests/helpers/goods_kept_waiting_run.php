<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Several orders that wait for one product, over an SQLite database held in
 * memory, with the real modules that put stock back and give it to the orders
 * that wait. Prints the stock on sale and what each line holds after each
 * story as JSON after @@RESULT@@. The modules are read into a namespace where
 * the stand-ins below take the place of the database helpers.
 *
 * Not a test file: tests/goods_kept_waiting_test.php runs it as a process of
 * its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgGoodsKept;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');

define('DB_CONNECTED', true);
define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('PG_PICK_WAITING_DAYS', 90);
define('PG_PREORDER_ORDER_DAYS', 365);
require __DIR__ . '/sqlite.php';

class db { public static $con = null; public static $changed = 0; public static $told = array(); }

$pdo = \pg_test_sqlite(array(
	'GREATEST' => 'max',
	'LEAST' => 'min',
	'MD5' => 'md5',
	'DATABASE' => function () { return 'shop'; },
	'CONCAT' => function () { return implode('', func_get_args()); },
	'GET_LOCK' => function () { return 1; },
	'RELEASE_LOCK' => function () { return 1; },
	'UNIX_TIMESTAMP' => 'time',
	'IF' => function ($test, $yes, $no) { return $test ? $yes : $no; },
));

function sql($sql) { return preg_replace(array('/\s+FOR UPDATE/', '/START TRANSACTION/'), array('', 'BEGIN'), $sql); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_log_lang($text) { return ''; }
function pg_staff_lang($say) { return ''; }
function e($text) { return str_replace("'", "''", (string) $text); }
function db($sql) { global $pdo; db::$changed = (int) $pdo->exec(sql($sql)); return true; }
function db_q($sql, array $values = array()) { global $pdo; $run = $pdo->prepare($sql); $run->execute($values); db::$changed = $run->rowCount(); return true; }
function db_items($sql) { global $pdo; return $pdo->query(sql($sql))->fetchAll(\PDO::FETCH_ASSOC); }
function db_item($sql) { return db_items($sql)[0] ?? null; }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function db_values($sql) { return array_map(function ($row) { return reset($row); }, db_items($sql)); }
function mysqli_affected_rows($con) { return db::$changed; }
function log_activity($text, $user = '') {}
function pg_schema_has($table, $column = '') { return $column !== 'stock_location_id'; }
function pg_order_item_active_sql($table = 'order_items') { return ''; }
function pg_order_item_preorder_ready() { return true; }
function pg_preorder_line_recent_sql() { return '1 = 1'; }
function pg_product_pair_name($name, $short) { return $name; }
function pg_marketplace_product_changed($product_id, $first = 0) {}
function pg_return_stock_settled(array $order_ids) { return array(); }
function pg_pack_orders_loose(array $order_ids) { return array(); }
function pg_order_made_forms_forget($by, $id) {}
function pg_shipment_rows_ready() { return false; }
function pg_returns_ready() { return false; }
function pg_return_unsent_ready() { return false; }
function pg_shipment_statuses() { return array(); }
function pg_credit_points_orders_counted(array $order_ids) { return array(); }
function pg_orders_units_refunded(array $order_ids) { return array(); }

// What the shop is told is on sale.
function pg_product_stock_changed($product_id, $before, $after, $source, $location = null)
{
	db::$told[] = (int) db_value('SELECT inventory_quantity FROM products WHERE id = ' . (int) $product_id);
}

eval('function pg_schema_has($table, $column = "") { return PgGoodsKept\\pg_schema_has($table, $column); }
	function pg_stock_waiting_leaving($order_id = null) { return PgGoodsKept\\pg_stock_waiting_leaving($order_id); }
	function pg_bundle_return_stock() {}');

$load = function ($source) {
	eval('namespace PgGoodsKept; ' . $source);
};

foreach (array('stock_sales', 'stock_locations', 'bundles', 'stock_put_back_note', 'counter_handover', 'stock_waiting', 'order_delete_stock') as $module) {
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
	$load('?>' . preg_replace('/^\s*require_once\(.*\);\s*$/m', '', $source));
}

// The one function of the marketplace's module that drops units of a line.
$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/outbound/orders.php');

foreach (array('mp_order_line_drop', 'mp_order_line_returned_values', 'mp_order_line_returned_restore') as $name) {
	$from = strpos($source, 'function ' . $name . '(');
	$load(preg_replace('/^\s*require_once\(.*\);\s*$/m', '', substr($source, $from, strpos($source, "\n}\n", $from) + 3 - $from)));
}

function mp_line_cancel_choose_row($line, $items, $product_id, $rank) { return 0; }

// Nothing was sent of any line.
function pg_orders_units_to_send(array $order_ids)
{
	$units = array();

	foreach (db_items('SELECT id, order_id, quantity FROM order_items WHERE order_id IN (' . implode(',', $order_ids) . ')') as $line) {
		$units[(int) $line['order_id']][(int) $line['id']] = array('ordered' => (int) $line['quantity'], 'refunded' => 0, 'sent' => 0, 'to_send' => (int) $line['quantity'], 'known' => true);
	}

	return $units;
}

const LAMP = 1;
const SET = 2;

/**
 * Orders of one line each, the oldest first: product (a set holds two lamps),
 * quantity, lamps taken. $do gets the ids of the orders; a line has its
 * order's id.
 */
function story(array $orders, callable $do)
{
	global $pdo;

	foreach (array('products', 'orders', 'order_items', 'order_item_components') as $table) {
		$pdo->exec('DROP TABLE IF EXISTS ' . $table);
	}

	$pdo->exec("CREATE TABLE products (id INT, name TEXT, short_description TEXT DEFAULT '', inventory INT, bundle INT, inventory_quantity INT, out_of_stock INT DEFAULT 1, out_of_stock_timestamp INT DEFAULT 0, timestamp INT DEFAULT 0)");
	$pdo->exec("CREATE TABLE orders (id INT, order_number INT, type TEXT, status TEXT, order_date INT, stock_location_id INT DEFAULT 0)");
	$pdo->exec('CREATE TABLE IF NOT EXISTS stock_locations (id INT, enabled INT)');
	$pdo->exec("CREATE TABLE order_items (id INT, order_id INT, ship_to_id INT DEFAULT 1, product_id INT, quantity INT, price INT DEFAULT 100, tax INT DEFAULT 0, tax_total INT DEFAULT 0, shipped_quantity INT DEFAULT 0, show_shipped_quantity INT DEFAULT 0, preorder_date TEXT, stock_taken INT, stock_returned INT)");
	$pdo->exec("CREATE TABLE order_item_components (id INTEGER PRIMARY KEY, order_id INT, order_item_id INT, product_id INT, quantity INT, stock_taken INT, stock_returned INT)");
	$pdo->exec("INSERT INTO products (id, name, inventory, bundle, inventory_quantity) VALUES (1, 'Lamp', 1, 0, 0), (2, 'Set', 1, 1, 0)");
	db::$told = array();
	$ids = array();

	foreach ($orders as $at => $order) {
		list($product, $quantity, $taken) = $order;
		$ids[] = $id = $at + 1;
		$pdo->exec("INSERT INTO orders (id, order_number, type, status, order_date) VALUES ($id, " . (100 + $id) . ", 'online', 'complete', " . (time() - 1000 + $id) . ")");
		$pdo->exec("INSERT INTO order_items (id, order_id, product_id, quantity, stock_taken) VALUES ($id, $id, $product, $quantity, " . (($product === SET) ? 'NULL' : $taken) . ")");

		if ($product === SET) {
			$pdo->exec("INSERT INTO order_item_components (order_id, order_item_id, product_id, quantity, stock_taken) VALUES ($id, $id, 1, 2, $taken)");
		}
	}

	$do($ids);

	return array(
		'on sale' => (int) db_value('SELECT inventory_quantity FROM products WHERE id = 1'),
		'told' => db::$told,
		'held' => array_map('intval', array_column(db_items('SELECT COALESCE(part.stock_taken, order_items.stock_taken) AS held FROM order_items
			LEFT JOIN order_item_components AS part ON part.order_item_id = order_items.id ORDER BY order_items.id'), 'held')),
	);
}

$delete = function (array $ids) {
	pg_order_delete_stock_back($ids[0]);
	db('DELETE FROM order_items WHERE order_id = ' . $ids[0]);
	db('DELETE FROM order_item_components WHERE order_id = ' . $ids[0]);
};

$out = array(
	'deleted, two wait' => story(array(array(LAMP, 3, 3), array(LAMP, 2, 0), array(LAMP, 2, 0)), $delete),
	'deleted, one waits for less' => story(array(array(LAMP, 3, 3), array(LAMP, 1, 0)), $delete),
	'deleted, it waited itself' => story(array(array(LAMP, 3, 1), array(LAMP, 2, 0)), $delete),
	'a deleted set' => story(array(array(SET, 1, 2), array(LAMP, 1, 0)), $delete),
	'deleted, nobody waits' => story(array(array(LAMP, 3, 3), array(LAMP, 2, 2)), $delete),
);

// A marketplace drops one unit of the first order's line.
$drop = function (array $ids) { mp_order_line_drop(array(), $ids[0], '101', array('order_item_id' => $ids[0]), 1); };

$out += array(
	'dropped, one waits' => story(array(array(LAMP, 3, 3), array(LAMP, 1, 0)), $drop),
	'dropped, the rest was short' => story(array(array(LAMP, 4, 2), array(LAMP, 1, 0)), $drop),
	'dropped, the rest has more than it needs' => story(array(array(LAMP, 3, 3), array(LAMP, 1, 1)), $drop),
	'the only unit dropped' => story(array(array(LAMP, 1, 1), array(LAMP, 2, 0)), $drop),
	'a set dropped, the other was short' => story(array(array(SET, 2, 3), array(LAMP, 2, 0)), $drop),
	'nothing recorded' => story(array(array(LAMP, 3, 'NULL'), array(LAMP, 1, 1)), $drop),
);

echo '@@RESULT@@' . json_encode($out);
