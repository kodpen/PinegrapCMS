<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Refunds units of counter sales from the till with the real modules
 * (includes/fn/order_refund.php and what it asks), over an SQLite database
 * held in memory, with the ERP on, or off when 'off' is given: what is recorded, what is left to hand
 * over, what goes back on sale and who gets the goods that come in later.
 * Prints the stories as JSON after @@RESULT@@.
 *
 * Not a test file: tests/order_refund_till_test.php runs it as a process of
 * its own.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace PgTill;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');
date_default_timezone_set('UTC');

define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_ERP_ENTRY', true);
define('ERP_ENABLED', ($argv[1] ?? '') !== 'off');
define('ECOMMERCE_SHIPPING', true);
define('EMAIL_ADDRESS', 'shop@example.test');
define('ECOMMERCE_REWARD_PROGRAM', false);
define('ECOMMERCE_PRIVATE_FOLDER_ID', 0);
define('MEMBERSHIP_CONTACT_GROUP_ID', 0);
define('BASE_CURRENCY_CODE', 'USD');
define('BASE_CURRENCY_SYMBOL', '$');
define('DB_CONNECTED', true);
define('PG_PICK_WAITING_DAYS', 90);

require __DIR__ . '/sqlite.php';

class S { public static $db; public static $cards = 0; public static $changed = 0; public static $log = array(); public static $mails = array(); public static $asked = 0; public static $cancels = 0; }
class db { public static $con = null; }

function pg_schema_has($table, $column = null)
{
	return !in_array($table, array('marketplace_order_map', 'erp_invoice_items', 'order_item_proofs', 'order_gift_cards', 'order_packs', 'subscriptions', 'product_stock', 'stock_locations', 'order_refund_attempts', 'order_return_items', 'order_returns', 'gift_cards'), true)
		&& !in_array($column, array('saved_for_later', 'stock_location_id', 'product_title', 'exchange_order_id', 'return_paid', 'follows_kind', 'title'), true);
}

function waf_table_has_column($table, $column) { return pg_schema_has($table, $column); }
function e($text) { return str_replace("'", "''", (string) $text); }
function escape($text) { return e($text); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function lang($text)
{
	if (!is_array($text)) {
		return (string) $text;
	}

	foreach (array_values((array) ($text['vars'] ?? array())) as $at => $value) {
		$text['string'] = str_replace('{var:' . ($at + 1) . '}', (string) $value, $text['string']);
	}

	return $text['string'];
}
function pg_log_lang($text) { return lang($text); }
function log_activity($text, $user = '') { S::$log[] = $text; }

function db_q($sql, array $params = array())
{
	if (preg_match('/^\s*SELECT (GET|RELEASE)_LOCK/', $sql)) {
		$sql = 'SELECT 1';
	}

	$sql = str_replace(array('START TRANSACTION', 'NOW()', 'AS SIGNED', ' FOR UPDATE'), array('BEGIN', "'2026-06-10 12:00:00'", 'AS INTEGER', ''), $sql);
	$statement = S::$db->prepare($sql);
	$statement->execute($params);
	S::$changed = $statement->rowCount();

	return $statement;
}
function db($sql) { db_q($sql); return true; }
function db_items($sql) { return db_q($sql)->fetchAll(\PDO::FETCH_ASSOC); }
function db_item($sql) { $rows = db_items($sql); return $rows ? $rows[0] : null; }
function db_value($sql) { $row = db_item($sql); return $row ? (string) reset($row) : ''; }
function db_values($sql) { return array_map('current', db_items($sql)); }

// What these stories do not ask about.
function pg_payment_call($driver, $call, $with) { S::$asked++; return array('success' => true, 'unclear' => false, 'error' => '', 'refund_reference' => 're_' . $with[1], 'log' => array()); }
function pg_payment_refund_driver($order) { return ERP_ENABLED ? '' : (string) ($order['payment_driver'] ?? ''); }
function pg_payment_refund_lock_name($order_id) { return 'refund'; }
function pg_payment_refund_locks_take($names, $wait) { return true; }
function pg_payment_refund_locks_release($names) {}
function pg_order_rights_lock($order_id) { return function () {}; }
function pg_order_refund_moved_error($was, $order) { return ''; }
function pg_order_refunded_add_expr($cents) { return 'refunded_amount + ' . (int) $cents; }
function pg_order_touch_sql() { return 'id = id'; }
function pg_payment_provider_known($order) { return (string) ($order['payment_driver'] ?? ''); }
function pg_payment_provider_refund_refusal($order) { return 'no service'; }
function pg_event_tickets_return_refunded($order_id, $units, $return = null) { return 0; }
function pg_referral_order_refunded($order_id) {}
function pg_review_order_refunded($order_id) {}
function pg_delivery_told_order($order_id) {}
function pg_order_refund_announce($order_id, $amount, $units = array(), $return_id = 0) {}
function pg_order_auto_receipt_back($order_id) {}
// Money of the sale that pays another invoice: tests/refund_money_elsewhere_test.php.
function pg_refund_elsewhere($order_id, $cents) { return array('amount' => 0, 'currency' => '', 'invoices' => array()); }
function pg_refund_elsewhere_asks($found, $confirmed) { return false; }
function pg_refund_elsewhere_log($number, $found, $user) {}
function pg_order_log_number($order) { return (string) $order['order_number']; }
function pg_order_money($order, $cents) { return number_format($cents / 100, 2); }
function pg_order_amount_currency($order, $base) { return $base; }
function pg_order_currency_code($code) { return strtoupper((string) $code); }
function pg_order_money_step($order_id) { return 1; }
function pg_order_gift_card_owed($order_id) { return S::$cards; }
function erp_shipping_taxed() { return false; }
function pg_format_number($number, $decimals) { return number_format($number, $decimals); }
function pg_money_decimals($number, $currency) { return 2; }
function pg_config_text($name) { return ''; }
function pg_audit_record($action, $table, $id, $before) {}
function pg_order_cancel_lock($order_id) { return true; }
function pg_order_cancel_unlock($order_id) {}
function pg_order_mail_address($order_id) { return 'buyer@example.test'; }
function pg_order_refund_mail_send($order, $cents, $lines = array(), $message = '') { S::$mails[] = array($cents, array_column($lines, 'quantity', 'name')); return array('mailed' => true, 'error' => ''); }
// What the order's ERP card paid back: tests/order_refund_paid_back_test.php.
function pg_order_refund_left($order, $left) { return array('left' => max(0, (int) $left), 'paid_back' => 0); }
function pg_order_refund_paid_back_text($order, $open, $most = true) { return ''; }
// The rights have stories of their own (order_refund_rights_run.php).
function pg_order_refund_rights_back($order_id, $units, $return = null) {}
function pg_order_cancellation_mails_customer($order) { return true; }
function process_order_cancellation($order_id) { db("UPDATE orders SET status = 'cancelled' WHERE id = " . (int) $order_id); S::$cancels++; return array('status' => 'success'); }

function mysqli_affected_rows($con) { return S::$changed; }
function mysqli_insert_id($con) { return (int) S::$db->lastInsertId(); }
function pg_product_stock_changed($product_id) {}
function create_notification($row) {}
function pg_product_pair_name($name, $short) { return $name; }
function pg_staff_lang(callable $build) { return $build(); }

// function_exists() asks for the global name.
eval('function pg_schema_has($table, $column = null) { return \\PgTill\\pg_schema_has($table, $column); }');

// The modules are read into this namespace, where the stand-ins above take the
// place of the database helpers; a module may name a function of its own here
// first, and that one stays.
foreach (array('fn/order_currency', 'fn/order_discount_donation', 'fn/bundles', 'fn/product_bins', 'fn/preorder', 'fn/returns', 'fn/returns_kept', 'fn/returns_stock', 'fn/shipping', 'fn/stock_locations', 'fn/stock_sales', 'fn/stock_web', 'fn/order_list',
	'fn/units_to_send', 'fn/store_credit_points', 'fn/order_line_title', 'fn/order_follow_counts', 'fn/return_tickets', 'fn/pack_line_state', 'fn/order_proofs', 'fn/counter_handover', 'fn/stock_waiting', 'fn/stock_put_back_note',
	'fn/order_return_paid', 'fn/order_part_payment', 'fn/cash_rounding', 'fn/order_membership_back', 'fn/order_refund_rights', 'fn/order_refund_attempts', 'fn/order_refund_mail', 'fn/order_refund_stock', 'fn/order_refund_till', 'fn/order_refund_lines', 'fn/order_refund',
	'erp/money', 'erp/returns', 'erp/document', 'erp/order_line_event', 'erp/order_bridge', 'erp/order_refund', 'erp/refund_cover') as $module) {
	$path = PG_FUNCTIONS_DIR . '/includes/' . $module . '.php';
	$source = is_file($path) ? str_replace("\r\n", "\n", (string) file_get_contents($path)) : '<?php';
	// What a function would load when it runs stands here already.
	$source = preg_replace('/\brequire_once\b/', '', preg_replace('/^<\?php/', '', $source));

	// A stand-in above wins over the module's own function.
	$source = preg_replace_callback('/^function (&?)(\w+)\(/m', function ($found) {
		return function_exists('PgTill\\' . $found[2]) ? 'function ' . $found[1] . 'left_out_' . $found[2] . '(' : $found[0];
	}, $source);
	eval('namespace PgTill; ' . $source);
}

// Single functions of modules that read the whole shop.
foreach (array(
	'fn/subscriptions' => array('pg_subscriptions_ready'),
	'fn/shop_switch' => array('pg_pick_waves_ready'),
	'fn/pick_waves' => array('pg_pick_location_of'),
	'local_sale' => array('local_sale_erp_on', 'local_sale_can_erp', 'local_sale_can_cash'),
	'fn/cash_on_delivery' => array('pg_order_erp_received_ready'),
	'erp/invoice_orders' => array('erp_invoice_line_orders_ready', 'erp_sales_invoices_of_order', 'erp_invoice_line_order_sql'),
	'fn/ecommerce' => array('pg_order_item_active_sql', 'pg_order_line_charged_today'),
	'fn/tax_inside' => array('pg_line_amount_without_tax', 'pg_tax_inside_by_rate'),
	'erp/on_behalf' => array('erp_on_behalf_marked'),
	'fn/store_credit' => array('pg_credit_owner_select_sql', 'pg_credit_ready'),
) as $module => $names) {
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/' . $module . '.php'));

	foreach ($names as $name) {
		preg_match('/^function &?' . $name . '\(.*?^}$/ms', $source, $found);
		eval('namespace PgTill; ' . preg_replace('/\brequire_once\b/', '', $found[0]));
	}
}

// Named as a callback, a function is looked for outside every namespace.
foreach (array('erp_quantity_round', 'pg_order_refund_line_open') as $name) {
	eval('function ' . $name . '(...$given) { return \\PgTill\\' . $name . '(...$given); }');
}

S::$db = \pg_test_sqlite(array(
	'CONCAT' => function () { return implode('', func_get_args()); },
	'IF' => function ($condition, $yes, $no) { return $condition ? $yes : $no; },
	'UNIX_TIMESTAMP' => function ($date = 'now') { return strtotime($date); },
	'GREATEST' => 'max',
	'LEAST' => 'min',
));

foreach (array(
	'CREATE TABLE products (id INTEGER PRIMARY KEY, name TEXT, short_description TEXT DEFAULT \'\', title TEXT DEFAULT \'\', code TEXT DEFAULT \'\', inventory INT DEFAULT 1, inventory_quantity INT DEFAULT 0, out_of_stock INT DEFAULT 0, out_of_stock_timestamp INT DEFAULT 0,
		timestamp INT DEFAULT 0, shippable INT DEFAULT 1, preorder INT DEFAULT 1, preorder_date TEXT, bundle INT DEFAULT 0, tax_rate TEXT, start INT DEFAULT 0, selection_type TEXT DEFAULT \'\', reward_points INT DEFAULT 0,
		grant_private_access INT DEFAULT 0, private_folder INT DEFAULT 0, private_days INT DEFAULT 0, membership_renewal INT DEFAULT 0, gift_card INT DEFAULT 0)',
	'CREATE TABLE orders (id INTEGER PRIMARY KEY, order_number TEXT, status TEXT DEFAULT \'complete\', type TEXT DEFAULT \'local\', order_date INT, user_id INT DEFAULT 0, contact_id INT DEFAULT 0, subtotal INT, tax INT DEFAULT 0, discount INT DEFAULT 0,
		shipping INT DEFAULT 0, surcharge INT DEFAULT 0, installment_charges INT DEFAULT 0, gift_card_discount INT DEFAULT 0, total INT, refunded_amount INT DEFAULT 0, transaction_id TEXT DEFAULT \'\', payment_driver TEXT DEFAULT \'\', payment_method TEXT DEFAULT \'\',
		paid_at INT DEFAULT 0, erp_invoice_id INT DEFAULT 0, prices_include_tax INT DEFAULT 0, tax_exempt INT DEFAULT 0, charged_currency TEXT DEFAULT \'\', gift_card_short INT DEFAULT 0)',
	'CREATE TABLE ship_tos (id INTEGER PRIMARY KEY, order_id INT, arrival_date TEXT)',
	'CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT DEFAULT 0, product_id INT, product_name TEXT DEFAULT \'P\', quantity INT, price INT, tax INT DEFAULT 0, tax_total INT DEFAULT 0, tax_rate TEXT, tax_reason TEXT DEFAULT \'\', shipping INT DEFAULT 0,
		saved_for_later INT DEFAULT 0, shipped_quantity INT DEFAULT 0, show_shipped_quantity INT DEFAULT 0, stock_taken INT DEFAULT 0, stock_returned INT, preorder_date TEXT, calendar_event_id INT DEFAULT 0, recurring_payment_period TEXT DEFAULT \'\',
		recurring_start_date TEXT DEFAULT \'\', recurring_profile_id TEXT DEFAULT \'\')',
	'CREATE TABLE order_refunds (id INTEGER PRIMARY KEY, order_id INT, amount_cents INT, refund_type TEXT, transaction_id TEXT, notes TEXT DEFAULT \'\', created_at TEXT)',
	'CREATE TABLE order_item_components (id INTEGER PRIMARY KEY, order_id INT, order_item_id INT, product_id INT, quantity INT, stock_taken INT, stock_returned INT)',
	'CREATE TABLE product_bundle_items (bundle_id INT, product_id INT, quantity INT)',
	'CREATE TABLE gift_cards (id INT, code TEXT, order_id INT, order_item_id INT, quantity_number INT, amount INT, balance INT, expiration_date TEXT, recipient_email_address TEXT, user_id INT DEFAULT 0, notes TEXT DEFAULT \'\')',
	'CREATE TABLE erp_invoices (id INTEGER PRIMARY KEY, order_id INT, direction TEXT, doc_type TEXT, status TEXT)',
	'CREATE TABLE erp_invoice_items (id INTEGER PRIMARY KEY, invoice_id INT, order_id INT, product_id INT, line_no INT)',
	'CREATE TABLE shipping_tracking_numbers (id INTEGER PRIMARY KEY, order_id INT, ship_to_id INT, number TEXT, source TEXT, status TEXT, shipped_at INT DEFAULT 0, delivered_at INT DEFAULT 0, status_at INT DEFAULT 0, created_at INT DEFAULT 0)',
) as $sql) {
	S::$db->exec($sql);
}

db("INSERT INTO products (id, name, inventory_quantity, preorder, preorder_date) VALUES (1, 'Mug', 5, 0, NULL), (2, 'Lamp', 0, 1, '" . date('Y-m-d', time() + 20 * 86400) . "')");

// A mug at hand and three lamps on pre-order, 10.00 and 3 x 25.00, paid at
// the till. $lamps: more of the pre-order line, $order: of the sale.
function sale(array $lamps = array(), array $order = array())
{
	static $id = 0;

	$id++;
	S::$log = S::$mails = array();
	S::$asked = S::$cancels = 0;
	db("UPDATE products SET inventory_quantity = 0 WHERE id = 2");
	db("UPDATE orders SET status = 'cancelled'");

	foreach (array('orders' => array($order + array('id' => $id, 'order_number' => 1000 + $id, 'order_date' => time() - 3600, 'subtotal' => 8500, 'total' => 8500)),
		'order_items' => array(
			array('id' => $id * 10 + 1, 'order_id' => $id, 'product_id' => 1, 'quantity' => 1, 'price' => 1000, 'stock_taken' => 1),
			$lamps + array('id' => $id * 10 + 2, 'order_id' => $id, 'product_id' => 2, 'quantity' => 3, 'price' => 2500, 'show_shipped_quantity' => 1, 'preorder_date' => date('Y-m-d', time() + 20 * 86400)),
		)) as $table => $rows) {
		foreach ($rows as $row) {
			db_q('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')', array_values($row));
		}
	}

	return $id;
}

// Refunds the lamps (or the units named) of a sale from the till.
function refund($id, $lamps, array $ask = array())
{
	$done = pg_order_refund_send($id, $ask + array('till' => true, 'quantities' => array($id * 10 + 2 => $lamps), 'user' => array('id' => 3, 'role' => 2), 'refunded_was' => null));
	$followed = $done['ok'] ? pg_order_refund_follow($done, array('send' => true, 'message' => ''), 3, array()) : null;

	return array('ok' => $done['ok'], 'code' => $done['code'], 'cents' => (int) $done['cents'], 'back' => (int) $done['stock_put_back']) + state($id);
}

// The lamps of a sale: to hand over now, still to come, taken from the stock,
// on sale; and what the order says of its money.
function state($id)
{
	$line = pg_counter_handover_lines($id)[$id * 10 + 2] ?? array('ready' => 0, 'waits' => 0);

	return array(
		'ready'    => $line['ready'],
		'waits'    => $line['waits'],
		'taken'    => (int) db_value("SELECT stock_taken FROM order_items WHERE id = " . ($id * 10 + 2)),
		'on_sale'  => (int) db_value("SELECT inventory_quantity FROM products WHERE id = 2"),
		'refunded' => (int) db_value("SELECT refunded_amount FROM orders WHERE id = " . $id),
		'rows'     => array_map('array_values', db_items("SELECT CAST(amount_cents AS TEXT), refund_type, transaction_id, notes FROM order_refunds WHERE order_id = " . $id)),
		'status'   => db_value("SELECT status FROM orders WHERE id = " . $id),
		'asked'    => S::$asked,
		'cancels'  => S::$cancels,
		'mails'    => S::$mails,
	);
}

// Lamps come into the shop.
function arrive($id, $units)
{
	db("UPDATE products SET inventory_quantity = inventory_quantity + " . (int) $units . " WHERE id = 2");
	pg_stock_give_waiting(2, 0);

	return state($id);
}

// A sale of 50.00, 30.00 and 40.00, of which gift cards paid a part: the
// lines are 1, 2 and 3, $items more of them.
function beside_cards($cards, array $order = array(), array $items = array())
{
	static $id = 500;

	$id++;
	S::$cards = $cards;
	S::$log = S::$mails = array();
	S::$asked = S::$cancels = 0;
	$rows = array('orders' => array($order + array('id' => $id, 'order_number' => 1000 + $id, 'order_date' => time() - 3600, 'subtotal' => 12000, 'gift_card_discount' => $cards, 'total' => 12000 - $cards)));

	foreach (array(1 => 5000, 2 => 3000, 3 => 4000) as $at => $price) {
		$rows['order_items'][] = ($items[$at] ?? array()) + array('id' => $id * 10 + $at, 'order_id' => $id, 'product_id' => 1, 'quantity' => 1, 'price' => $price, 'stock_taken' => 1, 'shipped_quantity' => 0, 'show_shipped_quantity' => 1);
	}

	foreach ($rows as $table => $list) {
		foreach ($list as $row) {
			db_q('INSERT INTO ' . $table . ' (' . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')', array_values($row));
		}
	}

	return $id;
}

// Refunds lines of that sale (null: an amount). Whether the plan said it
// cancels, what was refunded, the order's status, its cancellations, the
// stock each line keeps, and the e-mails of the refund; or why it was refused.
function back_beside_cards($id, $lines, array $ask)
{
	$quantities = null;

	foreach ((array) $lines as $at => $count) {
		$quantities[($at > 0) ? $id * 10 + $at : $at] = $count;
	}

	$ask += array('quantities' => $quantities, 'refunded_was' => null);
	$plan = pg_order_refund_plan($id, $ask);
	$said = count(pg_order_refund_end_texts($plan));
	$done = pg_order_refund_send($id, $ask);

	if (!$done['ok']) {
		return $done['code'];
	}

	pg_order_refund_follow($done, array('send' => true, 'message' => ''), 3, array());

	return array($plan['cancels'], (int) $done['cents'], db_value("SELECT status FROM orders WHERE id = " . $id), S::$cancels,
		implode(',', db_values("SELECT stock_taken FROM order_items WHERE order_id = " . $id . " ORDER BY id")), count(S::$mails), $said);
}

$out = array();

if (!ERP_ENABLED) {
	$service = array('till' => false, 'user' => array('id' => 3, 'role' => 3, 'manage_ecommerce' => 1));
	$paid = array('transaction_id' => 'pi_1', 'payment_driver' => 'stripe');

	// The same through a payment service and from the till.
	foreach (array('service' => $paid, 'till' => array()) as $way => $order) {
		$ask = ($way === 'service') ? $service : array('user' => $service['user']);
		$story = array();

		$id = sale(array(), $order);
		$story['waiting'] = pg_order_refund_units_waiting(db_item('SELECT * FROM orders WHERE id = ' . $id));
		$story['one'] = refund($id, 1, $ask);
		$story['three_arrive'] = arrive($id, 3);
		$story['too_many'] = refund($id, 3, $ask)['code'];
		$story['rest'] = refund($id, 2, array('quantities' => array($id * 10 + 1 => 1, $id * 10 + 2 => 2)) + $ask);

		$id = sale(array(), $order);
		arrive($id, 3);
		$story['here_already'] = refund($id, 1, $ask);

		$id = sale(array(), $order);
		$story['sum'] = refund($id, 0, array('quantities' => null, 'cents' => 2500, 'typed' => '25.00') + $ask);
		$story['sum_three_arrive'] = arrive($id, 3);
		$story['sum_too_much'] = refund($id, 0, array('quantities' => null, 'cents' => 6001, 'typed' => '60.01') + $ask)['code'];
		$story['sum_nothing'] = refund($id, 0, array('quantities' => null, 'cents' => 0, 'typed' => '0') + $ask)['code'];
		$story['sum_all'] = refund($id, 0, array('quantities' => null, 'cents' => 6000, 'typed' => '60.00') + $ask);

		$id = sale(array(), $order);
		$story['more_than_the_lines'] = refund($id, 1, array('cents' => 2501, 'typed' => '25.01') + $ask);
		$story['nothing_for_them'] = refund($id, 1, array('cents' => 0, 'typed' => '0') + $ask)['code'];
		$story['no_amount'] = refund($id, 1, array('typed' => 'abc') + $ask)['code'];
		$story['lowered'] = refund($id, 1, array('cents' => 2000, 'typed' => '20.00') + $ask);

		// A part of a unit, and of the shipping, which is no unit.
		$id = sale(array(), $order);
		$story['half_a_unit'] = refund($id, '1.5', $ask);
		$id = sale(array(), array('total' => 9500, 'shipping' => 1000) + $order);
		$story['half_the_shipping'] = refund($id, 0, array('quantities' => array(-1 => '0.5')) + $ask);

		// Units at a price whose tax does not come out even, one by one.
		$id = sale(array('quantity' => 2, 'price' => 9799, 'tax_total' => 1617, 'tax_rate' => '8.25'), array('subtotal' => 20598, 'tax' => 1700, 'total' => 22298) + $order);
		db("UPDATE order_items SET tax_total = 83, tax_rate = '8.25' WHERE id = " . ($id * 10 + 1));
		$story['to_the_cent'] = array();
		foreach (array(array(2 => 1), array(1 => 1), array(2 => 1)) as $units) {
			$quantities = array();
			foreach ($units as $at => $count) { $quantities[$id * 10 + $at] = $count; }
			$story['to_the_cent'][] = refund($id, 0, array('quantities' => $quantities) + $ask);
		}

		// One unit on the order's screen, the other by a return: together all.
		$story['beside_a_return'] = array();
		foreach (array(1017, 1233, 6099, 9799, 13547) as $price) {
			$tax = (int) round($price * 2 * 0.0825);
			$discount = (int) round($price * 2 * 0.1);
			$left = $tax - (int) round($tax * 0.1);
			$total = $price * 2 - $discount + $left;
			$id = sale(array('quantity' => 2, 'price' => $price, 'tax_total' => $tax, 'tax_rate' => '8.25'), array('subtotal' => $price * 2, 'discount' => $discount, 'tax' => $left, 'total' => $total) + $order);
			db("DELETE FROM order_items WHERE id = " . ($id * 10 + 1));
			$screen = refund($id, 1, $ask);
			$return = pg_return_refund_figures(0, db_item("SELECT * FROM orders WHERE id = " . $id), array($id * 10 + 2 => 1));
			$story['beside_a_return'][$price] = $total - $screen['cents'] - $return['estimate'];
		}

		$out[$way] = $story;
	}

	foreach (array('service' => $paid + array('type' => 'site'), 'till' => array()) as $way => $order) {
		$ask = ($way === 'service') ? $service : array('till' => true, 'user' => $service['user']);
		$cards = array();

		$id = beside_cards(5000, $order);
		$cards['two_lines'] = back_beside_cards($id, array(2 => 1, 3 => 1), $ask);
		$id = beside_cards(8000, $order);
		$cards['one_line'] = back_beside_cards($id, array(1 => 1), $ask);

		$id = beside_cards(5000, $order);
		$cards['first'] = back_beside_cards($id, array(2 => 1), $ask);
		$cards['last_goods'] = back_beside_cards($id, array(1 => 1, 3 => 1), $ask);

		$id = beside_cards(5000, $order);
		$cards['amount'] = back_beside_cards($id, null, array('cents' => 7000, 'typed' => '70.00') + $ask);

		// Shipping is no goods: left on the order, it does not keep it.
		$id = beside_cards(5000, array('shipping' => 500, 'total' => 7500) + $order);
		$cards['shipping_left'] = back_beside_cards($id, array(1 => 1, 2 => 1, 3 => 1), $ask);
		$id = beside_cards(5000, array('shipping' => 500, 'total' => 7500) + $order);
		$cards['shipping_taken'] = back_beside_cards($id, array(-1 => 1, 2 => 1, 3 => 1), $ask);

		// One of two units of a line stays.
		$id = beside_cards(5000, array('subtotal' => 15000, 'total' => 10000) + $order, array(2 => array('quantity' => 2, 'stock_taken' => 2)));
		$cards['a_unit_left'] = back_beside_cards($id, array(1 => 1, 2 => 1, 3 => 1), $ask);

		// A free line is paid for by nobody.
		$id = beside_cards(5000, array('subtotal' => 9000, 'total' => 4000) + $order, array(2 => array('price' => 0)));
		$cards['free_line_left'] = back_beside_cards($id, array(1 => 1, 3 => 1), $ask);

		// No card paid anything, or its part is back.
		$id = beside_cards(0, array('total' => 7000) + $order);
		$cards['no_cards'] = back_beside_cards($id, array(2 => 1, 3 => 1), $ask);

		$out['cards_' . $way] = $cards;
	}

	S::$cards = 0;

	// Refunds noted on an invoice while the ERP was on count on the order's line.
	$id = sale(array(), $paid);
	db("INSERT INTO erp_invoices (id, order_id, direction, doc_type, status) VALUES (90, " . $id . ", 'sale', 'invoice', 'issued')");
	db("INSERT INTO erp_invoice_items (id, invoice_id, order_id, product_id, line_no) VALUES (501, 90, " . $id . ", 1, 1), (502, 90, " . $id . ", 2, 2)");
	db("UPDATE orders SET erp_invoice_id = 90 WHERE id = " . $id);
	db("INSERT INTO order_refunds (order_id, amount_cents, refund_type, transaction_id, notes) VALUES (" . $id . ", 5000, 'refund', 're_1', 'lines@90:502=2 points-lines:" . ($id * 10 + 2) . "=2')");
	$out['noted_before'] = array_column(pg_order_refund_lines($id)['lines'], 'remaining_qty', 'product_id');

	$free = sale(array('price' => 0), array('subtotal' => 0, 'total' => 0));
	db("UPDATE order_items SET price = 0 WHERE order_id = " . $free);
	$out['free_sale'] = refund($free, 1, array('cents' => 0, 'typed' => '0.00'));
	$out['not_allowed'] = refund(sale(), 1, array('user' => array('id' => 4, 'role' => 3)))['code'];
	$out['service_by_till'] = refund(sale(array(), $paid), 1)['code'];
	$out['transfer'] = refund(sale(array(), array('type' => 'site', 'payment_method' => 'Offline Payment')), 1)['code'];

	$sold = db_item('SELECT * FROM orders WHERE id = ' . sale(array('shipped_quantity' => 3, 'stock_taken' => 3)));
	$out['nobody_waits'] = array(pg_order_refund_units_waiting($sold), pg_order_refund_waiting_text(0));
	echo '@@RESULT@@' . json_encode($out);
	exit;
}

$id = sale();
$out['before'] = state($id);
$out['one'] = refund($id, 1);
$out['log'] = S::$log;
$out['three_arrive'] = arrive($id, 3);

$id = sale();
$out['without_refund'] = arrive($id, 3);
$out['here_already'] = refund($id, 1);

$id = sale(array('stock_taken' => 2, 'shipped_quantity' => 1));
$out['part_handed_over'] = refund($id, 1);
$out['rest_arrives'] = arrive($id, 2);

$id = sale();
$out['window_was_older'] = array(refund($id, 1, array('given_was' => '0'))['code'], refund($id, 1, array('given_was' => '0'))['code'], refund($id, 1, array('given_was' => '1'))['code']);

$id = sale();
$out['too_many'] = refund($id, 4);
$out['none_chosen'] = refund($id, 0);
$out['by_amount'] = refund($id, 0, array('quantities' => null, 'cents' => 500));

$id = sale();
$out['everything'] = refund($id, 3, array('quantities' => array($id * 10 + 1 => 1, $id * 10 + 2 => 3)));

$id = sale(array('price' => 0), array('subtotal' => 0, 'total' => 0));
db("UPDATE order_items SET price = 0 WHERE order_id = " . $id);
$out['free_sale'] = refund($id, 1);

$out['not_the_till'] = array(
	'service'  => refund(sale(array(), array('transaction_id' => 'pi_1', 'payment_driver' => 'stripe')), 1)['code'],
	'transfer' => refund(sale(array(), array('type' => 'site', 'payment_method' => 'Offline Payment')), 1)['code'],
	'cancelled' => refund(sale(array(), array('status' => 'cancelled')), 1)['code'],
	'not_said' => refund(sale(), 1, array('till' => false))['code'],
);

echo '@@RESULT@@' . json_encode($out);
