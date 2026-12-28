<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The shopper's address book and returns over the storefront API: whose they
 * are comes from the token, the answers have the documented keys and hold
 * nothing of the staff, and refusals name the fields as the caller sent them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/openapi.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_addresses_returns.php');

function test_storefront_address_and_return_routes_take_the_shopper_from_the_token()
{
	$found = 0;

	foreach (api_schema() as $route) {
		if (!preg_match('/^storefront\.customer\.(addresses|returns)\b/', $route['id'])) {
			continue;
		}

		$found++;
		pg_assert_same(true, $route['customer_token'], $route['id']);
		pg_assert_same(false, $route['mcp'], $route['id']);
		pg_assert_same('storefront:customer', $route['scope'], $route['id']);
		pg_assert_same($route['method'] === 'POST', !empty($route['dry_run']), $route['id'] . ' rehearses a write');
		pg_assert_true(function_exists($route['handler']), $route['handler']);

		$named = array_intersect(array('user_id', 'customer_id', 'contact_id', 'member_id', 'email', 'order_id'), array_column($route['params'], 'name'));
		pg_assert_same(array(), array_values($named), $route['id'] . ' takes no parameter naming a person');

		if (preg_match('/addresses\.(create|update)$/', $route['id'])) {
			$sent = array_values(array_diff(array_column($route['params'], 'name'), array('id')));
			$fields = array_keys(api_storefront_address_fields());
			sort($sent);
			sort($fields);
			pg_assert_same($fields, $sent, 'every field has its column');
		}
	}

	pg_assert_same(7, $found);
}

function test_storefront_address_answer_has_the_documented_keys()
{
	$row = array_fill_keys(array_values(api_storefront_address_fields()), '') + array('id' => '3', 'user' => 'STAFF', 'anything_added_later' => 'STAFF');
	$address = api_storefront_address_present($row);

	pg_assert_same(array_keys(api_storefront_address_schema()), array_keys($address));
	pg_assert_same(array_keys(api_storefront_address_schema()['address']), array_keys($address['address']));
	pg_assert_same(array(3, null, array()), array($address['id'], $address['address_type'], $address['subscriptions']));
	pg_assert_false(strpos(json_encode($address), 'STAFF') !== false);
}

function test_storefront_address_errors_name_the_sent_field_once()
{
	$errors = api_storefront_address_errors(array('zip_code' => 'Needed.', 'phone_number' => '', 'country' => 'Again.'), array('country'));

	pg_assert_same(array('zip', 'phone'), array_column($errors, 'field'));
	pg_assert_true($errors[1]['message'] !== '', 'never an empty message');
}

function test_storefront_address_change_asks_state_and_zip_with_a_new_country()
{
	pg_assert_same(null, api_storefront_address_judged(array('city'), 0), 'a new address is judged whole');
	pg_assert_same(array('city'), api_storefront_address_judged(array('city'), 3));
	pg_assert_same(array('country', 'zip_code', 'state'), api_storefront_address_judged(array('country', 'zip_code'), 3));
}

function _storefront_returns_view()
{
	$shown = array(
		'status' => 'approved', 'status_label' => 'Return approved', 'requested' => '2026-12-01', 'lines' => array(), 'reason_label' => 'Something else',
		'customer_note' => 'Too big', 'decision_note' => 'Fine', 'carrier' => 'UPS', 'carrier_code' => '', 'tracking_number' => '', 'refund_deadline' => '',
		'can_withdraw' => false, 'can_mark_sent' => true, 'label_url' => '/pinegrap/order_return.php?action=label', 'send_to' => 'Shop, Berlin', 'staff_note' => 'STAFF'
	);

	return array(
		'enabled' => true, 'can_request' => true, 'has_returns' => true,
		'deliveries' => array(array('ship_to_id' => 21, 'label' => 'myself', 'deadline' => '2026-12-30', 'shipping' => 'You pay.', 'lines' => array(
			array('id' => 11, 'name' => 'CGB-076', 'quantity' => 3, 'returnable' => 2, 'gift_card' => false, 'forms' => 3, 'texts' => array(1 => 'Hi'), 'pieces_held' => array(2)),
			array('id' => 12, 'name' => 'MUG', 'quantity' => 1, 'returnable' => 1, 'gift_card' => false, 'forms' => 0, 'texts' => array(), 'pieces_held' => array(), 'exempt' => 'made_to_order')))),
		'returns' => array(array('id' => 9) + $shown, array('id' => 8, 'status' => 'closed', 'refund_deadline' => '2027-01-02', 'label_url' => '') + $shown)
	);
}

function _storefront_returns_rows()
{
	$row = array('ship_to_id' => '21', 'requested_at' => '1764583200', 'reason' => 'other', 'staff_note' => 'STAFF', 'refund_error' => 'STAFF', 'items' => array(array('order_item_id' => '11', 'name' => 'CGB-076', 'quantity' => '1')));

	return array(array('id' => '9', 'status' => 'approved') + $row, array('id' => '8', 'status' => 'given_back') + $row);
}

function test_storefront_returns_have_the_documented_keys()
{
	$got = api_storefront_returns_present(_storefront_returns_view(), _storefront_returns_rows(), array(11 => 'Gift Basket'), pg_return_reasons(), 'https://shop.example');
	$options = api_storefront_return_options_schema();

	pg_assert_same(array_keys($options), array_keys($got['return_options']));
	pg_assert_same(array_keys($options['reasons'][0]), array_keys($got['return_options']['reasons'][0]));
	pg_assert_same(array_keys($options['shipments'][0]), array_keys($got['return_options']['shipments'][0]));
	pg_assert_same(array_keys($options['shipments'][0]['items'][0]), array_keys($got['return_options']['shipments'][0]['items'][0]));
	pg_assert_same(array_keys(api_storefront_return_schema()), array_keys($got['returns'][0]));
	pg_assert_false(strpos(json_encode($got), 'STAFF') !== false, 'nothing kept for the staff');
}

function test_storefront_returns_say_what_can_still_be_asked_for()
{
	$got = api_storefront_returns_present(_storefront_returns_view(), _storefront_returns_rows(), array(11 => 'Gift Basket'), pg_return_reasons(), 'https://shop.example');
	$shipment = $got['return_options']['shipments'][0];

	pg_assert_same(array(21, '2026-12-30'), array($shipment['shipment_id'], $shipment['until']));
	pg_assert_same(array(array('Gift Basket', 2), array('MUG', 1)), array(array($shipment['items'][0]['name'], $shipment['items'][0]['returnable']), array($shipment['items'][1]['name'], $shipment['items'][1]['returnable'])));
	pg_assert_same(array(1, 3), array_column($shipment['items'][0]['pieces'], 'number'), 'a piece already asked back is not offered');
	pg_assert_same(array('other'), array_column(array_filter($got['return_options']['reasons'], function ($reason) { return $reason['note_required']; }), 'code'));
	pg_assert_same(array('damaged', 'faulty', 'wrong_item', 'not_as_described'), array_column(array_filter($got['return_options']['reasons'], function ($reason) { return $reason['shop_fault']; }), 'code'));
	pg_assert_same(array(array(null, null), array('made_to_order', 'Made to order or personalised')), array_map(function ($item) { return array($item['withdrawal_exempt'], $item['withdrawal_exempt_label']); }, $shipment['items']));

	pg_assert_same('https://shop.example/pinegrap/order_return.php?action=label', $got['returns'][0]['label_url']);
	pg_assert_same(array('closed', '2027-01-02', null), array($got['returns'][1]['status'], $got['returns'][1]['refund_deadline'], $got['returns'][1]['label_url']), 'the status the customer reads');
}

function test_storefront_returns_switched_off_offer_nothing_and_keep_what_was_asked()
{
	$got = api_storefront_returns_present(array('enabled' => false, 'deliveries' => array()) + _storefront_returns_view(), _storefront_returns_rows(), array(), pg_return_reasons(), '');

	pg_assert_same(null, $got['return_options']);
	pg_assert_same(array(9, 8), array_column($got['returns'], 'id'));
}
