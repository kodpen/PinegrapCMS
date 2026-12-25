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

// UPS prints 1Z 999 AA1 01 2345 6784 and Royal Mail AB 123 456 785 GB; the
// carrier's file has them unspaced. They are one parcel.
function test_order_opened_one_parcel_in_two_spellings()
{
	$rows = array(array('id' => '5', 'number' => '1Z999AA10123456784', 'source' => 'csv'));
	$typed = array('ship_to_id_9_tracking_numbers' => '1Z 999 AA1 01 2345 6784');
	$request = order_opened_test_save(order_opened_test_post($typed), $rows)['request'];

	pg_assert_same(array('1Z 999 AA1 01 2345 6784'), $request['tracking_numbers'], 'typed while the file was read: one entry');

	$post = order_opened_test_post(array('ship_to_id_9_tracking_numbers' => '1Z 999 AA1 01 2345 6784', 'ship_to_id_9_tracking_numbers_was' => '1Z 999 AA1 01 2345 6784'));
	pg_assert_false(isset(order_opened_test_save($post, $rows)['request']['tracking_numbers']), 'left alone, spelled again meanwhile');

	$post = order_opened_test_post(array('ship_to_id_9_tracking_numbers' => 'AB 123 456 785 GB,AB-123-456-785-GB,JD0002'));
	pg_assert_same(array('AB 123 456 785 GB', 'JD0002'), order_opened_test_save($post, array())['request']['tracking_numbers'], 'typed twice');

	$post = order_opened_test_post(array('ship_to_id_9_tracking_numbers' => '1Z 999 AA1 01 2345 6784', 'ship_to_id_9_tracking_numbers_was' => '1Z999AA10123456784',
		'ship_to_id_9_carrier_5' => 'ups', 'ship_to_id_9_carrier_5_was' => ''));
	pg_assert_same(array(array('number' => '1Z 999 AA1 01 2345 6784', 'carrier' => 'ups')), order_opened_test_save($post, $rows)['request']['tracking_numbers'], 'spelled with spaces, and its carrier chosen');
}

// Rows recorded as two before stay two until one is taken out.
function test_order_opened_two_rows_of_one_parcel()
{
	$rows = array(array('id' => '5', 'number' => '1Z999'), array('id' => '6', 'number' => '1Z 999'));
	$both = array('ship_to_id_9_tracking_numbers' => '1Z999,1Z 999', 'ship_to_id_9_tracking_numbers_was' => '1Z999,1Z 999');

	pg_assert_false(isset(order_opened_test_save(order_opened_test_post($both), $rows)['request']['tracking_numbers']), 'nothing changed');

	$request = order_opened_test_save(order_opened_test_post(array('ship_to_id_9_tracking_numbers' => '1Z999') + $both), $rows)['request'];
	pg_assert_same(array('1Z999'), $request['tracking_numbers']);
	pg_assert_same(array('1Z999', '1Z 999'), $request['tracking_numbers_shown']);
}

// The file told the customer of the parcel; the quantity typed beside the same
// number is that parcel's, not a second shipment.
function test_order_opened_quantity_of_a_parcel_told_meanwhile()
{
	$post = order_opened_test_post(array('ship_to_id_9_tracking_numbers' => '1Z 999', 'order_item_id_31_shipped_quantity' => '3'));
	$row = array('id' => '5', 'number' => '1Z999', 'source' => 'csv');

	pg_assert_true(order_opened_test_save($post, array($row))['request']['quantities_told'] ?? false);
	pg_assert_false(isset(order_opened_test_save($post, array())['request']['quantities_told']), 'a parcel nobody recorded');
	pg_assert_false(isset(order_opened_test_save($post, array(array('source' => 'carrier') + $row))['request']['quantities_told']), 'a bought label tells nobody');

	$shown = array('ship_to_id_9_tracking_numbers_was' => '1Z999') + $post;
	pg_assert_false(isset(order_opened_test_save($shown, array($row))['request']['quantities_told']), 'the screen showed the parcel: the quantity is news');

	pg_assert_contains("empty(\$recipient_request['quantities_told'])", file_get_contents(PG_FUNCTIONS_DIR . '/update_order.php'));
}

function test_order_opened_what_a_save_writes()
{
	pg_assert_false(pg_order_ship_request_writes(array(array('id' => '9', 'items' => array()), array('id' => '10'))), 'nothing changed');
	pg_assert_false(pg_order_ship_request_writes(null));

	foreach (array(
		array('ship_date' => '', 'delivery_date' => ''),
		array('tracking_numbers' => array()),
		array('items' => array(array('id' => '31', 'shipped_quantity' => '1'))),
		array('shipped' => true),
	) as $write) {
		pg_assert_true(pg_order_ship_request_writes(array(array('id' => '9'), $write + array('id' => '10'))), key($write));
	}
}

// Save compares and writes under the lock an import, an API report and "Mark
// as shipped" take, and every way out of the branch lets it go.
function test_order_opened_save_takes_the_ship_mark_lock()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/view_order.php');
	$source = substr($source, (int) strpos($source, '// else the user selected to save the order'));
	$lock = strpos($source, 'pg_order_ship_mark_lock(');

	pg_assert_true($lock !== false, 'takes the lock');
	pg_assert_true(strpos($source, 'pg_order_ship_request_writes(') < $lock, 'only for a save that writes');
	pg_assert_true($lock < strrpos($source, '$read_save()'), 'reads again under it');
	pg_assert_true(strrpos($source, '$read_save()') < strpos($source, 'update_order(array('), 'and writes what that read gave');
	pg_assert_true(strpos($source, 'update_order(array(') < strrpos($source, 'pg_order_ship_mark_unlock('), 'lets it go after the write');
	pg_assert_same(2, substr_count(substr($source, $lock), 'pg_order_ship_mark_unlock('), 'on a refused field and after the write');
}

// A caller that takes no lock of its own (the panel's action, a Workspace
// change) is held at the write.
function test_order_opened_update_order_holds_the_lock()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/update_order.php');
	$source = substr($source, (int) strpos($source, 'function update_order('));

	$marks = array_map(function ($mark) use ($source) {
		return strpos($source, $mark);
	}, array('pg_order_ship_request_writes(', 'pg_order_ship_mark_lock(', 'return update_order($request, true)', 'finally', 'pg_order_ship_mark_unlock('));

	pg_assert_false(in_array(false, $marks, true));
	$sorted = $marks;
	sort($sorted);
	pg_assert_same($sorted, $marks);
}
