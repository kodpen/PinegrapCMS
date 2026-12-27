<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Site API handlers of includes/api/resources/order_follow_moves.php,
 * copied into this namespace over stand-ins of the screens' functions. Not a
 * test file: tests/order_follow_moves_api_test.php requires it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

namespace pg_follow_moves;

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

class run
{
	public static $dry = false;
	public static $exchange = null;
	public static $late = null;
	public static $refusal = '';
	public static $answer = array();
	public static $asked = array();
	public static $log = array();
	public static $ready = true;
	public static $receipt = '1';
	public static $deliveries = 1;
}

class said extends \Exception
{
	public $out;

	public function __construct($out)
	{
		parent::__construct('answered');
		$this->out = $out;
	}
}

const SUMS = array('subtotal' => 12000, 'discount' => 0, 'tax' => 2400, 'shipping' => 0, 'total' => 14400, 'worth' => 12000, 'paid' => 12000, 'due' => 2400, 'back' => 0);

function lang($text) { return \lang($text); }
function log_activity($text, $user = '') { run::$log[] = array($text, $user); }
function pg_privacy_shown_address($address, $where) { return 'a***@example.com'; }
function api_current_app() { return array('name' => 'Depo', 'api_key' => 'pg_live_x', 'owner' => array('id' => 4, 'username' => 'admin')); }
function api_money($amount) { return (int) $amount; }
function api_order_full($id) { return array('id' => $id, 'order_number' => '10' . $id); }

function api_row($sql)
{
	if (strpos($sql, 'SELECT order_number') === 0) {
		return array('order_number' => '1050');
	}

	return (strpos($sql, "id = '5'") !== false) ? array('id' => '5', 'order_number' => '1001', 'billing_email_address' => 'ada@example.com') : null;
}

function api_rows($sql)
{
	if (strpos($sql, 'FROM ship_tos') !== false) {
		return array_slice(array(
			array('id' => '3', 'first_name' => 'Ada', 'last_name' => 'B', 'company' => '', 'phone_number' => '555', 'address_1' => 'Street 1', 'address_2' => '', 'city' => 'Austin', 'state' => 'TX', 'zip_code' => '78701', 'country' => 'US'),
			array('id' => '4', 'first_name' => 'Bob'),
		), 0, run::$deliveries);
	}

	$rows = array(
		8 => array('id' => '8', 'name' => 'CUP', 'inventory' => '1', 'inventory_quantity' => '3'),
		9 => array('id' => '9', 'name' => 'PLATE', 'inventory' => '0', 'inventory_quantity' => '0'),
	);
	preg_match('/IN \(([\d,]+)\)/', $sql, $ids);

	return array_values(array_intersect_key($rows, array_flip(explode(',', $ids[1]))));
}

// Product 20 is a set of two cups and a plate.
function pg_bundle_ids_among($ids) { return array_intersect_key(array(20 => true), array_flip($ids)); }
function pg_bundle_items_of($ids) { return $ids ? array(20 => array(array('product_id' => 8, 'quantity' => 2), array('product_id' => 9, 'quantity' => 1))) : array(); }

function api_return_load_or_fail($id)
{
	if ((int) $id !== 11) {
		api_fail_not_found('Return request');
	}

	return array('id' => '11', 'order_id' => '5');
}
function pg_return_load($id) { run::$exchange = run::$late; return array('id' => $id); }
function pg_return_exchange_order($return) { return run::$exchange; }
function pg_order_amount_currency($order, $base) { return 'TRY'; }
function pg_order_checkout_page_id($id) { return 0; }
function pg_order_checkout_page_row($id) { return null; }
function pg_order_payment_page_settings($page) { return array('receipt' => array('email' => run::$receipt)); }
function pg_return_exchange_order_seen($sums) { return $sums['total'] . ':' . $sums['due'] . ':' . $sums['back']; }
function pg_return_exchange_order_read($return, $now)
{
	return array('refusal' => run::$refusal, 'first' => array('order' => array('billing_email_address' => 'ada@example.com')),
		'lines' => array(7 => array('quantity' => 2, 'exchanges' => array(8 => array('name' => 'Cup'), 20 => array('name' => 'Set')))));
}
function pg_return_exchange_order_choice($lines, $posted) { return array(7 => (int) ($posted['exchange_to_7'] ?? 8)); }
function pg_return_exchange_order_make($id, $posted, $seen, $user_id, $only_sums = false)
{
	run::$asked[] = array($id, $posted, $seen, $user_id, $only_sums);
	$out = array('ok' => false, 'error' => '', 'code' => '', 'order_id' => 0, 'sums' => SUMS);

	if (run::$answer) {
		return run::$answer + $out;
	}

	if ($only_sums || ($seen !== '14400:2400:0')) {
		return array('code' => 'sums') + $out;
	}

	return array('ok' => true, 'order_id' => 50) + $out;
}

function pg_order_send_again_ready() { return run::$ready; }
function pg_order_paid_mail_to($order) { return $order['billing_email_address']; }
function pg_return_pieces_list($pieces) { return is_array($pieces) ? array_values(array_unique($pieces)) : array(); }
function pg_order_send_again_make($order, $sent, $only_check = false)
{
	run::$asked[] = array($sent, $only_check);

	return run::$answer + array('errors' => array(), 'code' => $only_check ? 'checked' : '', 'order_id' => $only_check ? 0 : 50, 'before' => 0, 'mailed' => true,
		'lines' => array(array('product_id' => 8, 'quantity' => 1), array('product_id' => 20, 'quantity' => 2)), 'address_changed' => isset($sent['send_again_address']));
}

function api_fail($status, $code, $message, $field = null, $errors = null, $id = null, $more = array()) { throw new said(array($status, $code, $field, $id, $more, $message)); }
function api_fail_validation($message, $field = null) { api_fail(422, 'validation_failed', $message, $field); }
function api_fail_not_found($what) { api_fail(404, 'not_found', $what); }
function api_fail_server($message = '') { api_fail(500, 'server_error', $message); }
function api_ok($data, $status = 200) { throw new said(array($status, $data)); }
function api_dry_run_requested() { return run::$dry; }
function api_dry_run_stop($would, $object, $detail)
{
	if (run::$dry) {
		throw new said(array('dry', $would, $object, $detail));
	}
}

// In a function: a helper is loaded in the runner's own scope.
function load()
{
	foreach (array(\pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/order_follow_moves.php'), \pg_test_function_source('api_order_returns_lines')) as $source) {
		$source = preg_replace('/^<\?php/', '', str_replace("\r\n", "\n", $source));
		eval('namespace ' . __NAMESPACE__ . '; ' . preg_replace('/^\s*require_once\(.*\);$/m', '', $source));
	}
}

load();

function start(array $set = array())
{
	foreach ($set + array('dry' => false, 'exchange' => null, 'late' => null, 'refusal' => '', 'answer' => array(), 'asked' => array(), 'log' => array(), 'ready' => true, 'receipt' => '1', 'deliveries' => 1) as $name => $value) {
		run::$$name = $value;
	}
}

function call($name, array $params)
{
	try {
		$name = __NAMESPACE__ . '\\' . $name;
		$name($params);
	} catch (said $said) {
		return $said->out;
	}

	return array();
}

function exchange(array $params = array()) { return call('api_returns_exchange_order', $params + array('id' => 11)); }
function again(array $params = array()) { return call('api_orders_send_again', $params + array('id' => 5, 'items' => array(array('order_item_id' => 7, 'quantity' => 1)), 'kind' => 'resend_broken')); }
