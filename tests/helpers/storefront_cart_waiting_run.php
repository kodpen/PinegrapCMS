<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs the cart calls of the storefront API over an in-memory SQLite copy of
 * orders, beside an order whose charge got no answer, and prints what each
 * call did as JSON. The site's own rules (order_under_payment.php,
 * payment_unanswered.php, cart_saved.php) run as they are. A process of its
 * own, because the stand-ins take names the test runner has.
 * Usage: php storefront_cart_waiting_run.php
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
define('PG_FUNCTIONS_DIR', dirname(dirname(__DIR__)) . '/pinegrap');
define('PG_CART_SAVED_LIFETIME', 2592000);
define('BASE_CURRENCY_CODE', 'EUR');

class Answered extends Exception {}

class S
{
	public static $pdo;
	public static $headers = array();
	public static $buyer = 0;
	public static $dry = false;
	public static $locks = array();
}

function rows($sql, $params = array())
{
	$query = S::$pdo->prepare($sql);
	$query->execute($params);

	return $query->fetchAll(PDO::FETCH_ASSOC);
}

function api_row($sql) { return rows($sql)[0] ?? null; }
function api_rows($sql) { return rows($sql); }
function api_exec($sql) { return S::$pdo->exec($sql); }
function api_value($sql)
{
	if (strpos($sql, 'GET_LOCK') !== false) {
		S::$locks[] = $sql;

		return '1';
	}

	$row = api_row($sql);

	return $row ? reset($row) : null;
}
function escape($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8'); }
function api_header($name) { return S::$headers[$name] ?? ''; }
function api_current_app() { return array('id' => 7); }
function api_fail($status, $code, $message, $field = null, $errors = null, $id = null, $more = array()) { throw new Answered(json_encode(array($status, $code))); }
function api_fail_not_found($what = '') { api_fail(404, 'not_found', ''); }
function api_ok($data, $status = 200) { throw new Answered(json_encode(array($status, $data['id'], $data['waiting_payments']))); }
function api_money($amount) { return (int) $amount; }
function api_time($unix) { return gmdate('Y-m-d\TH:i:s\Z', (int) $unix); }
function api_request_method() { return 'POST'; }
function api_dry_run_requested() { return S::$dry; }
function pg_schema_has($table, $column = '') { return true; }
function pg_encryption_key_own() { return 'test-key'; }
function pg_order_item_active_sql($table = 'order_items') { return ' AND (' . $table . '.saved_for_later = 0)'; }
function pg_order_line_title_sql() { return 'products.short_description'; }
function pg_product_store_name($short, $name) { return ((string) $short !== '') ? $short : $name; }
function pg_tr_data_text($text) { return $text; }
function pg_db_not_keeping($callback) { return $callback(); }
function pg_payment_order_lock($order_id, $seconds) { return true; }
function pg_payment_order_unlock($order_id) {}
function pg_payment_order_lock_name($order_id) { return "'cart " . (int) $order_id . "'"; }
function generate_order_reference_code() { static $n = 0; return 'NEW' . (++$n); }
function db_item($sql) { return api_row($sql); }
// A service that can be asked, and says that the payment is still going on.
function pg_payment_earlier_driver($order)
{
	return (pg_payment_unanswered_read($order['transaction_id'] ?? '') !== null) ? 'unanswered' : (((string) ($order['transaction_id'] ?? '') !== '') ? 'stripe' : '');
}
function pg_payment_call($driver, $what, $arguments) { return array('success' => true, 'status' => 'waiting', 'raw' => array(), 'log' => array()); }

// The shopper of the customer token: "c2" is the account 2.
function api_storefront_shopper()
{
	$id = (int) substr(api_header('Pinegrap-Customer-Token'), 1);

	return array('kind' => ($id > 0) ? 'customer' : 'guest', 'user_id' => $id, 'contact_id' => $id * 10, 'order_id' => 0);
}

// The website's own start of a cart, and its cart page's steps.
function initialize_order()
{
	S::$pdo->exec("INSERT INTO orders (reference_code, user_id, order_date, last_modified_timestamp) VALUES ('" . generate_order_reference_code() . "', " . S::$buyer . ', ' . time() . ', ' . time() . ')');
	$_SESSION['ecommerce']['order_id'] = (int) S::$pdo->lastInsertId();
}
function pg_market_choose($country, $market) {}
function pg_market_cart_sync() {}
function pg_market_cart_place($place) {}
function pg_buyer($set = null)
{
	if ($set !== null) {
		S::$buyer = ($set === false) ? 0 : $set['id'];
	}

	return array('id' => S::$buyer);
}

require_once __DIR__ . '/sqlite.php';
require_once __DIR__ . '/file_alone.php';
require_once __DIR__ . '/function_text.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/payment_unanswered.php';

// What the site's code asks of a statement's result is the rows themselves here.
function db_q($sql, $params = array()) { return rows($sql, $params); }
function first_row($rows) { return $rows[0] ?? null; }
// The answer about a payment is asked anew each time.
function pg_order_under_payment_kept($order, $now) { return ''; }
function pg_order_under_payment_keep($order, $state, $now) { return true; }
// How the cart is brought up to date and drawn are other tests'.
function api_storefront_cart_refresh($order_id) { return array(); }
function api_storefront_cart_present($order_id, $messages) { return array('id' => (int) $order_id); }

pg_test_functions_define(array(
	'includes/fn/order_under_payment.php' => array('pg_order_under_payment', 'pg_order_under_payment_sentence'),
	'includes/fn/cart_saved.php' => array('pg_cart_saved_of_account'),
	'includes/api/storefront_cart_waiting.php' => array(),
	'includes/api/storefront_cart.php' => array('api_storefront_cart_token'),
	'includes/api/resources/storefront_cart.php' => array('api_storefront_cart_create', 'api_storefront_cart_get', 'api_storefront_cart_change'),
), '', function ($code) { return str_replace('mysqli_fetch_assoc(', 'first_row(', $code); });

function fresh($payment, $ago = 86400)
{
	S::$pdo = pg_test_sqlite(array('UNIX_TIMESTAMP' => 'time'));
	S::$pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, reference_code TEXT, user_id INT DEFAULT 0, contact_id INT DEFAULT 0, status TEXT DEFAULT 'incomplete', order_number INT DEFAULT 0,
		special_offer_code TEXT DEFAULT '', type TEXT DEFAULT 'online', market_id INT DEFAULT 0, order_date INT DEFAULT 0, last_modified_timestamp INT, transaction_id TEXT DEFAULT '', total INT DEFAULT 0)");
	S::$pdo->exec('CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, product_id INT, product_name TEXT, quantity INT, saved_for_later INT DEFAULT 0)');
	S::$pdo->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, short_description TEXT)');
	S::$pdo->exec('CREATE TABLE contacts (id INTEGER PRIMARY KEY, member_id TEXT, expiration_date TEXT)');
	S::$pdo->exec("INSERT INTO products VALUES (70, 'Chair')");
	$at = time() - $ago;
	// 1 is account 2's cart whose payment is $payment, 2 its older cart left
	// open, 3 a guest's cart paid the same way, 4 a guest's with a line, 5 a
	// guest's without.
	S::$pdo->exec("INSERT INTO orders (id, reference_code, user_id, order_date, last_modified_timestamp, transaction_id, total) VALUES
		(1, 'AAA', 2, " . ($at - 600) . ', ' . ($at - 5) . ", '" . str_replace('{at}', (string) $at, $payment) . "', 12990),
		(2, 'BBB', 2, " . ($at - 9000) . ', ' . ($at - 8000) . ", '', 0),
		(3, 'CCC', 0, " . ($at - 600) . ', ' . ($at - 5) . ", '" . str_replace('{at}', (string) $at, $payment) . "', 500),
		(4, 'DDD', 0, " . ($at - 600) . ', ' . ($at - 5) . ", '', 0),
		(5, 'EEE', 0, " . ($at - 600) . ', ' . ($at - 5) . ", '', 0)");
	S::$pdo->exec("INSERT INTO order_items (order_id, product_id, product_name, quantity, saved_for_later) VALUES
		(1, 70, 'CHAIR', 2, 0), (1, 0, 'GONE', 1, 0), (1, 70, 'CHAIR', 9, 1), (2, 70, 'CHAIR', 1, 0), (3, 70, 'CHAIR', 1, 0), (4, 70, 'CHAIR', 1, 0)");
	S::$dry = false;
	S::$locks = array();

	return $at;
}

function call($handler, $customer = '', $cart = null)
{
	S::$headers = array_filter(array('Pinegrap-Customer-Token' => $customer,
		'Pinegrap-Cart-Token' => ($cart === null) ? '' : api_storefront_cart_token($cart, api_storefront_cart_row($cart)['reference_code'], time(), 7, 'test-key')));

	try {
		$handler === 'line' ? api_storefront_cart_change(function ($order_id) { S::$pdo->exec("INSERT INTO order_items (order_id, product_id, product_name, quantity) VALUES ($order_id, 70, 'CHAIR', 1)"); }, true) : $handler(array());
	} catch (Answered $e) {
		return json_decode($e->getMessage(), true);
	}

	return 'nothing';
}

function waf_setting($name, $default) { return $default; }
function waf_rate_exceeded() { return false; }
function waf_rate_hits() { return 0; }
function waf_rate_record() { return 0; }
function pg_cart_saved_touch($order_id) { S::$pdo->exec('UPDATE orders SET last_modified_timestamp = ' . time() . ' WHERE id = ' . (int) $order_id); }

function marked() { return json_encode(array(rows('SELECT * FROM orders WHERE id = 1'), rows('SELECT * FROM order_items WHERE order_id = 1'))); }
function orders() { return (int) api_value('SELECT COUNT(*) FROM orders'); }

const POST = 'api_storefront_cart_create';
const GET = 'api_storefront_cart_get';
const MARK = 'unanswered-sage-{at}';

$_SESSION = array();
$out = array();

$at = fresh(MARK);
$before = marked();
$out['read before'] = array(call(GET, 'c2'), orders());
$out['line before'] = array(call('line', 'c2'), orders());
$out['at'] = $at;
S::$locks = array();
$out['post'] = call(POST, 'c2');
$out['post again'] = array(call(POST, 'c2'), orders());
$out['read after'] = call(GET, 'c2');
$out['line after'] = call('line', 'c2');
$out['read with a line'] = call(GET, 'c2');
$out['marked untouched'] = ($before === marked()) && (preg_grep("/'cart 1'/", S::$locks) === array());

// The visit that paid keeps that cart and changes it: it is the newest again.
S::$pdo->exec('UPDATE orders SET last_modified_timestamp = ' . (time() + 5) . ' WHERE id = 1');
$out['marked changed later'] = call(GET, 'c2');

// A second cart whose charge got no answer either.
S::$pdo->exec("UPDATE orders SET transaction_id = 'unanswered-express-" . (time() - 900) . "', total = 0, last_modified_timestamp = " . (time() + 9) . ' WHERE id = 6');
$second = call(POST, 'c2');
$out['second'] = array($second[0], $second[1], array_column($second[2], 'amount'));

// The store takes the marks off: the website's own choice, the newest with a line.
fresh(MARK);
call(POST, 'c2');
S::$pdo->exec("UPDATE orders SET transaction_id = '' WHERE id = 1");
$out['mark off, new one empty'] = call(GET, 'c2');
fresh(MARK);
call(POST, 'c2');
call('line', 'c2');
S::$pdo->exec("UPDATE orders SET transaction_id = '' WHERE id = 1");
$out['mark off, new one filled'] = call(GET, 'c2');

// Both tokens: a guest's cart with a line joins, one without gives way.
fresh(MARK);
$out['guest cart joins'] = call(POST, 'c2', 4);
fresh(MARK);
$out['empty guest cart'] = array(call(POST, 'c2', 5)[1], (int) api_row('SELECT user_id FROM orders WHERE id = 5')['user_id']);

// Who else asks.
fresh(MARK);
$out['guest of the marked cart'] = array(call(POST, '', 3), call(GET, '', 3));
$out['other guest'] = array(call(GET, '', 4), call(POST));
$out['other account'] = call(POST, 'c3');

// Inside the five minutes, and at a service that can be asked.
fresh(MARK, 200);
$out['may still run'] = array(call(POST, 'c2'), call(GET, 'c2'), orders());
fresh('pi_123');
$out['can be asked'] = array(call(POST, 'c2'), call(GET, 'c2'), orders());

// A customer whose newest cart was used after the charge was sent.
fresh(MARK);
S::$pdo->exec('UPDATE orders SET last_modified_timestamp = ' . time() . ' WHERE id = 2');
$got = call(POST, 'c2');
$out['another cart in use'] = array($got[0], $got[1], count($got[2]));

echo json_encode($out);
