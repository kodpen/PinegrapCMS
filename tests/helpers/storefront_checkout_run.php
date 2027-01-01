<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Sends the checkout's calls of the storefront API to their handlers over an
 * in-memory SQLite copy of orders, with the code that opens a cart as it is,
 * and prints each answer with what the order holds then, as JSON. A process
 * of its own, because the stand-ins take names the test runner has. Usage:
 * php storefront_checkout_run.php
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
define('ECOMMERCE_SHIPPING', true);
define('ECOMMERCE_TAX', true);

$_SESSION = array();

class Answered extends Exception {}

class S
{
	public static $pdo;
	public static $headers = array();
	public static $dry = false;
	public static $payment = 'free';
	public static $locked = false;
	public static $changes = 0;
	public static $checks = 0;
	public static $steps = array();
	public static $says = array();
	public static $mark = null;
}

function api_row($sql) { $row = S::$pdo->query($sql)->fetch(PDO::FETCH_ASSOC); return $row ? $row : null; }
function api_rows($sql) { return S::$pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC); }
function api_exec($sql) { S::$changes++; return S::$pdo->exec($sql); }
function api_value($sql)
{
	if (strpos($sql, 'GET_LOCK') !== false) {
		return S::$locked ? '0' : '1';
	}

	// The account's e-mail address.
	if (strpos($sql, 'user.user_email') !== false) {
		return (strpos($sql, "user_id = '2'") !== false) ? 'own@example.com' : null;
	}

	if (strpos($sql, 'FROM countries') !== false) {
		return (preg_match("/code = '(US|DE|FR|TR)'/i", $sql, $code) === 1) ? strtoupper($code[1]) : null;
	}

	$value = S::$pdo->query($sql)->fetchColumn();

	return ($value === false) ? null : $value;
}
function db_q($sql, $params) { S::$changes++; return S::$pdo->prepare($sql)->execute($params); }
function output_error($text) { throw new Answered('500 ' . $text); }
function escape($value) { return str_replace("'", "''", (string) $value); }
function h($text) { return htmlspecialchars((string) $text, ENT_QUOTES); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function api_header($name) { return S::$headers[$name] ?? ''; }
function api_request_method() { return 'POST'; }
function api_current_app() { return array('id' => 7, 'rate_limit_per_min' => 120); }
function api_extra_headers($name, $value) {}
function api_dry_run_requested() { return S::$dry; }
function api_dry_run_stop($would, $resource, $detail = array()) { if (S::$dry) { throw new Answered('rehearsed ' . $would); } }
function api_fail($status, $code, $message, $field = null, $errors = null, $id = null, $more = array()) { throw new Answered($status . ' ' . $code . (($field !== null) ? ' ' . $field : '')); }
function api_fail_not_found($what = '') { throw new Answered('404 not_found'); }
function api_fail_validation($message, $field = null) { throw new Answered('422 ' . $field); }
function api_field_error($field, $code, $message) { return array('field' => $field, 'code' => $code); }
function api_fail_field_errors($errors) { throw new Answered('422 ' . implode(',', array_column($errors, 'field'))); }
function api_fail_text_too_long($field, $value, $length) { if (mb_strlen($value) > $length) { throw new Answered("422 " . $field); } }
function pg_tax_number_length() { return 32; }
function waf_rate_hits($subject, $scope, $window) { return 0; }
function waf_rate_exceeded($subject, $scope, $limit, $window) { return false; }
function pg_schema_has($table, $column = '') { return true; }
function pg_encryption_key_own() { return 'test-key'; }
function pg_payment_order_lock_name($order_id) { return "'cart " . (int) $order_id . "'"; }
function pg_order_under_payment($order_id, $io = array()) { return S::$payment; }
function pg_order_under_payment_sentence($own_account, $payment = '', $now = 0) { return 'paid for'; }
function generate_order_reference_code() { static $n = 0; return 'NEW' . (++$n); }
function pg_order_item_active_sql($table = 'order_items') { return ' AND (saved_for_later = 0)'; }
function pg_cart_saved_touch($order_id) {}
function pg_buyer($set = null) { static $buyer = null; $buyer = ($set === null) ? $buyer : $set; return $buyer; }
function api_ok($data, $status = 200) { throw new Answered((string) $status); }
function pg_market_cart_place($set) {}
// The first step of the answer: the call was taken.
function pg_stock_hold_release_left($order_id) { throw new Answered('taken'); }
function db_item($sql) { return api_row($sql); }
function pg_checkout_tax_number($number, $country) { return trim($number); }

// The EU's service knows FRGOOD and not FRBAD; what it says lands on the order
// in the website's own step.
function pg_erp_store_country() { return 'DE'; }
function pg_vat_order_ready() { return true; }
function pg_vat_order_id($order_id) { return (string) api_value('SELECT vat_id FROM orders WHERE id = ' . (int) $order_id); }
function pg_vat_checkout_applies($number, $country, $site) { return ($number !== '') && ($country === 'FR'); }
function pg_vat_check($number, $options) { S::$checks++; return array('known' => $number === 'FRGOOD'); }
function pg_vat_exempt_decision($check, $country, $site) { return array(); }
function pg_vat_checkout_outcome($check, $decision) { return array('error' => $check['known'] ? '' : 'Unknown'); }
function pg_tax_exempt_box_start($order) { return (((string) $order['tax_exempt'] === '1') && ($order['vat_id'] === '')) ? '1' : ''; }
function pg_vat_checkout_notices_take($form) { return array(); }
function pg_vat_checkout_apply($form, $asked, $order_id)
{
	S::$mark = $asked ? array('by' => 'hand') : array('by' => 'no');
	$known = ($form->get_field_value('billing_country') === 'FR') && ($form->get_field_value('tax_number') === 'FRGOOD');
	S::$pdo->exec("UPDATE orders SET vat_id = '" . ($known ? 'FRGOOD' : '') . "' WHERE id = " . (int) $order_id);

	return $known ? 1 : $asked;
}

// The tax of the order's lines; each step is noted.
function pg_ship_to_active_sql() { return ''; }
function pg_express_order_tax_addresses($ship_tos, $billing, $other) { return array(); }
function pg_vat_order_recheck($order_id) { S::$steps[] = 'vat'; return S::$says['vat'] ?? ''; }
function pg_checkout_exempt_settle($order_id) { S::$steps[] = 'settle'; return S::$says['settle'] ?? ''; }
function pg_checkout_exempt_open($order_id, $form) { S::$steps[] = 'open'; }
function pg_checkout_exempt_mark($order_id, $mark = null) { S::$mark = ($mark === null) ? S::$mark : ($mark ? $mark : null); return S::$mark; }
function pg_express_order_tax_pass($order_id, $ship_tos, $billing, $other) { S::$steps[] = 'taxed'; }
function validate_email_address($text) { return strpos($text, '@') !== false; }
function pg_place_city_fix($country, $state, $city) { return $city; }
function pg_ship_to_address_needs($country) { return array('state' => ($country === 'US'), 'zip_code' => ($country !== '')); }
function api_storefront_shopper()
{
	$id = (int) substr(api_header('Pinegrap-Customer-Token'), 1);

	return array('kind' => ($id > 0) ? 'customer' : 'guest', 'user_id' => $id, 'contact_id' => $id * 10, 'order_id' => 0);
}
function api_storefront_cart_waiting($user_id) { return array(); }
function pg_cart_saved_of_account($user_id) { return api_row('SELECT id FROM orders WHERE user_id = ' . (int) $user_id . " AND status = 'incomplete' ORDER BY id DESC"); }

// The lengths and the phone number are the form's own check's.
class liveform
{
	private $values = array();
	public function __construct($name) {}
	public function assign_field_value($field, $value) { $this->values[$field] = $value; }
	public function get_field_value($field) { return $this->values[$field] ?? ''; }
	public function field_error_texts() { return ($this->values['phone_number'] === 'abc') ? array('phone_number' => 'Phone') : array(); }
	public function remove() {}
}
function pg_address_liveform_lengths($form) {}
function pg_address_required_error($slot, $country) { return $slot . ' is required.'; }

require_once __DIR__ . '/sqlite.php';
require_once __DIR__ . '/file_alone.php';
pg_test_file_alone(PG_FUNCTIONS_DIR . '/includes/api/storefront_cart.php', array('cart_ended_notices.php', 'liveform.class.php'));
pg_test_file_alone(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_cart_shipping.php', array('liveform.class.php'));
pg_test_file_alone(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_checkout.php', array('liveform.class.php', 'tax_exemption_box.php'));
require_once PG_FUNCTIONS_DIR . '/includes/fn/order_tax_number.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/order_billing.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/order_note.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/country_states.php';

function fresh()
{
	S::$pdo = pg_test_sqlite(array('UNIX_TIMESTAMP' => function () { return '4000000001'; }));
	$columns = implode(' TEXT, ', pg_order_billing_columns()) . ' TEXT';
	S::$pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, reference_code TEXT, user_id INT DEFAULT 0, contact_id INT DEFAULT 0, status TEXT DEFAULT 'incomplete', order_number INT,
		special_offer_code TEXT DEFAULT '', type TEXT DEFAULT 'online', market_id INT DEFAULT 1, currency_code TEXT DEFAULT 'EUR', last_modified_timestamp INT, " . $columns . ",
		po_number TEXT, tax_number TEXT DEFAULT '', tax_office TEXT DEFAULT '', notes TEXT, tax_exempt INT DEFAULT 0, vat_id TEXT DEFAULT '', billing_complete INT DEFAULT 1, transaction_id TEXT)");
	S::$pdo->exec('CREATE TABLE order_items (id INTEGER PRIMARY KEY, order_id INT, product_id INT, product_name TEXT, saved_for_later INT DEFAULT 0)');
	S::$pdo->exec('CREATE TABLE countries (id INT, code TEXT)');
	S::$pdo->exec('CREATE TABLE states (id INT, country_id INT, code TEXT, name TEXT)');
	S::$pdo->exec("INSERT INTO countries VALUES (1, 'US'), (2, 'DE')");
	S::$pdo->exec("INSERT INTO states VALUES (1, 1, 'TX', 'Texas'), (2, 1, 'CA', 'California')");
	S::$pdo->exec('CREATE TABLE contacts (id INT, member_id TEXT, expiration_date TEXT)');
	// 1 a guest's; 2 a guest's whose one line waits; 3 the account 2's; 4 another guest's, its checkout under way.
	S::$pdo->exec("INSERT INTO orders (id, reference_code, user_id, last_modified_timestamp) VALUES (1, 'AAA', 0, 4000000000), (2, 'BBB', 0, 4000000000), (3, 'CCC', 2, 4000000000), (4, 'DDD', 0, 4000000000)");
	S::$pdo->exec("UPDATE orders SET billing_email_address = 'other@example.com' WHERE id = 4");
	S::$pdo->exec('INSERT INTO order_items (order_id, saved_for_later) VALUES (1, 0), (2, 1), (3, 0), (4, 0)');
	S::$headers = array('Pinegrap-Cart-Token' => token(1, 'AAA'));
	S::$dry = false;
	S::$payment = 'free';
	S::$locked = false;
}

function token($order_id, $code) { return api_storefront_cart_token($order_id, $code, 4000000000, 7, 'test-key'); }

// The answer of a call, whether it changed anything, and the columns asked for.
function sent($call, $params, $columns = array(), $order_id = 1)
{
	S::$changes = 0;

	try {
		call_user_func('api_storefront_checkout_' . $call, $params);
		$answer = '';
	} catch (Answered $e) {
		$answer = $e->getMessage();
	}

	$row = S::$pdo->query('SELECT * FROM orders WHERE id = ' . (int) $order_id)->fetch(PDO::FETCH_ASSOC);
	$held = array();

	foreach ($columns as $column) {
		$held[] = (string) $row[$column];
	}

	return array($answer, S::$changes > 0, $held);
}

$out = array();
$address = array('billing_country', 'billing_state', 'billing_zip_code', 'billing_city');

// Starting one: an e-mail address, and something to buy.
fresh();
$out['no_email'] = sent('create', array('first_name' => 'Ann'));
$out['get_before'] = sent('get', array());
$out['update_before'] = sent('update', array('email' => 'a@example.com'));
$out['bad'] = sent('create', array('email' => 'nobody', 'country' => 'US', 'phone' => 'abc'), array('billing_email_address'));
$out['bad_country'] = sent('create', array('email' => 'a@example.com', 'country' => 'ZZ'), array('billing_email_address'));
S::$dry = true;
$out['rehearsed'] = sent('create', array('email' => 'a@example.com'), array('billing_email_address'));
S::$dry = false;
$out['created'] = sent('create', array('email' => ' a@example.com ', 'note' => "Ring <b>twice</b>", 'country' => 'us', 'state' => 'TX', 'zip' => '78701', 'po_number' => 'P1'),
	array('billing_email_address', 'notes', 'billing_country', 'billing_state', 'po_number', 'billing_complete'));
S::$dry = true;
$out['rehearsed_again'] = sent('create', array('email' => 'b@example.com'), array('billing_email_address'));
S::$dry = false;
$out['get'] = sent('get', array());

// What is not sent stays; a new country takes the state and the zip code.
$out['one_field'] = sent('update', array('city' => 'Austin'), $address);
$out['same_country'] = sent('update', array('country' => 'US'), $address);
$out['new_country'] = sent('update', array('country' => 'DE', 'zip' => '53111'), $address);
$out['cleared'] = sent('update', array('city' => '', 'note' => ''), array('billing_city', 'notes', 'billing_country'));
$out['email_kept'] = sent('update', array('email' => ''), array('billing_email_address'));
$out['market'] = sent('update', array('country' => 'US'), array('market_id', 'currency_code'));

// A state is one of its country's, by its code or its name.
$out['state_unknown'] = sent('update', array('state' => 'Nowhere'), $address);
$out['state_named'] = sent('update', array('state' => 'texas'), $address);
$out['state_coded'] = sent('update', array('state' => 'ca'), $address);
$out['state_unlisted'] = sent('update', array('country' => 'DE', 'state' => 'Bayern'), $address);

// A tax exemption is for the country it was given for.
S::$pdo->exec("UPDATE orders SET tax_exempt = 1, vat_id = 'DE1', billing_country = 'DE' WHERE id = 1");
$out['exempt_city'] = sent('update', array('city' => 'Bonn'), array('tax_exempt', 'vat_id'));
$out['exempt_moved'] = sent('update', array('country' => 'US'), array('tax_exempt', 'vat_id'));

// The tax number: its form, what the EU's service says, and its office.
fresh();
$tax = array('tax_number', 'tax_office', 'vat_id', 'tax_exempt');
sent('create', array('email' => 'a@example.com', 'country' => 'TR'));
$out['tax_form'] = sent('update', array('tax_number' => '12'), $tax);
$out['tax_kept'] = sent('update', array('tax_number' => '1234567890', 'tax_office' => 'Moda'), $tax);
$out['tax_new_number'] = sent('update', array('tax_number' => '1234567891'), $tax);
sent('update', array('country' => 'FR', 'tax_number' => ''));
$out['vat_unknown'] = sent('update', array('tax_number' => 'FRBAD'), $tax);
S::$checks = 0;
S::$dry = true;
$out['vat_rehearsed'] = array(sent('update', array('tax_number' => 'FRBAD'), $tax), S::$checks);
S::$dry = false;
$out['vat_known'] = sent('update', array('tax_number' => 'FRGOOD'), $tax);
$out['vat_then_unknown'] = sent('update', array('tax_number' => 'FRBAD'), $tax);
S::$checks = 0;
$out['vat_not_asked_again'] = array(sent('update', array('city' => 'Lyon'), $tax), S::$checks);
$out['vat_moved'] = sent('update', array('country' => 'DE'), $tax);
$out['mark_moved'] = S::$mark;
$out['exempt_said'] = sent('update', array('tax_exempt' => true), $tax);

$out['mark_said'] = S::$mark;

// What an exemption stands on is asked again before the tax is taken.
S::$pdo->exec('CREATE TABLE ship_tos (id INT, order_id INT, country TEXT, state TEXT)');

foreach (array('holds' => array(), 'vat' => array('vat' => 'V < 1'), 'certificate' => array('settle' => 'C'), 'rehearsed' => array()) as $name => $says) {
	S::$steps = array();
	S::$says = $says;
	S::$dry = ($name === 'rehearsed');
	$told = api_storefront_checkout_tax(1, api_storefront_checkout_row(1));
	$out['tax_taken'][$name] = array(S::$steps, array_map(function ($row) { return $row['type'] . ' ' . $row['code'] . ' ' . $row['message']; }, (array) $told));
}

S::$dry = false;

// Nobody else's, not while it is paid for, held or ordered.
$calls = array('create' => array('email' => 'x@example.com'), 'get' => array(), 'update' => array('email' => 'x@example.com'));
$at = array(
	'no_token'   => function () { S::$headers = array(); },
	'forged'     => function () { S::$headers = array('Pinegrap-Cart-Token' => str_replace('ct1.1.', 'ct1.4.', token(1, 'AAA'))); },
	'account'    => function () { S::$headers = array('Pinegrap-Cart-Token' => token(3, 'CCC')); },
	'being_paid' => function () { S::$payment = 'open'; },
	'held'       => function () { S::$locked = true; },
	'ordered'    => function () { S::$pdo->exec("UPDATE orders SET status = 'complete', order_number = 9 WHERE id = 1"); }
);

foreach ($at as $name => $sets) {
	foreach ($calls as $call => $params) {
		fresh();
		S::$pdo->exec("UPDATE orders SET billing_email_address = 'a@example.com' WHERE id = 1");
		$sets();
		$out['refused'][$name][$call] = array_slice(sent($call, $params), 0, 2);
	}
}

// Nothing to buy: every line waits.
fresh();
S::$headers = array('Pinegrap-Cart-Token' => token(2, 'BBB'));
$out['empty'] = sent('create', array('email' => 'a@example.com'), array('billing_email_address'), 2);

// A customer's e-mail address is the account's, unless one is sent.
fresh();
S::$headers = array('Pinegrap-Customer-Token' => 'c2');
$out['customer'] = sent('create', array(), array('billing_email_address'), 3);
$out['customer_again'] = sent('create', array('email' => 'work@example.com'), array('billing_email_address'), 3);
$out['customer_kept'] = sent('create', array(), array('billing_email_address'), 3);

// A guest who types an account's e-mail address stays a guest.
fresh();
$out['guest_of_known_email'] = sent('create', array('email' => 'own@example.com'), array('billing_first_name', 'billing_address_1', 'billing_phone_number'));

echo json_encode($out);
