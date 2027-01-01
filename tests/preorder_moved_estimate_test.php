<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the estimated days of an address whose pre-order was put off
 * after the sale, or that was sent late: an estimate before the day the
 * goods can leave, or did, is shown neither in the order view's timeline (pg_shipment_timeline_steps()) nor
 * among the recipient's days (pg_sw_order_recipient_days()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once dirname(__DIR__) . '/pinegrap/includes/fn/widgets_lists_order.php';

// Sold for 20 January, put off to 10 March.
function _moved_estimate_address($values = array())
{
	return $values + array(
		'name' => 'Ann Lee', 'waits_to' => '2028-03-10', 'waits_all' => true,
		'ship_date' => '2028-01-20', 'delivery_date' => '2028-01-26', 'shipped_quantity' => 0, 'parcels' => array(),
		'lines' => array(array('quantity' => 1, 'shipped_quantity' => 0, 'show_shipped_quantity' => 0)),
	);
}

function test_moved_preorder_gives_no_estimate_before_its_day()
{
	$steps = pg_shipment_timeline_steps(array(_moved_estimate_address()));

	pg_assert_same(0, $steps['shipped']['ts']);
	pg_assert_same(0, $steps['delivered']['ts']);
}

function test_moved_preorder_keeps_an_estimate_from_its_day_on()
{
	$steps = pg_shipment_timeline_steps(array(_moved_estimate_address(array('ship_date' => '2028-03-10', 'delivery_date' => '2028-03-16'))));

	pg_assert_same(strtotime('2028-03-10'), $steps['shipped']['ts'], 'typed by staff, or a day that was not moved');
	pg_assert_same(strtotime('2028-03-16'), $steps['delivered']['ts']);

	$steps = pg_shipment_timeline_steps(array(_moved_estimate_address(array('waits_to' => '', 'waits_all' => false))));
	pg_assert_same(strtotime('2028-01-26'), $steps['delivered']['ts'], 'an address that waits for nothing');
}

// The dice bag left in November, the game waits.
function test_moved_preorder_keeps_the_day_a_part_was_sent()
{
	$address = _moved_estimate_address(array(
		'ship_date' => '2027-11-20', 'shipped_quantity' => 1,
		'lines' => array(
			array('quantity' => 1, 'shipped_quantity' => 1, 'show_shipped_quantity' => 1),
			array('quantity' => 1, 'shipped_quantity' => 0, 'show_shipped_quantity' => 1),
		),
	));
	$steps = pg_shipment_timeline_steps(array($address));

	pg_assert_same(strtotime('2027-11-20'), $steps['shipped']['ts']);
	pg_assert_false($steps['shipped']['estimate']);
	pg_assert_same(0, $steps['delivered']['ts']);

	$days = pg_sw_order_recipient_days(array('arrival_date' => '2028-01-26', 'ship_date' => '2027-11-20', 'delivery_date' => '2028-01-26'), $address);
	pg_assert_same(array('arrival_date' => '', 'ship_date' => '2027-11-20', 'delivery_date' => ''), $days);
}

// Goods that can leave today stand beside the pre-order.
function test_moved_preorder_beside_goods_in_stock_keeps_their_ship_day()
{
	$steps = pg_shipment_timeline_steps(array(_moved_estimate_address(array('waits_all' => false, 'ship_date' => '2027-11-09'))));

	pg_assert_same(strtotime('2027-11-09'), $steps['shipped']['ts']);
	pg_assert_same(0, $steps['delivered']['ts'], 'the last goods come later than that day');
}

function test_moved_preorder_recipient_has_no_day_before_it()
{
	$row = array('arrival_date' => '2028-01-26', 'ship_date' => '2028-01-20', 'delivery_date' => '2028-01-26');

	pg_assert_same(array('arrival_date' => '', 'ship_date' => '', 'delivery_date' => ''), pg_sw_order_recipient_days($row, _moved_estimate_address()));
	pg_assert_same('2028-03-16', pg_sw_order_recipient_days(array('arrival_date' => '2028-03-16') + $row, _moved_estimate_address())['arrival_date']);
	pg_assert_same('2028-01-26', pg_sw_order_recipient_days($row, _moved_estimate_address(array('waits_to' => '')))['arrival_date']);
}

// Sent on 6 March with the estimate of the sale.
function test_estimate_before_the_day_it_was_sent_is_gone()
{
	$sent = array(
		'waits_to' => '', 'waits_all' => false, 'ship_date' => '2028-03-06', 'shipped_quantity' => 1,
		'lines' => array(array('quantity' => 1, 'shipped_quantity' => 1, 'show_shipped_quantity' => 1)),
	);
	$steps = pg_shipment_timeline_steps(array(_moved_estimate_address($sent)));

	pg_assert_same(strtotime('2028-03-06'), $steps['shipped']['ts']);
	pg_assert_same(0, $steps['delivered']['ts']);
	pg_assert_same('', pg_sw_order_recipient_days(array('arrival_date' => '2028-01-26'), _moved_estimate_address($sent))['arrival_date']);

	$steps = pg_shipment_timeline_steps(array(_moved_estimate_address(array('delivery_date' => '2028-03-06') + $sent)));
	pg_assert_same(strtotime('2028-03-06'), $steps['delivered']['ts'], 'the same day is possible');
}

// The website's order page and the storefront API ask what the address waits for.
function test_moved_preorder_is_asked_by_both_doors()
{
	foreach (array('includes/fn/widgets.php', 'includes/api/resources/storefront_account.php') as $file) {
		pg_assert_contains('pg_sw_order_addresses_wait(', (string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $file), $file);
	}
}
