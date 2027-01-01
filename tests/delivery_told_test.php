<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for when an address of an order is announced as delivered
 * (includes/fn/delivery_told.php, pg_shipment_delivered()): once, with its
 * last goods, and for what reads that time: the return period, the e-mails
 * taken back, My Account's timeline and the API. The steps run over SQLite
 * copies of the tables (tests/helpers/delivery_told_run.php); the carriers'
 * answers are the recorded ones of Geliver and Sendcloud.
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
require_once PG_FUNCTIONS_DIR . '/includes/fn/delivery_told.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/shipment_correction.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/shipment_tracking.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/returns.php';

// What a customer is told with order.delivered.
const DELIVERY_TOLD_TEST_MESSAGES = array('sms', 'whatsapp', 'push');

function delivery_told_test_at($day)
{
	return strtotime($day . ' 10:00:00 UTC');
}

// Runs the steps on order 3 with address 7, changed by $data; a list of
// answer, said and told, one for each step. Null when that cannot be run here.
function delivery_told_test_run($steps, $data = array())
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')
		|| !class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$data += array(
		'now'         => delivery_told_test_at('2026-12-24'),
		'orders'      => array(array('id' => 3, 'order_date' => delivery_told_test_at('2026-11-28'))),
		'ship_tos'    => array(array('id' => 7, 'order_id' => 3)),
		'order_items' => array(delivery_told_test_line(1), delivery_told_test_line(2)),
	);
	$file = tempnam(sys_get_temp_dir(), 'pgtold');
	file_put_contents($file, json_encode($data + array('steps' => $steps)));

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/delivery_told_run.php') . ' '
		. escapeshellarg(PG_FUNCTIONS_DIR) . ' ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	$out = json_decode(implode("\n", $lines), true);

	if (($code !== 0) || !is_array($out)) {
		throw new Exception(implode("\n", $lines));
	}

	return $out;
}

function delivery_told_test_line($id, $shipped = null, $quantity = 1)
{
	return array('id' => $id, 'order_id' => 3, 'ship_to_id' => 7, 'quantity' => $quantity, 'shipped_quantity' => (int) $shipped, 'show_shipped_quantity' => ($shipped === null) ? 0 : 1);
}

function delivery_told_test_parcel($id, $left, $arrived = '', $more = array())
{
	return $more + array(
		'id' => $id, 'order_id' => 3, 'ship_to_id' => 7, 'number' => 'NUMBER' . $id, 'source' => 'panel',
		'status' => ($arrived === '') ? 'in_transit' : 'delivered', 'status_at' => delivery_told_test_at(($arrived === '') ? $left : $arrived),
		'shipped_at' => delivery_told_test_at($left), 'created_at' => delivery_told_test_at($left),
		'delivered_at' => ($arrived === '') ? 0 : delivery_told_test_at($arrived),
	);
}

// Geliver's recorded answer, moved to a day.
function delivery_told_test_geliver($day)
{
	$shipment = json_decode((string) file_get_contents(__DIR__ . '/fixtures/geliver/shipment_delivered.json'), true);
	$shipment['data']['trackingStatus']['statusDate'] = $day . 'T10:00:00Z';
	pg_label_load('geliver');
	pg_label_geliver_transport(function () use ($shipment) {
		return array('status' => 200, 'body' => json_encode($shipment), 'error' => '', 'sent' => true);
	});
	$answer = pg_label_call('geliver', 'track', array('4aaaf0b4-d071-4edc-a941-cea2f6a78453', array('api_token' => 'gl-test-token-123456', 'mode' => 'live', 'sender_address' => '', 'service' => '')));
	pg_label_geliver_transport(null, true);

	return delivery_told_test_decision($answer);
}

// Sendcloud's recorded tracking with a delivered event on top, the shape of
// its own events.
function delivery_told_test_sendcloud($day)
{
	$folder = __DIR__ . '/fixtures/sendcloud/';
	$tracking = json_decode((string) file_get_contents($folder . 'tracking.json'), true);
	$latest = $tracking['events'][0];

	foreach ($tracking['events'] as $event) {
		$latest = (strcmp((string) ($event['event_at'] ?? ''), (string) ($latest['event_at'] ?? '')) > 0) ? $event : $latest;
	}

	$tracking['events'][] = array('event_at' => $day . 'T10:00:00Z', 'status' => array('phase' => 'delivered') + (array) ($latest['status'] ?? array()), 'phase' => 'delivered') + $latest;
	pg_label_load('sendcloud');
	pg_label_sendcloud_transport(function ($method, $url) use ($folder, $tracking) {
		return array('status' => 200, 'body' => (strpos($url, '/tracking/') !== false) ? json_encode($tracking) : (string) file_get_contents($folder . 'shipment_get.json'), 'error' => '', 'sent' => true);
	});
	$answer = pg_label_call('sendcloud', 'track', array('f3a1c2d4-5b6e-4f70-8a9b-0c1d2e3f4a5b', array('public_key' => 'pk', 'secret_key' => 'sk', 'sender_address' => '1')));
	pg_label_sendcloud_transport(null, true);

	return delivery_told_test_decision($answer);
}

function delivery_told_test_decision($answer)
{
	$decision = pg_shipment_tracking_decide(array('status' => 'in_transit', 'carrier' => 'x', 'tracking_url' => 'https://example.test/', 'number' => 'N'), $answer, delivery_told_test_at('2026-12-24'));
	pg_assert_true($decision['ok'] && $decision['delivered'], 'the recorded answer says delivered');

	return $decision;
}

function delivery_told_test_skipped($out)
{
	if ($out === null) {
		pg_assert_true(true, 'no second PHP or no SQLite here');
	}

	return $out === null;
}

// Two parts, each with a number: the wardrobe arrives on 2 December, the
// table leaves on the 14th and arrives on the 16th.
function test_delivery_told_with_the_last_part()
{
	foreach (array('delivery_told_test_geliver', 'delivery_told_test_sendcloud') as $carrier) {
		$out = delivery_told_test_run(array(
			array('carrier', 1, $carrier('2026-12-02')),
			array('window', 3, 7, '2026-12-20'),
			array('sql', 'UPDATE order_items SET shipped_quantity = 1, show_shipped_quantity = 1'),
			array('insert', 'shipping_tracking_numbers', delivery_told_test_parcel(2, '2026-12-14')),
			array('carrier', 2, $carrier('2026-12-16')),
			array('window', 3, 7, '2026-12-20'),
		), array(
			'order_items' => array(delivery_told_test_line(1, 1), delivery_told_test_line(2, 0)),
			'shipping_tracking_numbers' => array(delivery_told_test_parcel(1, '2026-11-30')),
		));

		if (delivery_told_test_skipped($out)) {
			return;
		}

		pg_assert_same(array(), $out[0]['said'], $carrier . ': a part is still in the shop');
		pg_assert_same(array(0), $out[0]['told']);
		pg_assert_true($out[1]['answer']['open'], 'the period has not begun');
		pg_assert_same(array_merge(array('order.delivered 2026-12-16', 'mail 2026-12-16'), DELIVERY_TOLD_TEST_MESSAGES), $out[4]['said'], $carrier);
		pg_assert_same(array(delivery_told_test_at('2026-12-16')), $out[4]['told'], 'the carrier\'s time, not the news\'s');
		pg_assert_same('2026-12-30', $out[5]['answer']['deadline']);
		pg_assert_false($out[5]['answer']['estimated']);
	}
}

// Both on the road; the later arrival is heard of first.
function test_delivery_told_two_parcels_on_the_road()
{
	$out = delivery_told_test_run(array(
		array('carrier', 2, delivery_told_test_geliver('2026-12-05')),
		array('window', 3, 7, '2026-12-22'),
		array('window', 3, 7, '2027-03-01'),
		array('carrier', 1, delivery_told_test_sendcloud('2026-12-03')),
		array('carrier', 1, delivery_told_test_sendcloud('2026-12-03')),
	), array('shipping_tracking_numbers' => array(delivery_told_test_parcel(1, '2026-11-30'), delivery_told_test_parcel(2, '2026-11-30'))));

	if (delivery_told_test_skipped($out)) {
		return;
	}

	pg_assert_same(array(), $out[0]['said']);
	pg_assert_true($out[1]['answer']['open'], 'the period has not begun while one is on its way');
	pg_assert_same('2027-01-05', $out[1]['answer']['deadline']);
	pg_assert_false($out[2]['answer']['open'], 'nobody recorded its arrival for months');
	pg_assert_same('order.delivered 2026-12-05', $out[3]['said'][0], 'the day of the last arrival');
	pg_assert_same(array(), $out[4]['said'], 'told once');

	// GET /orders?modified_since= lists an order again once its parcel moved.
	pg_assert_true($out[0]['moved'][0] > 0, 'the first parcel\'s arrival, which announces nothing');
	pg_assert_true($out[3]['moved'][0] > $out[2]['moved'][0], 'the last parcel\'s');
}

function test_delivery_told_once_of_two_at_the_same_moment()
{
	$out = delivery_told_test_run(array(
		array('rival', array('settle_order', 3)),
		array('delivered', 7, delivery_told_test_at('2026-12-02'), array('parcel' => 1)),
	), array('shipping_tracking_numbers' => array(delivery_told_test_parcel(1, '2026-11-30'))));

	if (delivery_told_test_skipped($out)) {
		return;
	}

	pg_assert_same(array('order.delivered 2026-12-02 untold'), $out[1]['said'], 'the write that changes the row from 0 announces');
	pg_assert_false($out[1]['answer']);
}

// A spare part three weeks later neither tells the customer again nor opens
// the return period again.
function test_delivery_told_a_spare_part_is_silent()
{
	$out = delivery_told_test_run(array(
		array('sent_later', 7),
		array('carrier', 1, delivery_told_test_geliver('2026-12-02')),
		array('sent_later', 7),
		array('insert', 'shipping_tracking_numbers', delivery_told_test_parcel(2, '2026-12-20')),
		array('window', 3, 7, '2026-12-21'),
		array('carrier', 2, delivery_told_test_sendcloud('2026-12-22')),
		array('window', 3, 7, '2026-12-23'),
		array('date', 7, '2026-12-22', 3),
	), array('shipping_tracking_numbers' => array(delivery_told_test_parcel(1, '2026-11-30'))));

	if (delivery_told_test_skipped($out)) {
		return;
	}

	pg_assert_same(array(false, true), array($out[0]['answer'], $out[2]['answer']), 'a parcel recorded now is one sent later');
	$told = array(delivery_told_test_at('2026-12-02'));
	pg_assert_same('order.delivered 2026-12-02', $out[1]['said'][0]);
	pg_assert_same('2026-12-16', $out[4]['answer']['deadline'], 'on its way');
	pg_assert_same(array(), $out[5]['said']);
	pg_assert_same($told, $out[5]['told']);
	pg_assert_same('2026-12-16', $out[6]['answer']['deadline']);
	pg_assert_false($out[6]['answer']['open']);
	pg_assert_same($told, $out[7]['told'], 'the day staff type for it');
}

function test_delivery_told_the_rest_is_refunded()
{
	$data = array(
		'order_items' => array(delivery_told_test_line(1, 1), delivery_told_test_line(2, 0)),
		'shipping_tracking_numbers' => array(delivery_told_test_parcel(1, '2026-11-30', '2026-12-02')),
	);
	$note = array('insert', 'order_refunds', array('id' => 1, 'order_id' => 3, 'refund_type' => 'refund', 'notes' => 'lines:2=1'));

	$out = delivery_told_test_run(array(
		array('settle_order', 3),
		$note,
		array('refunded', array(2 => array('screen' => 1))),
		array('settle_order', 3),
		array('settle_order', 3),
		array('window', 3, 7, '2026-12-20'),
	), $data);

	if (delivery_told_test_skipped($out)) {
		return;
	}

	pg_assert_same(0, $out[0]['answer'], 'a part is still to come');
	pg_assert_same(array('order.delivered 2026-12-02 untold'), $out[3]['said'], 'the event with the true day, no message');
	pg_assert_same(array(), $out[4]['said']);
	pg_assert_same('2026-12-16', $out[5]['answer']['deadline']);

	// Refunded before anything arrived: the arrival is news to the customer.
	$data['shipping_tracking_numbers'] = array(delivery_told_test_parcel(1, '2026-11-30'));
	$out = delivery_told_test_run(array($note, array('refunded', array(2 => array('screen' => 1))), array('settle_order', 3), array('carrier', 1, delivery_told_test_geliver('2026-12-02'))), $data);
	pg_assert_same(array(), $out[2]['said'], 'nothing arrived');
	pg_assert_same('mail 2026-12-02', $out[3]['said'][1]);

	// An amount names no line: staff say that the rest will not be sent.
	$data['shipping_tracking_numbers'] = array(delivery_told_test_parcel(1, '2026-11-30', '2026-12-02'));
	$out = delivery_told_test_run(array(
		array('sql', 'UPDATE orders SET refunded_amount = 400'),
		array('sql', 'UPDATE shipping_tracking_numbers SET status_at = delivered_at + 3600'),
		array('settle_order', 3),
		array('reason', 3, 7),
		array('mark', 3, 7),
		array('mark', 3, 7),
		array('window', 3, 7, '2026-12-20'),
		array('date', 7, '', 3),
		array('mark', 3, 7),
	), $data);
	pg_assert_same(array(0), $out[7]['told'], 'taken back by emptying the delivery date');
	pg_assert_true($out[8]['answer'], 'and marked again');
	pg_assert_same(array(), $out[2]['said']);
	pg_assert_contains('not recorded as sent: 1.', $out[3]['answer']);
	pg_assert_same(array('order.delivered 2026-12-02 untold'), $out[4]['said']);
	pg_assert_false($out[5]['answer'], 'a second press');
	pg_assert_same('2026-12-16', $out[6]['answer']['deadline'], 'the time wins over the unit nobody sent');

	// Cancelled or refunded in full, and restored: the rest is waited for again.
	foreach (array("status = 'cancelled'", 'refunded_amount = 1000') as $closed) {
		$out = delivery_told_test_run(array(
			array('sql', 'UPDATE orders SET ' . $closed),
			array('settle_order', 3),
			array('sql', "UPDATE orders SET status = 'complete', refunded_amount = 0"),
			array('restored', 3),
		), $data);
		pg_assert_same(array('order.delivered 2026-12-02 untold'), $out[1]['said'], $closed);
		pg_assert_same(array(0), $out[3]['told'], 'restored');
	}
}

// Staff typed the wrong day, then that nothing arrived.
function test_delivery_told_follows_a_correction()
{
	$parcels = array('shipping_tracking_numbers' => array(delivery_told_test_parcel(1, '2026-11-30')));

	foreach (array('with a number' => $parcels, 'without one' => array('order_items' => array(delivery_told_test_line(1, 1)))) as $case => $data) {
		$out = delivery_told_test_run(array(
			array('date', 7, '2026-12-05', 3),
			array('date', 7, '2026-12-08', 3),
			array('date', 7, '', 3),
			array('date', 7, '2026-12-10', 3),
		), $data);

		if (delivery_told_test_skipped($out)) {
			return;
		}

		$noon = function ($day) { return array(strtotime($day . ' 12:00:00 UTC')); };
		pg_assert_same('order.delivered 2026-12-05', $out[0]['said'][0], $case);
		pg_assert_same(array(), $out[1]['said'], $case . ': corrected in silence');
		pg_assert_same($noon('2026-12-08'), $out[1]['told'], $case);
		pg_assert_same(array(0), $out[2]['told'], $case . ': taken back');
		pg_assert_same('order.delivered 2026-12-10', $out[3]['said'][0] ?? '', $case . ': announced again');
	}

	$out = delivery_told_test_run(array(array('date', 7, '2026-12-05', 3), array('sent_later', 7)));
	pg_assert_false($out[1]['answer'], 'a delivery date alone: the number typed next is the sale\'s');
}

function test_delivery_told_corrected_parcels()
{
	$now = delivery_told_test_at('2026-12-24');
	$one = delivery_told_test_parcel(1, '2026-11-30', '2026-12-02');
	$two = delivery_told_test_parcel(2, '2026-11-30', '2026-12-05');
	$told = $two['delivered_at'];
	$new = delivery_told_test_parcel(3, '2026-12-06');

	pg_assert_same($told, pg_delivery_told_corrected($told, array($one, $two), array($one, $two), '', '', false, $now));
	pg_assert_same($told, pg_delivery_told_corrected($told, array($one, $two), array($one, $two, $new), '', '', false, $now), 'a parcel added');
	pg_assert_same($one['delivered_at'], pg_delivery_told_corrected($told, array($one, $two), array($one), '', '', false, $now), 'a number that was not the order\'s');
	pg_assert_same(0, pg_delivery_told_corrected($told, array($one, $two), array($one, $new), '', '', false, $now), 'a number corrected, its parcel on the road');
	pg_assert_same($told, pg_delivery_told_corrected($told, array($one, $two), array($one, array('id' => 3) + $two), '', '', false, $now), 'corrected, its arrival kept');
	pg_assert_same(0, pg_delivery_told_corrected($told, array($one, $two), array($one, array('delivered_at' => 0) + $two), '', '', false, $now));
	pg_assert_same(0, pg_delivery_told_corrected($one['delivered_at'], array($one), array(), '', '', false, $now), 'nothing arrived is left');
	pg_assert_same(0, pg_delivery_told_corrected(0, array($one), array($one), '', '', false, $now));
}

function test_delivery_told_waits()
{
	$arrived = delivery_told_test_parcel(1, '2026-11-30', '2026-12-02');
	$back = delivery_told_test_parcel(2, '2026-11-30', '', array('status' => 'returned', 'status_at' => delivery_told_test_at('2026-12-04')));
	$again = delivery_told_test_parcel(3, '2026-12-06', '2026-12-08');
	$unit = array(array('sent' => 1, 'to_send' => 0));
	$unsent = array(array('sent' => 0, 'to_send' => 1));

	pg_assert_same('', pg_delivery_told_waits(array($arrived), $unit, false));
	pg_assert_same('on_road', pg_delivery_told_waits(array($arrived, delivery_told_test_parcel(2, '2026-11-30')), $unit, false));
	pg_assert_same('returned', pg_delivery_told_waits(array($arrived, $back), $unit, false));
	pg_assert_same('', pg_delivery_told_waits(array($arrived, $back, $again), $unit, false), 'sent again');
	$same_day = array('created_at' => $back['status_at'] - 3600, 'shipped_at' => $back['status_at'] - 3600) + $again;
	pg_assert_same('', pg_delivery_told_waits(array($arrived, $back, $same_day), $unit, false), 'one rule with the pill: it left the day the other came back');
	pg_assert_same('unsent', pg_delivery_told_waits(array($arrived), $unsent, false));
	pg_assert_same('', pg_delivery_told_waits(array(), $unsent, false), 'a shop that types a delivery date alone');
	pg_assert_same('unsent', pg_delivery_told_waits(array(), array_merge($unit, $unsent), false));
	pg_assert_same('', pg_delivery_told_waits(array($arrived, $back), $unsent, true), 'cancelled');
}

// A marketplace tells its own buyer; its packages arrive on every poll.
function test_delivery_told_marketplace_and_untracked()
{
	$order = array('orders' => array(array('id' => 3, 'type' => 'marketplace', 'order_date' => delivery_told_test_at('2026-11-28'))));
	$quiet = array('notify' => false, 'first' => true);
	$again = array('notify' => false, 'first' => false);
	$at = delivery_told_test_at('2026-12-02');

	foreach (array(array(delivery_told_test_parcel(1, '2026-11-30')), array()) as $parcels) {
		$out = delivery_told_test_run(array(array('delivered', 7, $at, $quiet), array('delivered', 7, $at + 3600, $again)),
			$order + array('shipping_tracking_numbers' => $parcels));

		if (delivery_told_test_skipped($out)) {
			return;
		}

		pg_assert_same(array('order.delivered 2026-12-02 untold'), $out[0]['said']);
		pg_assert_same(array($at), $out[0]['told']);
		pg_assert_same(array(), $out[1]['said'], 'the next poll');
	}

	// A first part brought by hand announces nothing; the second does.
	$out = delivery_told_test_run(array(
		array('date', 7, '2026-12-02', 3),
		array('sql', 'UPDATE order_items SET shipped_quantity = 1'),
		array('date', 7, '2026-12-16', 3),
	), array('order_items' => array(delivery_told_test_line(1, 1), delivery_told_test_line(2, 0))));
	pg_assert_same(array(), $out[0]['said']);
	pg_assert_same('order.delivered 2026-12-16', $out[2]['said'][0]);
}

// Goods whose arrival nobody recorded, and their repaired piece.
function test_delivery_told_an_old_repair_is_silent()
{
	$out = delivery_told_test_run(array(array('carrier', 2, delivery_told_test_geliver('2026-12-22'))), array(
		'shipping_tracking_numbers' => array(delivery_told_test_parcel(1, '2025-01-10'), delivery_told_test_parcel(2, '2026-12-20')),
	));

	if (delivery_told_test_skipped($out)) {
		return;
	}

	pg_assert_same(array(), $out[0]['said']);
	pg_assert_same(array(0), $out[0]['told']);
}

// The upgrade over three older addresses of one order: all arrived, half
// delivered, and repaired after two years. The half's rest arrives later.
function test_delivery_told_upgrade_step()
{
	$of = function ($id, $parcel) { return array('ship_to_id' => $id) + $parcel; };
	$line = function ($id, $address, $shipped) { return array('ship_to_id' => $address) + delivery_told_test_line($id, $shipped); };
	$out = delivery_told_test_run(array(
		array('upgrade'),
		array('upgrade'),
		array('window', 3, 9, '2026-12-23'),
		array('window', 3, 8, '2026-12-23'),
		array('sql', 'UPDATE order_items SET shipped_quantity = 1'),
		array('insert', 'shipping_tracking_numbers', $of(8, delivery_told_test_parcel(5, '2026-12-14'))),
		array('carrier', 5, delivery_told_test_geliver('2026-12-16')),
	), array(
		'ship_tos' => array(array('id' => 7, 'order_id' => 3), array('id' => 8, 'order_id' => 3), array('id' => 9, 'order_id' => 3)),
		'order_items' => array($line(1, 7, 1), $line(2, 8, 1), $line(3, 8, 0), $line(4, 9, 1)),
		'shipping_tracking_numbers' => array(
			$of(7, delivery_told_test_parcel(1, '2026-11-30', '2026-12-02')),
			$of(8, delivery_told_test_parcel(2, '2026-11-30', '2026-12-02')),
			$of(9, delivery_told_test_parcel(3, '2024-12-20', '2024-12-22')),
			$of(9, delivery_told_test_parcel(4, '2026-12-18', '2026-12-20')),
		),
	));

	if (delivery_told_test_skipped($out)) {
		return;
	}

	$filled = array(delivery_told_test_at('2026-12-02'), 0, 0);
	pg_assert_same($filled, $out[0]['told'], 'complete, half delivered, repaired after years');
	pg_assert_same($filled, $out[1]['told'], 'a second run changes nothing');
	pg_assert_same(array(1, 0), array($out[0]['answer'], $out[1]['answer']), 'addresses filled by each run');
	pg_assert_same(array(), array_merge($out[0]['said'], $out[1]['said']));
	pg_assert_false($out[2]['answer']['open'], 'the old sale stays closed');
	pg_assert_true($out[3]['answer']['open'], 'the half waits for its rest');
	pg_assert_same('order.delivered 2026-12-16', $out[6]['said'][0], 'the rest is announced');
}

// The files are there before the upgrade adds the column: as it was.
function test_delivery_told_before_the_upgrade()
{
	$out = delivery_told_test_run(array(
		array('carrier', 1, delivery_told_test_geliver('2026-12-02')),
		array('carrier', 2, delivery_told_test_geliver('2026-12-05')),
		array('window', 3, 7, '2026-12-06'),
		array('settle_order', 3),
	), array(
		'before_upgrade' => true,
		'shipping_tracking_numbers' => array(delivery_told_test_parcel(1, '2026-11-30'), delivery_told_test_parcel(2, '2026-11-30')),
	));

	if (delivery_told_test_skipped($out)) {
		return;
	}

	pg_assert_same('order.delivered 2026-12-02', $out[0]['said'][0]);
	pg_assert_same(array(), $out[1]['said']);
	pg_assert_same('2026-12-19', $out[2]['answer']['deadline']);
}

function test_delivery_told_older_addresses()
{
	$unit = array(array('sent' => 1, 'to_send' => 0));
	$sale = delivery_told_test_parcel(1, '2024-01-10', '2024-01-12');
	$repair = delivery_told_test_parcel(2, '2026-12-18', '2026-12-20');

	pg_assert_same($sale['delivered_at'], pg_delivery_told_older(array($sale), $unit, false));
	pg_assert_same(0, pg_delivery_told_older(array($sale, $repair), $unit, false), 'a repaired piece came two years later');
	pg_assert_same(0, pg_delivery_told_older(array($sale), array(array('sent' => 0, 'to_send' => 1)), false), 'the rest is still to come');
	pg_assert_same($sale['delivered_at'], pg_delivery_told_older(array($sale), array(array('sent' => 0, 'to_send' => 1)), true), 'cancelled');
}

function test_delivery_told_is_read_by_the_others()
{
	$parcel = array('ship_to_id' => 1, 'number' => 'A1', 'status' => 'delivered', 'delivered_at' => 5, 'source' => 'panel');
	$state = function ($told) use ($parcel) {
		return pg_shipment_correction_state(array(array('id' => 1, 'delivery_date' => '', 'delivered_told_at' => $told)), array($parcel), 1, '2026-12-23')['delivered'];
	};
	pg_assert_false($state(0), 'a first part arrived');
	pg_assert_true($state(5));

	// My Account: a spare part on the road leaves "Delivered" where it was.
	$address = array('parcels' => array(delivery_told_test_parcel(1, '2026-11-30', '2026-12-02'), delivery_told_test_parcel(2, '2026-12-20')));
	pg_assert_true(pg_shipment_timeline_steps(array($address))['delivered']['estimate']);
	$told = array('told' => delivery_told_test_at('2026-12-02'));
	$step = pg_shipment_timeline_steps(array($told + $address))['delivered'];
	pg_assert_false($step['estimate']);
	pg_assert_same($told['told'], $step['ts']);
	pg_assert_false(pg_shipment_timeline_steps(array($told + array('parcels' => array(), 'lines' => array())))['delivered']['estimate'], 'sent without a number');

	$sources = array(
		'returns.php'             => 'pg_delivery_told($ship_to)',
		'widgets.php'             => 'pg_delivery_told($_d)',
		'shipment_correction.php' => 'pg_delivery_told($ship_to)',
		'shipment_later.php'      => 'pg_delivery_told($ship_to_id)',
		'order_refund.php'        => 'pg_delivery_told_order($order_id)',
	);

	foreach ($sources as $file => $call) {
		pg_assert_contains($call, (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file), $file);
	}

	pg_assert_contains('pg_delivery_told($row)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php'));

	$commerce = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	pg_assert_contains('pg_delivery_told_order($order_id)', $commerce);
	pg_assert_contains('pg_delivery_told_restored($order_id)', $commerce);
}

// A line of 60 with 36 in the shop, sent under a number alone: what the first
// parcel carried is recorded, and its arrival is not the order's.
function test_delivery_told_of_a_line_short_of_stock()
{
	$line = array('stock_taken' => 36) + delivery_told_test_line(1, null, 60);
	$out = delivery_told_test_run(array(
		array('carrier', 1, delivery_told_test_geliver('2026-12-02')),
		array('reason', 3, 7),
		array('sql', 'UPDATE order_items SET shipped_quantity = 60, stock_taken = 60'),
		array('insert', 'shipping_tracking_numbers', delivery_told_test_parcel(2, '2026-12-14')),
		array('carrier', 2, delivery_told_test_geliver('2026-12-16')),
	), array(
		'order_items' => array($line),
		'shipping_tracking_numbers' => array(delivery_told_test_parcel(1, '2026-11-30', '', array('source' => 'carrier', 'status' => 'created'))),
	));

	if (delivery_told_test_skipped($out)) {
		return;
	}

	pg_assert_same(array(), $out[0]['said'], '24 are still to come');
	pg_assert_contains('not recorded as sent: 24.', $out[1]['answer']);
	pg_assert_same('order.delivered 2026-12-16', $out[4]['said'][0]);
}

// One parcel came back and the one sent after it arrived; the last goods are
// brought by hand, and the date staff type is about them.
function test_delivery_told_by_hand_beside_a_returned_parcel()
{
	$out = delivery_told_test_run(array(
		array('delivered_address', 7, delivery_told_test_at('2026-12-18'), array('notify' => true, 'first' => false)),
		array('sql', 'UPDATE order_items SET shipped_quantity = 1'),
		array('delivered_address', 7, delivery_told_test_at('2026-12-18'), array('notify' => true, 'first' => true)),
	), array(
		'order_items' => array(delivery_told_test_line(1, 1), delivery_told_test_line(2, 0)),
		'shipping_tracking_numbers' => array(
			delivery_told_test_parcel(1, '2026-11-30', '', array('status' => 'returned', 'status_at' => delivery_told_test_at('2026-12-04'))),
			delivery_told_test_parcel(2, '2026-12-06', '2026-12-08'),
		),
	));

	if (delivery_told_test_skipped($out)) {
		return;
	}

	pg_assert_same(array(), $out[0]['said']);
	pg_assert_same('order.delivered 2026-12-18', $out[2]['said'][0] ?? '');
	pg_assert_same(array(delivery_told_test_at('2026-12-18')), $out[2]['told']);
}

// Cash on delivery is owed from the time the order was delivered, whatever is
// sent on it since; an address without that time is read from its parcels.
function test_delivery_told_cash_is_owed_from_it()
{
	$at = delivery_told_test_at('2026-12-02');
	$out = delivery_told_test_run(array(
		array('owed', 3),
		array('sql', 'UPDATE ship_tos SET delivered_told_at = ' . $at . ' WHERE id = 7'),
		array('owed', 3),
		array('sql', 'UPDATE ship_tos SET delivered_told_at = ' . ($at + 86400) . ' WHERE id = 8'),
		array('owed', 3),
	), array(
		'ship_tos'    => array(array('id' => 7, 'order_id' => 3), array('id' => 8, 'order_id' => 3), array('id' => 9, 'order_id' => 3)),
		'order_items' => array(delivery_told_test_line(1), array('ship_to_id' => 8) + delivery_told_test_line(2)),
	));

	if (delivery_told_test_skipped($out)) {
		return;
	}

	pg_assert_same(0, $out[0]['answer']);
	pg_assert_same(0, $out[2]['answer'], 'one of its two addresses');
	pg_assert_same($at + 86400, $out[4]['answer'], 'the last address; one without goods is not asked');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/cash_on_delivery.php');
	pg_assert_contains('" . pg_delivery_told_order_sql() . " AS told', $source, 'the day it is owed from');
}

// Lines a marketplace cancelled are not waited for.
function test_delivery_told_marketplace_lines_dropped()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/outbound/orders.php');
	$from = strpos($source, "\nfunction mp_order_apply_line_cancels(");
	pg_assert_true($from !== false);
	pg_assert_contains('pg_delivery_told_order($order_id);', substr($source, $from, strpos($source, "\n}\n", $from) - $from));

	$out = delivery_told_test_run(array(
		array('settle_order', 3),
		array('sql', 'DELETE FROM order_items WHERE id = 2'),
		array('settle_order', 3),
	), array(
		'order_items' => array(delivery_told_test_line(1, 1), delivery_told_test_line(2, 0)),
		'shipping_tracking_numbers' => array(delivery_told_test_parcel(1, '2026-11-30', '2026-12-02')),
	));

	if (delivery_told_test_skipped($out)) {
		return;
	}

	pg_assert_same(array(array(), array('order.delivered 2026-12-02 untold')), array($out[0]['said'], $out[2]['said']));
}
