<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The ways back to a cart whose payment got no clear answer: the storefront
 * API reads it, or a browser opens it again from the saved cart. Runs the real
 * files over an SQLite copy of the tables, with the service's answer given,
 * and prints what each way answered and the units still held as JSON.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (PHP_SAPI !== 'cli') {
	exit;
}

define('PG_API_ENTRY', true);
define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('ECOMMERCE', true);
define('USER_LOGGED_IN', false);
define('USER_ID', 0);
define('PATH', '/');
define('SOFTWARE_DIRECTORY', 'pinegrap');
define('ENCRYPTION_KEY', 'test-key');
define('DB_DATABASE', 'ways');

class Refused extends Exception {}

class S
{
	public static $pdo;
	/** @var string what the service says of the payment: '' for no answer */
	public static $says = '';
}

require __DIR__ . '/sqlite.php';
require __DIR__ . '/file_alone.php';

function db($sql)
{
	$parts = explode('ON DUPLICATE KEY UPDATE', $sql);

	if (isset($parts[1])) {
		$sql = $parts[0] . 'ON CONFLICT (order_id, product_id, location_id) DO UPDATE SET' . preg_replace('/VALUES\((\w+)\)/', 'excluded.$1', $parts[1]);
	}

	return S::$pdo->exec($sql);
}
function api_exec($sql) { return S::$pdo->exec($sql); }
function db_item($sql) { return S::$pdo->query($sql)->fetch(PDO::FETCH_ASSOC); }
function api_row($sql) { return db_item($sql) ?: null; }
function db_items($sql) { return S::$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function db_value($sql)
{
	if (strpos($sql, '_LOCK(') !== false) {
		return '1';
	}

	$value = S::$pdo->query($sql)->fetchColumn();

	return ($value === false) ? null : $value;
}
function api_value($sql) { return db_value($sql); }
function db_q($sql, array $params = array())
{
	$statement = S::$pdo->prepare($sql);
	$statement->execute($params);

	return $statement;
}
function fetched($statement) { return $statement->fetch(PDO::FETCH_ASSOC) ?: null; }
function escape($value) { return str_replace("'", "''", (string) $value); }
function e($value) { return escape($value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_log_lang($text) { return lang($text); }
function log_activity($line) {}
function pg_schema_has($table, $column = null) { return true; }
function pg_db_not_keeping($work) { return $work(); }
function pg_buyer($set = null) { return array('id' => 0); }
function pg_order_item_active_sql($table = '') { return ''; }
function pg_preview_as_may_write() { return true; }
function pg_cart_link_take_over($order_id) { return true; }
function pg_cart_link_reset_billing($order_id, $own_cart) {}
function pg_cart_link_record_visit($order_id) {}
function pg_payment_let_go_since($order_id, $since) { return false; }
function pg_payment_let_go($order) { return true; }
function pg_encryption_key_own() { return 'test-key'; }
function pg_bundles_ready() { return false; }
function pg_stock_order_location($order_id) { return 0; }
function pg_stock_quantity_at($product_id, $location_id, $stock) { return null; }
function pg_preorder_order_needs($order_id) { return array(); }
function pg_payment_unclear_line($driver, $order_id, $answer) { return ''; }
function pg_payment_unclear_settled($order, $return, $now) { return false; }
function pg_payment_driver($driver) { return array('kind' => 'gateway', 'method' => ''); }
function pg_order_amount_currency($order, $base) { return 'USD'; }
// The step after the holds: the cart is drawn.
function update_order_item_prices() { throw new Refused('drawn'); }
function api_fail($status, $code, $message) { throw new Refused($status . ' ' . $code); }
function api_fail_server($message = '') { throw new Refused('500 server_error'); }
function pg_payment_call($driver, $operation, $arguments)
{
	$known = (S::$says !== '');

	return array('success' => $known, 'status' => S::$says, 'unclear' => !$known, 'transaction_id' => 'pi_ways', 'state' => array(), 'log' => array(), 'raw' => array(), 'error' => '');
}

$fn = PG_FUNCTIONS_DIR . '/includes/fn/';
pg_test_file_alone($fn . 'payment_unanswered.php');
pg_test_file_alone($fn . 'payment_earlier.php');
pg_test_file_alone($fn . 'order_under_payment.php');
pg_test_file_alone($fn . 'stock_holds.php');
pg_test_file_alone($fn . 'api_order_payment.php');
pg_test_file_alone(PG_FUNCTIONS_DIR . '/includes/api/storefront_cart.php', array('cart_ended_notices.php', 'liveform.class.php'));
// What an opened cart takes over from its opener is another test's matter.
eval(preg_replace(array('/^<\?php/', '/^require_once\([^;]*\);$/m', '/^function (pg_cart_link_(?:take_over|reset_billing|record_visit))\(/m'), array('', '', 'function real_$1('), file_get_contents($fn . 'cart_link_owner.php')));
eval(preg_replace('/^<\?php/', '', str_replace(array('mysqli_fetch_assoc(', "(PHP_SAPI !== 'cli')"), array('fetched(', 'true'), file_get_contents($fn . 'cart_saved.php'))));

// An order at the checkout, its units held, and what the website's checkout
// noted of the answer it got.
function paying($unclear, $payment = 'pi_ways')
{
	S::$pdo = pg_test_sqlite(array('UNIX_TIMESTAMP' => function () { return (string) time(); }, 'RELEASE_LOCK' => function () { return 1; }));
	S::$pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, reference_code TEXT, user_id INT DEFAULT 0, contact_id INT DEFAULT 0, status TEXT DEFAULT 'incomplete', order_number INT DEFAULT 0,
		special_offer_code TEXT DEFAULT '', type TEXT DEFAULT 'online', market_id INT DEFAULT 0, order_date INT DEFAULT 1, transaction_id TEXT, payment_method TEXT DEFAULT '', total INT DEFAULT 4714, last_modified_timestamp INT)");
	S::$pdo->exec('CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, product_id INT, quantity INT)');
	S::$pdo->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, inventory INT, backorder INT, inventory_quantity INT)');
	S::$pdo->exec('INSERT INTO products VALUES (7, 1, 0, 7)');
	S::$pdo->exec('CREATE TABLE stock_holds (order_id INT, product_id INT, location_id INT, quantity INT, expires_at INT, created_at INT, UNIQUE (order_id, product_id, location_id))');
	S::$pdo->exec("INSERT INTO orders (id, reference_code, transaction_id) VALUES (42, 'AB12CD34EF', '" . $payment . "')");
	S::$pdo->exec('INSERT INTO order_items (order_id, product_id, quantity) VALUES (42, 7, 2)');
	S::$pdo->exec('INSERT INTO stock_holds VALUES (42, 7, 0, 2, ' . (time() + 900) . ', ' . time() . '), (43, 7, 0, 5, ' . (time() + 900) . ', ' . time() . ')');
	S::$says = '';
	$_SESSION = array('ecommerce' => array('order_id' => 42));
	pg_stock_hold_unclear(42, $unclear);
	forget();
}

// The answer kept for a minute is another test's matter.
function forget()
{
	@unlink(pg_order_under_payment_file(array('id' => 42, 'transaction_id' => S::$pdo->query('SELECT transaction_id FROM orders WHERE id = 42')->fetchColumn())));
}

function held($order_id = 42) { return (int) db_value('SELECT SUM(quantity) FROM stock_holds WHERE order_id = ' . (int) $order_id); }

// The order is submitted again: its units are placed, and what it paid with
// before is asked about first. The new charge, if one is sent, gets no answer.
function submits_again()
{
	pg_stock_hold_place(42);
	$placed = held();
	$marked = (int) db_value('SELECT COUNT(*) FROM stock_holds WHERE order_id = 42 AND created_at = 0');
	$sent = 0;
	$paid = pg_api_order_pay(42, array(
		'method' => '', 'driver' => 'paypal', 'totals' => array('total' => 4714), 'acceptance' => '', 'address' => '', 'token' => '',
		'return_to' => '', 'app_id' => 7, 'customer_id' => 0,
	), array(
		'order'     => function () { return db_item('SELECT * FROM orders WHERE id = 42'); },
		'write'     => function () {},
		'charge'    => function () use (&$sent) {
			$sent++;

			return array('success' => false, 'status' => '', 'unclear' => true, 'transaction_id' => '', 'log' => array(), 'error' => 'no answer');
		},
		'recurring' => function () { return false; },
		'address'   => function () { return ''; },
		'log'       => function () {},
		'alert'     => function () {},
	));
	forget();

	return array($placed, $marked, $sent, $paid['status']);
}

// GET /storefront/cart.
function api_reads()
{
	$_SESSION = array();

	try {
		$order = api_storefront_cart_hold(api_storefront_cart_row(42));
		api_storefront_cart_refresh($order['id']);
	} catch (Refused $e) {
		return $e->getMessage();
	}
}

// A browser with the saved cart and none in its visit.
function saved_opens($own_payment)
{
	$_SESSION = array('ecommerce' => $own_payment ? array('payment_started' => array(42 => time())) : array());
	$_COOKIE = array(PG_CART_SAVED_COOKIE => pg_cart_saved_value(db_item('SELECT * FROM orders WHERE id = 42')));

	return @pg_cart_saved_open() ? 'opened' : 'closed';
}

$ways = array(
	'api'           => 'api_reads',
	'another visit' => function () { return saved_opens(false); },
	'own payment'   => function () { return saved_opens(true); },
);
$out = array();

foreach ($ways as $name => $way) {
	paying(true);
	$out[$name]['unclear'] = array($way(), held());
	// Submitted again, and the first payment still gets no answer.
	$out[$name]['submitted again'] = submits_again();
	$out[$name]['still unclear'] = array($way(), held());
	// Asked again, the service says that it was refused.
	S::$says = 'none';
	forget();
	$out[$name]['then refused'] = array($way(), held());
	// A payment the order cannot ask about (an add-on driver's).
	paying(true, 'addon-1');
	$out[$name]['nobody to ask'] = array($way(), held());
	// Its new charge gets no answer either.
	$out[$name]['charged again'] = submits_again();
	$out[$name]['charge unclear'] = array($way(), held());
	// Only left, and still open at the service.
	paying(false);
	S::$says = 'waiting';
	$out[$name]['left'] = array($way(), held());
	$out[$name]['another order'] = held(43);
	forget();
}

echo json_encode($out);
