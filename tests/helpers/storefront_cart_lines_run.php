<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Sends changes of a cart to the storefront API's handlers, with stand-ins for
 * the shop's functions, and prints for each what was asked, in order, with the
 * answer: a refusal comes before the rehearsal's stop, the stop before the
 * write. A process of its own. Usage: php storefront_cart_lines_run.php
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

class Answered extends Exception {}

class S
{
	public static $asked = array();
	public static $case = array();
}

function asked($what, $default) { S::$asked[] = $what; return array_key_exists($what, S::$case) ? S::$case[$what] : $default; }

function lang($text) { return is_array($text) ? str_replace(array('{var:1}', '{var:2}'), array_pad($text['vars'], 2, ''), $text['string']) : $text; }
function escape($value) { return addslashes((string) $value); }
function pg_schema_has($table, $column = '') { return true; }
function pg_order_item_active_sql($table = '') { return ''; }
function pg_order_line_title_sql() { return 'products.short_description'; }
function pg_product_store_name($short, $name) { return ($short !== '') ? $short : $name; }
function api_fail($status, $code, $message, $field = null, $errors = null, $id = null, $more = array()) { throw new Answered($status . ' ' . $code . (isset($more['available']) ? ' ' . $more['available'] : '')); }
function api_fail_not_found($what = '') { throw new Answered('404 not_found'); }
function api_ok($data, $status = 200) { throw new Answered((string) $status); }
function api_dry_run_requested() { return !empty(S::$case['dry']); }
function api_dry_run_stop($would, $resource, $detail = array()) { S::$asked[] = 'stop'; if (!empty(S::$case['dry'])) { throw new Answered('rehearsed ' . $would); } }
function pg_bundles_ready() { return true; }
function pg_form_data_part_ready() { return true; }
function pg_bundle_part_asks_sql() { return array('', '1'); }
function api_value($sql) { if (strpos($sql, 'product_bundle_items') !== false) { return asked('parts', null); } return (strpos($sql, 'gift_card = 1') !== false) ? asked('details', null) : asked('units', '0'); }
function api_row($sql) { return asked('line', array('id' => '4', 'product_id' => '70', 'quantity' => '2', 'added_by_offer' => '0', 'ship_to_id' => '9', 'complete' => '1', 'selection_type' => 'quantity', 'name' => 'P', 'short_description' => '')); }
function api_exec($sql) { asked('write', 1); }

// Whose cart it is and how it is drawn are other tests'.
function api_storefront_cart_open($required = true)
{
	if (!empty(S::$case['paying'])) {
		throw new Answered('409 cart_being_paid');
	}

	return array('order_id' => 5, 'user_id' => 0, 'contact_id' => 0);
}
function api_storefront_shopper() { return array('kind' => 'customer', 'user_id' => 2, 'contact_id' => 0, 'order_id' => 0); }
function api_storefront_cart_starts_beside($shopper) { return false; }
function api_storefront_cart_start($shopper, $country = '') { return asked('write', $shopper); }
function api_header($name) { return ''; }
function pg_encryption_key_own() { return 'key'; }
function api_storefront_cart_limit($shopper) { asked('limit', null); }
function pg_storefront_with_cart($shopper, $callback) { return $callback(); }
function api_storefront_cart_refresh($order_id) { asked('refresh', null); throw new Answered('200'); }
function api_storefront_plain($html) { return strip_tags($html); }
function api_storefront_cart_message($type, $code, $html, $path = null) { return $code; }
function pg_cart_saved_touch($order_id) {}

function pg_base_move_sale_held() { return asked('held', false); }
function pg_base_move_sale_text() { return 'Wait'; }
function pg_add_to_cart_refusal($product_id, $quantity, $held = 0)
{
	$product = array('id' => $product_id, 'name' => 'P', 'short_description' => '', 'selection_type' => S::$case['selection'] ?? 'quantity', 'price' => '500', 'inventory_quantity' => '3');
	$code = asked('refusal', '');
	S::$asked[] = "$quantity+$held";

	return ($code === 'gone') ? array('product' => null, 'code' => '', 'message' => '') : array('product' => $product, 'code' => $code, 'message' => $code);
}
function pg_event_ticket_only_refusal($product_id, $name = '') { return asked('ticket', ''); }
function pg_order_item_quantity_refusal($id, $quantity, $reader = '') { return asked('limit_of_line', ''); }
function pg_market_cart_sync() {}
function pg_market_cart_price($price, $product_id = 0) { return $price; }
function add_order_item($product_id, $quantity, $amount, $ship_to, $name) { S::$asked[] = "$quantity x $amount"; return asked('write', 8); }
function pg_line_quantity_refusal_take() { return S::$case['line_refusal'] ?? ''; }
function pg_cart_line_quantity_write($order_id, $id, $quantity, $before) { asked('write', null); }
function pg_shipping_costs_update($ids) { S::$asked[] = 'shipping'; }
function pg_cart_remove_line($id) { asked('write', null); }
function api_storefront_coupon_guard() { asked('guard', null); if (!empty(S::$case['past'])) { throw new Answered('429 rate_limited'); } }
function api_storefront_coupon_failed() { S::$asked[] = 'counted'; }
function pg_special_offer_code_running($code) { return asked('coupon', true); }
function update_order_item_prices() {}
function apply_offers_to_cart() {}
function pg_cart_offer_code_not_met($order_id, $code) { return ''; }

require_once __DIR__ . '/file_alone.php';
pg_test_file_alone(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_cart.php', array('bundle_part_forms.php', 'add_to_cart.php', 'event_ticket_only.php', 'shipping.php', 'cart_offer_code.php'));
pg_test_file_alone(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_cart_shipping.php', array('shipping.php', 'liveform.class.php'));

function sent($handler, $params, $case = array())
{
	S::$asked = array();
	S::$case = $case;

	try {
		$handler($params);
	} catch (Answered $e) {
		return array($e->getMessage(), S::$asked);
	}

	return array('nothing', S::$asked);
}

$add = function ($case = array()) { return sent('api_storefront_cart_line_add', array('product_id' => 70, 'quantity' => 2), $case); };
$set = function ($quantity, $case = array()) { return sent('api_storefront_cart_line_update', array('id' => 4, 'quantity' => $quantity), $case); };
$gift = array('id' => '4', 'product_id' => '70', 'quantity' => '1', 'added_by_offer' => '1', 'ship_to_id' => '0', 'complete' => null, 'selection_type' => 'quantity', 'name' => 'P', 'short_description' => '');

$out = array('add' => array('fine' => $add(array('units' => '3')), 'dry' => $add(array('dry' => true)), 'donation' => $add(array('selection' => 'donation'))));

foreach (array('held' => true, 'ticket' => 'Choose its date', 'details' => '70', 'parts' => '8') as $what => $answer) {
	$out['add'][$what] = $add(array($what => $answer));
}

foreach (array('gone', 'closed', 'unavailable', 'short', 'forms', 'preorder', 'amount') as $code) {
	$out['add'][$code] = $add(array('refusal' => $code));
	$out['add_dry'][$code] = $add(array('refusal' => $code, 'dry' => true))[0];
}

$out['add']['line_refusal'] = $add(array('write' => false, 'line_refusal' => 'Too many'));
$out['set'] = array(
	'raise' => $set(5, array('units' => '4')), 'lower' => $set(1), 'same' => $set(2), 'dry' => $set(5, array('dry' => true)),
	'short' => $set(5, array('refusal' => 'short')), 'lower_while_short' => $set(1, array('refusal' => 'short')), 'limit' => $set(5, array('limit_of_line' => 'Too many')),
	'gift' => $set(5, array('line' => $gift)), 'donation' => $set(5, array('line' => array('added_by_offer' => '0', 'selection_type' => 'donation') + $gift)), 'none' => $set(5, array('line' => null)),
);
$out['delete'] = array('fine' => sent('api_storefront_cart_line_delete', array('id' => 4)), 'gift' => sent('api_storefront_cart_line_delete', array('id' => 4), array('line' => $gift)), 'none' => sent('api_storefront_cart_line_delete', array('id' => 4), array('line' => null)));
$out['coupon'] = array('fine' => sent('api_storefront_cart_coupon', array('code' => ' X ')), 'ended' => sent('api_storefront_cart_coupon', array('code' => 'X'), array('coupon' => false)), 'blank' => sent('api_storefront_cart_coupon', array('code' => '  ')), 'dry' => sent('api_storefront_cart_coupon', array('code' => 'X'), array('dry' => true)),
	'ended_dry' => sent('api_storefront_cart_coupon', array('code' => 'X'), array('coupon' => false, 'dry' => true)), 'past' => sent('api_storefront_cart_coupon', array('code' => 'X'), array('past' => true)));

// Every route on a cart that is being paid for.
foreach (array('create' => array(), 'get' => array(), 'line_add' => array('product_id' => 70), 'line_update' => array('id' => 4, 'quantity' => 1), 'line_delete' => array('id' => 4),
	'coupon' => array('code' => 'X'), 'coupon_delete' => array(), 'shipping_methods' => array(), 'shipping' => array('shipping_method_id' => 1, 'country' => 'US')) as $name => $params) {
	$out['paying']['api_storefront_cart_' . $name] = sent('api_storefront_cart_' . $name, $params, array('paying' => true));
}

echo json_encode($out);
