<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the order kind's ship action (includes/workspace/
 * change_order_ship.php): its place in the change catalogue and its tier,
 * the parcels it takes, what it refuses, the update_order() recipient it
 * sends and the card's line about the customer's e-mail.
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

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/change_order_ship.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');

// The order kind takes ship beside update, with the address, the parcels and
// the ship date, none of them a column compared against the order.
function test_workspace_change_order_ship_is_in_the_catalogue()
{
	$order = pg_test_ws_change_types()['order'];

	pg_assert_same(array('update', 'ship'), $order['actions']);
	pg_assert_same(array('address_id', 'parcels', 'ship_date'), array_keys($order['ship']));

	foreach ($order['ship'] as $name => $field) {
		pg_assert_same('', $field[3], $name . ' is not a column of the order');
		pg_assert_false(isset($order['fields'][$name]), $name . ' is not an update field');
	}

	pg_assert_same('parcels', $order['ship']['parcels'][0]);
	pg_assert_same('date', $order['ship']['ship_date'][0]);
}

// It mails the customer where the shop does on shipping: tier 3, always
// asked, whatever fields it carries, for an agent and for a job alike.
function test_workspace_change_order_ship_is_tier_3()
{
	$types = array('order' => array('actions' => array('update', 'ship'), 'fields' => array('notes' => array('long')), 'ship' => array('ship_date' => array('date'))));

	pg_assert_same(3, ws_change_tier('order', 'ship', array(), $types));
	pg_assert_same(3, ws_change_tier('order', 'ship', array('ship_date'), $types));
	pg_assert_same(2, ws_change_tier('order', 'update', array('notes'), $types), 'an order\'s notes stay tier 2');

	$areas = pg_test_function_source('ws_assist_change_tier');
	pg_assert_contains("array('delete', 'invoice', 'ship', 'reply', 'contact')", $areas, 'an assistant\'s job classes it as tier 3 too');
}

// Numbers alone, objects of number and carrier, or a JSON list of them;
// blanks and repeats left out; too many or too long refused.
function test_workspace_change_order_ship_parcels_value()
{
	pg_assert_same(array(
		array('number' => 'A1', 'carrier' => ''),
		array('number' => 'B2', 'carrier' => ''),
	), ws_order_ship_parcels_value(" A1 ,\nB2, A1,, ", array(20, 100)));

	pg_assert_same(array(
		array('number' => 'A1', 'carrier' => 'aras'),
		array('number' => 'B2', 'carrier' => 'Kurye Ali'),
	), ws_order_ship_parcels_value('[{"number":"A1","carrier":"aras"},{"number":"B2","carrier":" Kurye  Ali "}]', array(20, 100)));

	pg_assert_same(array(array('number' => 'C3', 'carrier' => 'ups')), ws_order_ship_parcels_value(array(array('C3', 'ups')), array(20, 100)));
	pg_assert_same(array(), ws_order_ship_parcels_value('', array(20, 100)), 'no number is no parcel');

	pg_assert_same(null, ws_order_ship_parcels_value('A1, B2, C3', array(2, 100)), 'more than the limit');
	pg_assert_same(null, ws_order_ship_parcels_value(str_repeat('9', 101), array(20, 100)), 'a number too long');
	pg_assert_same(null, ws_order_ship_parcels_value(array(array('number' => 'A1', 'carrier' => str_repeat('x', 21))), array(20, 100)), 'a carrier longer than the row keeps');
	pg_assert_same(null, ws_order_ship_parcels_value(array(array('number' => array('A1'))), array(20, 100)));

	pg_assert_same('A1 (aras), B2', ws_order_ship_parcels_text(array(array('number' => 'A1', 'carrier' => 'aras'), array('number' => 'B2', 'carrier' => ''))));
}

// A cancelled order, an order with no address, two addresses and none named,
// an address of another order, a comma in a number and a day after today
// are refused; the only address is taken when none is named.
function test_workspace_change_order_ship_refusal()
{
	$one = array(array('id' => 7, 'first_name' => 'Ayşe', 'last_name' => 'Yılmaz', 'company' => '', 'city' => 'İzmir'));
	$two = array_merge($one, array(array('id' => 8, 'first_name' => '', 'last_name' => '', 'company' => 'Kodpen', 'city' => '')));
	$today = '2026-12-16';

	pg_assert_same('', ws_order_ship_refusal('complete', $one, array(), $today));
	pg_assert_same(7, ws_order_ship_address_id(array(), $one));
	pg_assert_same('', ws_order_ship_refusal('exported', $two, array('address_id' => 8, 'ship_date' => $today), $today));

	pg_assert_same(lang('A cancelled order does not ship.'), ws_order_ship_refusal('cancelled', $one, array(), $today));
	pg_assert_same(lang('This order has no shipping address to mark as shipped.'), ws_order_ship_refusal('complete', array(), array(), $today));

	$which = ws_order_ship_refusal('complete', $two, array(), $today);
	pg_assert_contains('7 (Ayşe Yılmaz, İzmir)', $which, 'the addresses are named with their ids');
	pg_assert_contains('8 (Kodpen)', $which);

	pg_assert_contains('7 (Ayşe Yılmaz, İzmir)', ws_order_ship_refusal('complete', $one, array('address_id' => 9), $today), 'another order\'s address');
	pg_assert_same('Ayşe Yılmaz, İzmir', ws_order_ship_address_label($one[0], false), 'the card names it without its id');
	pg_assert_same('#5', ws_order_ship_address_label(array('id' => 5), false));
	pg_assert_same(lang('A tracking number cannot contain a comma.'), ws_order_ship_refusal('complete', $one, array('parcels' => array(array('number' => 'A,1', 'carrier' => ''))), $today));
	pg_assert_same(lang('A shipment cannot be marked shipped on a day after today.'), ws_order_ship_refusal('complete', $one, array('ship_date' => '2026-12-17'), $today));
}

// What View Order's mark sends, on the ship date given or today, with each
// number's carrier: a known one by its key, another as typed, none plain.
function test_workspace_change_order_ship_request()
{
	$mark = array(
		'recipient' => array('id' => 7, 'ship_date' => '0000-00-00', 'delivery_date' => '2026-12-20'),
		'items'     => array(array('id' => 31, 'quantity' => 2, 'shipped_quantity' => 0)),
	);

	$plain = ws_order_ship_request($mark, array(), '2026-12-16');
	pg_assert_same(pg_order_ship_mark_request($mark['recipient'], $mark['items'], '2026-12-16', array()), $plain, 'as the button with no number');

	$request = ws_order_ship_request($mark, array(
		'ship_date' => '2026-12-15',
		'parcels'   => array(
			array('number' => 'A1', 'carrier' => ''),
			array('number' => 'B2', 'carrier' => 'Kurye Ali'),
		),
	), '2026-12-16');

	pg_assert_same('2026-12-15', $request['ship_date']);
	pg_assert_true($request['shipped']);
	pg_assert_same(array(array('id' => 31, 'shipped_quantity' => 2)), $request['items'], 'every line shipped in full');
	pg_assert_same(array('A1', array('number' => 'B2', 'carrier' => 'Kurye Ali')), $request['tracking_numbers']);
}

// Goods that are not in the shop yet: the action goes on only with a number,
// and not once a quantity was counted.
function test_workspace_change_order_ship_waits_for_its_goods()
{
	$mark = array('offered' => false, 'rest' => false, 'not_in' => true, 'items' => array(array('id' => 31, 'show_shipped_quantity' => 0)));
	$number = array('parcels' => array(array('number' => 'A1', 'carrier' => '')));

	pg_assert_false(ws_order_ship_takes($mark, array()));
	pg_assert_false(ws_order_ship_takes($mark, array('parcels' => array())));
	pg_assert_true(ws_order_ship_takes($mark, $number));
	pg_assert_false(ws_order_ship_takes(array('items' => array(array('id' => 31, 'show_shipped_quantity' => 1))) + $mark, $number));
	pg_assert_false(ws_order_ship_takes(array('not_in' => false) + $mark, $number));
	pg_assert_true(ws_order_ship_takes(array('offered' => true, 'not_in' => false) + $mark, array()));
	pg_assert_false(ws_order_ship_takes(array('offered' => true, 'rest' => true) + $mark, array()));
}

// Said only where the shop mails the shipment and the order is its own.
function test_workspace_change_order_ship_mail_warning()
{
	pg_assert_same(lang('The customer is told by e-mail.'), ws_order_ship_mail_warning_of('ready', true, 'a@example.test'));
	pg_assert_same('', ws_order_ship_mail_warning_of('ready', false, 'a@example.test'), 'a marketplace tells its buyer');
	pg_assert_same('', ws_order_ship_mail_warning_of('ready', true, ''), 'an order without an address mails nobody');
	pg_assert_same('', ws_order_ship_mail_warning_of('none', true, 'a@example.test'));
	pg_assert_same('', ws_order_ship_mail_warning_of('flow', true, 'a@example.test'));
}

// Claude, Pinegrap AI and an application are each told of it.
function test_workspace_change_order_ship_is_offered_to_every_proposer()
{
	$api = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/api_proposals.php');
	$claude = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/claude.php');
	$ai = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai.php');

	pg_assert_contains('ship (order only', $api, 'the API\'s changes parameter');
	pg_assert_contains('order (update, ship)', $claude, 'Claude\'s guide');
	pg_assert_contains("array('update', 'create', 'delete', 'add', 'remove', 'invoice', 'ship', 'reply', 'contact')", $ai, 'Pinegrap AI\'s propose_change');
}
