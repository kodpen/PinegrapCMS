<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Runs includes/api/storefront_cart.php over an in-memory SQLite copy of
 * orders and prints whose cart each call opened, or the code it was refused
 * with, as JSON. A process of its own, because the stand-ins take names the
 * test runner has. Usage: php storefront_cart_run.php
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

class Refused extends Exception {}

class S
{
	public static $pdo;
	public static $headers = array();
	public static $app = 7;
	public static $per_minute = 120;
	public static $address = 'a';
	public static $dry = false;
	public static $method = 'POST';
	public static $payment = 'free';
	public static $buyer = 0;
	public static $locked = array();
	public static $hits = array();
	// What another request does while this one waits for the cart.
	public static $meanwhile = null;
	// The sentence of the last refusal.
	public static $said = '';
}

function api_row($sql) { $row = S::$pdo->query($sql)->fetch(PDO::FETCH_ASSOC); return $row ? $row : null; }
function api_rows($sql) { return S::$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function api_exec($sql) { return S::$pdo->exec($sql); }
function api_value($sql)
{
	if (strpos($sql, 'GET_LOCK') !== false) {
		if (S::$meanwhile !== null) {
			$other = S::$meanwhile;
			S::$meanwhile = null;
			$other();
		}

		return in_array($sql, S::$locked, true) ? '0' : '1';
	}

	$value = S::$pdo->query($sql)->fetchColumn();

	return ($value === false) ? null : $value;
}
function escape($value) { return str_replace("'", "''", (string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function api_header($name) { return S::$headers[$name] ?? ''; }
function api_current_app() { return array('id' => S::$app, 'rate_limit_per_min' => S::$per_minute); }
function api_storefront_address_subject() { return 'storefront:' . S::$app . ':' . S::$address; }
function waf_setting($name, $default) { return $default; }
function waf_rate_record($subject, $scope, $window) { return S::$hits[$subject . $scope] = waf_rate_hits($subject, $scope, $window) + 1; }
function api_extra_headers($name, $value) {}
function api_fail($status, $code, $message, $field = null, $errors = null, $id = null, $more = array()) { S::$said = $message; throw new Refused($status . ' ' . $code . (isset($more['order_number']) ? ' ' . $more['order_number'] : '')); }
function api_fail_not_found($what = '') { throw new Refused('404 not_found'); }
function api_request_method() { return S::$method; }
function api_dry_run_requested() { return S::$dry; }
function api_fail_server($message = '') { throw new Refused('500 server_error'); }
function pg_buyer($set = null) { return array('id' => S::$buyer); }
// The first step that writes.
function pg_stock_hold_release_left($order_id) { throw new Refused('refreshed'); }
function api_storefront_too_many($seconds, $message) { throw new Refused('429 rate_limited'); }
function pg_schema_has($table, $column = '') { return true; }
function pg_encryption_key_own() { return 'test-key'; }
function pg_payment_order_lock_name($order_id) { return "'cart " . (int) $order_id . "'"; }
function pg_order_under_payment($order_id, $io = array())
{
	// A payment found taken, as pg_order_under_payment_taken() goes on.
	if (S::$payment === 'paid') {
		return (isset($io['complete']) && ($io['complete'](array('id' => $order_id), array(), 'stripe')['status'] === 'refused')) ? 'open' : 'taken';
	}

	return S::$payment;
}
function pg_order_under_payment_sentence($own_account, $payment = '', $now = 0) { return ($own_account ? 'own ' : 'other ') . $payment . (($now > 0) ? ' now' : ''); }
function generate_order_reference_code() { static $n = 0; return 'NEW' . (++$n); }
function waf_rate_hits($subject, $scope, $window) { return S::$hits[$subject . $scope] ?? 0; }
function waf_rate_exceeded($subject, $scope, $limit, $window) { S::$hits[$subject . $scope] = waf_rate_hits($subject, $scope, $window) + 1; return S::$hits[$subject . $scope] > $limit; }

// The shopper of the customer token: "c2" is the account 2.
function api_storefront_shopper()
{
	$id = (int) substr(api_header('Pinegrap-Customer-Token'), 1);

	return array('kind' => ($id > 0) ? 'customer' : 'guest', 'user_id' => $id, 'contact_id' => $id * 10, 'order_id' => 0);
}

// No payment waits for the store here.
function api_storefront_cart_waiting($user_id) { return array(); }

// The website's rule for an account's cart: the newest open one with a line.
function pg_cart_saved_of_account($user_id)
{
	return api_row("SELECT id FROM orders WHERE user_id = " . (int) $user_id . " AND status = 'incomplete' AND EXISTS (SELECT 1 FROM order_items WHERE order_items.order_id = orders.id)
		ORDER BY last_modified_timestamp DESC, id DESC");
}

require_once __DIR__ . '/sqlite.php';
require_once __DIR__ . '/file_alone.php';
pg_test_file_alone(PG_FUNCTIONS_DIR . '/includes/api/storefront_cart.php', array('cart_ended_notices.php', 'liveform.class.php'));

function fresh()
{
	// A text: an older PDO cuts a function's whole number to 32 bits.
	S::$pdo = pg_test_sqlite(array('UNIX_TIMESTAMP' => function () { return '4000000001'; }));
	S::$pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, reference_code TEXT, user_id INT DEFAULT 0, contact_id INT DEFAULT 0, status TEXT DEFAULT 'incomplete',
		order_number INT, special_offer_code TEXT DEFAULT '', type TEXT DEFAULT 'online', market_id INT DEFAULT 0, last_modified_timestamp INT, transaction_id TEXT)");
	S::$pdo->exec('CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT)');
	// A time no clock has reached: nothing here runs out.
	$now = 4000000000;
	// 1 a guest's with a line, 2 a guest's without, 3 account 2's older cart,
	// 4 account 2's newest, 5 a guest's of somebody else.
	S::$pdo->exec("INSERT INTO orders (id, reference_code, user_id, last_modified_timestamp) VALUES (1, 'AAA', 0, $now), (2, 'BBB', 0, $now), (3, 'CCC', 2, $now - 50), (4, 'DDD', 2, $now - 5), (5, 'EEE', 0, $now)");
	S::$pdo->exec('INSERT INTO order_items (order_id) VALUES (1), (3), (4), (5)');
	S::$headers = array();
	S::$app = 7;
	S::$per_minute = 120;
	S::$address = 'a';
	S::$dry = false;
	S::$payment = 'free';
	S::$locked = array();
	S::$hits = array();
	S::$meanwhile = null;
}

function token($order_id, $code, $app = 7) { return api_storefront_cart_token($order_id, $code, 4000000000, $app, 'test-key'); }

function opens($cart, $customer = '', $required = true)
{
	S::$headers = array_filter(array('Pinegrap-Cart-Token' => $cart, 'Pinegrap-Customer-Token' => $customer));

	try {
		return api_storefront_cart_open($required)['order_id'];
	} catch (Refused $e) {
		return $e->getMessage();
	}
}

// SQLite gives numbers as texts before PHP 8.1.
function order($id)
{
	$row = S::$pdo->query('SELECT user_id, contact_id, reference_code FROM orders WHERE id = ' . (int) $id)->fetch(PDO::FETCH_NUM);

	return array((int) $row[0], (int) $row[1], $row[2]);
}

$out = array();

fresh();
$right = token(1, 'AAA');
$out['guest'] = opens($right);
$out['none'] = opens('');
$out['other_order'] = opens(preg_replace('/^ct1\.1\./', 'ct1.5.', $right));
$out['no_order'] = opens(token(99, 'AAA'));
$out['other_app'] = opens(token(1, 'AAA', 8));
$out['wrong_code'] = opens(token(1, 'AAB'));
$out['account_cart_by_token'] = opens(token(4, 'DDD'));

// The customer's own: the newest; none is none.
$out['customer'] = opens('', 'c2');
$out['customer_none'] = opens('', 'c3');
$out['customer_first_line'] = opens('', 'c3', false);
S::$pdo->exec("INSERT INTO orders (id, reference_code, user_id, last_modified_timestamp) VALUES (6, 'FFF', 3, 4000000000)");
$out['customer_empty'] = opens('', 'c3');

// A guest's cart beside a customer token.
fresh();
S::$dry = true;
$out['rehearsed'] = array(opens(token(1, 'AAA'), 'c2'), order(1));
S::$method = 'GET';
$out['read_with_dry_run'] = array(opens(token(1, 'AAA'), 'c2'), order(1));
S::$method = 'POST';
fresh();
S::$dry = false;
$out['joined'] = array(opens(token(1, 'AAA'), 'c2'), order(1), opens(token(1, 'AAA')), opens(token(1, 'AAA'), 'c3'), opens('', 'c2'));
$out['empty_gives_way'] = array(opens(token(2, 'BBB'), 'c2'), order(2));
fresh();
$out['empty_joins_who_has_none'] = array(opens(token(2, 'BBB'), 'c3'), order(2)[0]);

// Ordered, cancelled, a sale of the counter.
fresh();
S::$pdo->exec("UPDATE orders SET status = 'complete', order_number = 8123, user_id = 9 WHERE id = 1");
$out['ordered'] = opens(token(1, 'AAA'));
$out['ordered_guess'] = opens(token(1, 'AAB'));
S::$pdo->exec("UPDATE orders SET status = 'cancelled', order_number = 0 WHERE id = 1");
$out['cancelled'] = opens(token(1, 'AAA'));
S::$pdo->exec("UPDATE orders SET status = 'incomplete', type = 'local' WHERE id = 1");
$out['counter'] = opens(token(1, 'AAA'));

// Being paid, held by another call, changed while this one waited.
fresh();
S::$payment = 'open';
$out['being_paid'] = array(opens(token(1, 'AAA')), opens(token(1, 'AAA'), 'c2'), order(1)[0]);
// Why, to whose cart it is: the website's own sentence, asked with the
// payment the order holds and whether the shopper is its customer.
$out['paid_said'] = array();
foreach (array(array(4, 'c2'), array(1, '')) as $whose) {
	S::$pdo->exec("UPDATE orders SET transaction_id = 'unanswered-sage-1' WHERE id = " . $whose[0]);
	opens(($whose[1] === '') ? token(1, 'AAA') : '', $whose[1]);
	$out['paid_said'][] = S::$said;
}
S::$payment = 'paid';
$out['found_paid'] = opens(token(1, 'AAA'));
S::$payment = 'free';
S::$locked = array("SELECT GET_LOCK('cart 1', 10)");
$out['busy'] = opens(token(1, 'AAA'));
S::$locked = array();
S::$meanwhile = function () { S::$pdo->exec("UPDATE orders SET status = 'complete', order_number = 8124 WHERE id = 1"); };
$out['ordered_meanwhile'] = opens(token(1, 'AAA'));
fresh();
S::$meanwhile = function () { S::$pdo->exec("UPDATE orders SET user_id = 3, reference_code = 'ZZZ' WHERE id = 1"); };
$out['joined_meanwhile'] = opens(token(1, 'AAA'));

// 120 changes, then none; a rehearsal counts nothing.
fresh();
$allowed = 0;

try {
	for ($i = 0; $i < 130; $i++) {
		api_storefront_cart_limit(array('order_id' => 1, 'user_id' => 0));
		$allowed++;
	}
} catch (Refused $e) {
	$out['limit'] = array($allowed, $e->getMessage());
}

S::$dry = true;
api_storefront_cart_limit(array('order_id' => 5, 'user_id' => 0));
$out['rehearsal_counted'] = S::$hits['storefront:cart:5sfc'] ?? 0;

// $times codes that open nothing, or right ones; how many got past the limits.
function codes($times, $right, $before = null)
{
	$taken = 0;

	for ($i = 0; $i < $times; $i++) {
		if ($before !== null) {
			$before($i);
		}

		try {
			api_storefront_coupon_guard();

			if (!$right) {
				api_storefront_coupon_failed();
			}

			$taken++;
		} catch (Refused $e) {
			continue;
		}
	}

	return $taken;
}

fresh();
S::$dry = true;
$out['codes']['rehearsed'] = codes(140, false);
$out['codes']['right_after'] = codes(1, true);
S::$app = 8;
$out['codes']['other_application'] = codes(1, true);
fresh();
$out['codes']['many_carts'] = codes(140, false, function ($i) { S::$headers = array('Pinegrap-Cart-Token' => token(1 + $i % 5, 'X' . $i)); });
fresh();
$out['codes']['right_inside'] = array(codes(29, false), codes(5, true));
fresh();
$out['codes']['address_changed'] = codes(1000, false, function ($i) { S::$address = 'a' . $i; });
fresh();
S::$per_minute = 600;
$out['codes']['busier_application'] = codes(4000, false, function ($i) { S::$address = 'a' . $i; });

// Prices of a buyer are written on a cart of theirs alone.
foreach (array('guest_cart_guest' => array(1, 0), 'guest_cart_customer' => array(1, 2), 'own_cart' => array(4, 2), 'own_cart_guest' => array(4, 0), 'other_cart' => array(4, 3)) as $name => $case) {
	S::$buyer = $case[1];

	try {
		api_storefront_cart_refresh($case[0]);
	} catch (Refused $e) {
		$out['refresh'][$name] = $e->getMessage();
	}
}

// The schedule of recurring lines: products 1 and 2 have their own (2 with no
// period, first charged in three days), the shopper sets the one of 4,
// whose own first payment is in three days too.
function pg_order_item_active_sql($alias = '') { return " AND (" . (($alias !== '') ? $alias . '.' : '') . "saved_for_later = 0)"; }
function pg_calendar_days_later($days, $now = null) { return strtotime('+' . (int) $days . ' days', ($now === null) ? time() : $now); }
function pg_widget_load($family) { require_once PG_FUNCTIONS_DIR . '/includes/fn/widgets_' . $family . '.php'; }

S::$pdo->exec('DROP TABLE order_items');
S::$pdo->exec("CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, product_id INT, saved_for_later INT DEFAULT 0,
	recurring_payment_period TEXT DEFAULT '', recurring_number_of_payments INT DEFAULT 0, recurring_start_date TEXT DEFAULT '0000-00-00')");
S::$pdo->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, recurring INT, payment_period TEXT, number_of_payments INT, start INT, recurring_schedule_editable_by_customer INT)');
S::$pdo->exec("INSERT INTO products VALUES (1, 1, 'Yearly', 5, 0, 0), (2, 1, '', 0, 3, 0), (3, 0, 'Weekly', 9, 9, 0), (4, 1, 'Weekly', 0, 3, 1)");
S::$pdo->exec("INSERT INTO order_items (id, order_id, product_id) VALUES (1, 1, 1), (2, 1, 2), (3, 1, 3), (4, 1, 4), (6, 5, 1)");
S::$pdo->exec("INSERT INTO order_items VALUES (5, 1, 4, 0, 'Quarterly', 2, '2001-01-01'), (7, 1, 1, 0, 'Yearly', 5, '2001-01-01'), (8, 1, 1, 1, '', 0, '0000-00-00'), (9, 1, 4, 0, 'Quarterly', 2, '2999-01-01')");
api_storefront_cart_schedules(1);

foreach (S::$pdo->query('SELECT id, recurring_payment_period, recurring_number_of_payments, recurring_start_date FROM order_items ORDER BY id')->fetchAll(PDO::FETCH_NUM) as $row) {
	$days = array(date('Y-m-d') => 'today', date('Y-m-d', strtotime('+3 days')) => 'in 3 days');
	$out['schedules'][$row[0]] = $row[1] . ' ' . $row[2] . ' ' . ($days[$row[3]] ?? $row[3]);
}

echo json_encode($out);
