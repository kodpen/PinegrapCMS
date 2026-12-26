<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for who else says that an order was sent in part: the customer's
 * order page and the dashboard's Orders card, by the Shipping pill's own rule
 * (pg_orders_part_shipped()).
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
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/orders.php');

function test_partially_shipped_on_the_dashboard_card()
{
	$order = array('id' => 7, 'status' => 'complete', 'total' => 1000, 'name' => 'Ayşe', 'order_number' => 'A-7', 'timestamp' => 1, 'shipped' => false);
	$word = function (array $more) use ($order) {
		$row = pg_dashboard_v2_order_row($more + $order, true);

		return array($row['note'], $row['tone']);
	};

	pg_assert_same(array(lang('Partially shipped'), 'warn'), $word(array('part_shipped' => true)));
	pg_assert_same(array(lang('Not shipped yet'), 'warn'), $word(array('part_shipped' => false)));
	pg_assert_same(array(lang('Shipped'), 'good'), $word(array('shipped' => true)));
}

function test_partially_shipped_asks_the_pill()
{
	$source = pg_test_function_source('pg_orders_shipping_states');
	pg_assert_contains('pg_order_view_states(', $source, 'no rule of its own');
	pg_assert_contains('pg_order_addresses_refunded(', $source, 'with the units refunded before they were sent');

	foreach (array('/includes/fn/widgets.php' => "\$_ov_part ? lang('Partially shipped')", '/includes/dashboard/widgets/widget_8.php' => "lang('Partially shipped')") as $file => $word) {
		$read = (string) pg_test_read_source(PG_FUNCTIONS_DIR . $file);
		pg_assert_contains('pg_orders_part_shipped(', $read, $file);
		pg_assert_contains($word, $read, $file);
	}
}

// The Site API's shipping_state: the pill's word as a fixed value.
function test_partially_shipped_in_the_api()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');

	$address = function ($sent, array $parcels) {
		return array('lines' => array(array('id' => 1, 'quantity' => 60, 'shipped_quantity' => (int) $sent, 'show_shipped_quantity' => ($sent === null) ? 0 : 1)), 'parcels' => $parcels);
	};
	$state = function (array $addresses, $status = 'complete') {
		$states = pg_order_view_states(array('status' => $status, 'total' => 1000), $addresses, '2026-11-22')['states'];

		return array(api_order_shipping_state($states['shipping']), array_map('api_order_shipping_state', $states['addresses']));
	};

	pg_assert_same(array('partially_shipped', array(7 => 'partially_shipped')), $state(array(7 => $address(36, array('in_transit')))), '36 of 60');
	pg_assert_same(array('partially_shipped', array(7 => 'delivered', 8 => 'not_shipped')), $state(array(7 => $address(null, array('delivered')), 8 => $address(null, array()))), 'each address its own');
	pg_assert_same(array('shipped', array(7 => 'shipped')), $state(array(7 => $address(null, array('in_transit')))));
	pg_assert_same(array('delivered', array(7 => 'delivered')), $state(array(7 => $address(60, array('delivered')))));
	pg_assert_same(array('returned', array(7 => 'returned')), $state(array(7 => $address(60, array('returned')))));
	pg_assert_same(array(null, array()), $state(array()), 'nothing goes to an address');
	pg_assert_same(array(null, array(7 => 'not_shipped')), $state(array(7 => $address(null, array())), 'cancelled'), 'cancelled before anything left');

	$schema = api_order_schema();
	pg_assert_same('string?', $schema['shipping_state']);
	pg_assert_same('string?', $schema['shipments'][0]['shipping_state']);

	$source = pg_test_function_source('api_orders_list');
	pg_assert_contains('api_orders_shipping_states($rows)', $source, 'a page of orders is read together');
	pg_assert_contains("'shipping_word' => \$states", $source, 'and handed to each');

	// A row without the word would answer null for an order that was sent.
	foreach (array('orders.php' => 2, 'order_payment_refund.php' => 1) as $file => $times) {
		pg_assert_same($times, substr_count((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/api/resources/' . $file), 'api_order_present(api_order_row_shipping('), $file);
	}
}
