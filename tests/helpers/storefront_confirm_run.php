<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Sends the storefront API's confirm to its handler with the code that opens
 * and holds a cart as it is, over an in-memory SQLite copy of orders. What
 * the checkout answers, what the checks find and the completion are played
 * here, each noted in the order it is asked. Prints the answers as JSON. A
 * process of its own, because the stand-ins take names the test runner has.
 * Usage: php storefront_confirm_run.php
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace Confirm;

use Exception;
use PDO;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');
define('PG_API_ENTRY', true);
define('PG_FUNCTIONS_DIR', '');
define('ECOMMERCE_SHIPPING', true);
define('PG_CART_SAVED_LIFETIME', 1000);
require_once __DIR__ . '/sqlite.php';

$_SESSION = array();

class Answered extends Exception {}

class S
{
	public static $pdo;
	public static $steps = array();
	public static $says = array();
	public static $headers = array();
	public static $dry = false;
	public static $while_waiting = null;
}

class liveform
{
	public $errors = array();
	public $notices = array();
	public function __construct($name) {}
	public function get_errors() { return $this->errors; }
	public function get_notices() { return $this->notices; }
	public function remove() {}
}

function said($step, $answer = null) { S::$steps[] = $step; return S::$says[$step] ?? $answer; }

// The API around the handler.
function api_row($sql) { $row = S::$pdo->query($sql)->fetch(PDO::FETCH_ASSOC); return $row ? $row : null; }
function api_exec($sql) { return S::$pdo->exec($sql); }
function api_value($sql)
{
	// Another call may hold the cart; what it does ends before this one goes on.
	if (strpos($sql, 'GET_LOCK') !== false) {
		if (S::$while_waiting !== null) {
			$other = S::$while_waiting;
			S::$while_waiting = null;
			$other();
		}

		return '1';
	}

	if (strpos($sql, 'gift_card_short') !== false) {
		return S::$says['short'] ?? '0';
	}

	return S::$pdo->query($sql)->fetchColumn();
}
function api_fail($status, $code, $message, $field = null, $errors = null, $id = null, $more = array())
{
	throw new Answered($status . ' ' . $code . (($field !== null) ? ' ' . $field : '') . (isset($more['totals']) ? ' total ' . $more['totals']['total'] : '') . (isset($more['order_number']) ? ' number ' . $more['order_number'] : ''));
}
function api_fail_not_found($what = '') { throw new Answered('404'); }
function api_fail_validation($message, $field) { throw new Answered('422 ' . $field); }
function api_ok($data, $status = 200) { throw new Answered($status . ' ' . $data['order_number'] . ' ' . $data['payment_status'] . ' ' . ($data['payment_method'] ?? '-') . (isset($data['next_action']) ? ' ' . $data['next_action']['type'] . ' ' . $data['next_action']['url'] : '')); }
function api_dry_run_stop($would, $resource, $detail) { if (S::$dry) { throw new Answered('rehearsed ' . $would); } }
function api_dry_run_requested() { return S::$dry; }
function api_request_method() { return 'POST'; }
function api_header($name) { return S::$headers[$name] ?? ''; }
function api_extra_headers($name, $value) {}
function api_current_app() { return array('id' => 7, 'api_key' => 'pg_live_7'); }
function api_storefront_shopper() { return array('kind' => 'guest', 'user_id' => 0, 'contact_id' => 0, 'order_id' => 0); }
function api_storefront_stated_address($address) { return $address; }
function waf_rate_exceeded() { return false; }
function waf_rate_hits() { return 0; }
function waf_ip_is_allowed($address) { return false; }
function waf_ip_is_blocked($address) { return $address === '9.9.9.9'; }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function pg_schema_has() { return true; }
function pg_encryption_key_own() { return 'key'; }
function pg_payment_order_lock_name($order_id) { return "'cart'"; }
function pg_order_under_payment($order_id, $io) { return S::$says['payment'] ?? 'free'; }
function pg_buyer($set = null) { return array('id' => 0); }
function pg_market_cart_place($set) {}

// The checkout, as storefront_checkout.php answers it.
function api_storefront_checkout_open() { return api_storefront_cart_open(); }
function api_storefront_checkout_row($order_id) { return array('billing_email_address' => 'a@example.com'); }
function api_storefront_checkout_started($order) { return true; }
function api_storefront_checkout_state($order_id, $messages = array(), $credit = true)
{
	S::$steps[] = 'state' . ($credit ? '' : ' without credit');
	$total = S::$says['total'] ?? 100;

	return array('missing' => S::$says['missing'] ?? array(), 'messages' => array_merge($messages, S::$says['messages'] ?? array()), 'payment_required' => $total > 0, 'currency' => 'EUR', 'email' => 'a@example.com',
		'totals' => array('subtotal' => 90, 'discount' => 0, 'tax' => 10, 'shipping' => 0, 'gift_card' => 100 - $total, 'total' => $total));
}
function api_storefront_payment_rows($order_id, $checkout)
{
	return array(array('method' => 'Offline Payment', 'kind' => S::$says['kind'] ?? 'offline', 'message' => null), array('method' => 'PayPal Checkout', 'kind' => 'redirect', 'message' => null));
}
function api_storefront_payment_services() { return S::$says['services'] ?? \api_storefront_payment_services(); }
function pg_payment_order_driver($method) { return ($method === 'PayPal Checkout') ? 'paypal' : ''; }
function pg_storefront_payment_drivers() { return array('paypal' => '', 'pay_with_iyzico' => ''); }
function api_storefront_shopper_address() { return '5.6.7.8'; }
function api_return_hosts_of($app_id, $api_key) { return array('app.example.com'); }
function api_return_address_check($address, $hosts, $api_key) { return \api_return_address_check($address, $hosts, $api_key); }
function pg_storefront_payment_start($order_id, $totals, $method, $driver, $acceptance, $buyer, $return)
{
	S::$steps[] = 'started ' . $totals['total'] . ' ' . $driver . ' ' . $acceptance . ' ' . $buyer['ip'] . ' to ' . $return;

	return S::$says['start'] ?? array('url' => 'https://service.example/pay', 'error' => '');
}
function pg_legal_document_labels() { return array('preinfo' => 'P', 'contract' => 'C', 'kvkk' => 'K'); }
function pg_legal_document_types() { return array('preinfo' => 'P', 'contract' => 'C'); }
function pg_legal_documents_enabled() { return S::$says['documents'] ?? true; }
function pg_legal_kvkk_enabled() { return true; }

// What the website asks between its button and the payment.
function pg_base_move_sale_held() { return S::$says['moving'] ?? false; }
function pg_base_move_sale_text() { return ''; }
function pg_base_move_cart_confirm($order_id) { said('base'); }
function pg_cart_tax_rule_notices($order_id) { said('tax rule'); }
function pg_cart_checkout_shipping_check($order_id) { return said('shipping', array()); }
function pg_credit_checkout_choose($order_id, $use) {}
function pg_credit_checkout_sync($order_id) {}
function pg_order_gift_cards_applied($order_id) { return array(); }
function pg_order_gift_card_use_lock($cards) { return said('cards', true); }
function pg_cart_shipping_change_text($change) { return $change; }
function pg_order_lines_sql() { return 'SELECT id FROM orders WHERE id = ?'; }
function db_q($sql, $params) { return new \ArrayObject(); }
function mysqli_fetch_assoc($result) { return null; }
function pg_order_lines_check($order_id, $lines, $form) { $form->notices = said('lines', array()); }
function pg_order_total_refusal(array $amounts) { return (max($amounts) > 2147483647) ? 'too large' : ''; }
function pg_order_uses_check($order_id, $form) { $form->errors = said('uses', array()); }
function pg_order_stock_hold_check($order_id, $form) { $form->notices = said('hold', array()); }
function pg_stock_hold_release($order_id) { said('hold freed'); }
function update_order_item_prices() { said('priced'); }
function apply_offers_to_cart() {}
function pg_order_placing_contact($order_id, $user_id, $contact_id, $opt_in) { said('contact, ' . json_encode($opt_in)); }
function pg_market_cart_seal($order_id) { said('sealed'); }
function pg_order_placing_acceptance($order_id, $accepted, $address) { return implode(',', $accepted) . ' ' . $address; }
function pg_order_placing_complete($order_id, $totals, $method, $acceptance, $address)
{
	S::$steps[] = 'placed ' . $totals['total'] . ' ' . $method . ' ' . $acceptance;

	if (S::$pdo->exec("UPDATE orders SET status = 'complete', order_number = " . (1000 + $order_id) . " WHERE (id = " . (int) $order_id . ") AND (status = 'incomplete')") < 1) {
		return array('status' => 'nothing');
	}

	return S::$says['complete'] ?? array('status' => 'completed', 'order_number' => 1000 + $order_id);
}

// The switch as it stands, and the check of a return address.
require_once dirname(__DIR__, 2) . '/pinegrap/includes/api/return_hosts.php';
preg_match('/^function api_storefront_payment_services\(\) \{.*?^\}/ms', (string) file_get_contents(dirname(__DIR__, 2) . '/pinegrap/includes/api/resources/storefront_checkout_pay.php'), $switch);
eval(str_replace("\r", '', $switch[0]));

// The files as they are, in this namespace; what they load is played above.
foreach (array('storefront_cart', 'resources/storefront_confirm_page', 'resources/storefront_confirm') as $file) {
	$source = (string) file_get_contents(dirname(__DIR__, 2) . '/pinegrap/includes/api/' . $file . '.php');
	$source = (string) preg_replace('/^\s*require_once\([^;]*;\r?$/m', '', $source);
	eval('namespace Confirm;' . substr($source, 5));
}

function fresh(array $says = array())
{
	S::$pdo = pg_test_sqlite();
	S::$pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, reference_code TEXT, user_id INT DEFAULT 0, contact_id INT DEFAULT 0, status TEXT DEFAULT 'incomplete', order_number INT DEFAULT 0, special_offer_code TEXT DEFAULT '', type TEXT DEFAULT 'online', market_id INT DEFAULT 0)");
	S::$pdo->exec("INSERT INTO orders (id, reference_code) VALUES (1, 'AAA')");
	S::$steps = array();
	S::$says = $says;
	S::$dry = false;
	S::$while_waiting = null;
	S::$headers = array('Pinegrap-Cart-Token' => api_storefront_cart_token(1, 'AAA', time(), 7, 'key'));
}

function sent(array $params = array())
{
	try {
		api_storefront_checkout_confirm($params + array('total' => 100, 'method' => 'Offline Payment', 'accepted_documents' => array('preinfo', 'contract')));
	} catch (Answered $e) {
		return $e->getMessage();
	}

	return '';
}

function asked(array $says = array(), array $params = array())
{
	fresh($says);

	return array(sent($params), S::$steps);
}

$out = array(
	'placed'          => asked(),
	'answered'        => asked(array(), array('opt_in' => true, 'accepted_documents' => array('contract', 'preinfo', 'kvkk', 'x'), 'use_store_credit' => false)),
	'nothing due'     => asked(array('total' => 0), array('total' => 0, 'method' => 'PayPal Checkout')),
	'card fell short' => asked(array('total' => 0, 'short' => '5'), array('total' => 0)),
	'no documents'    => asked(array('documents' => false), array('accepted_documents' => array())),
);

// A service's own page, as if the service were offered already.
$page = array('method' => 'PayPal Checkout', 'return_address' => 'https://app.example.com/done?x=1');
$out['page'] = array(
	'started'       => asked(array('services' => array('paypal')), $page),
	'no address'    => asked(array('services' => array('paypal')), array('return_address' => null) + $page),
	'other host'    => asked(array('services' => array('paypal')), array('return_address' => 'https://evil.example/') + $page),
	'not started'   => asked(array('services' => array('paypal'), 'start' => array('url' => '', 'error' => 'no')), $page),
	'other service' => asked(array('services' => array('stripe')), $page),
	'as it stands'  => asked(array(), $page),
);

$refusals = array(
	'moving'         => array(array('moving' => true), array()),
	'missing'        => array(array('missing' => array(array('field' => 'city', 'message' => 'm'))), array()),
	'error'          => array(array('messages' => array(array('type' => 'info', 'message' => 'i'), array('type' => 'error', 'message' => 'e'))), array()),
	'warning'        => array(array('messages' => array(array('type' => 'warning', 'message' => 'w'))), array()),
	'higher'         => array(array('total' => 101), array()),
	'lower'          => array(array('total' => 99), array()),
	'past the top'   => array(array('total' => 2147483648), array('total' => 2147483648)),
	'shipping'       => array(array('shipping' => array(4 => 'closed')), array()),
	'card in use'    => array(array('cards' => false), array()),
	'no method'      => array(array(), array('method' => null)),
	'other method'   => array(array(), array('method' => 'Beads')),
	'service method' => array(array(), array('method' => 'PayPal Checkout')),
	'code by SMS'    => array(array('kind' => 'website'), array()),
	'not accepted'   => array(array(), array('accepted_documents' => array('preinfo'))),
	'lines'          => array(array('lines' => array('gone')), array()),
	'uses'           => array(array('uses' => array('limit')), array()),
	'hold'           => array(array('hold' => array('short')), array()),
);

foreach ($refusals as $name => $case) {
	$out['refused'][$name] = asked($case[0], $case[1]);
	$out['refused'][$name][] = S::$pdo->query('SELECT status FROM orders')->fetchColumn();
}

fresh();
S::$headers['Pinegrap-Shopper-Address'] = '9.9.9.9';
$out['blocked'] = sent();
fresh();
S::$dry = true;
$out['rehearsed'] = array(sent(), S::$steps);

// Two calls of one cart: the second comes while the first still works, waits
// for it at the lock and finds the cart ordered. And one after the other.
fresh();
S::$while_waiting = function () use (&$out) { $out['two at once'][] = sent(); };
$out['two at once'][] = sent();
$out['two at once'][] = count(preg_grep('/^placed/', S::$steps));
fresh();
$out['one after the other'] = array(sent(), sent(), count(preg_grep('/^placed/', S::$steps)));

// The write found the order taken: nothing is placed twice.
$out['taken at the write'] = asked(array('complete' => array('status' => 'nothing')));

// The retry's token names the cart it ordered; a wrong or another one names nothing.
function named($ordered)
{
	try {
		$order = api_storefront_cart_of_token($ordered);

		return ($order === null) ? null : (int) $order['id'];
	} catch (Answered $e) {
		return $e->getMessage();
	}
}

fresh();
sent();
$out['token'] = array(named(true), named(false));
S::$headers['Pinegrap-Cart-Token'] = api_storefront_cart_token(1, 'BBB', time(), 7, 'key');
$out['token'][] = named(true);
fresh();
S::$headers['Pinegrap-Cart-Token'] = api_storefront_cart_token(1, 'AAA', time() - api_storefront_cart_lifetime() - 60, 7, 'key');
$out['token'][] = named(true);

echo json_encode($out);
