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
 * its own; tests/order_refund_stock_test.php for the stories with refunds,
 * tests/return_refund_unsent_test.php for those with returns,
 * tests/order_restore_missed_units_test.php for units a restore could not
 * take again.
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
function db_value($sql)
{
	// Goods that came in are given while a restore is under way.
	if (!empty($GLOBALS['meanwhile']) && (strpos($sql, 'SELECT order_number FROM orders') === 0)) {
		$GLOBALS['meanwhile'] = false;
		pg_stock_waiting_serve(1, false);
	}

	$row = db_item($sql);

	return $row ? reset($row) : null;
}
function mysqli_affected_rows($con) { return db::$changed; }
function mysqli_insert_id($con) { return db::$before; }
function log_activity($text, $user = '') { db::$log[] = $text; }
function create_notification($row) {}
function pg_product_pair_name($name, $short) { return $name; }

// The tables hold every column but the parcels' and preorders' own.
function pg_schema_has($table, $column = '')
{
	return in_array($table, array('order_items', 'order_item_components', 'product_bundle_items', 'products', 'order_returns', 'order_return_items'), true)
		&& in_array($column, array('', 'stock_taken', 'stock_returned', 'bundle', 'fit_quantity', 'fit_location_id', 'unsent_quantity'), true);
}

function pg_product_stock_changed($product_id) {}
// No other order waits here (tests/stock_waiting_test.php).
function pg_stock_give_waiting($product_id, $before) { return 0; }
function pg_stock_waiting_leaving() { return 0; }
function pg_stock_waiting_lock($product_id) { return true; }
function pg_stock_waiting_unlock($product_id) {}
// The lines of standing orders that took fewer units than they asked, and
// what one product's stock gives them.
function pg_stock_waiting_lines(array $product_ids)
{
	return db_items("SELECT order_items.id, order_items.order_id, product_id, quantity - stock_taken AS owed FROM order_items JOIN orders ON orders.id = order_id
		WHERE orders.status = 'complete' AND stock_taken < quantity AND product_id IN (" . implode(',', $product_ids) . ") ORDER BY order_items.id");
}
function pg_stock_waiting_serve($product_id, $was_out)
{
	$given = 0;

	foreach (pg_stock_waiting_lines(array($product_id)) as $line) {
		$units = min((int) $line['owed'], (int) db_value("SELECT inventory_quantity FROM products WHERE id = " . $product_id));
		db("UPDATE products SET inventory_quantity = inventory_quantity - " . $units . " WHERE id = " . $product_id);
		db("UPDATE order_items SET stock_taken = stock_taken + " . $units . ", " . pg_stock_returned_taken_sql($units) . " WHERE id = " . $line['id']);
		$given += $units;
	}

	return $given;
}

// function_exists() asks for the global name.
eval('function pg_schema_has($table, $column = "") { return PgOrderCancelStock\\pg_schema_has($table, $column); }');

foreach (array('stock_sales', 'order_restore_stock', 'stock_locations', 'bundles', 'returns_stock', 'returns_kept_later', 'stock_put_back_note', 'units_to_send', 'order_cancel_stock', 'order_refund_stock', 'return_refund_unsent') as $module) {
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php');
	$source = preg_replace('/^\s*require_once\(.*\);\s*$/m', '', $source);
	eval('namespace PgOrderCancelStock; ?>' . $source);
}

// What the other modules answer for an order with no refund.
define('PG_PICK_WAITING_DAYS', 90);
define('PG_PREORDER_ORDER_DAYS', 365);
function pg_order_item_active_sql() { return ''; }
function pg_order_item_preorder_ready() { return false; }
// No address here asked for a day.
function pg_arrival_day_recent_sql() { return '(1 = 0)'; }
function pg_returns_ready() { return true; }
function pg_pack_orders_loose(array $order_ids) { return array(); }
function pg_catalog_bin_ready() { return false; }
function pg_shipment_rows_ready() { return true; }
function pg_shipment_statuses() { return array('created', 'in_transit', 'delivered'); }
// Order id => line id => units the order screen's refunds gave back.
function pg_credit_points_orders_counted(array $order_ids)
{
	$counts = array_intersect_key($GLOBALS['refunded'], array_flip($order_ids));

	foreach (db_items("SELECT order_returns.order_id, order_item_id, quantity, " . pg_return_only_recorded_sql() . " AS recorded FROM order_return_items
		JOIN order_returns ON order_returns.id = return_id WHERE refunded_at > 0 AND order_returns.order_id IN (" . implode(',', $order_ids) . ")") as $row) {
		$kind = $row['recorded'] ? 'recorded' : 'paid';
		$counts[$row['order_id']][$row['order_item_id']][$kind] = ($counts[$row['order_id']][$row['order_item_id']][$kind] ?? 0) + (int) $row['quantity'];
	}

	return $counts;
}
function pg_return_goods_waived_at($return_ids) { return array(); }
function pg_return_holds_goods($return) { return !in_array($return['status'], array('rejected', 'closed', 'given_back'), true); }
function pg_return_only_recorded_sql($table = 'order_returns') { return "(" . $table . ".refund_amount = 0)"; }
function pg_product_title_text($title) { return $title; }
function pg_order_part_title_ready() { return false; }
function pg_order_part_name($title, $name) { return $title; }
function pg_return_load($return_id)
{
	return db_item("SELECT * FROM order_returns WHERE id = " . (int) $return_id)
		+ array('items' => array_map(function ($item) { return $item + array('name' => ''); }, db_items("SELECT * FROM order_return_items WHERE return_id = " . (int) $return_id . " ORDER BY id")));
}
function pg_order_cancel_lock($order_id) { return empty($GLOBALS['locked']); }
function pg_order_cancel_unlock($order_id) {}
function pg_order_log_number(array $order) { return (string) $order['order_number']; }

$pdo->exec("CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT, short_description TEXT DEFAULT '', inventory INTEGER, bundle INTEGER DEFAULT 0, inventory_quantity INTEGER,
	out_of_stock INTEGER DEFAULT 0, out_of_stock_timestamp INTEGER DEFAULT 0, timestamp INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, order_number INTEGER, type TEXT, order_date INTEGER, status TEXT DEFAULT 'cancelled', stock_location_id INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INTEGER, ship_to_id INTEGER, product_id INTEGER, quantity INTEGER, shipped_quantity INTEGER, show_shipped_quantity INTEGER,
	stock_taken INTEGER, stock_returned INTEGER, product_name TEXT DEFAULT '')");
$pdo->exec("CREATE TABLE ship_tos (id INTEGER PRIMARY KEY, order_id INTEGER, arrival_date TEXT)");
$pdo->exec("CREATE TABLE order_item_components (id INTEGER PRIMARY KEY, order_id INTEGER, order_item_id INTEGER, product_id INTEGER, quantity INTEGER, stock_taken INTEGER, stock_returned INTEGER)");
$pdo->exec("CREATE TABLE shipping_tracking_numbers (id INTEGER PRIMARY KEY, order_id INTEGER, ship_to_id INTEGER, number TEXT, status TEXT, source TEXT, delivered_at INTEGER, shipped_at INTEGER, created_at INTEGER)");
$pdo->exec("CREATE TABLE order_returns (id INTEGER PRIMARY KEY, order_id INTEGER, status TEXT, received_at INTEGER, refunded_at INTEGER, refund_amount INTEGER DEFAULT 1, shipped_at INTEGER DEFAULT 0)");
$pdo->exec("CREATE TABLE order_return_items (id INTEGER PRIMARY KEY, return_id INTEGER, order_item_id INTEGER, quantity INTEGER, fit_quantity INTEGER, fit_location_id INTEGER DEFAULT 0, unsent_quantity INTEGER)");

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
 * the same moment), returns (lists of units by the line's place, and more:
 * received (true unless said), amount, put, said (the units of the first line
 * typed as fit before the refund), ship (shipped units by the line's place,
 * typed after it), noted (units by the line's place an earlier refund by lines
 * gave back, into stock with noted_put), open (units of the first line another
 * return holds, not refunded; arrived: its goods are here), undone (its money did not go out after all)), came
 * (lamps that came in while the order was cancelled), meanwhile (true: they
 * are given to the order while its restore runs), sold (lamps sold to
 * somebody else meanwhile), later (lamps that come in after the next cancel,
 * before a second restore and a third cancel). Answers the
 * offer, and the stock after each step; rows: what the lines and parts hold
 * and what is still recorded as put back; asks (true): what returns of the
 * first line are told after the restore (ask_returns()).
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
		db("INSERT INTO order_items VALUES (" . $line_id . ", " . $order_id . ", 7, " . $product . ", " . $quantity . ", " . (int) $shipped . ", " . (($shipped === null) ? 0 : 1) . ", " . (($taken === null) ? 'NULL' : $taken) . ", NULL, '')");

		foreach ($line[4] ?? array() as $part) {
			db("INSERT INTO order_item_components (order_id, order_item_id, product_id, quantity, stock_taken) VALUES (" . $order_id . ", " . $line_id . ", " . $part[0] . ", " . $part[1] . ", " . $part[2] . ")");
		}
	}

	if (!empty($case['number'])) {
		db("INSERT INTO shipping_tracking_numbers (order_id, ship_to_id, number, status, source, delivered_at, shipped_at, created_at) VALUES (" . $order_id . ", 7, 'TR1', 'in_transit', 'panel', 0, " . time() . ", " . time() . ")");
	}

	if (!empty($case['settled'])) {
		db("INSERT INTO order_returns (id, order_id, status, received_at, refunded_at, refund_amount) VALUES (" . $order_id . ", " . $order_id . ", 'received', " . time() . ", 0, 0)");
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
			$out['refund offers'][] = pg_order_refund_stock_offer(array('order' => $order, 'units' => $units, 'cancels' => !empty($case['whole'])));
			$GLOBALS['refunded'][$order_id][$line_id]['screen'] = ($GLOBALS['refunded'][$order_id][$line_id]['screen'] ?? 0) + $refund[1];
			$out['refunds'][] = ($case['put'] ?? true) ? pg_order_refund_stock_back($order, $units) : 0;
		}

		$out['refunded'] = $stock();
		$out['log'] = db::$log;
		db::$log = array();
		db("UPDATE orders SET status = 'cancelled' WHERE id = " . $order_id);
	}

	if (isset($case['returns'])) {
		$out['returns'] = refund_returns($order_id, $case['returns']);
		$out['refunded'] = $stock();
		$out['log'] = db::$log;
		db::$log = array();
		$out['units left'] = array_column(pg_orders_units_to_send(array($order_id))[$order_id], 'to_send');
		db("UPDATE orders SET status = 'cancelled' WHERE id = " . $order_id);
	}

	$out['offer'] = pg_order_cancel_stock_offer($order_id);
	$out['units'] = $cancel();
	$out['cancelled'] = $stock();

	if (isset($case['came'])) {
		db("UPDATE products SET inventory_quantity = inventory_quantity + " . $case['came'] . " WHERE id = 1");
		db("UPDATE orders SET status = 'complete' WHERE id = " . $order_id);
	}

	if (isset($case['sold'])) {
		db("UPDATE products SET inventory_quantity = inventory_quantity - " . $case['sold'] . " WHERE id = 1");
	}

	$out['preview'] = pg_order_stock_restore_preview($order_id);
	$out['again'] = array_sum(array_column($out['preview'], 'asked'));
	$GLOBALS['meanwhile'] = !empty($case['meanwhile']);
	$out['restored'] = pg_order_stock_take_again($order_id, 'panel');
	$out['after restore'] = $stock();
	$rows = function () use ($order_id) {
		return array_map(function ($row) {
			return array((int) $row['stock_taken'], (int) $row['stock_returned']);
		}, db_items("SELECT stock_taken, stock_returned FROM order_items WHERE order_id = " . $order_id . " AND product_id <> 4
			UNION ALL SELECT stock_taken, stock_returned FROM order_item_components WHERE order_id = " . $order_id));
	};
	$out['rows'] = array('restored' => $rows());

	if (!empty($case['asks'])) {
		$out['asks'] = ask_returns($order_id, $case['lines'][0][1]);
	}

	db("UPDATE orders SET status = 'cancelled' WHERE id = " . $order_id);
	$cancel();
	$out['cancelled again'] = $stock();
	$out['rows']['cancelled again'] = $rows();

	if (isset($case['later'])) {
		db("UPDATE products SET inventory_quantity = inventory_quantity + " . $case['later'] . " WHERE id = 1");
		db("UPDATE orders SET status = 'complete' WHERE id = " . $order_id);
		$out['restored again'] = pg_order_stock_take_again($order_id, 'panel');
		$out['after second restore'] = $stock();
		$out['rows']['restored again'] = $rows();
		db("UPDATE orders SET status = 'cancelled' WHERE id = " . $order_id);
		$cancel();
		$out['cancelled a third time'] = $stock();
	}

	return $out;
}

// What the returns of a standing order's first line are told: one of all its
// units; then one of a single unit, whose goods go into stock when they may,
// and another single one after it. The returns are gone afterwards.
function ask_returns($order_id, $quantity)
{
	$line_id = $order_id * 100;
	$said = function ($id, $units) use ($order_id, $line_id) {
		db("INSERT INTO order_returns (id, order_id, status, received_at, refunded_at) VALUES (" . $id . ", " . $order_id . ", 'received', " . time() . ", 0)");
		db("INSERT INTO order_return_items (return_id, order_item_id, quantity) VALUES (" . $id . ", " . $line_id . ", " . $units . ")");
		$line = pg_return_stock_lines(pg_return_load($id))[$line_id];
		$here = db_value("SELECT COUNT(*) FROM order_return_items INNER JOIN order_returns ON order_returns.id = return_id INNER JOIN order_items ON order_items.id = order_item_id
			WHERE return_id = " . $id . " AND " . pg_return_stock_cancelled_sql('order_items', 'order_return_items.quantity', pg_return_stock_settled_sql('order_items.id', 'order_returns.id')));

		return array($line['state'], $line['out'] ?? null, (int) $here);
	};
	$out = array('all' => $said(9001, $quantity));
	db("DELETE FROM order_return_items WHERE return_id = 9001");
	$out['one'] = $said(9002, 1);

	if ($out['one'][0] === 'ask') {
		db("UPDATE order_return_items SET fit_quantity = 1 WHERE return_id = 9002");
	}

	$out['another'] = $said(9003, 1);
	db("DELETE FROM order_return_items WHERE return_id IN (9002, 9003)");
	db("DELETE FROM order_returns WHERE id IN (9001, 9002, 9003)");

	return $out;
}

// Refunds the returns one after the other, in the order pg_return_refund()
// does it; answers what each line kept, what the switch says and what went back.
function refund_returns($order_id, array $returns)
{
	db("UPDATE orders SET status = 'complete' WHERE id = " . $order_id);
	$order = db_item("SELECT * FROM orders WHERE id = " . $order_id);
	$out = array();

	foreach ($returns as $at => $return) {
		$more = $return[1] ?? array();
		$id = $order_id * 100 + $at;
		$amount = $more['amount'] ?? 1;

		foreach ($more['noted'] ?? array() as $line => $units) {
			$GLOBALS['refunded'][$order_id][$order_id * 100 + $line]['screen'] = $units;

			if (!empty($more['noted_put'])) {
				pg_order_refund_stock_back($order, array($order_id * 100 + $line => $units));
			}
		}

		db("INSERT INTO order_returns (id, order_id, status, received_at, refunded_at, refund_amount) VALUES (" . $id . ", " . $order_id . ", 'refunded', " . (($more['received'] ?? true) ? time() : 0) . ", 0, " . $amount . ")");

		foreach ($return[0] as $line => $units) {
			db("INSERT INTO order_return_items (return_id, order_item_id, quantity, fit_quantity) VALUES (" . $id . ", " . ($order_id * 100 + $line) . ", " . $units . ", " . ((($line === 0) && isset($more['said'])) ? $more['said'] : 'NULL') . ")");
		}

		if (isset($more['open'])) {
			db("INSERT INTO order_returns (id, order_id, status, received_at, refunded_at, refund_amount) VALUES (" . ($id + 50) . ", " . $order_id . ", '" . (empty($more['arrived']) ? 'requested' : 'received') . "', " . (empty($more['arrived']) ? 0 : time()) . ", 0, 0)");
			db("INSERT INTO order_return_items (return_id, order_item_id, quantity) VALUES (" . ($id + 50) . ", " . ($order_id * 100) . ", " . $more['open'] . ")");
		}

		$count = pg_return_unsent_count(pg_return_load($id));
		$offer = pg_return_unsent_stock_offer(pg_return_load($id), $amount > 0);
		db("UPDATE order_returns SET refunded_at = " . time() . " WHERE id = " . $id);
		pg_return_unsent_keep($id, $count);
		$given = 0;

		if (!empty($more['undone'])) {
			db("UPDATE order_returns SET refunded_at = 0 WHERE id = " . $id);
			pg_return_unsent_clear($id);
		} elseif ($more['put'] ?? true) {
			$given = pg_return_unsent_stock_back($id, $order);
		}

		foreach ($more['ship'] ?? array() as $line => $units) {
			db("UPDATE order_items SET shipped_quantity = " . $units . ", show_shipped_quantity = 1 WHERE id = " . ($order_id * 100 + $line));
		}

		// Before PHP 8.1 PDO reads a number of SQLite as text; NULL stays NULL.
		$kept = array_map(function ($units) {
			return ($units === null) ? null : (int) $units;
		}, array_column(pg_return_load($id)['items'], 'unsent_quantity'));
		$out[] = array($kept, $offer, $given);
	}

	return $out;
}

$cases = json_decode((string) stream_get_contents(STDIN), true);
$result = array();

foreach ($cases as $name => $case) {
	$result[$name] = play($case);
}

echo '@@RESULT@@' . json_encode($result);
