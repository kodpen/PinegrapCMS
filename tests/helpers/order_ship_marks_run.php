<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Draws orders at random over an in-memory SQLite copy of the tables and asks
 * every address for its mark and its delivery twice: from what was read once
 * for the order, and read for that address alone. Prints as JSON the orders
 * whose answers differ, how often each state came up and the statements of
 * both ways. A process of its own, because the stand-ins take names the test
 * runner has.
 * Usage: php order_ship_marks_run.php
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

class S { public static $pdo; public static $asked = 0; public static $refunded = array(); }

function db_items($sql) { S::$asked++; return S::$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : array(); }
function db_value($sql) { $row = db_item($sql); return $row ? reset($row) : null; }
function db_values($sql) { return array_map(function ($row) { return reset($row); }, db_items($sql)); }
function e($text) { return $text; }
function lang($text) { return is_array($text) ? vsprintf(preg_replace('/\{var:\d\}/', '%s', $text['string']), $text['vars']) : $text; }
// No line here had a unit refunded before it came (tests/preorder_address_left_test.php).
function pg_order_line_has_rest_sql() { return ''; }
function pg_schema_has($table, $column = null) { return true; }
function pg_stock_taken_ready($table) { return true; }
function pg_order_item_active_sql($alias = 'order_items') { return ' AND ' . $alias . '.saved_for_later = 0'; }
function pg_shipment_rows_ready() { return true; }
function pg_shipment_statuses() { return array('created', 'in_transit', 'out_for_delivery', 'delivered', 'returned'); }
function pg_credit_points_orders_counted($ids) { return array_intersect_key(S::$refunded, array_flip($ids)); }
function pg_sms_message_settings() { return array('cod_code' => array('on' => false)); }
function pg_log_lang($text) { return lang($text); }
function pg_order_gift_card_came_sql($id, $refunds) { return '0'; }
function pg_order_gift_card_owed_sql($id, $refunds) { return '0'; }
function pg_stock_web_sql($table = 'products', $asker = 'visitor') { return $table . '.inventory_quantity'; }
function pg_catalog_bin_ready() { return false; }
function pg_product_several_rows($ids) { return array(); }
// The notes draw() writes, read as fn/store_credit_points.php reads them.
function pg_credit_points_screen_noted($notes)
{
	parse_str(str_replace(array('lines:', ','), array('', '&'), implode(',', $notes)), $lines);

	return array_map('intval', $lines);
}

function pg_audit_ready() { return false; }
// No return was made on any of these orders.
function pg_returns_ready() { return false; }
function pg_order_refunded_in_full($order) { return false; }

// fn/shipping.php's own, whose file takes names the test runner has not.
function pg_shipment_parcels_returned($parcels)
{
	return $parcels && !array_diff(array_column($parcels, 'status'), array('returned'));
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/order_line_title.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/pick_pack.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/preorder.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/units_left.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/pack_units.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/delivery_told.php';

S::$pdo = pg_test_sqlite(array('UNIX_TIMESTAMP' => 'strtotime'));

foreach (array(
	"CREATE TABLE products (id INT, inventory INT, inventory_quantity INT DEFAULT 0, preorder INT DEFAULT 0, preorder_date TEXT, name TEXT DEFAULT '', short_description TEXT DEFAULT '', image_name TEXT DEFAULT '', shippable INT DEFAULT 1)",
	"CREATE TABLE products_groups_xref (product INT, product_group INT, sort_order INT)",
	"CREATE TABLE product_groups (id INT, display_type TEXT)",
	"CREATE TABLE orders (id INT, order_number TEXT DEFAULT '100', status TEXT, type TEXT DEFAULT '', order_date INT, total INT DEFAULT 1000, payment_method TEXT DEFAULT 'Credit Card', transaction_id TEXT DEFAULT '', refund_status TEXT DEFAULT '', refunded_amount INT DEFAULT 0, paid_at INT DEFAULT 1, erp_on_account INT DEFAULT 0)",
	"CREATE TABLE ship_tos (id INT, order_id INT, ship_date TEXT DEFAULT '0000-00-00', delivery_date TEXT DEFAULT '0000-00-00', delivered_told_at INT DEFAULT 0, ship_to_name TEXT DEFAULT '')",
	"CREATE TABLE order_items (id INT, order_id INT, ship_to_id INT, product_id INT, product_name TEXT DEFAULT '', product_title TEXT DEFAULT '', quantity INT, shipped_quantity INT, show_shipped_quantity INT, stock_taken INT, stock_returned INT, preorder_date TEXT, saved_for_later INT)",
	"CREATE TABLE order_item_components (id INT, order_item_id INT, product_id INT, quantity INT, stock_taken INT, stock_returned INT, product_title TEXT DEFAULT '')",
	"CREATE TABLE shipping_tracking_numbers (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, number TEXT, carrier TEXT DEFAULT '', tracking_url TEXT DEFAULT '', source TEXT, status TEXT, status_at INT DEFAULT 0, shipped_at INT, delivered_at INT, created_at INT, format_warning INT DEFAULT 0)",
	"CREATE TABLE order_refunds (id INTEGER PRIMARY KEY, order_id INT, refund_type TEXT, amount_cents INT, notes TEXT, created_at TEXT)",
	"CREATE TABLE order_packs (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, parcel_no INT DEFAULT 1, location_id INT DEFAULT 0, status INT, short_at INT, scanned INT, scan_lines TEXT, missing TEXT, wave_id INT DEFAULT 0, packer_id INT DEFAULT 0, started_at INT DEFAULT 0, packed_at INT DEFAULT 0, units INT DEFAULT 0, refused INT DEFAULT 0)",
	"INSERT INTO products (id, inventory, name) VALUES (4, 1, 'Jar'), (5, 0, 'Lid'), (6, 1, 'Cup'), (9, 1, 'Set')",
	"INSERT INTO products (id, inventory, name, preorder, preorder_date) VALUES (10, 1, 'Book', 1, '" . date('Y-m-d', time() + 30 * 86400) . "')",
) as $sql) {
	S::$pdo->exec($sql);
}

// An order of four addresses and one line that goes to none, a line in three
// refunded or returned; a bundle holds two of product 6.
function draw($order_id)
{
	$pick = function ($list) { return $list[mt_rand(0, count($list) - 1)]; };
	$now = time();
	$refunded = array();
	$box = array();
	// This address waits for a product that is not out yet; 24 and above: of none.
	$empty = mt_rand(20, 26);

	foreach (array('orders', 'ship_tos', 'order_items', 'order_item_components', 'shipping_tracking_numbers', 'order_refunds', 'order_packs') as $table) {
		S::$pdo->exec('DELETE FROM ' . $table);
	}

	S::$pdo->exec("INSERT INTO orders (id, status, order_date) VALUES (" . $order_id . ", '" . $pick(array('complete', 'complete', 'complete', 'exported', 'cancelled')) . "', " . ($now - 86400) . ")");

	for ($line = 1; $line <= 13; $line++) {
		$address = ($line === 13) ? 0 : 20 + $line % 4;
		$product = ($address === $empty) ? 10 : $pick(array(4, 4, 5, 9));
		$quantity = mt_rand(1, 5);
		$sent = ($address === $empty) ? 0 : $pick(array(0, 0, 0, $quantity, mt_rand(0, $quantity)));
		$taken = ($address === $empty) ? 0 : $pick(array($quantity, $quantity, 0, mt_rand(0, $quantity), 'NULL'));
		S::$pdo->exec("INSERT INTO order_items (id, order_id, ship_to_id, product_id, quantity, shipped_quantity, show_shipped_quantity, stock_taken, saved_for_later, preorder_date) VALUES ("
			. implode(', ', array($line, $order_id, $address, $product, $quantity, $sent, ($sent > 0) ? 1 : 0, $taken, $pick(array(0, 0, 0, 0, 0, 0, 0, 1)), ($product === 10) ? "'" . date('Y-m-d', time() + 30 * 86400) . "'" : 'NULL')) . ')');

		$in_box = array('product_id' => ($product === 9) ? 6 : $product, 'scanned' => (($product === 9) ? 2 : 1) * $quantity);
		$box[$address][] = $in_box + array('quantity' => $in_box['scanned']);

		if ($product === 9) {
			S::$pdo->exec('INSERT INTO order_item_components (id, order_item_id, product_id, quantity, stock_taken) VALUES (' . $line . ', ' . $line . ', 6, 2, ' . $pick(array(2 * $quantity, 0, mt_rand(0, 2 * $quantity))) . ')');
		}

		if (mt_rand(1, 3) === 1) {
			$units = mt_rand(1, $quantity);
			$refunded[] = $line . '=' . $units;
			S::$refunded[$order_id][$line] = array($pick(array('screen', 'screen', 'paid', 'recorded')) => $units);
		}
	}

	if ($refunded) {
		S::$pdo->exec("INSERT INTO order_refunds (order_id, refund_type, amount_cents, notes, created_at) VALUES (" . $order_id . ", 'refund', 100, 'lines:" . implode(',', $refunded) . "', '" . date('Y-m-d H:i:s', $now - 60) . "')");
	}

	foreach (array(20, 21, 22, 23) as $address) {
		S::$pdo->exec('INSERT INTO ship_tos (id, order_id) VALUES (' . $address . ', ' . $order_id . ')');

		for ($parcel = $pick(array(0, 0, 0, 1, 2)); $parcel > 0; $parcel--) {
			$status = $pick(array('created', 'in_transit', 'delivered', 'delivered', 'returned'));
			S::$pdo->exec("INSERT INTO shipping_tracking_numbers (order_id, ship_to_id, number, source, status, shipped_at, delivered_at, created_at) VALUES (" . $order_id . ', ' . $address . ", '" . $pick(array('', 'N' . $parcel, 'N' . $parcel)) . "', '" . $pick(array('panel', 'carrier')) . "', '" . $status . "', "
				. (($status === 'created') ? 0 : $now - 2000) . ', ' . (($status === 'delivered') ? $now - 1000 : 0) . ', ' . ($now - 3000) . ')');
		}

		if (mt_rand(1, 3) === 1) {
// Everything is in the box; a short one was closed without a unit.
			$short = (mt_rand(0, 1) === 1);
			S::$pdo->exec('INSERT INTO order_packs (order_id, ship_to_id, status, short_at, scanned, scan_lines, missing) VALUES (' . $order_id . ', ' . $address . ', ' . ($short ? 2 : 1) . ', ' . ($short ? $now - 500 : 0) . ", 3, '" . json_encode($box[$address]) . "', " . ($short ? "'" . json_encode(array($box[$address][0]['product_id'] => 1)) . "'" : 'NULL') . ')');
		}
	}
}

$out = array('differ' => array(), 'seen' => array('offered' => 0, 'not in' => 0, 'waits' => 0, 'asked' => 0, 'packed' => 0), 'statements' => array('once' => 0, 'each' => 0));
mt_srand(11);

for ($order_id = 1; $order_id <= 150; $order_id++) {
	draw($order_id);
	$answers = array();

	foreach (array('once', 'each') as $way) {
		S::$asked = 0;
		$units = ($way === 'once') ? (pg_orders_units_to_send(array($order_id))[$order_id] ?? array()) : null;
		$marks = ($way === 'once') ? pg_order_ship_marks_read($order_id, 0, $units) : null;
		$delivery = ($way === 'once') ? pg_delivery_told_order_read($order_id, $units) : null;

		// 99 is an address of no order.
		foreach (array(20, 21, 22, 23, 99) as $address) {
			$answers[$way][$address] = array(pg_order_ship_mark_read($order_id, $address, $marks), pg_delivery_told_state($order_id, $address, $delivery));
		}

		$out['statements'][$way] += S::$asked;
	}

	if ($answers['once'] !== $answers['each']) {
		$out['differ'][] = $order_id;
	}

	foreach ($answers['each'] as $address => $answer) {
		$out['other'][$address === 99 ? 'none' : 'own'][] = $answer[0] === null;
		$out['seen']['offered'] += (int) !empty($answer[0]['offered']);
		$out['seen']['not in'] += (int) !empty($answer[0]['not_in']);
		$out['seen']['waits'] += (int) (($answer[0]['waits'] ?? 0) > 0);
		$out['seen']['asked'] += (int) (($answer[0]['ask'] ?? '') !== '');
		$out['seen']['packed'] += (int) !empty($answer[0]['recipient']['pack']);
		$out['told'][$answer[1]['waits']] = ($out['told'][$answer[1]['waits']] ?? 0) + 1;
	}
}

$out['other'] = array_map(function ($list) { return array_values(array_unique($list)); }, $out['other']);
$out['no order'] = pg_order_ship_mark_read(9999, 20);

echo json_encode($out);
