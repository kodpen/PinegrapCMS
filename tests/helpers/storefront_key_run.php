<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks api_storefront_key_shopper() whose name an Idempotency-Key is kept
 * under, with the real customer token, cart token and stated address code, and
 * prints the names and refusals as JSON. Asked before a recorded answer is
 * given back. A process of its own. Usage: php storefront_key_run.php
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

class Refused extends Exception {}

class S
{
	public static $headers = array();
	public static $route = array();
	public static $order = array('id' => '1', 'reference_code' => 'AAA', 'user_id' => '0', 'status' => 'incomplete', 'order_number' => '0', 'type' => 'online');
	public static $session = true;
}

function api_row($sql)
{
	if (strpos($sql, 'auth_tokens') !== false) {
		return (S::$session && (strpos($sql, str_repeat('a', 24)) !== false)) ? array('selector' => str_repeat('a', 24), 'user_id' => '2', 'user_contact' => '20', 'last_used_at' => '4000000000') : null;
	}

	return (strpos($sql, "id = '1'") !== false) ? S::$order : null;
}
function escape($value) { return addslashes((string) $value); }
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function api_header($name) { return S::$headers[$name] ?? ''; }
function api_current_app() { return array('id' => 7); }
function api_current_route() { return S::$route; }
function api_fail($status, $code, $message, $field = null, $errors = null, $id = null, $more = array()) { throw new Refused($status . ' ' . $code . (($field !== null) ? ' ' . $field : '') . ($more ? ' ' . json_encode($more) : '')); }
function api_fail_validation($message, $field = null) { api_fail(422, 'validation_failed', $message, $field); }
function pg_schema_has($table, $column = '') { return true; }
function pg_encryption_key_own() { return 'test-key'; }
function pg_user_enabled_sql($alias = '') { return ''; }
function waf_is_ip($value) { return filter_var($value, FILTER_VALIDATE_IP) !== false; }
function waf_ip_normalize($value) { return $value; }
function waf_ip_is_private_or_reserved($value) { return filter_var($value, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false; }

require_once __DIR__ . '/file_alone.php';

foreach (array('storefront_limits', 'storefront_session', 'storefront_cart') as $name) {
	pg_test_file_alone(PG_FUNCTIONS_DIR . '/includes/api/' . $name . '.php', array('storefront_cart.php'));
}

function named($route, $headers = array())
{
	S::$route = $route;
	S::$headers = $headers;

	try {
		return api_storefront_key_shopper();
	} catch (Refused $e) {
		return $e->getMessage();
	}
}

$far = 4000000000;
$right = array('Pinegrap-Customer-Token' => api_storefront_access_token(str_repeat('a', 24), 7, $far, 'test-key'));
$over = array('Pinegrap-Customer-Token' => api_storefront_access_token(str_repeat('a', 24), 7, 1000, 'test-key'));
$bad = array('Pinegrap-Customer-Token' => 'bad');
$cart = array('Pinegrap-Cart-Token' => api_storefront_cart_token(1, 'AAA', $far, 7, 'test-key'));
$at = function ($address) { return array('Pinegrap-Shopper-Address' => $address); };

$start = array('id' => 'storefront.cart.create', 'cart_token' => true);
$line = array('id' => 'storefront.cart.lines.add', 'cart_token' => true);
$address = array('id' => 'storefront.customer.addresses.create', 'customer_token' => true);
$out = array('customer' => named($line, $right), 'guest' => named($line, $cart), 'nobody' => named($line));

foreach (array('start' => $start, 'line' => $line, 'address' => $address) as $name => $route) {
	$out['bad'][$name] = named($route, $bad + $at('198.51.100.7'));
	$out['over'][$name] = named($route, $over);
	$out['bad_beside_cart'][$name] = named($route, $bad + $cart);
	S::$session = false;
	$out['ended'][$name] = named($route, $right);
	S::$session = true;
}

$out['other_route'] = named(array('id' => 'storefront.customer.refresh'), $over + $cart);
$out['sign_out'] = array(named(array('customer_token' => true, 'ended_token' => true), $over), named(array('customer_token' => true, 'ended_token' => true), $bad));

foreach (array('none' => '', 'word' => 'not-an-address', 'inner' => '10.0.0.5', 'two' => '8.8.8.8, 8.8.4.4', 'one' => '8.8.8.8', 'other' => '8.8.4.4') as $name => $value) {
	$out['stated'][$name] = named($start, $at($value));
}

// The cart became an account's, was ordered, was cancelled.
$dead = array('joined' => array('reference_code' => 'NEW', 'user_id' => '2'), 'ordered' => array('status' => 'complete', 'order_number' => '8123'), 'cancelled' => array('status' => 'cancelled'));

foreach ($dead as $name => $change) {
	$open = S::$order;
	S::$order = $change + $open;
	$out['dead'][$name] = array(named($line, $cart), named($start, $cart), named($line, $cart + $right));
	S::$order = $open;
}

echo json_encode($out);
