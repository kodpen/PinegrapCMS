<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a View Order screen opened earlier: a save sends update_order()
 * only what was changed on it (includes/fn/order_opened_earlier.php), so a
 * parcel, date or shipped quantity recorded meanwhile stays, and a refund is
 * refused once the refunded amount it was worked out from has moved
 * (pg_order_refund_moved_error(), includes/fn/payments.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

$order_opened_module = PG_FUNCTIONS_DIR . '/includes/fn/order_opened_earlier.php';

if (is_file($order_opened_module)) {
	require_once($order_opened_module);
}

// The post of address 9 with line 31, opened with nothing recorded.
function order_opened_test_post(array $changes = array())
{
	return $changes + array(
		'ship_to_id_9_ship_date' => '', 'ship_to_id_9_ship_date_was' => '',
		'ship_to_id_9_delivery_date' => '', 'ship_to_id_9_delivery_date_was' => '',
		'ship_to_id_9_tracking_numbers' => '', 'ship_to_id_9_tracking_numbers_was' => '',
		'order_item_id_31_shipped_quantity' => '', 'order_item_id_31_shipped_quantity_was' => '',
	);
}

// What a colleague recorded meanwhile, saved over by $post.
function order_opened_test_save(array $post, $rows = null, array $address = array(), array $item = array())
{
	return pg_order_opened_save_request(
		$post,
		$address + array('id' => '9', 'ship_date' => '2026-12-21', 'delivery_date' => '0000-00-00'),
		($rows === null) ? array(array('id' => '5', 'number' => 'AB123')) : $rows,
		array($item + array('id' => '31', 'quantity' => '3', 'shipped_quantity' => '2', 'show_shipped_quantity' => '1')),
		false);
}

function test_order_opened_untouched_save_sends_nothing()
{
	$save = order_opened_test_save(order_opened_test_post());

	pg_assert_same('', $save['error']);
	pg_assert_same(array('id' => '9', 'items' => array()), $save['request'], 'the parcel, the date and the quantity recorded meanwhile stay');
}

function test_order_opened_number_added_beside_a_new_one()
{
	$request = order_opened_test_save(order_opened_test_post(array('ship_to_id_9_tracking_numbers' => 'NEW9')))['request'];

	pg_assert_same(array('NEW9', 'AB123'), $request['tracking_numbers']);
	pg_assert_same(array(), $request['tracking_numbers_shown'], 'nothing the screen had shown, so nothing to remove');
	pg_assert_false(isset($request['ship_date']), 'the date was left alone');
}

function test_order_opened_only_a_shown_number_is_removed()
{
	$rows = array(array('id' => '4', 'number' => 'OLD1'), array('id' => '5', 'number' => 'AB123'));
	$request = order_opened_test_save(order_opened_test_post(array('ship_to_id_9_tracking_numbers_was' => 'OLD1')), $rows)['request'];

	pg_assert_same(array('AB123'), $request['tracking_numbers']);
	pg_assert_same(array('OLD1'), $request['tracking_numbers_shown']);
}

function test_order_opened_number_removed_meanwhile_stays_removed()
{
	$post = order_opened_test_post(array('ship_to_id_9_tracking_numbers' => 'OLD1,NEW9', 'ship_to_id_9_tracking_numbers_was' => 'OLD1'));

	pg_assert_same(array('NEW9'), order_opened_test_save($post, array())['request']['tracking_numbers']);
}

function test_order_opened_spelling_and_carrier()
{
	$shown = array('ship_to_id_9_tracking_numbers' => 'ab123', 'ship_to_id_9_tracking_numbers_was' => 'ab123');

	pg_assert_false(isset(order_opened_test_save(order_opened_test_post($shown))['request']['tracking_numbers']), 'a spelling corrected meanwhile stays');

	$post = order_opened_test_post(array('ship_to_id_9_tracking_numbers' => 'Ab123') + $shown);
	pg_assert_same(array('Ab123'), order_opened_test_save($post)['request']['tracking_numbers'], 'a spelling corrected on the screen');

	$post = order_opened_test_post($shown + array('ship_to_id_9_carrier_5' => 'ups', 'ship_to_id_9_carrier_5_was' => 'ups'));
	pg_assert_false(isset(order_opened_test_save($post)['request']['tracking_numbers']), 'a carrier left alone');

	$post['ship_to_id_9_carrier_5'] = '';
	pg_assert_same(array(array('number' => 'AB123', 'carrier' => '')), order_opened_test_save($post)['request']['tracking_numbers'], 'Automatic chosen');
}

// A number typed twice is one parcel, and case makes no other.
function test_order_opened_numbers_once()
{
	pg_assert_same(array(), pg_order_opened_numbers(''));
	pg_assert_same(array('AB123', '998877'), array_values(pg_order_opened_numbers(' AB123 , ,998877,AB123,ab123')));
	pg_assert_same(array('İSTANBUL1'), array_values(pg_order_opened_numbers('İSTANBUL1,İSTANBUL1')));
}

function test_order_opened_dates()
{
	$request = order_opened_test_save(order_opened_test_post(array('ship_to_id_9_delivery_date' => '24.12.2026')))['request'];
	pg_assert_same('2026-12-21', $request['ship_date'], 'the ship date recorded meanwhile goes back as it is');
	pg_assert_same('2026-12-24', $request['delivery_date']);

	$save = order_opened_test_save(order_opened_test_post(array('ship_to_id_9_delivery_date' => '20.12.2026')));
	pg_assert_same('ship_to_id_9_delivery_date', $save['field'], 'before the ship date recorded meanwhile');

	$save = order_opened_test_save(order_opened_test_post(array('ship_to_id_9_ship_date' => '32/13/2026')));
	pg_assert_same('ship_to_id_9_ship_date', $save['field'], 'no real day');

	$post = order_opened_test_post(array('ship_to_id_9_ship_date' => '', 'ship_to_id_9_ship_date_was' => '2026-12-21'));
	pg_assert_same('', order_opened_test_save($post)['request']['ship_date'], 'emptied on the screen');
}

function test_order_opened_quantity()
{
	$request = order_opened_test_save(order_opened_test_post(array('order_item_id_31_shipped_quantity' => '3')))['request'];
	pg_assert_same(array(array('id' => '31', 'shipped_quantity' => '3')), $request['items']);

	$post = order_opened_test_post(array('order_item_id_31_shipped_quantity' => '', 'order_item_id_31_shipped_quantity_was' => '2'));
	pg_assert_same(array(array('id' => '31', 'shipped_quantity' => '')), order_opened_test_save($post)['request']['items'], 'emptied on the screen');

	$save = order_opened_test_save(order_opened_test_post(array('order_item_id_31_shipped_quantity' => '4')));
	pg_assert_same('order_item_id_31_shipped_quantity', $save['field'], 'more than was ordered');
}

// A form without the "_was" fields is written as posted.
function test_order_opened_form_without_was_fields()
{
	$post = array(
		'ship_to_id_9_ship_date' => '', 'ship_to_id_9_delivery_date' => '',
		'ship_to_id_9_tracking_numbers' => 'AB123,X1', 'ship_to_id_9_carrier_5' => 'ups',
		'order_item_id_31_shipped_quantity' => '');

	pg_assert_same(array(
		'id' => '9',
		'items' => array(array('id' => '31', 'shipped_quantity' => '')),
		'ship_date' => '',
		'delivery_date' => '',
		'tracking_numbers' => array(array('number' => 'AB123', 'carrier' => 'ups'), 'X1'),
	), order_opened_test_save($post)['request']);
}

// An address that was not drawn keeps everything.
function test_order_opened_address_not_on_the_screen()
{
	pg_assert_same(array('id' => '9', 'items' => array()), order_opened_test_save(array('id' => '7'))['request']);
}

// After a refusal: what was left alone shows what is stored now, a change
// what was typed, and a post without the field (the Refund window's) what is
// stored.
function test_order_opened_value_drawn_again()
{
	pg_assert_same('2', pg_order_opened_value(null, null, '2'));
	pg_assert_same('2', pg_order_opened_value('', '', '2'));
	pg_assert_same('3', pg_order_opened_value('3', '', '2'));
	pg_assert_same('', pg_order_opened_value('', null, '2'));
	pg_assert_same(array('AB123'), array_values(pg_order_opened_merge_numbers(null, null, array('AB123'))['numbers']));
}

function test_order_refund_moved()
{
	$order = array('refunded_amount' => '4000', 'charged_currency' => '');

	pg_assert_same('', pg_order_refund_moved_error('4000', $order), 'the amount the screen showed');
	pg_assert_same('', pg_order_refund_moved_error(null, $order), 'a form without the field');
	pg_assert_same('', pg_order_refund_moved_error(array('0'), $order), 'no figure');
	pg_assert_contains(pg_order_money($order, 3000), pg_order_refund_moved_error('1000', $order), 'names what was refunded meanwhile');
	pg_assert_same('', pg_order_refund_moved_error('0', array('refunded_amount' => null)), 'nothing refunded yet');
}

// The screens post the figure and both refunds ask under the refund lock,
// before the payment service is called.
function test_order_refund_moved_is_asked_under_the_lock()
{
	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/view_order.php');
	$send = pg_test_function_source('pg_order_refund_send');
	$lock = strpos($send, 'pg_payment_refund_locks_take(array($lock), 0)');
	$plan = strpos($send, 'pg_order_refund_plan($order_id, $ask)');

	pg_assert_contains('name="refunded_was"', $screen);
	pg_assert_contains("'refunded_was'    => \$_POST['refunded_was'] ?? null", $screen);
	pg_assert_contains("pg_order_refund_moved_error(\$ask['refunded_was'] ?? null, \$order)", pg_test_function_source('pg_order_refund_plan'));
	pg_assert_true(($lock !== false) && ($plan > $lock), 'under the lock');
	pg_assert_true($plan < strpos($send, 'pg_order_refund_send_locked($plan'), 'before the money moves');

	$returns = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/returns.php');
	$start = strpos($returns, 'function pg_return_refund(');
	$check = strpos($returns, "pg_order_refund_moved_error(\$options['refunded_was'] ?? null", $start);

	pg_assert_true($check > strpos($returns, 'pg_payment_refund_locks_take(', $start), 'the return\'s refund, under the lock');
	pg_assert_true($check < strpos($returns, "pg_return_move(\$return['id'], 'refunded'", $start), 'before the return moves');
	pg_assert_contains('name="refunded_was"', file_get_contents(PG_FUNCTIONS_DIR . '/view_return.php'));
}

// update_order() removes every number left out, as its other callers count
// on, unless the caller names the ones its screen had shown.
function test_order_opened_prune_is_told_the_shown_numbers()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/update_order.php');

	pg_assert_contains("isset(\$recipient_request['tracking_numbers_shown']) ? (array) \$recipient_request['tracking_numbers_shown'] : null", $source);
	pg_assert_contains('pg_order_access_waiting_html(pg_order_access_waiting($id))', file_get_contents(PG_FUNCTIONS_DIR . '/view_order.php'), 'the notice of folder access that waits');
}
