<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that pg_shipment_address_progress() (includes/fn/shipping.php) loads
 * what it calls: the storefront API's order asks for a recipient's days
 * (pg_sw_order_recipient_days()) in a request where nothing else has loaded
 * includes/fn/shipment_returned.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_a_recipients_days_are_read_with_the_general_load_alone()
{
	if (!function_exists('exec')) {
		return;
	}

	$arrived = array('status' => 'delivered', 'delivered_at' => mktime(12, 0, 0, 3, 7, 2026));
	$line = array('quantity' => 2, 'shipped_quantity' => 0, 'show_shipped_quantity' => 1);
	$addresses = array(
		'nothing_sent' => array('parcels' => array(), 'lines' => array($line), 'shipped_quantity' => 0),
		'on_its_way'   => array('parcels' => array($arrived, array('status' => 'in_transit', 'delivered_at' => 0)), 'lines' => array()),
		'part_left'    => array('parcels' => array($arrived), 'lines' => array(array('shipped_quantity' => 1) + $line), 'shipped_quantity' => 1),
		'arrived'      => array('parcels' => array($arrived), 'lines' => array(array('shipped_quantity' => 2) + $line), 'shipped_quantity' => 2),
	);
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' -d memory_limit=-1 ' . escapeshellarg(__DIR__ . '/helpers/shipment_progress_alone_run.php') . ' ' . escapeshellarg(json_encode($addresses)) . ' 2>&1', $lines);
	$output = implode("\n", $lines);
	$marker = strrpos($output, '@@RESULT@@');
	$answer = ($marker === false) ? null : json_decode(substr($output, $marker + 10), true);

	pg_assert_true(is_array($answer), substr($output, 0, 1000));

	if (!is_array($answer)) {
		return;
	}

	$waits = array('arrival_date' => '2026-03-09', 'delivery_date' => '');

	pg_assert_false($answer['loaded_before'], 'the general load does not hold the file');
	pg_assert_same($waits, $answer['days']['nothing_sent'], 'no parcel: the estimate stands');
	pg_assert_same($waits, $answer['days']['on_its_way'], 'a parcel on its way');
	pg_assert_same($waits, $answer['days']['part_left'], 'a part left to ship');
	pg_assert_same(array('arrival_date' => '', 'delivery_date' => '2026-03-07'), $answer['days']['arrived'], 'all arrived');
}
