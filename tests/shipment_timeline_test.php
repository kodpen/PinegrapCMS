<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_shipment_timeline_steps() in includes/fn/shipping.php: the
 * order view timeline says Shipped and Delivered only when a parcel or a
 * shipped quantity records it, and keeps the checkout estimate otherwise,
 * even after the estimated day has passed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _shipment_timeline_address($ship_date, $delivery_date, $shipped_quantity = 0, $parcels = array(), $lines = array())
{
	return array(
		'lines'            => $lines,
		'ship_date'        => $ship_date,
		'delivery_date'    => $delivery_date,
		'shipped_quantity' => $shipped_quantity,
		'parcels'          => $parcels,
	);
}

// A same-day ship estimate with nothing shipped stays an estimate.
function test_shipment_timeline_today_without_record_is_estimate()
{
	$today = date('Y-m-d');
	$steps = pg_shipment_timeline_steps(array(_shipment_timeline_address($today, $today)));
	pg_assert_same(strtotime($today), $steps['shipped']['ts']);
	pg_assert_true($steps['shipped']['estimate'], 'shipped estimate');
	pg_assert_same(strtotime($today), $steps['delivered']['ts']);
	pg_assert_true($steps['delivered']['estimate'], 'delivered estimate');
}

// Days long past, still without a record, stay estimates.
function test_shipment_timeline_past_dates_without_record_are_estimates()
{
	$steps = pg_shipment_timeline_steps(array(_shipment_timeline_address('2020-01-02', '2020-01-05')));
	pg_assert_same(strtotime('2020-01-02'), $steps['shipped']['ts']);
	pg_assert_true($steps['shipped']['estimate'], 'shipped estimate');
	pg_assert_same(strtotime('2020-01-05'), $steps['delivered']['ts']);
	pg_assert_true($steps['delivered']['estimate'], 'delivered estimate');
}

// A parcel's shipped_at is the shipped day; delivery stays an estimate.
function test_shipment_timeline_parcel_shipped_at()
{
	$at = mktime(14, 30, 0, 3, 4, 2026);
	$steps = pg_shipment_timeline_steps(array(_shipment_timeline_address('2026-03-02', '2026-03-09', 0, array(
		array('shipped_at' => $at, 'delivered_at' => 0),
	))));
	pg_assert_same($at, $steps['shipped']['ts']);
	pg_assert_false($steps['shipped']['estimate'], 'shipped is a record');
	pg_assert_same(strtotime('2026-03-09'), $steps['delivered']['ts']);
	pg_assert_true($steps['delivered']['estimate'], 'delivered estimate');
}

// An old parcel without shipped_at is shipped on the address's ship_date.
function test_shipment_timeline_old_parcel_uses_ship_date()
{
	$steps = pg_shipment_timeline_steps(array(_shipment_timeline_address('2024-05-06', '2024-05-08', 0, array(
		array('shipped_at' => 0, 'delivered_at' => 0),
	))));
	pg_assert_same(strtotime('2024-05-06'), $steps['shipped']['ts']);
	pg_assert_false($steps['shipped']['estimate'], 'shipped is a record');
}

// A shipped quantity without a parcel ("Mark Shipped") is a record too.
function test_shipment_timeline_shipped_quantity_without_parcel()
{
	$steps = pg_shipment_timeline_steps(array(_shipment_timeline_address('2024-05-06', '2024-05-08', 2)));
	pg_assert_same(strtotime('2024-05-06'), $steps['shipped']['ts']);
	pg_assert_false($steps['shipped']['estimate'], 'shipped is a record');
	pg_assert_true($steps['delivered']['estimate'], 'delivered estimate');
}

function _shipment_timeline_line($quantity, $shipped = null)
{
	return array(
		'quantity'              => $quantity,
		'shipped_quantity'      => (int) $shipped,
		'show_shipped_quantity' => ($shipped === null) ? 0 : 1,
	);
}

// One address, three parcels: Delivered only when the last one arrived, on
// its day.
function test_shipment_timeline_delivered_when_every_parcel_is()
{
	$sent = mktime(8, 0, 0, 6, 8, 2026);
	$late = mktime(10, 0, 0, 6, 12, 2026);
	$early = mktime(9, 0, 0, 6, 10, 2026);
	$parcels = array(
		array('shipped_at' => $sent, 'delivered_at' => $late),
		array('shipped_at' => $sent, 'delivered_at' => 0),
		array('shipped_at' => $sent, 'delivered_at' => $early),
	);
	$steps = pg_shipment_timeline_steps(array(_shipment_timeline_address('2026-06-08', '2026-06-11', 1, $parcels)));
	pg_assert_same(strtotime('2026-06-11'), $steps['delivered']['ts'], 'one on its way: the estimate stays');
	pg_assert_true($steps['delivered']['estimate'], 'one on its way');
	pg_assert_same(array(2, 3), array($steps['delivered']['arrived'], $steps['delivered']['parcels']), 'how many arrived');

	$parcels[1]['delivered_at'] = $early;
	$steps = pg_shipment_timeline_steps(array(_shipment_timeline_address('2026-06-08', '2026-06-11', 1, $parcels)));
	pg_assert_same($late, $steps['delivered']['ts'], 'the last parcel\'s day');
	pg_assert_false($steps['delivered']['estimate'], 'all arrived');
}

// Two addresses: one that waits, for its parcel or for its shipping, holds
// the step back.
function test_shipment_timeline_delivered_waits_for_every_address()
{
	$at = mktime(9, 0, 0, 6, 10, 2026);
	$here = _shipment_timeline_address('2026-06-08', '2026-06-11', 0, array(array('shipped_at' => $at, 'delivered_at' => $at)), array(_shipment_timeline_line(1)));

	$steps = pg_shipment_timeline_steps(array($here, _shipment_timeline_address('2026-06-08', '2026-06-13', 0, array(array('shipped_at' => $at, 'delivered_at' => 0)), array(_shipment_timeline_line(1)))));
	pg_assert_true($steps['delivered']['estimate'], 'the other parcel is on its way');
	pg_assert_same(array(1, 2), array($steps['delivered']['arrived'], $steps['delivered']['parcels']));

	$steps = pg_shipment_timeline_steps(array($here, _shipment_timeline_address('2026-06-08', '2026-06-13', 0, array(), array(_shipment_timeline_line(1)))));
	pg_assert_true($steps['delivered']['estimate'], 'the other address has not been shipped');

	$steps = pg_shipment_timeline_steps(array($here, _shipment_timeline_address('2026-06-08', '2026-06-13')));
	pg_assert_false($steps['delivered']['estimate'], 'an address without a line waits for nothing');
}

// A line with quantity left to ship holds it back; one that keeps no shipped
// quantity went with its address's parcel.
function test_shipment_timeline_delivered_waits_for_the_quantity_left()
{
	$at = mktime(9, 0, 0, 6, 10, 2026);
	$parcels = array(array('shipped_at' => $at, 'delivered_at' => $at));
	$delivered = function ($shipped, $lines) use ($parcels) {
		$steps = pg_shipment_timeline_steps(array(_shipment_timeline_address('2026-06-08', '2026-06-11', $shipped, $parcels, $lines)));
		return !$steps['delivered']['estimate'];
	};
	pg_assert_false($delivered(1, array(_shipment_timeline_line(3, 1))), 'one of three sent');
	pg_assert_false($delivered(2, array(_shipment_timeline_line(2, 2), _shipment_timeline_line(1, 0))), 'a line not sent at all');
	pg_assert_true($delivered(3, array(_shipment_timeline_line(3, 3))), 'all sent');
	pg_assert_true($delivered(0, array(_shipment_timeline_line(3))), 'only a tracking number was entered');
}

// The line under the step: from the first parcel that arrived until the step
// is a record.
function test_shipment_timeline_delivered_note()
{
	pg_assert_same('1 of 2 parcels delivered', pg_shipment_delivered_note(array('ts' => 5, 'estimate' => true, 'arrived' => 1, 'parcels' => 2)));
	pg_assert_same('2 of 2 parcels delivered, the rest is still to be shipped', pg_shipment_delivered_note(array('ts' => 5, 'estimate' => true, 'arrived' => 2, 'parcels' => 2)));
	pg_assert_same('', pg_shipment_delivered_note(array('ts' => 5, 'estimate' => true, 'arrived' => 0, 'parcels' => 2)), 'none arrived yet');
	pg_assert_same('', pg_shipment_delivered_note(array('ts' => 5, 'estimate' => false, 'arrived' => 2, 'parcels' => 2)), 'delivered');
}

// Two addresses: the shipped one's real day wins over the other's earlier estimate.
function test_shipment_timeline_shipped_address_wins()
{
	$steps = pg_shipment_timeline_steps(array(
		_shipment_timeline_address('2026-02-01', '2026-02-03'),
		_shipment_timeline_address('2026-02-05', '2026-02-07', 1),
	));
	pg_assert_same(strtotime('2026-02-05'), $steps['shipped']['ts']);
	pg_assert_false($steps['shipped']['estimate'], 'shipped is a record');
	pg_assert_same(strtotime('2026-02-03'), $steps['delivered']['ts']);
	pg_assert_true($steps['delivered']['estimate'], 'delivered estimate');
}

// No dates and no record: no step at all.
function test_shipment_timeline_no_dates_no_steps()
{
	$steps = pg_shipment_timeline_steps(array(
		_shipment_timeline_address('', ''),
		_shipment_timeline_address('0000-00-00', '0000-00-00'),
	));
	pg_assert_same(0, $steps['shipped']['ts']);
	pg_assert_same(0, $steps['delivered']['ts']);
	$steps = pg_shipment_timeline_steps(array());
	pg_assert_same(0, $steps['shipped']['ts']);
}

// The order view labels the steps from the helper, not from today's date.
function test_shipment_timeline_order_view_uses_helper()
{
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/widgets.php');
	pg_assert_contains('pg_shipment_timeline_steps(', $source);
	pg_assert_contains('pg_shipment_delivered_note(', $source);
	pg_assert_false(strpos($source, '($shipping_ts > $_today_ts)') !== false, 'no date comparison left');
	pg_assert_false(strpos($source, '($delivery_ts > $_today_ts)') !== false, 'no date comparison left');
}

function _shipment_timeline_returned($at, $shipped_at, $name = '')
{
	return array('name' => $name) + _shipment_timeline_address('2026-06-08', '2026-06-11', 0, array(
		array('shipped_at' => $shipped_at, 'delivered_at' => 0, 'status' => 'returned', 'status_at' => $at),
	), array(_shipment_timeline_line(1)));
}

// A parcel on its way back has no delivery day: the step says where it goes.
function test_shipment_timeline_returned_parcel_has_no_estimate()
{
	$sent = mktime(8, 0, 0, 6, 8, 2026);
	$back = mktime(9, 0, 0, 6, 12, 2026);
	$steps = pg_shipment_timeline_steps(array(_shipment_timeline_returned($back, $sent, 'Ann Lee')));

	pg_assert_same(0, $steps['delivered']['ts'], 'no estimated delivery');
	pg_assert_same(array(array('ts' => $back, 'name' => '')), $steps['returned'], 'one address needs no name');
	pg_assert_same($sent, $steps['shipped']['ts'], 'it was shipped');
	pg_assert_false($steps['shipped']['estimate']);

	// Two addresses, both back: one step, on the later day.
	$steps = pg_shipment_timeline_steps(array(_shipment_timeline_returned($back, $sent, 'Ann Lee'), _shipment_timeline_returned($back + 86400, $sent, 'Bob Ray')));
	pg_assert_same(0, $steps['delivered']['ts']);
	pg_assert_same(array(array('ts' => $back + 86400, 'name' => '')), $steps['returned']);
}

// One address returned, the other not: each says its own.
function test_shipment_timeline_returned_beside_another_address()
{
	$sent = mktime(8, 0, 0, 6, 8, 2026);
	$back = mktime(9, 0, 0, 6, 12, 2026);
	$here = mktime(10, 0, 0, 6, 11, 2026);
	$returned = _shipment_timeline_returned($back, $sent, 'Ann Lee');
	$other = function ($delivered_at) use ($sent) {
		return array('name' => 'Bob Ray') + _shipment_timeline_address('2026-06-08', '2026-06-20', 0, array(
			array('shipped_at' => $sent, 'delivered_at' => $delivered_at, 'status' => ($delivered_at > 0) ? 'delivered' : 'in_transit', 'status_at' => $sent),
		), array(_shipment_timeline_line(1)));
	};

	$steps = pg_shipment_timeline_steps(array($returned, $other(0)));
	pg_assert_same(strtotime('2026-06-20'), $steps['delivered']['ts'], 'the day of the parcel still on its way');
	pg_assert_true($steps['delivered']['estimate']);
	pg_assert_same(array(array('ts' => $back, 'name' => 'Ann Lee')), $steps['returned'], 'the address is named');

	$steps = pg_shipment_timeline_steps(array($returned, $other($here)));
	pg_assert_same($here, $steps['delivered']['ts'], 'the other address has its parcel');
	pg_assert_false($steps['delivered']['estimate'], 'nothing else is on its way');
	pg_assert_same('1 of 2 parcels delivered', pg_shipment_delivered_note($steps['delivered']));
}

// Only when every parcel of the address is back, as on View Order.
function test_shipment_timeline_one_of_two_parcels_returned()
{
	$sent = mktime(8, 0, 0, 6, 8, 2026);
	$steps = pg_shipment_timeline_steps(array(_shipment_timeline_address('2026-06-08', '2026-06-11', 0, array(
		array('shipped_at' => $sent, 'delivered_at' => 0, 'status' => 'returned', 'status_at' => $sent),
		array('shipped_at' => $sent, 'delivered_at' => 0, 'status' => 'in_transit', 'status_at' => $sent),
	), array(_shipment_timeline_line(2)))));

	pg_assert_same(strtotime('2026-06-11'), $steps['delivered']['ts']);
	pg_assert_same(array(), $steps['returned']);
}

// The order view hands the status over and draws the step; a cancelled order
// keeps it, though its estimates go.
function test_order_view_says_returned_to_sender()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	pg_assert_contains("'status'       => isset(\$_tr['status']) ? (string)\$_tr['status'] : '',", $source);
	pg_assert_contains("\$_ov_returns[] = pg_sw_order_returned_step(\$_returned['name'], \$_fmt_ts(\$_returned['ts'], false));", $source);
	pg_assert_contains('? array_merge($timeline_events, $_ov_returns, $_ov_arrivals)', $source, 'a return before a day still to come');

	$step = pg_sw_order_returned_step('Ann Lee', '12.06.2026');
	pg_assert_same('Returned to sender', $step['label']);
	pg_assert_same('Ann Lee', $step['note']);

	$kept = pg_sw_order_steps_settled(array(
		array('label' => 'Estimated delivery', 'ts' => '11.06.2026', 'kind' => 'delivered', 'estimate' => true),
		$step,
		array('label' => 'Cancelled', 'ts' => '13.06.2026', 'kind' => 'cancelled'),
	));
	pg_assert_same(array('Returned to sender', 'Cancelled'), array_column($kept, 'label'));
}

function _shipment_timeline_mixed($parcels, $lines = null)
{
	return _shipment_timeline_address('2026-06-08', '2026-06-20', 0, $parcels, ($lines === null) ? array(_shipment_timeline_line(2)) : $lines);
}

// One address, a parcel back and another delivered: nothing is on its way, so
// the day the other arrived speaks and no estimate does.
function test_shipment_timeline_returned_beside_delivered_in_one_address()
{
	$sent = mktime(8, 0, 0, 6, 8, 2026);
	$here = mktime(10, 0, 0, 6, 11, 2026);
	$back = array('shipped_at' => $sent, 'delivered_at' => 0, 'status' => 'returned', 'status_at' => $here + 86400);
	$arrived = array('shipped_at' => $sent, 'delivered_at' => $here, 'status' => 'delivered', 'status_at' => $here);

	$steps = pg_shipment_timeline_steps(array(_shipment_timeline_mixed(array($back, $arrived))));
	pg_assert_same($here, $steps['delivered']['ts'], 'the day it arrived');
	pg_assert_false($steps['delivered']['estimate'], 'no estimate is left');
	pg_assert_same('1 of 2 parcels delivered', pg_shipment_delivered_note($steps['delivered']));
	pg_assert_same(array(), $steps['returned'], 'the address is not returned, as on View Order');

	// A third one on its way, or a line still to be sent, speaks.
	$steps = pg_shipment_timeline_steps(array(_shipment_timeline_mixed(array($back, $arrived, array('shipped_at' => $sent, 'delivered_at' => 0, 'status' => 'in_transit', 'status_at' => $sent)))));
	pg_assert_same(array(strtotime('2026-06-20'), true), array($steps['delivered']['ts'], $steps['delivered']['estimate']));
	$steps = pg_shipment_timeline_steps(array(_shipment_timeline_mixed(array($back, $arrived), array(_shipment_timeline_line(3, 2)))));
	pg_assert_same(array(strtotime('2026-06-20'), true), array($steps['delivered']['ts'], $steps['delivered']['estimate']));

	// A parcel that was handed over and then came back did not stay.
	$steps = pg_shipment_timeline_steps(array(_shipment_timeline_mixed(array($arrived, array('delivered_at' => $here + 3600) + $back))));
	pg_assert_same($here, $steps['delivered']['ts']);
	pg_assert_false($steps['delivered']['estimate']);
	pg_assert_same(1, $steps['delivered']['arrived']);
}

// The estimate is that of the addresses still waiting, never of one whose
// parcels have all arrived.
function test_shipment_timeline_estimate_is_of_what_is_on_its_way()
{
	$at = mktime(9, 0, 0, 6, 10, 2026);
	$here = _shipment_timeline_address('2026-06-08', '2026-06-11', 0, array(array('shipped_at' => $at, 'delivered_at' => $at)), array(_shipment_timeline_line(1)));
	$other = _shipment_timeline_address('2026-06-08', '2026-06-13', 0, array(array('shipped_at' => $at, 'delivered_at' => 0)), array(_shipment_timeline_line(1)));

	pg_assert_same(strtotime('2026-06-13'), pg_shipment_timeline_steps(array($here, $other))['delivered']['ts']);
}

// The recipient's "Estimated delivery date" and "Delivered date" follow the
// same rule: the stored delivery_date is the checkout's estimate, no arrival.
function test_order_view_recipient_days_are_true()
{
	$sent = mktime(8, 0, 0, 6, 8, 2026);
	$here = mktime(10, 0, 0, 6, 11, 2026);
	$row = array('first_name' => 'Ann', 'arrival_date' => '2026-06-19', 'delivery_date' => '2026-06-20', 'ship_date' => '2026-06-08');
	$days = function ($parcels, $lines = null) use ($row) {
		$out = pg_sw_order_recipient_days($row, _shipment_timeline_mixed($parcels, $lines));
		pg_assert_same(array('Ann', '2026-06-08'), array($out['first_name'], $out['ship_date']), 'the rest is left');
		return array($out['arrival_date'], $out['delivery_date']);
	};
	$back = array('shipped_at' => $sent, 'delivered_at' => 0, 'status' => 'returned');
	$way = array('shipped_at' => $sent, 'delivered_at' => 0, 'status' => 'in_transit');
	$arrived = array('shipped_at' => $sent, 'delivered_at' => $here, 'status' => 'delivered');

	pg_assert_same(array('2026-06-19', ''), $days(array()), 'not sent');
	pg_assert_same(array('2026-06-19', ''), $days(array($way)), 'on its way');
	pg_assert_same(array('2026-06-19', ''), $days(array($way, $arrived)), 'one of two arrived');
	pg_assert_same(array('2026-06-19', ''), $days(array($arrived), array(_shipment_timeline_line(3, 1))), 'the rest is still to be sent');
	pg_assert_same(array('', '2026-06-11'), $days(array($arrived)), 'arrived');
	pg_assert_same(array('', '2026-06-11'), $days(array($back, $arrived)), 'one back, one arrived');
	pg_assert_same(array('', ''), $days(array($back)), 'back');

	pg_assert_same(array('first_name' => 'Ann'), pg_sw_order_recipient_days(array('first_name' => 'Ann'), array()), 'no column is added');
	pg_assert_same('', pg_sw_entity_values('ship_to', pg_sw_order_recipient_days($row, _shipment_timeline_mixed(array($way))))['__shipping_delivered_date']);

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');
	pg_assert_same(2, substr_count($source, 'pg_sw_order_recipient_days('), 'the first recipient and the recipients list');
}
