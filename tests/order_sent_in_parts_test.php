<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for one address whose goods go in two parts, a wardrobe today and
 * the table two weeks later: nobody is told that the order was delivered or
 * loses the right to return while a part is still in the shop, and a
 * carrier's word about one parcel is not kept on another.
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
require_once PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php';
require_once PG_FUNCTIONS_DIR . '/includes/fn/returns.php';

// The units of an address's lines, each given as quantity, shipped quantity
// (null for none typed) and refunded units; $tracked: a parcel left.
function order_sent_in_parts_units($lines, $tracked = false)
{
	$rows = array();

	foreach ($lines as $key => $line) {
		$rows[] = array(
			'id' => $key + 1,
			'quantity' => $line[0],
			'shipped_quantity' => (int) $line[1],
			'show_shipped_quantity' => ($line[1] === null) ? 0 : 1,
			'tracked' => $tracked,
			'refunded' => $line[2] ?? 0,
			'returned' => 0,
		);
	}

	return pg_units_to_send(array('type' => '', 'order_date' => 1000000), $rows, 1000000, 90);
}

function test_order_sent_in_parts_is_told_from_the_units()
{
	pg_assert_true(pg_units_part_sent(order_sent_in_parts_units(array(array(1, 1), array(1, 0)))), 'the wardrobe went, the table did not');
	pg_assert_true(pg_units_part_sent(order_sent_in_parts_units(array(array(1, 1), array(1, null)))), 'nothing typed for the table');
	pg_assert_true(pg_units_part_sent(order_sent_in_parts_units(array(array(1, null), array(1, 0)), true)), 'a parcel, and a typed 0');
	pg_assert_true(pg_units_part_sent(order_sent_in_parts_units(array(array(4, 3)))), 'three chairs of four');

	pg_assert_false(pg_units_part_sent(order_sent_in_parts_units(array(array(1, 1), array(1, 1)))), 'all sent');
	pg_assert_false(pg_units_part_sent(order_sent_in_parts_units(array(array(1, 1), array(1, 0, 1)))), 'the rest was refunded before it was sent');
	pg_assert_false(pg_units_part_sent(order_sent_in_parts_units(array(array(1, null), array(1, null)), true)), 'a shop that types tracking numbers alone');
	pg_assert_false(pg_units_part_sent(order_sent_in_parts_units(array(array(1, null), array(1, null)))), 'a shop that types a delivery date alone');
	pg_assert_false(pg_units_part_sent(array()));
}

// "Your order has been delivered" and the survey after it wait for the save
// that records the last part's own delivery.
function test_order_sent_in_parts_is_not_announced_as_delivered()
{
	$update = (string) file_get_contents(PG_FUNCTIONS_DIR . '/update_order.php');

	pg_assert_contains("'first' => !pg_ship_to_part_sent(\$order['id'], \$delivered_recipient['id'])", $update);
	pg_assert_true(strpos($update, 'shipped_quantity = \'" . e($shipped_quantity)') < strpos($update, 'pg_ship_to_part_sent('), 'asked once the quantities of the save are written');
}

// The 14 days run from the last part. Here the wardrobe's parcel arrived on
// 1 December and the table is still in the workshop on the 20th.
function test_order_sent_in_parts_keeps_the_return_window_open()
{
	$today = '2026-12-20';
	$dates = array('delivered' => '2026-12-01', 'parcel_delivered' => '2026-12-01', 'ship_date' => '2026-11-30', 'delivery_date' => '2026-12-01', 'parcel_sent' => '2026-11-30');

	pg_assert_false(pg_return_window($dates, $today)['open'], 'all of it delivered: the period has ended');

	$window = pg_return_window(pg_return_dates_part_sent($dates, $today), $today);
	pg_assert_true($window['open']);
	pg_assert_true($window['estimated'], 'nobody knows yet when the rest arrives');
	pg_assert_same('2026-12-20', $window['delivered'], 'not before today');
	pg_assert_same('2027-01-03', $window['deadline']);

	$window = pg_return_window(pg_return_dates_part_sent(array('delivery_date' => '2027-01-08') + $dates, $today), $today);
	pg_assert_same('2027-01-22', $window['deadline'], 'the day the shop promised for the rest');

	$window = pg_return_window(pg_return_dates_part_sent(array(), $today), $today);
	pg_assert_same('2027-01-03', $window['deadline'], 'no date at all');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/returns.php');
	pg_assert_contains('pg_ship_to_part_sent($order_id, $ship_to_id)', $source);
}
