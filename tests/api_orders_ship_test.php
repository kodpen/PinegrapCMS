<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the address request POST /orders/{id}/shipment hands to
 * update_order() (api_orders_ship_recipient() in
 * includes/api/resources/orders.php): tracking_numbers travels only when the
 * caller sent it, so a call that only reports a date keeps the address's
 * numbers; both dates always travel; notify decides the shipped flag.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

// orders.php pulls in the outbound webhook module, whose gate asks for
// init.php. Behind the gate both files only declare functions.
if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');

// A ship_tos row as api_orders_ship() reads it.
function api_orders_ship_test_address()
{
	return array(
		'id' => '371', 'ship_date' => '2026-10-20', 'delivery_date' => '0000-00-00', 'shipping_method_code' => '',
	);
}

function test_api_orders_ship_date_only_call_leaves_tracking_numbers_out()
{
	$request = api_orders_ship_recipient(api_orders_ship_test_address(),
		array('delivery_date' => mktime(12, 0, 0, 10, 21, 2026)), array());

	pg_assert_false(array_key_exists('tracking_numbers', $request),
		'a call without tracking_numbers must not ask update_order() to replace the list');
	pg_assert_same(371, $request['id']);
	pg_assert_same('2026-10-21', $request['delivery_date']);
	pg_assert_same('2026-10-20', $request['ship_date'], 'the date not sent keeps its stored value');
	pg_assert_false($request['shipped']);
	pg_assert_same(array(), $request['items']);
}

function test_api_orders_ship_ship_date_only_call_leaves_tracking_numbers_out()
{
	$request = api_orders_ship_recipient(api_orders_ship_test_address(),
		array('ship_date' => mktime(12, 0, 0, 10, 22, 2026)), array());

	pg_assert_false(array_key_exists('tracking_numbers', $request));
	pg_assert_same('2026-10-22', $request['ship_date']);
	pg_assert_same('0000-00-00', $request['delivery_date']);
}

function test_api_orders_ship_empty_list_sent_still_removes_the_numbers()
{
	$request = api_orders_ship_recipient(api_orders_ship_test_address(),
		array('tracking_numbers' => array()), array());

	pg_assert_true(array_key_exists('tracking_numbers', $request),
		'an empty list sent on purpose is the documented way to remove the numbers');
	pg_assert_same(array(), $request['tracking_numbers']);
}

function test_api_orders_ship_sent_list_is_passed_with_notify()
{
	$request = api_orders_ship_recipient(api_orders_ship_test_address(),
		array('tracking_numbers' => array('1234567890123', '9876543210987'), 'notify' => true),
		array('1234567890123', '9876543210987'));

	pg_assert_same(array('1234567890123', '9876543210987'), $request['tracking_numbers']);
	pg_assert_true($request['shipped']);
}

function test_api_orders_ship_carrier_goes_on_each_number()
{
	$request = api_orders_ship_recipient(api_orders_ship_test_address(),
		array('tracking_numbers' => array('1234567890123'), 'carrier' => 'Aras Kargo'),
		array('1234567890123'));

	pg_assert_same(array(array('number' => '1234567890123', 'carrier' => 'aras')), $request['tracking_numbers']);

	$free = api_orders_ship_recipient(api_orders_ship_test_address(),
		array('tracking_numbers' => array('1234567890123'), 'carrier' => 'Our own van'),
		array('1234567890123'));

	pg_assert_same(array(array('number' => '1234567890123', 'carrier' => 'Our own van')), $free['tracking_numbers'],
		'an unknown carrier is kept on the parcel as sent');

	$none = api_orders_ship_recipient(api_orders_ship_test_address(),
		array('tracking_numbers' => array('1234567890123')),
		array('1234567890123'));

	pg_assert_same(array('1234567890123'), $none['tracking_numbers'], 'no carrier: each row keeps its own');
}

// The lines the parcel counts as sent travel with the list, as the tracking
// number file sends them (pg_shipping_sent_items_read()): without them the
// order stayed Unshipped in the Orders list, the shipping report and the
// dashboard.
function test_api_orders_ship_counts_the_lines_the_parcel_sent()
{
	$lines = array(array('id' => 41, 'shipped_quantity' => 2), array('id' => 42, 'shipped_quantity' => 1));

	$request = api_orders_ship_recipient(api_orders_ship_test_address(),
		array('tracking_numbers' => array('1234567890123')), array('1234567890123'), $lines);

	pg_assert_same($lines, $request['items']);

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');
	$source = substr($source, (int) strpos($source, 'function api_orders_ship($params)'));
	$source = substr($source, 0, (int) strpos($source, 'function api_orders_ship_refusal('));
	$lock = strpos($source, 'pg_order_ship_mark_lock(');
	$read = strrpos($source, 'api_orders_ship_plan(');

	pg_assert_true($lock !== false && $read !== false && $lock < $read && $read < strrpos($source, 'update_order(array('),
		'the lines are read under the lock, so a call sent twice at once counts them once');
	pg_assert_contains('pg_shipping_sent_items_read(', file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php'));
}

// A call that records nothing new holds the shipping messages back, but the
// arrival it reports is still told: a delivery date goes in a save of its own,
// without the switch that would hold that e-mail back too.
function test_api_orders_ship_writes_of_a_call_with_nothing_new()
{
	$request = array('id' => 371, 'shipped' => true, 'ship_date' => '2026-10-20', 'delivery_date' => '2026-10-22',
		'items' => array(array('id' => 41, 'shipped_quantity' => 2)), 'tracking_numbers' => array('A1'));

	pg_assert_same(array($request), api_orders_ship_writes($request, true, true));

	$quiet = $request;
	$quiet['shipped'] = false;
	pg_assert_same(array($quiet), api_orders_ship_writes($request, false, false));

	pg_assert_same(array(
		array('id' => 371, 'shipped' => false, 'items' => $request['items'], 'tracking_numbers' => array('A1')),
		array('id' => 371, 'ship_date' => '2026-10-20', 'delivery_date' => '2026-10-22', 'items' => array()),
	), api_orders_ship_writes($request, false, true));

	pg_assert_same(array($quiet), api_orders_ship_writes($quiet, false, true), 'notify was not asked for');
}

// An order that was never placed (a basket) takes no shipment, as on View
// Order, the bulk "Mark Shipped Selected" and orders.update: recording one
// would mail its owner that an order they never placed has shipped.
function test_api_orders_ship_refuses_a_basket_and_a_cancelled_order()
{
	$basket = api_orders_ship_refusal('incomplete');
	pg_assert_same(409, $basket['status']);
	pg_assert_same('order_incomplete', $basket['code']);

	$cancelled = api_orders_ship_refusal('cancelled');
	pg_assert_same(409, $cancelled['status']);
	pg_assert_same('order_cancelled', $cancelled['code']);

	pg_assert_same(null, api_orders_ship_refusal('complete'));
	pg_assert_same(null, api_orders_ship_refusal('exported'));
}

// What the customer hears of the call, as View Order's line under "Mark as
// shipped" says it: the shipping e-mail, a flow, no e-mail set up, a
// marketplace buyer told by the marketplace, or nothing because notify was
// not true.
function test_api_orders_ship_customer_notice()
{
	pg_assert_same('not_requested', api_orders_ship_notice(false, true, 'ready', 'a@example.test'));
	pg_assert_same('marketplace', api_orders_ship_notice(true, false, 'ready', 'a@example.test'));
	pg_assert_same('email', api_orders_ship_notice(true, true, 'ready', 'a@example.test'));
	pg_assert_same('flow', api_orders_ship_notice(true, true, 'flow', 'a@example.test'));
	pg_assert_same('none', api_orders_ship_notice(true, true, 'none', 'a@example.test'));

	// A customer with a phone number alone: no mail goes out.
	pg_assert_same('none', api_orders_ship_notice(true, true, 'ready', ''));
	pg_assert_same('flow', api_orders_ship_notice(true, true, 'flow', ''), 'a flow may send a text message');

	// The call records nothing the store did not have.
	pg_assert_same('nothing_new', api_orders_ship_notice(true, true, 'ready', 'a@example.test', false));
	pg_assert_same('nothing_new', api_orders_ship_notice(true, true, 'flow', '', false));
	pg_assert_same('marketplace', api_orders_ship_notice(true, false, 'ready', 'a@example.test', false));
	pg_assert_same('not_requested', api_orders_ship_notice(false, true, 'ready', 'a@example.test', false));

	pg_assert_same('string', api_order_shipment_schema()['customer_notice']);
}

// The tool says when a repeat mails, so an assistant can send the call again
// after a lost answer without mailing the customer twice.
function test_api_orders_ship_notify_says_a_repeat_mails_nobody()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');

	$notify = null;

	foreach (api_schema() as $route) {
		if ($route['id'] !== 'orders.ship') {
			continue;
		}

		foreach ($route['params'] as $param) {
			if ($param['name'] === 'notify') {
				$notify = $param['description'];
			}
		}
	}

	pg_assert_contains('nothing new', (string) $notify);
	pg_assert_contains('nothing_new', (string) $notify);
	pg_assert_same(false, strpos((string) $notify, 'every call'));
	pg_assert_contains('customer_notice', (string) $notify);
}
