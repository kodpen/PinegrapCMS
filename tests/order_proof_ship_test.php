<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a line that waits for its proof does to shipping
 * (includes/fn/order_proof_ship.php): which saves send such a line, the
 * reason that lets an address go, and that every door that records a parcel,
 * marks goods as sent or buys a label asks.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_proof_ship.php');

/** A waiting line of address 5. */
function _order_proof_ship_line($id, $name, $shipped = 0, $typed = false)
{
	return array('id' => $id, 'ship_to_id' => 5, 'name' => $name, 'shipped_quantity' => $shipped, 'typed' => $typed);
}

/** The ids of the lines a request sends. */
function _order_proof_ship_ids(array $request, array $stored = array(), $marketplace = false, $lines = null)
{
	$lines = $lines ?? array(11 => _order_proof_ship_line(11, 'Name plate'), 12 => _order_proof_ship_line(12, 'Sign', 0, true));

	return array_keys(pg_order_proof_ship_sends($lines, $request, $stored + array('numbers' => array(), 'left' => false, 'ship_date' => '0000-00-00', 'delivery_date' => '0000-00-00'), $marketplace, '2026-12-25'));
}

function test_order_proof_ship_what_a_save_sends()
{
	$item = function ($id, $quantity) { return array('items' => array(array('id' => (string) $id, 'shipped_quantity' => $quantity))); };

	pg_assert_same(array(), _order_proof_ship_ids(array('id' => 5)), 'nothing asked');
	pg_assert_same(array(), _order_proof_ship_ids(array('ship_date' => '2026-12-28', 'delivery_date' => '2026-12-30', 'items' => array())), 'days still to come');
	pg_assert_same(array(11), _order_proof_ship_ids($item(11, '1')), 'a shipped quantity');
	pg_assert_same(array(12), _order_proof_ship_ids($item(12, 1)), 'as a number too');
	pg_assert_same(array(), _order_proof_ship_ids($item(11, '0')), 'nothing of it');
	pg_assert_same(array(), _order_proof_ship_ids($item(13, '1')), 'a line that does not wait');

	// A parcel takes every line that does not say otherwise.
	$parcel = array('tracking_numbers' => array('T 1'));
	pg_assert_same(array(11), _order_proof_ship_ids($parcel), 'the line that says 0 stays');
	pg_assert_same(array(11), _order_proof_ship_ids(array('tracking_numbers' => array(array('number' => 'T1', 'carrier' => 'ups')))));
	pg_assert_same(array(), _order_proof_ship_ids($parcel + $item(11, '0')), 'the rest of the address goes first');
	pg_assert_same(array(11, 12), _order_proof_ship_ids($parcel + $item(12, '')), 'a quantity taken away again');
	pg_assert_same(array(), _order_proof_ship_ids($parcel, array('numbers' => array('t1'))), 'a number the address has');
	pg_assert_same(array(), _order_proof_ship_ids(array('tracking_numbers' => array('', ' '))), 'an empty box');
	pg_assert_same(array(12), _order_proof_ship_ids($item(12, ''), array('left' => true), false, array(12 => _order_proof_ship_line(12, 'Sign', 0, true))), 'beside a parcel that left, no quantity means all of it');

	pg_assert_same(array(11), _order_proof_ship_ids(array('delivery_date' => '2026-12-25')), 'goods that arrived had been sent');
	pg_assert_same(array(), _order_proof_ship_ids(array('delivery_date' => '2026-12-20'), array('delivery_date' => '2026-12-20')), 'the day it had');

	pg_assert_same(array(11), _order_proof_ship_ids(array('ship_date' => '2026-12-25'), array(), true), 'a marketplace order counts as sent by its ship date');
	pg_assert_same(array(), _order_proof_ship_ids(array('ship_date' => '2026-12-25'), array('ship_date' => '2026-12-24'), true));
	pg_assert_same(array(), _order_proof_ship_ids(array('ship_date' => '2026-12-25')), 'any other order does not');
}

function test_order_proof_ship_reason()
{
	$lines = array(11 => _order_proof_ship_line(11, 'Name plate'), 12 => array('ship_to_id' => 6) + _order_proof_ship_line(12, 'Sign'));

	pg_assert_same('', pg_order_proof_ship_refusal(array()));
	pg_assert_contains('Name plate, Sign', pg_order_proof_ship_refusal($lines));

	pg_order_proof_ship_release(5, "  The buyer\n called  ");
	pg_assert_same('The buyer called', pg_order_proof_ship_release(5));
	$left = pg_order_proof_ship_refusal($lines);
	pg_assert_true((strpos($left, 'Name plate') === false) && (strpos($left, 'Sign') !== false), 'a reason lets its own address go');

	pg_order_proof_ship_release(6, '   ');
	pg_assert_true(pg_order_proof_ship_refusal($lines) !== '', 'spaces are no reason');
	pg_order_proof_ship_release(6, str_repeat('ş', PG_ORDER_PROOF_REASON_MAX + 5));
	pg_assert_same(PG_ORDER_PROOF_REASON_MAX, mb_strlen(pg_order_proof_ship_release(6)));
	pg_assert_same('', pg_order_proof_ship_refusal($lines));
	pg_order_proof_ship_release(5, '');
	pg_order_proof_ship_release(6, '');
}

function test_order_proof_ship_pick_and_pack()
{
	$address = array('status' => 'complete', 'paid' => true, 'shipped' => false, 'packed' => false, 'in_wave' => false, 'units' => 1, 'order_id' => 1, 'ship_to_id' => 5);

	pg_assert_true(pg_pick_wave_rule_match($address + array('proof' => false), array()));
	pg_assert_false(pg_pick_wave_rule_match($address + array('proof' => true), array()), 'chosen by hand too');

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_units.php');
	$here = array('done' => false, 'sent_off' => false);
	pg_assert_same('proof', pg_pick_wave_left_reason('complete', $here, true));
	pg_assert_same('', pg_pick_wave_left_reason('complete', $here));
	pg_assert_same('cancelled', pg_pick_wave_left_reason('cancelled', $here, true));
	pg_assert_same('sent', pg_pick_wave_left_reason('complete', array('done' => true, 'sent_off' => true), true));
}

function test_order_proof_ship_every_door_asks()
{
	$read = function ($path) { return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path)); };
	$doors = array(
		'update_order.php' => 'pg_order_proof_ship_check(',
		'shipworks.php' => 'pg_order_proof_ship_lines(',
		'includes/fn/shipment_labels.php' => 'pg_order_proof_ship_refusal(',
		'includes/fn/shipment_label_auto.php' => 'pg_order_proof_address_waits_sql(',
		'includes/api/outbound/labels.php' => 'pg_order_proof_ship_refusal(',
		'includes/api/resources/orders.php' => 'pg_order_proof_ship_check(',
		'includes/workspace/change_order_ship.php' => 'pg_order_proof_ship_check(',
		'includes/fn/pick_waves.php' => 'pg_order_proof_address_waits_sql(',
		'includes/fn/pack.php' => 'pg_order_proof_ship_lines(',
		'includes/fn/counter_handover.php' => 'pg_order_proof_line_waits_sql(',
	);

	foreach ($doors as $path => $call) {
		pg_assert_contains($call, $read($path), $path);
	}

	// The check stands before the first write.
	$update = $read('update_order.php');
	pg_assert_true(strpos($update, 'pg_order_proof_ship_check(') < strpos($update, 'UPDATE ship_tos SET'));

	// Whoever writes a shipped quantity or a parcel is one of them; the
	// marketplace's own word about a parcel is no door, and units_left.php
	// writes down what a parcel carried that one of the doors let out.
	$writers = array();

	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
		$path = str_replace('\\', '/', substr((string) $file, strlen(PG_FUNCTIONS_DIR) + 1));

		if ((substr($path, -4) !== '.php') || preg_match('#^(data|assets|includes/(install|migrations|local|lib))/#', $path)) {
			continue;
		}

		if (preg_match('/\bshipped_quantity\s*=\s*\'"|\$recorded = pg_shipment_record\(/', $read($path))) {
			$writers[] = $path;
		}
	}

	sort($writers);
	pg_assert_same(array('includes/api/outbound/orders.php', 'includes/fn/counter_handover.php', 'includes/fn/shipment_labels.php', 'includes/fn/shipment_tracking.php', 'includes/fn/units_left.php', 'shipworks.php', 'update_order.php'), $writers);
}
