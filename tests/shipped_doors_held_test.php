<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the doors that call an order shipped without anybody typing
 * units: "Mark as shipped" (one address and the selected orders), Import
 * Tracking Numbers, POST /orders/{id}/shipment and ShipWorks. Of a line of 60
 * the shop holds 36 of they count 36, and the 24 once they came in.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_ship_mark.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_bulk.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_left.php');

if (!defined('PG_API_ENTRY')) {
	define('PG_API_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');

/** A line of 60, 36 of them here ('held' as pg_units_held_lines() says it). */
function shipped_doors_line($counted = null, $held = 36)
{
	$line = array('id' => 7, 'quantity' => 60, 'refunded' => 0, 'shipped_quantity' => (int) $counted,
		'show_shipped_quantity' => ($counted === null) ? 0 : 1, 'product_id' => 4, 'components' => array());

	return ($held === null) ? $line : $line + array('held' => $held);
}

function shipped_doors_parcel($number, $source = 'api')
{
	return array('number' => $number, 'source' => $source, 'created_at' => 1000, 'carrier' => '');
}

function test_shipped_doors_mark_as_shipped()
{
	$recipient = array('id' => 2, 'delivery_date' => '0000-00-00', 'pack' => null);
	$short = array(array('id' => 7, 'shipped_quantity' => 36, 'waits' => 24));

	pg_assert_same($short, pg_order_ship_mark_request($recipient, array(shipped_doors_line()), '2026-12-26', array())['items'], 'one address');
	pg_assert_same($short, pg_shipping_bulk_mark_request(array($recipient), array(2 => array(shipped_doors_line())), '2026-12-26')[0]['items'], 'the selected orders');

	// What is typed beside the line is a person's figure, not the software's.
	$typed = array(array('id' => 7, 'shipped_quantity' => '50'));
	pg_assert_same(array(array('id' => 7, 'shipped_quantity' => 50)), pg_order_ship_mark_request($recipient, array(shipped_doors_line()), '2026-12-26', array(), $typed)['items']);

	// Nothing is left to mark until the rest is here, then all of it.
	pg_assert_same(array(), pg_shipping_bulk_mark_request(array($recipient), array(2 => array(shipped_doors_line(36))), '2026-12-26'));
	pg_assert_false(pg_order_ship_mark_offered('complete', 1, false, array(shipped_doors_line(36))));
	pg_assert_true(pg_order_ship_mark_offered('complete', 1, false, array(shipped_doors_line(36, null))));
	pg_assert_same(array(array('id' => 7, 'shipped_quantity' => 60)), pg_shipping_bulk_mark_request(array($recipient), array(2 => array(shipped_doors_line(36, null))), '2026-12-26')[0]['items']);

	// An address the shop holds nothing of is marked once: 0 left.
	pg_assert_true(pg_shipping_bulk_mark_left(array(shipped_doors_line(null, 0))));
	pg_assert_same(array(array('id' => 7, 'shipped_quantity' => 0, 'waits' => 60)), pg_shipping_full_items(array(shipped_doors_line(null, 0))));
	pg_assert_false(pg_shipping_bulk_mark_left(array(shipped_doors_line(0, 0))));

	pg_assert_same(array(array('id' => 7, 'shipped_quantity' => 40, 'waits' => 20)), pg_shipping_full_items(array(shipped_doors_line(40, 40))), 'a higher figure stands');
	pg_assert_same('not_in', pg_order_bulk_ship_refunded('shipped_in_full', array(2 => array(shipped_doors_line(36))), array()));
	pg_assert_same('shipped_in_full', pg_order_bulk_ship_refunded('shipped_in_full', array(2 => array(shipped_doors_line(60, null))), array()));
	pg_assert_contains('#9', pg_order_bulk_left_texts('mark_shipped', array('not_in' => array('9')))[0]['text']);
}

function test_shipped_doors_file_and_api_count_a_parcel()
{
	$short = array(array('id' => 7, 'shipped_quantity' => 36, 'waits' => 24));
	$a = array(shipped_doors_parcel('A1'));

	pg_assert_same($short, pg_shipping_sent_items(array(shipped_doors_line()), array('A1'), array(), null), 'the first parcel');
	pg_assert_same($short, pg_shipping_sent_items(array(shipped_doors_line(36)), array('A1', 'B2'), $a, null), 'a second one before the rest is here');
	pg_assert_same(array(array('id' => 7, 'shipped_quantity' => 36)), pg_shipping_sent_items(array(shipped_doors_line(36, null)), array('A1'), $a, null), 'the first told again after the rest came in');
	pg_assert_same(array(array('id' => 7, 'shipped_quantity' => 60)), pg_shipping_sent_items(array(shipped_doors_line(36, null)), array('A1', 'B2'), $a, null), 'the parcel of the rest');
	pg_assert_same(array(array('id' => 7, 'shipped_quantity' => 0)), pg_shipping_sent_items(array(shipped_doors_line(0, null)), array('A1'), $a, null), 'a 0 recorded is a count');

	// A bought label counts as reported once it left with a part, so named
	// again it is no parcel of the rest; one bought for the rest is.
	$label = shipped_doors_parcel('L 1', 'carrier');
	pg_assert_same(array('L 1'), api_orders_ship_labels(array('l1', 'A1'), array($label, shipped_doors_parcel('A1'), shipped_doors_parcel('L2', 'carrier'))));
	pg_assert_same(60, pg_shipping_sent_items(array(shipped_doors_line(36, null)), array('L1', 'A1'), array($label, $a[0]), null)[0]['shipped_quantity']);

	// A pack closed short for the units that are not here says the same.
	$pack = array('short' => true, 'short_at' => 500, 'scanned' => 36, 'missing' => array(4 => 24));
	pg_assert_same($short, pg_shipping_sent_items(array(shipped_doors_line()), array('A1'), array(), $pack));

	pg_assert_same(array(array('line_id' => 7, 'sent' => 36, 'waiting' => 24)), api_orders_ship_waiting_lines($short));
	pg_assert_same(array(), api_orders_ship_waiting_lines(array(array('id' => 7, 'shipped_quantity' => 60))));
}

// A report without a number cannot be told from the first one repeated.
function test_shipped_doors_shipworks_without_a_number()
{
	pg_assert_same(array(array('id' => 7, 'shipped_quantity' => 36, 'waits' => 24)), pg_shipping_mark_items(array(shipped_doors_line()), null, false));
	pg_assert_same(array(array('id' => 7, 'shipped_quantity' => 36)), pg_shipping_mark_items(array(shipped_doors_line(36, null)), null, false), 'told again after the rest came in');
	pg_assert_same(array(array('id' => 7, 'shipped_quantity' => 60)), pg_shipping_mark_items(array(shipped_doors_line(null, null)), null, false), 'all here');
}

function test_shipped_doors_say_what_waits()
{
	pg_assert_same(24, pg_units_waiting(array(array('id' => 7, 'waits' => 24), array('id' => 8, 'shipped_quantity' => 3))));
	pg_assert_same('', pg_units_waiting_text(0));
	pg_assert_contains('1', pg_units_waiting_text(1));
	pg_assert_contains('24', pg_units_waiting_text(24));
}

// The doors hand the short lines to the one writer of what a parcel carried.
function test_shipped_doors_write_through_one_function()
{
	foreach (array('/update_order.php', '/shipworks.php') as $file) {
		pg_assert_contains('pg_units_left_write(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . $file), $file);
	}

	$order = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/update_order.php');
	pg_assert_true(strpos($order, '$audit_after =') < strpos($order, 'pg_units_left_write('), 'the figure is not on the line of who saved');
	pg_assert_true(strpos($order, 'pg_units_left_write(') < strpos($order, 'pg_shipment_correction_invoice_follow('), 'the invoice reads what left');
	pg_assert_contains("pg_units_waiting_text(\$ship_mark['waits'])", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order.php'));
}
