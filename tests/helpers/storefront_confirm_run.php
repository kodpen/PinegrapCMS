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
require_once dirname(__DIR__, 2) . '/pinegrap/includes/api/storefront_pay.php';
require_once dirname(__DIR__, 2) . '/pinegrap/includes/api/return_hosts.php';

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
function api_ok($data, $status = 200) { if (!isset($data['order_number'])) { throw new Answered($status . ' ' . json_encode($data)); } throw new Answered($status . ' ' . $data['order_number'] . ' ' . $data['payment_status'] . ' ' . ($data['payment_method'] ?? '-')); }
function api_dry_run_stop($would, $resource, $detail) { if (S::$dry) { throw new Answered('rehearsed ' . $would); } }
function api_dry_run_requested() { return S::$dry; }
function api_request_method() { return 'POST'; }
function api_header($name) { return S::$headers[$name] ?? ''; }
function api_extra_headers($name, $value) {}
function api_current_app() { return array('id' => 7, 'api_key' => 'pg_live_x'); }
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
function pg_order_under_payment($order_id, $io, $ask_again = false)
{
	if ((S::$says['payment'] ?? '') !== 'paid') {
		return S::$says['payment'] ?? 'free';
	}

	// A payment found taken: without a stand-in the site's own completion.
	S::$steps[] = $ask_again ? 'service asked' : 'kept answer';

	if (isset($io['complete'])) {
		return ($io['complete'](array('id' => $order_id), array(), 'stripe')['status'] === 'completed') ? 'taken' : 'open';
	}

	S::$pdo->exec("UPDATE orders SET status = 'complete', order_number = 1001 WHERE id = " . (int) $order_id);

	return 'taken';
}
function pg_order_under_payment_sentence($own_account, $payment = '', $now = 0) { return 'paid for'; }
function api_storefront_checkout_unsupported($order_id) { return S::$says['gift card line'] ?? array(); }
function pg_buyer($set = null) { return array('id' => 0); }
function pg_market_cart_place($set) {}

// The checkout, as storefront_checkout.php answers it.
function api_storefront_checkout_open($places = false) { return api_storefront_cart_open(true, $places); }
function api_storefront_checkout_row($order_id) { return array('billing_email_address' => 'a@example.com'); }
function api_storefront_checkout_started($order) { return true; }
function api_storefront_checkout_state($order_id, $messages = array(), $credit = true)
{
	S::$steps[] = 'state' . ($credit ? '' : ' without credit');
	$total = S::$says['total'] ?? 100;

	// A checkout with something missing has no amounts yet.
	if (isset(S::$says['unpriced'])) {
		return array('missing' => S::$says['unpriced'], 'messages' => $messages, 'payment_required' => null, 'currency' => 'EUR', 'email' => 'a@example.com', 'totals' => null);
	}

	return array('missing' => S::$says['missing'] ?? array(), 'messages' => array_merge($messages, S::$says['messages'] ?? array()), 'payment_required' => $total > 0, 'currency' => 'EUR', 'email' => 'a@example.com',
		'totals' => array('subtotal' => 90, 'discount' => 0, 'tax' => 10, 'shipping' => 0, 'gift_card' => 100 - $total, 'total' => $total, 'card_surcharge' => 3, 'total_with_card' => $total + 3));
}
function api_storefront_payment_rows($order_id, $checkout)
{
	return array(array('method' => 'Offline Payment', 'kind' => S::$says['kind'] ?? 'offline', 'message' => null), array('method' => 'PayPal Checkout', 'kind' => 'redirect', 'message' => null),
		array('method' => 'Credit/Debit Card', 'kind' => S::$says['card'] ?? 'card_fields', 'message' => null));
}

// A card in the payment service's own fields.
function api_storefront_payment_services() { return S::$says['services'] ?? array(); }
function api_storefront_card_driver() { return in_array('stripe', api_storefront_payment_services(), true) ? (S::$says['hosted'] ?? 'stripe') : ''; }
function api_storefront_checkout_read($params, $answer) { $answer(1, api_storefront_checkout_state(1)); }
function api_storefront_pay_intent_shape() { return \api_storefront_pay_intent_shape(); }
function api_idempotency_key() { return S::$says['key'] ?? 'k'; }
function api_return_hosts_of($id, $key) { return array('shop.example'); }
function api_return_address_check($address, $hosts, $key) { return \api_return_address_check($address, $hosts, $key); }
function pg_payment_hosted_card_driver() { return 'stripe'; }
function pg_payment_order_recurring($order_id) { return false; }
function pg_payment_call($driver, $op, $args) { return array('success' => true, 'client' => array('script' => 's', 'amount' => $args[1], 'blik' => true)); }
function pg_payment_order_driver($method) { return ($method === 'PayPal Checkout') ? 'paypal' : ''; }
function api_storefront_shopper_address() { return '5.6.7.8'; }
function pg_storefront_payment_request($order_id, $totals, $ip) { return array('basket_id' => (string) $order_id, 'ip' => $ip); }
function pg_api_order_pay($order_id, $what)
{
	if (isset($what['request'])) {
		S::$steps[] = 'started ' . $what['totals']['total'] . ' ' . $what['driver'] . ' ' . $what['method'] . ' ' . $what['request']['ip'] . ' to ' . $what['return_to'];

		return S::$says['paid'] ?? array('status' => 'redirect', 'url' => 'https://service.example/pay');
	}

	S::$steps[] = 'charged ' . $what['totals']['total'] . ' with ' . $what['totals']['surcharge'] . ' ' . $what['token'] . ' ' . $what['return_to'];

	return S::$says['paid'] ?? array('status' => 'placed', 'order_number' => 1001, 'payment' => 'paid');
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
function pg_stock_hold_release_left($order_id) { said('hold freed'); }
function update_order_item_prices() { said('priced'); }
function apply_offers_to_cart() {}
function pg_order_placing_contact($order_id, $user_id, $contact_id, $opt_in) { said('contact, ' . json_encode($opt_in)); }
function pg_order_preview_billing_asked($order_id) { return S::$says['asked'] ?? array(); }
function pg_order_preview_billing_from_recipient($order_id) { said('address of the recipient'); }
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

// The files as they are, in this namespace; what they load is played above.
foreach (array('storefront_cart', 'resources/storefront_pay_fields', 'resources/storefront_confirm_page', 'resources/storefront_confirm') as $file) {
	$source = (string) file_get_contents(dirname(__DIR__, 2) . '/pinegrap/includes/api/' . $file . '.php');
	$source = (string) preg_replace('/^\s*require_once\([^;]*;\r?$/m', '', $source);
	eval('namespace Confirm;' . substr($source, 5));
}

function fresh(array $says = array())
{
	S::$pdo = pg_test_sqlite();
	S::$pdo->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, reference_code TEXT, user_id INT DEFAULT 0, contact_id INT DEFAULT 0, status TEXT DEFAULT 'incomplete', order_number INT DEFAULT 0, special_offer_code TEXT DEFAULT '', type TEXT DEFAULT 'online', market_id INT DEFAULT 0, transaction_id TEXT)");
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
	'address not asked' => asked(array('asked' => array('billing_email_address'))),
	'address asked'   => asked(array('asked' => array('billing_email_address', 'billing_country'))),
	'no documents'    => asked(array('documents' => false), array('accepted_documents' => array())),
);

$refusals = array(
	'moving'         => array(array('moving' => true), array()),
	'missing'        => array(array('missing' => array(array('field' => 'city', 'message' => 'm'))), array()),
	'unpriced'       => array(array('unpriced' => array(array('field' => 'arrival_date', 'message' => 'm'))), array()),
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

// A first confirm whose charge got no answer had taken the money.
$out['paid before'] = asked(array('payment' => 'paid'));
$out['paid before, rehearsed'] = (function () {
	fresh(array('payment' => 'paid'));
	S::$dry = true;

	return array(sent(), S::$pdo->query('SELECT status FROM orders')->fetchColumn());
})();
$out['paid before, a gift card line'] = asked(array('payment' => 'paid', 'gift card line' => array('line')));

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

// Paid with a card, once a service is named.
$card = array('method' => 'Credit/Debit Card', 'total' => 103, 'payment_token' => 'ctoken_1');
$on = array('services' => array('stripe'));
$out['card'] = array(
	'no service'    => asked(array(), $card),
	'paid'          => asked($on, $card),
	'on a page'     => asked($on, array('return_url' => 'https://shop.example/thanks?a=1') + $card),
	'to the bank'   => asked($on + array('paid' => array('status' => 'redirect', 'url' => 'https://bank.example/')), $card),
	'declined'      => asked($on + array('paid' => array('status' => 'declined', 'error' => 'no')), $card),
	'unclear'       => asked($on + array('paid' => array('status' => 'unclear', 'error' => 'no')), $card),
	'ordered'       => asked($on + array('paid' => array('status' => 'ordered', 'order_number' => '1001')), $card),
	'without a fee' => asked($on, array('total' => 100) + $card),
	'no key'        => asked($on + array('key' => ''), $card),
	'no token'      => asked($on, array('payment_token' => null) + $card),
	'odd token'     => asked($on, array('payment_token' => "ctoken_1\n") + $card),
	'other host'    => asked($on, array('return_url' => 'https://other.example/') + $card),
	'website'       => asked($on + array('card' => 'website'), $card),
	'other gateway' => asked($on + array('hosted' => '', 'card' => '', 'key' => ''), array('total' => 100, 'payment_token' => null) + $card),
	'nothing due'   => asked($on + array('total' => 0), array('total' => 0) + $card),
	'offline'       => asked($on),
);
fresh($on);
S::$dry = true;
$out['card']['rehearsed'] = array(sent($card), S::$steps);

foreach (array('intent' => array(), 'intent no key' => array('key' => ''), 'intent website' => array('card' => 'website')) as $name => $says) {
	fresh($on + $says);

	try {
		api_storefront_checkout_payment_intent(array());
	} catch (Answered $e) {
		$out['card'][$name] = $e->getMessage();
	}
}

// Paid on a service's own page, once that service is named.
$page = array('method' => 'PayPal Checkout', 'return_url' => 'https://shop.example/done?x=1');
$on = array('services' => array('paypal'));
$out['page'] = array(
	'started'       => asked($on, $page),
	'no address'    => asked($on, array('return_url' => null) + $page),
	'no key'        => asked($on + array('key' => ''), $page),
	'other host'    => asked($on, array('return_url' => 'https://other.example/') + $page),
	'paid before'   => asked($on + array('paid' => array('status' => 'placed', 'order_number' => 1001, 'payment' => 'paid')), $page),
	'not started'   => asked($on + array('paid' => array('status' => 'declined', 'error' => 'no')), $page),
	'unclear'       => asked($on + array('paid' => array('status' => 'unclear', 'error' => 'no')), $page),
	'other total'   => asked($on, array('total' => 99) + $page),
	'nothing due'   => asked($on + array('total' => 0), array('total' => 0) + $page),
	'other service' => asked(array('services' => array('stripe', 'pay_with_iyzico')), $page),
	'none named'    => asked(array(), $page),
);
fresh($on);
S::$dry = true;
$out['page']['rehearsed'] = array(sent($page), S::$steps);

echo json_encode($out);
