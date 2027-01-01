<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Reads the To ship list, its figures and the main menu's count over the same
 * orders, each with the SQL the panel sends, in an in-memory SQLite copy of
 * the tables, and prints the order ids or the number of each as JSON. A
 * process of its own, because the SQL asks the schema what it holds and the
 * test runner has none.
 * Usage: php order_list_to_ship_agrees_run.php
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
define('DATE_FORMAT', 'month_day');
define('MEMBER_ID_LABEL', 'Member ID');
define('AFFILIATE_PROGRAM', false);
define('ECOMMERCE_MULTICURRENCY', false);
define('ECOMMERCE_SHIPPING', true);
define('BASE_CURRENCY_CODE', 'USD');
define('BASE_CURRENCY_SYMBOL', '$');

require __DIR__ . '/sqlite.php';
require_once(__DIR__ . '/contact_since_none.php');

// An up-to-date database but for what these orders have none of. Refunds by
// lines are among it: read inside the pre-orders' condition they are deeper
// than SQLite's parser goes, so preorder_address_left_test.php reads them alone.
function pg_schema_has($table, $column = null)
{
	return !in_array($table, array('order_item_proofs', 'order_gift_cards', 'contact_tax_exemptions'), true)
		&& !in_array($column, array('notes', 'gift_card_short', 'refund_status', 'erp_on_account', 'charged_currency', 'saved_for_later', 'card_data_kept', 'unsent_quantity'), true);
}

function e($text) { return str_replace("'", "''", (string) $text); }
function escape($text) { return e($text); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function lang($text) { return is_array($text) ? 'en' : $text; }

function agrees_rows($sql) { return S::$db->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function pg_short_month_names() { return array_fill(1, 12, 'm'); }
function pg_date_pattern() { return 'd.m.Y'; }
function db_items($sql) { return array(); }
function db_item($sql) { return array(); }
function db_value($sql) { return ''; }

class S { public static $db; }

foreach (array('cash_on_delivery', 'customer_values', 'ecommerce', 'list_paging', 'list_tab', 'name_search', 'order_currency', 'order_list', 'order_refund_state',
	'order_view', 'output', 'preorder', 'returns', 'shipping', 'site_time_sql', 'stock_locations', 'stock_web', 'transfer_payment_known', 'order_list_figures') as $module) {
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
	'CREATE TABLE products (id INT, inventory INT, inventory_quantity INT DEFAULT 0, preorder INT DEFAULT 0, preorder_date TEXT, shippable INT DEFAULT 1)',
	'CREATE TABLE orders (id INTEGER PRIMARY KEY, status TEXT, type TEXT, order_date INT, payment_method TEXT, transaction_id TEXT, paid_at INT, total INT, refunded_amount INT DEFAULT 0, user_id INT DEFAULT 0, contact_id INT DEFAULT 0)',
	'CREATE TABLE ship_tos (id INT, order_id INT, ship_date TEXT, delivery_date TEXT)',
	'CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, product_id INT, quantity INT, shipped_quantity INT DEFAULT 0, show_shipped_quantity INT DEFAULT 0, stock_taken INT, stock_returned INT, preorder_date TEXT, proof_required INT DEFAULT 0)',
	'CREATE TABLE order_item_components (id INTEGER PRIMARY KEY, order_item_id INT, product_id INT, quantity INT, stock_taken INT, stock_returned INT)',
	'CREATE TABLE order_refunds (id INTEGER PRIMARY KEY, order_id INT, refund_type TEXT, notes TEXT)',
	'CREATE TABLE order_returns (id INTEGER PRIMARY KEY, order_id INT, refunded_at INT)',
	'CREATE TABLE order_return_items (return_id INT, order_item_id INT, quantity INT)',
	'CREATE TABLE shipping_tracking_numbers (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, number TEXT, source TEXT, status TEXT, shipped_at INT DEFAULT 0, delivered_at INT DEFAULT 0, status_at INT DEFAULT 0, created_at INT DEFAULT 0)',
	// 1 tracks its stock, 2 is a pre-order that is not out, 3 one that is.
	"INSERT INTO products (id, inventory, inventory_quantity, preorder, preorder_date) VALUES (1, 1, 0, 0, NULL), (2, 1, 0, 1, '2999-01-01'), (3, 1, 0, 1, '2020-01-01')",
) as $sql) {
	S::$db->exec($sql);
}

// Each order's addresses: the lines as product, quantity, shipped quantity
// (null for none typed) and units taken from the stock, and the state of the
// parcel, '' for none.
$plain = array(array(array(1, 3, null, 3)), '');
$sent = array(array(array(1, 3, null, 3)), 'in_transit');
$left_here = array(array(array(1, 60, 36, 60)), 'in_transit');
$left_awaited = array(array(array(1, 60, 36, 36)), 'delivered');
$not_out = array(array(array(2, 5, null, 0)), '');
$orders = array(
	'nothing sent' => array($plain),
	'sent' => array($sent),
	'units left, in the shop' => array($left_here),
	'units left, not in the shop' => array($left_awaited),
	'one address sent of two' => array($sent, $plain),
	'one address sent, one with units not in the shop' => array($sent, $left_awaited),
	'one address sent, one with units in the shop' => array($sent, $left_here),
	'a pre-order not out' => array($not_out),
	'a pre-order not out beside a sent line' => array(array(array(array(1, 3, null, 3), array(2, 5, 0, 0)), 'in_transit')),
	'a pre-order not out, the other address unsent' => array($not_out, $plain),
	'a pre-order that is out' => array(array(array(array(3, 5, null, 0)), '')),
	'not paid' => array($plain),
	'cancelled' => array($plain),
	'a cart' => array($plain),
	'counter sale without an address' => array(),
);
$names = array_keys($orders);

foreach ($names as $place => $name) {
	$id = $place + 1;
	$status = array('cancelled' => 'cancelled', 'a cart' => 'incomplete');
	S::$db->prepare('INSERT INTO orders (id, status, type, order_date, payment_method, transaction_id, paid_at, total) VALUES (?, ?, ?, ?, ?, ?, ?, 1000)')
		->execute(array($id, $status[$name] ?? 'complete', $orders[$name] ? 'online' : 'local', 1700000000 + $id, ($name === 'not paid') ? 'Offline Payment' : 'Credit/Debit Card', 'T', ($name === 'not paid') ? 0 : 1));

	foreach ($orders[$name] as $index => $address) {
		$ship_to_id = $id * 10 + $index;
		S::$db->exec('INSERT INTO ship_tos (id, order_id) VALUES (' . $ship_to_id . ', ' . $id . ')');

		foreach ($address[0] as $line) {
			S::$db->prepare('INSERT INTO order_items (order_id, ship_to_id, product_id, quantity, shipped_quantity, show_shipped_quantity, stock_taken, preorder_date) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
				->execute(array($id, $ship_to_id, $line[0], $line[1], (int) $line[2], ($line[2] === null) ? 0 : 1, $line[3], ($line[0] > 1) ? '2999-01-01' : null));
		}

		if ($address[1] !== '') {
			S::$db->prepare("INSERT INTO shipping_tracking_numbers (order_id, ship_to_id, number, source, status) VALUES (?, ?, 'N', 'panel', ?)")->execute(array($id, $ship_to_id, $address[1]));
		}
	}

	S::$db->exec('INSERT INTO order_items (order_id, ship_to_id, product_id, quantity) VALUES (' . $id . ', 0, 1, 1)');
}

$user = array('role' => '3', 'manage_ecommerce' => '1');
$state = array('status' => 'any', 'type' => 'any', 'quick' => 'to_ship', 'start_year' => '2020', 'start_month' => '1', 'start_day' => '1', 'stop_year' => '2030', 'stop_month' => '1', 'stop_day' => '1');
$source = pg_order_list_paged_source($user, $state);
$filter = pg_order_page_list_filter($state, $user);
$ids = function ($where) use ($names) {
	return array_map(function ($row) use ($names) {
		return $names[$row['id'] - 1];
	}, agrees_rows('SELECT orders.id AS id FROM orders WHERE ' . $where . ' ORDER BY orders.id'));
};
$figures = function ($from_lines, $counts, $quick = 'to_ship') use ($filter, $state, $user) {
	$asked = ($quick === 'to_ship') ? $filter : pg_order_page_list_filter(array('quick' => $quick) + $state, $user);
	$cells = agrees_rows(pg_order_list_figures_sql(array('from_lines' => $from_lines) + $asked, $quick, "''", false, null, $counts));

	return pg_order_list_figures($cells, $quick);
};
$next = $source['next_where']($source['where']);

echo json_encode(array(
	'rows' => $ids($source['where']),
	'next' => $ids($next),
	'next_differs' => ($next !== $source['where']),
	'menu' => (int) agrees_rows(pg_order_to_ship_menu_sql($filter['today'], $filter['paid_known'], $filter['status_ready']))[0]['n'],
	'whole' => $figures(false, true)['n'],
	'by_order' => $figures(false, false)['n'],
	'from_lines' => $figures(true, false)['n'],
	'count' => $figures(false, true, '')['quick']['n_to_ship'],
	'refused' => pg_order_list_paged_source(array('role' => '3', 'manage_ecommerce' => ''), $state),
));
