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
