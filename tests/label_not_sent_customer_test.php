<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a customer reads of a bought shipping label whose parcel is
 * still in the shop: the order's timeline, the return form, the API's parcels
 * and the guest's parcel lookup do not say that it was sent
 * (pg_shipment_left_shop()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php';

// A label bought on Friday 4 December 2026, or a parcel of another kind.
function label_not_sent_parcel($change = array())
{
	$bought = strtotime('2026-12-04 17:00:00 UTC');

	return $change + array('number' => 'L1', 'source' => 'carrier', 'status' => 'created', 'status_at' => $bought,
		'shipped_at' => $bought, 'created_at' => $bought, 'delivered_at' => 0);
}

// The timeline of addresses, each a list of parcels, or of parcels and what
// else the address says; the parcels are marked as the order view marks them.
function label_not_sent_steps(array $addresses)
{
	return pg_shipment_timeline_steps(array_map(function ($address) {
		$address = isset($address['parcels']) ? $address : array('parcels' => $address);
		$address['parcels'] = array_map(function ($parcel) {
			return $parcel + array('left' => pg_shipment_left_shop($parcel));
		}, $address['parcels']);

		return $address + array('ship_date' => '2026-12-07', 'delivery_date' => '2026-12-10', 'shipped_quantity' => 0,
			'lines' => array(array('quantity' => 2, 'shipped_quantity' => 0, 'show_shipped_quantity' => 0)));
	}, $addresses));
}

function test_label_not_sent_is_not_shipped_on_the_timeline()
{
	$estimate = array('ts' => strtotime('2026-12-07'), 'estimate' => true);
	$scan = strtotime('2026-12-07 15:00:00');
	$moved = label_not_sent_parcel(array('number' => 'L2', 'status' => 'in_transit', 'shipped_at' => $scan));

	pg_assert_same($estimate, label_not_sent_steps(array(array(label_not_sent_parcel())))['shipped'], 'the label is bought: still the estimate');
	pg_assert_same($estimate, label_not_sent_steps(array(array()))['shipped'], 'a voided label leaves no parcel');
	pg_assert_same(array('ts' => $scan, 'estimate' => false), label_not_sent_steps(array(array($moved)))['shipped'], 'the first scan is the day');
	pg_assert_same(array('ts' => $scan, 'estimate' => false), label_not_sent_steps(array(array(label_not_sent_parcel(), $moved)))['shipped'], 'one of two parcels moved: its day, not the other label\'s');
	pg_assert_same(array('ts' => $scan, 'estimate' => false), label_not_sent_steps(array(array(label_not_sent_parcel()), array($moved)))['shipped'], 'the other address went');

	$typed = label_not_sent_parcel(array('source' => 'panel'));
	pg_assert_same(array('ts' => $typed['shipped_at'], 'estimate' => false), label_not_sent_steps(array(array($typed)))['shipped'], 'a number staff typed counts at once');
}

function test_label_marked_as_shipped_is_shipped_on_the_timeline()
{
	$marked = array('parcels' => array(label_not_sent_parcel()), 'shipped_quantity' => 2);

	pg_assert_same(array('ts' => strtotime('2026-12-07'), 'estimate' => false), label_not_sent_steps(array($marked))['shipped'], 'on the ship date the mark wrote');
	pg_assert_same(array('ts' => label_not_sent_parcel()['shipped_at'], 'estimate' => false), label_not_sent_steps(array($marked + array('ship_date' => '')))['shipped'], 'with no other day the label\'s own');
}

function test_label_not_sent_holds_the_delivery_back()
{
	$here = strtotime('2026-12-08 11:00:00');
	$steps = label_not_sent_steps(array(array(label_not_sent_parcel(), label_not_sent_parcel(array('number' => 'L2', 'status' => 'delivered', 'delivered_at' => $here)))));

	pg_assert_true($steps['delivered']['estimate'], 'the second parcel is still in the shop');
	pg_assert_same('1 of 2 parcels delivered', pg_shipment_delivered_note($steps['delivered']));

	// A delivery staff took back sets the parcel to created again.
	$back = label_not_sent_steps(array(array(label_not_sent_parcel(array('status' => 'created', 'delivered_at' => 0)))));
	pg_assert_true($back['shipped']['estimate']);
	pg_assert_true($back['delivered']['estimate']);
}

// The order view hands the reader what it asks for.
function test_label_not_sent_order_view_reads_the_one_rule()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets.php');

	pg_assert_contains("'left'         => pg_shipment_left_shop(\$_tr),", $source);
	pg_assert_contains("shipping_tracking_numbers.delivered_at, shipping_tracking_numbers.source'", $source);
}

// What the readers over the tables say of one address, two units on it.
function label_not_sent_read(array $parcels, $change = array())
{
	$case = $change + array('today' => '2026-12-05', 'ship_date' => '2026-12-07', 'delivery_date' => '2026-12-10', 'shipped' => 0, 'parcels' => $parcels);
	$lines = array();
	$code = 1;
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/label_not_sent_run.php') . ' ' . escapeshellarg(json_encode($case)) . ' 2>&1', $lines, $code);
	$read = json_decode(implode("\n", $lines), true);
	pg_assert_true(($code === 0) && is_array($read), implode("\n", $lines));

	return $read;
}

function label_not_sent_can_run()
{
	return function_exists('exec') && extension_loaded('pdo_sqlite') && (PHP_BINARY !== '');
}

function test_label_not_sent_opens_no_return()
{
	if (!label_not_sent_can_run()) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	$label = label_not_sent_read(array(label_not_sent_parcel()));
	pg_assert_same(array(false, 'not_sent'), array($label['left'], $label['breach']), 'nothing left the shop');
	pg_assert_same(array('L1'), $label['numbers'], 'the number stays listed');

	$cases = array(
		'the first scan'            => array(array(label_not_sent_parcel(array('status' => 'in_transit')))),
		'a number staff typed'      => array(array(label_not_sent_parcel(array('source' => 'panel')))),
		'a number of ShipWorks'     => array(array(label_not_sent_parcel(array('source' => 'shipworks')))),
		'one of two parcels moved'  => array(array(label_not_sent_parcel(), label_not_sent_parcel(array('number' => 'L2', 'status' => 'in_transit')))),
		'marked as shipped'         => array(array(label_not_sent_parcel()), array('shipped' => 2)),
		'the ship date has come'    => array(array(label_not_sent_parcel()), array('ship_date' => '2026-12-05')),
	);

	foreach ($cases as $name => $case) {
		$read = label_not_sent_read($case[0], $case[1] ?? array());
		pg_assert_same(array(true, ''), array($read['left'], $read['breach']), $name);
	}

	pg_assert_same('not_sent', label_not_sent_read(array())['breach'], 'a voided label');
}

// What a cancel does with the stock, where nobody chose, asks the same.
function test_label_not_sent_puts_the_stock_back()
{
	$label = label_not_sent_parcel();
	$moved = label_not_sent_parcel(array('number' => 'L2', 'status' => 'in_transit'));
	$split = function (array $parcels) {
		$split = pg_order_parcels_split($parcels);
		return array(array_column($split['left'], 'number'), array_column($split['label'], 'number'));
	};

	pg_assert_same(array(array(), array('L1')), $split(array($label)));
	pg_assert_same(array(array('L2'), array('L1')), $split(array($label, $moved)), 'one of two');
	pg_assert_same(array(array('L1'), array()), $split(array($label + array('marked' => 2))), 'marked as shipped');
	pg_assert_same(array(array(), array()), $split(array(array('number' => ' '))), 'no number, no parcel');

	if (!label_not_sent_can_run()) {
		return;
	}

	$read = label_not_sent_read(array($label));
	pg_assert_same(array(false, array('L1')), array($read['gone'], $read['labels']), 'the goods are still here');
	pg_assert_same(false, label_not_sent_read(array())['gone'], 'a voided label');

	foreach (array(array(array($label, $moved), 0), array(array(label_not_sent_parcel(array('source' => 'panel'))), 0), array(array($label), 2)) as $case) {
		pg_assert_same(true, label_not_sent_read($case[0], array('shipped' => $case[1]))['gone'], 'a parcel left');
	}
}

// A refused return points to the cancel only where the customer has one.
function test_label_not_sent_return_names_no_cancel()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/returns.php');

	pg_assert_contains("if (\$state['parcels'] || pg_pack_order_pickup_closed(\$order_id)) {\n                return \$refuse(lang('This delivery has not been sent yet. Please contact the shop.'), 'not_sent');", str_replace("\r\n", "\n", $source));
}

// The period of a parcel that left is the one it was before.
function test_label_not_sent_leaves_the_return_period()
{
	if (!label_not_sent_can_run()) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	$arrived = array('status' => 'delivered', 'delivered_at' => strtotime('2026-12-08 11:00:00 UTC'));
	$label = label_not_sent_read(array(label_not_sent_parcel($arrived)), array('today' => '2026-12-09'))['window'];
	$typed = label_not_sent_read(array(label_not_sent_parcel(array('source' => 'panel') + $arrived)), array('today' => '2026-12-09'))['window'];

	pg_assert_same('2026-12-22', $label['deadline'], '14 days from the day it arrived');
	pg_assert_same($typed, $label);
}

function test_label_not_sent_tells_no_ship_time_to_apps_and_guests()
{
	if (!label_not_sent_can_run()) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	$label = label_not_sent_read(array(label_not_sent_parcel()));
	pg_assert_same(array(null), $label['api'], 'the moment the label was bought is no ship time');
	pg_assert_false(strpos($label['guest'], 'Shipped') !== false, 'the guest reads no Shipped');
	pg_assert_contains('L1', $label['guest']);

	foreach (array(
		array(array(label_not_sent_parcel(array('status' => 'in_transit'))), array()),
		array(array(label_not_sent_parcel(array('source' => 'panel'))), array()),
		array(array(label_not_sent_parcel()), array('shipped' => 2)),
	) as $case) {
		$read = label_not_sent_read($case[0], $case[1]);
		pg_assert_same(array('2026-12-04T17:00:00Z'), $read['api']);
		pg_assert_contains('Shipped', $read['guest']);
	}
}
