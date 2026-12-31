<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks what a parcel carries (includes/fn/units_left.php) over an in-memory
 * SQLite copy of its tables, records it, and prints as JSON what the lines
 * and the audit trail hold. A process of its own, because the stand-ins take
 * names the test runner has.
 * Usage: php units_left_run.php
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

require __DIR__ . '/sqlite.php';

class S { public static $pdo; public static $changed = 0; public static $audit = array(); public static $cod = false; }

function db($sql) { S::$changed = S::$pdo->exec($sql); }
function db_items($sql) { return S::$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : array(); }
function db_value($sql)
{
	return ($sql === 'SELECT ROW_COUNT()') ? S::$changed : S::$pdo->query($sql)->fetchColumn();
}
// No line here had a unit refunded before it came (tests/preorder_address_left_test.php).
function pg_order_line_has_rest_sql() { return ''; }
function pg_schema_has($table, $column = null) { return !in_array($table, array('order_packs', 'order_refunds'), true); }
function pg_stock_taken_ready($table) { return true; }
function pg_order_item_active_sql($alias = 'order_items') { return ''; }
function pg_shipment_rows_ready() { return true; }
function pg_shipment_statuses() { return array('created', 'in_transit', 'out_for_delivery', 'delivered', 'returned'); }
function pg_credit_points_orders_counted($ids) { return array(); }
function pg_sms_message_settings() { return array('cod_code' => array('on' => S::$cod)); }
function pg_log_lang($text) { return vsprintf(preg_replace('/\{var:\d\}/', '%s', $text['string']), $text['vars']); }
function log_activity($text) {}
function pg_audit($action, $type, $id, $before, $after, $label) 
{
	S::$audit[] = array($before, $after, $label);
	S::$pdo->prepare("INSERT INTO audit_log (created_at, entity_type, entity_id, before_json, after_json) VALUES (?, 'order', ?, ?, ?)")
		->execute(array(time(), $id, json_encode($before), json_encode($after)));
}
function pg_audit_ready() { return true; }

function pg_stock_web_sql($table = 'products', $asker = 'visitor') { return $table . '.inventory_quantity'; }
function e($text) { return $text; }

require PG_FUNCTIONS_DIR . '/includes/fn/preorder.php';
require PG_FUNCTIONS_DIR . '/includes/fn/units_left.php';

// Order 1 to address 2: line 7 of 60 with $taken from the stock, line 8 of 3
// that is all here, line 9 a bundle of 5 with two of product 6 in each.
function fresh($taken = 36, $order = array())
{
	S::$pdo = pg_test_sqlite();
	S::$audit = array();
	$order += array('type' => 'online', 'status' => 'complete', 'payment_method' => 'Credit Card', 'tracked' => 1, 'part' => 6);

	foreach (array(
		'CREATE TABLE products (id INT, inventory INT, inventory_quantity INT DEFAULT 0, preorder INT DEFAULT 0, preorder_date TEXT, shippable INT DEFAULT 1)',
		'CREATE TABLE orders (id INT, order_number TEXT, status TEXT, type TEXT, order_date INT, payment_method TEXT, erp_on_account INT)',
		'CREATE TABLE ship_tos (id INT, order_id INT)',
		'CREATE TABLE order_items (id INT, order_id INT, ship_to_id INT, product_id INT, product_name TEXT, quantity INT, shipped_quantity INT DEFAULT 0, show_shipped_quantity INT DEFAULT 0, stock_taken INT, stock_returned INT, preorder_date TEXT)',
		'CREATE TABLE audit_log (id INTEGER PRIMARY KEY, created_at INT, entity_type TEXT, entity_id INT, before_json TEXT, after_json TEXT)',
		'CREATE TABLE order_item_components (id INT, order_item_id INT, product_id INT, quantity INT, stock_taken INT, stock_returned INT)',
		'CREATE TABLE shipping_tracking_numbers (id INT, order_id INT, ship_to_id INT, number TEXT, source TEXT, status TEXT, shipped_at INT, delivered_at INT, created_at INT)',
		'INSERT INTO products (id, inventory) VALUES (4, ' . (int) $order['tracked'] . '), (5, 1), (6, 1), (9, 1)',
		"INSERT INTO orders VALUES (1, '100', '" . $order['status'] . "', '" . $order['type'] . "', " . (time() - 86400) . ", '" . $order['payment_method'] . "', 0)",
		'INSERT INTO ship_tos VALUES (2, 1)',
		"INSERT INTO order_items (id, order_id, ship_to_id, product_id, product_name, quantity, stock_taken) VALUES
			(7, 1, 2, 4, 'Jar', 60, " . (($taken === null) ? 'NULL' : (int) $taken) . "), (8, 1, 2, 5, 'Lid', 3, 3), (9, 1, 2, 9, 'Set', 5, 0)",
		'INSERT INTO order_item_components (id, order_item_id, product_id, quantity, stock_taken) VALUES (1, 9, 6, 2, ' . (int) $order['part'] . ')',
		"INSERT INTO shipping_tracking_numbers VALUES (1, 1, 2, 'LBL', 'carrier', 'created', 0, 0, " . time() . ')',
	) as $sql) {
		S::$pdo->exec($sql);
	}
}

function lines()
{
	return array_column(S::$pdo->query("SELECT id, show_shipped_quantity || '/' || shipped_quantity AS typed FROM order_items ORDER BY id")->fetchAll(PDO::FETCH_ASSOC), 'typed', 'id');
}

function units() { return array_map(function ($line) { return array($line['sent'], $line['to_send']); }, pg_orders_units_to_send(array(1))[1]); }

function move() { S::$pdo->exec("UPDATE shipping_tracking_numbers SET status = 'in_transit'"); }

$out = array();

// Two parcels: $second writes the second one, after $taken units are on line 7.
function second($taken, $second, $typed = false)
{
	fresh();
	S::$pdo->exec("UPDATE shipping_tracking_numbers SET source = 'panel'");
	pg_units_left_new(1, 2, array(), pg_units_parcels_left(2));
	S::$pdo->exec('UPDATE audit_log SET created_at = created_at - 100');
	if ($typed) {
		S::$pdo->exec('UPDATE order_items SET shipped_quantity = 30 WHERE id = 7');
		pg_audit('update', 'order', 1, array('shipped_quantity.7 Jar' => '36'), array('shipped_quantity.7 Jar' => '30'), '100');
	}
	S::$pdo->exec('UPDATE order_items SET stock_taken = ' . (int) $taken . ' WHERE id = 7');
	$before = pg_units_parcels_left(2);
	S::$pdo->exec($second);
	$added = pg_units_left_new(1, 2, $before, pg_units_parcels_left(2));

	return array($added, lines()[7], pg_units_left_new(1, 2, $before, pg_units_parcels_left(2)), count(S::$audit));
}

$number = function ($source, $status, $bought) {
	return "INSERT INTO shipping_tracking_numbers VALUES (2, 1, 2, 'B', '" . $source . "', '" . $status . "', 0, 0, " . $bought . ')';
};
$out['second'] = array(
	'number'         => second(60, $number('panel', 'created', time())),
	'not in yet'     => second(36, $number('panel', 'created', time())),
	'a part'         => second(46, $number('panel', 'created', time())),
	'in its place'   => second(60, "DELETE FROM shipping_tracking_numbers; " . $number('panel', 'created', time())),
	'typed'          => second(60, $number('panel', 'created', time()), true),
	'label'          => second(60, $number('carrier', 'in_transit', time())),
	'label bought before' => second(60, $number('carrier', 'in_transit', time() - 1000)),
	'label not moved' => second(60, $number('carrier', 'created', time())),
);

// What the doors that call an order shipped count of the same lines, and what
// the next of them sends once the rest came in.
require_once PG_FUNCTIONS_DIR . '/includes/fn/shipping_import.php';

function marked()
{
	$items = pg_shipping_mark_lines(S::$pdo->query('SELECT id, quantity, shipped_quantity, show_shipped_quantity FROM order_items ORDER BY id')->fetchAll(PDO::FETCH_ASSOC), 2, null);

	return array(pg_shipping_bulk_mark_left($items), pg_shipping_mark_items($items, null));
}

fresh();
$out['doors'] = array(marked());
$write = function ($sent) { return pg_units_left_write(1, array_column(array_filter($sent[1], function ($line) { return isset($line['waits']); }), 'shipped_quantity', 'id'), true); };
$out['doors written'] = array($write($out['doors'][0]), $write($out['doors'][0]), count(S::$audit));
S::$pdo->exec('UPDATE order_items SET shipped_quantity = 3, show_shipped_quantity = 1 WHERE id = 8');
$out['doors'][] = marked();
S::$pdo->exec('UPDATE order_items SET stock_taken = 46 WHERE id = 7');
$out['doors'][] = marked();
$out['doors raised'] = array($write($out['doors'][2]), S::$audit[1][0]['shipped_quantity.7 Jar'], S::$audit[1][1]['shipped_quantity.7 Jar']);
S::$pdo->exec('UPDATE order_items SET stock_taken = 60 WHERE id = 7');
S::$pdo->exec('UPDATE order_item_components SET stock_taken = 10');
$out['doors'][] = marked();

fresh();
$out['label'] = pg_units_parcel_short(2);
$out['not left'] = (bool) pg_units_parcels_left(2);
$out['arrival of a label'] = (bool) pg_units_parcels_left(2, true);
move();
$out['left'] = (bool) pg_units_parcels_left(2);
$out['before the record'] = units();
$out['written'] = pg_units_left_record(1, 2);
$out['lines'] = lines();
$out['after the record'] = units();
$out['audit'] = S::$audit;
// The rest came in: the next label holds it, the record does not move.
S::$pdo->exec('UPDATE order_items SET stock_taken = 60 WHERE id = 7');
$out['next label'] = pg_units_parcel_short(2);
$out['again'] = array(pg_units_left_record(1, 2), lines()[7], count(S::$audit));

fresh();
S::$pdo->exec('UPDATE order_items SET shipped_quantity = 60, show_shipped_quantity = 1 WHERE id = 7');
move();
pg_units_left_record(1, 2);
$out['typed'] = lines()[7];

// Four lines on one address: 36 of 60 in the shop, a pre-order of 10 with
// nothing in, a back order of 4 with nothing in, and all of 3. $day: the
// pre-order's day.
function mixed($day)
{
	fresh(36, array('part' => 10));
	S::$pdo->exec("INSERT INTO products (id, inventory, preorder, preorder_date) VALUES (20, 1, 1, '" . $day . "'), (21, 1, 0, NULL)");
	S::$pdo->exec("INSERT INTO order_items (id, order_id, ship_to_id, product_id, product_name, quantity, stock_taken, preorder_date) VALUES
		(10, 1, 2, 20, 'Book', 10, 0, '" . $day . "'), (11, 1, 2, 21, 'Lamp', 4, 0, NULL)");
}

mixed(date('Y-m-d', time() + 30 * 86400));
$out['mixed label'] = pg_units_parcel_short(2);
move();
$out['mixed written'] = pg_units_left_record(1, 2);
$out['mixed lines'] = lines();
$out['mixed units'] = units();
S::$pdo->exec('UPDATE order_items SET stock_taken = 60 WHERE id = 7');
S::$pdo->exec("UPDATE products SET preorder_date = '2020-01-01' WHERE id = 20");
$out['mixed next label'] = pg_units_parcel_short(2);

// What a mark makes of the pre-order alone, of the back order alone, and of
// the pre-order once its day has come.
foreach (array('pre-order' => array(10, 30), 'back order' => array(11, 30), 'after the day' => array(10, -1)) as $name => $case) {
	mixed(date('Y-m-d', time() + $case[1] * 86400));
	S::$pdo->exec('DELETE FROM order_items WHERE id <> ' . $case[0]);
	$out['alone'][$name] = marked();
}

// The day has come and nothing came in: a back order like any other.
mixed(date('Y-m-d', time() - 86400));
move();
$out['mixed after the day'] = pg_units_left_record(1, 2);

foreach (array(
	'marketplace' => array(36, array('type' => 'marketplace')),
	'counter'     => array(36, array('type' => 'local')),
	'cancelled'   => array(36, array('status' => 'cancelled')),
	'at the door' => array(36, array('payment_method' => 'Offline Payment')),
	'untracked'   => array(36, array('tracked' => 0, 'part' => 10)),
	'no record'   => array(null, array('part' => 10)),
	'all here'    => array(60, array('part' => 10)),
) as $name => $case) {
	fresh($case[0], $case[1]);
	S::$cod = ($name === 'at the door');
	move();
	$out['none'][$name] = array(pg_units_parcel_short(2), pg_units_left_record(1, 2));
}

echo json_encode($out);
