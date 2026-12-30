<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Asks the storefront API's list of payment methods and its confirm about the
 * same orders, over every setting of the shop that changes the ways to pay.
 * The two are the code as it is; the shop around them is played here with the
 * website's own rules. Prints the answers as JSON. A process of its own,
 * because the stand-ins take names the test runner has.
 * Usage: php storefront_payment_ways_run.php [service offered, else the code's own list]
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace Ways;

use Exception;

if (PHP_SAPI !== 'cli') {
	exit;
}

error_reporting(E_ALL);
ini_set('display_errors', '1');
define('PG_API_ENTRY', true);
define('PG_FUNCTIONS_DIR', dirname(__DIR__, 2) . '/pinegrap');
define('ERP_OPEN_ACCOUNT_PAYMENT', true);
require_once __DIR__ . '/function_text.php';

class Refused extends Exception {}

// offline, specific, allowed, texts, handed, recurring, customer, stripe (the
// card gateway is Stripe, else iyzico), keys (its keys are stored), later (all
// that is due is a subscription that starts later)
class Shop
{
	public static $is = array();
}

const DRIVERS = array('Credit/Debit Card' => 'stripe', 'Pay With Iyzico' => 'iyzico', 'PayPal Checkout' => 'paypal', 'PayTR' => 'paytr');

function function_exists($name) { return true; }
function lang($text) { return $text; }
function api_storefront_plain($text) { return $text; }
function api_value($sql) { return Shop::$is['allowed'] ? '1' : '0'; }
function api_fail($status, $code, $message = '', $field = '') { throw new Refused($status . ' ' . $code); }
function api_fail_validation($message, $field) { throw new Refused('422 ' . $field); }
function pg_buyer() { return array('id' => Shop::$is['customer'] ? 7 : 0); }
function pg_sms_code_on($what) { return ($what === 'cod') && Shop::$is['texts']; }
function pg_order_hands_over($order_id) { return Shop::$is['handed']; }
function pg_payment_method_label($method) { return $method; }
function pg_payment_order_recurring($order_id) { return Shop::$is['recurring']; }
function pg_payment_hosted_card_driver() { return Shop::$is['stripe'] ? 'stripe' : ''; }
function pg_payment_driver_ready($driver) { return ($driver === 'stripe') && Shop::$is['keys']; }
function pg_payment_order_driver($method) { return (($method === 'Credit/Debit Card') && !Shop::$is['stripe']) ? 'iyzico' : (DRIVERS[$method] ?? ''); }
function pg_payment_can($driver, $what) { return true; }
function pg_payment_builtin_methods() { return array('Credit/Debit Card', 'PayPal Express Checkout', 'Pay With Iyzico', 'Offline Payment'); }
function pg_offline_payment_offered($page_always, $order_allowed)
{
	return pg_offline_payment_offered_decide(Shop::$is['offline'], Shop::$is['specific'], $page_always, $order_allowed);
}
function pg_payment_checkout_methods($order)
{
	return pg_payment_checkout_methods_decide(array_fill_keys(pg_payment_builtin_methods(), true), array('PayPal Checkout', 'PayTR'), $order['recurring'], $order['offline_allowed']);
}

if (isset($argv[1])) {
	function api_storefront_payment_services() { return array($GLOBALS['argv'][1]); }
}

// The two as they are, with the website's rules of what an order is offered.
\pg_test_functions_define(array(
	'includes/api/resources/storefront_checkout_pay.php' => array('api_storefront_payment_rows', 'api_storefront_card_driver'),
	'includes/api/storefront_pay.php'                    => isset($argv[1]) ? array() : array('api_storefront_payment_services'),
	'includes/api/resources/storefront_confirm.php'      => array('api_storefront_confirm_method'),
	'includes/fn/payments.php'                           => array('pg_payment_checkout_methods_decide'),
	'includes/fn/offline_payment_offer.php'              => array('pg_offline_payment_offered_decide'),
), 'Ways');

function confirmed($checkout, $method)
{
	try {
		return 'taken ' . api_storefront_confirm_method(1, $checkout, array('method' => $method));
	} catch (Refused $e) {
		return $e->getMessage();
	}
}

$names = array('offline', 'specific', 'allowed', 'texts', 'handed', 'recurring', 'customer', 'stripe', 'keys', 'later', 'due');
$out = array();

for ($i = 0; $i < (1 << count($names)); $i++) {
	foreach ($names as $bit => $name) {
		Shop::$is[$name] = (bool) ($i & (1 << $bit));
	}

	$checkout = array('payment_required' => Shop::$is['due'], 'totals' => array('total' => (Shop::$is['due'] && !Shop::$is['later']) ? 100 : 0, 'card_surcharge' => 0, 'total_with_card' => 100));
	$case = array('is' => Shop::$is, 'listed' => array(), 'messages' => array(), 'confirmed' => array());

	foreach (api_storefront_payment_rows(1, $checkout) as $row) {
		$case['listed'][$row['method']] = $row['kind'];
		$case['messages'][$row['method']] = (string) $row['message'];
	}

	foreach (array('', 'Credit/Debit Card', 'PayPal Express Checkout', 'Pay With Iyzico', 'PayPal Checkout', 'PayTR', 'Offline Payment', 'On Account', 'Beads') as $method) {
		$case['confirmed'][] = array($method, confirmed($checkout, $method));
	}

	$out[] = $case;
}

print json_encode($out);
