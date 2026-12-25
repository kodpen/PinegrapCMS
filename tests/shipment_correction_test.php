<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a corrected delivery date, tracking number or ship date does
 * to the parcels of an address (includes/fn/shipment_correction.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/shipping.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/shipment_correction.php';

// The moment of the save in every case below.
function shipment_correction_test_now()
{
	return strtotime('2026-12-23 15:00:00');
}

// A parcel whose delivery staff entered on 20 December for the 16th.
function shipment_correction_test_typed()
{
	return array('id' => 5, 'number' => 'A1', 'status_at' => strtotime('2026-12-20 09:30:00'), 'delivered_at' => strtotime('2026-12-16 12:00:00'));
}

function test_shipment_correction_moves_the_delivery_staff_entered()
{
	$now = shipment_correction_test_now();
	$rows = array(shipment_correction_test_typed());

	pg_assert_same(array(5 => strtotime('2026-12-22 12:00:00')), pg_shipment_correction_delivery($rows, '2026-12-16', '2026-12-22', $now));
	pg_assert_same(array(5 => $now), pg_shipment_correction_delivery($rows, '2026-12-16', '2026-12-23', $now), 'today is now');
}

// Cleared, or an estimate again: the goods have not arrived.
function test_shipment_correction_takes_the_delivery_back()
{
	$rows = array(shipment_correction_test_typed());

	foreach (array('', '0000-00-00', '2026-12-26') as $after) {
		pg_assert_same(array(5 => 0), pg_shipment_correction_delivery($rows, '2026-12-16', $after, shipment_correction_test_now()), $after);
	}
}

// A delivery entered on its own day is stamped with the moment of the save.
function test_shipment_correction_knows_a_delivery_entered_the_same_day()
{
	$at = strtotime('2026-12-20 09:30:00');
	$rows = array(array('id' => 5, 'number' => 'A1', 'status_at' => $at, 'delivered_at' => $at));

	pg_assert_same(array(5 => strtotime('2026-12-19 12:00:00')), pg_shipment_correction_delivery($rows, '2026-12-20', '2026-12-19', shipment_correction_test_now()));
}

function test_shipment_correction_keeps_a_carriers_delivery()
{
	$rows = array(array('id' => 5, 'number' => 'A1', 'status_at' => strtotime('2026-12-16 18:00:00'), 'delivered_at' => strtotime('2026-12-16 10:42:00')));

	pg_assert_same(array(), pg_shipment_correction_delivery($rows, '2026-12-16', '2026-12-22', shipment_correction_test_now()));
	pg_assert_same(array(), pg_shipment_correction_delivery($rows, '2026-12-16', '', shipment_correction_test_now()));
}

// The same date, another day's delivery, no date before, a parcel on its way.
function test_shipment_correction_leaves_what_the_date_did_not_say()
{
	$now = shipment_correction_test_now();
	$rows = array(shipment_correction_test_typed());

	pg_assert_same(array(), pg_shipment_correction_delivery($rows, '2026-12-16', '2026-12-16', $now));
	pg_assert_same(array(), pg_shipment_correction_delivery($rows, '2026-12-18', '2026-12-22', $now));
	pg_assert_same(array(), pg_shipment_correction_delivery($rows, '', '2026-12-22', $now));
	pg_assert_same(array(), pg_shipment_correction_delivery(array(array('delivered_at' => 0) + $rows[0]), '2026-12-16', '', $now));
}

// With a parcel still on its way a new date is that parcel's arrival; a
// cleared date says none has arrived.
function test_shipment_correction_reads_a_new_date_as_the_waiting_parcels()
{
	$typed = shipment_correction_test_typed();
	$rows = array($typed, array('id' => 6, 'number' => 'A2', 'delivered_at' => 0) + $typed);

	pg_assert_same(array(), pg_shipment_correction_delivery($rows, '2026-12-16', '2026-12-22', shipment_correction_test_now()));
	pg_assert_same(array(5 => 0), pg_shipment_correction_delivery($rows, '2026-12-16', '', shipment_correction_test_now()));
}

// One number out, one in: the parcel keeps the day it left and the delivery
// staff entered.
function test_shipment_correction_number_keeps_the_parcels_days()
{
	$old = array('status' => 'delivered', 'shipped_at' => 1765800000) + shipment_correction_test_typed();
	$new = array('id' => 9, 'number' => 'B1', 'status' => 'created', 'status_at' => 1766500000, 'shipped_at' => 1766500000, 'delivered_at' => 0);
	$other = array('id' => 6, 'number' => 'A2') + $old;

	$kept = array('id' => 9, 'shipped_at' => 1765800000, 'delivered_at' => $old['delivered_at'], 'status_at' => $old['status_at']);

	pg_assert_same($kept, pg_shipment_correction_number(array($old), array($new), '2026-12-16'));
	pg_assert_same($kept, pg_shipment_correction_number(array($other, $old), array($other, $new), '2026-12-16'), 'the other parcel stays');

	// Delivered on a day staff never entered: the carrier spoke of the wrong number.
	pg_assert_same(array('id' => 9, 'shipped_at' => 1765800000, 'delivered_at' => 0, 'status_at' => 0), pg_shipment_correction_number(array($old), array($new), '2026-12-24'));
}

// A number added, taken out, or two exchanged at once is no correction, and
// neither is the new number of a parcel that came back.
function test_shipment_correction_number_only_for_one_exchanged()
{
	$old = array('status' => 'delivered', 'shipped_at' => 1765800000) + shipment_correction_test_typed();
	$new = array('id' => 9, 'number' => 'B1') + $old;
	$newer = array('id' => 10, 'number' => 'B2') + $old;
	$other = array('id' => 6, 'number' => 'A2') + $old;

	pg_assert_same(null, pg_shipment_correction_number(array($old), array($old, $new), '2026-12-16'));
	pg_assert_same(null, pg_shipment_correction_number(array($old, $other), array($old), '2026-12-16'));
	pg_assert_same(null, pg_shipment_correction_number(array($old, $other), array($new, $newer), '2026-12-16'));
	pg_assert_same(null, pg_shipment_correction_number(array(), array($new), '2026-12-16'));

	foreach (array('returned', 'exception') as $status) {
		pg_assert_same(null, pg_shipment_correction_number(array(array('status' => $status) + $old), array($new), '2026-12-16'), $status);
	}
}

// Only a date the save changes to a day that has come says when goods left.
function test_shipment_correction_ship_time()
{
	$now = shipment_correction_test_now();

	pg_assert_same(strtotime('2026-12-15 12:00:00'), pg_shipment_correction_ship_time('2026-12-24', '2026-12-15', $now));
	pg_assert_same($now, pg_shipment_correction_ship_time('0000-00-00', '2026-12-23', $now));

	foreach (array('2026-12-15', '', '0000-00-00', '2026-12-24') as $after) {
		pg_assert_same(0, pg_shipment_correction_ship_time('2026-12-15', $after, $now), $after);
	}
}

function test_shipment_correction_ship_date_moves_its_own_parcels()
{
	$noon = strtotime('2026-12-15 12:00:00');
	$saved = strtotime('2026-12-20 09:30:00');
	$stated = array('id' => 5, 'shipped_at' => $noon, 'created_at' => $saved);
	$unstated = array('id' => 6, 'shipped_at' => $saved, 'created_at' => $saved);

	pg_assert_same(array(5), pg_shipment_correction_shipped(array($stated), '2026-12-15'));
	pg_assert_same(array(6), pg_shipment_correction_shipped(array($unstated), '2026-12-24'), 'nobody stated its day');
	pg_assert_same(array(5), pg_shipment_correction_shipped(array($stated, $unstated), '2026-12-15'), 'the later parcel keeps its day');
	pg_assert_same(array(), pg_shipment_correction_shipped(array($stated), '2026-12-17'));
	pg_assert_same(array(), pg_shipment_correction_shipped(array(array('shipped_at' => 0) + $stated), ''));
}

// The audit trail's fields: plain for one address, named by it for more.
function test_shipment_correction_audit_fields()
{
	$ship_tos = array(array('id' => 1, 'ship_date' => '2026-12-15', 'delivery_date' => '0000-00-00'));
	$parcels = array(
		array('ship_to_id' => 1, 'number' => 'A1', 'carrier' => 'ups'),
		array('ship_to_id' => 1, 'number' => 'A2', 'carrier' => ''),
		array('ship_to_id' => 2, 'number' => 'B1', 'carrier' => ''),
	);
	$items = array(
		array('id' => 7, 'ship_to_id' => 1, 'product_name' => 'M20', 'shipped_quantity' => 2, 'show_shipped_quantity' => 1),
		array('id' => 8, 'ship_to_id' => 1, 'product_name' => 'M30', 'shipped_quantity' => 0, 'show_shipped_quantity' => 0),
	);

	pg_assert_same(array(
		'ship_date'              => '2026-12-15',
		'delivery_date'          => '',
		'tracking_numbers'       => 'A1 (ups), A2',
		'shipped_quantity.7 M20' => '2',
		'shipped_quantity.8 M30' => '',
	), pg_shipment_correction_audit_fields($ship_tos, $parcels, $items));

	$ship_tos[] = array('id' => 2, 'ship_date' => '', 'delivery_date' => '2026-12-22');
	$fields = pg_shipment_correction_audit_fields($ship_tos, $parcels, $items);

	pg_assert_same('2026-12-15', $fields['ship_to_1.ship_date']);
	pg_assert_same('2026-12-22', $fields['ship_to_2.delivery_date']);
	pg_assert_same('B1', $fields['ship_to_2.tracking_numbers']);
	pg_assert_same(8, count($fields));
}

// Two parcels entered on two days: the address holds the later day, and
// clearing it takes both back. A carrier's time stays.
function test_shipment_correction_cleared_date_takes_every_entered_delivery_back()
{
	$first = shipment_correction_test_typed();
	$second = array('id' => 6, 'delivered_at' => strtotime('2026-12-20 12:00:00')) + $first;
	$carrier = array('id' => 7, 'delivered_at' => strtotime('2026-12-18 10:42:00')) + $first;
	$rows = array($first, $second, $carrier);

	pg_assert_same(array(5 => 0, 6 => 0), pg_shipment_correction_delivery($rows, '2026-12-20', '', shipment_correction_test_now()));
	pg_assert_same(array(6 => strtotime('2026-12-19 12:00:00')), pg_shipment_correction_delivery($rows, '2026-12-20', '2026-12-19', shipment_correction_test_now()));
}
