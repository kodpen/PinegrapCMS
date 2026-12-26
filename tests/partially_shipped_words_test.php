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
	$source = pg_test_function_source('pg_orders_part_shipped');
	pg_assert_contains('pg_order_view_states(', $source, 'no rule of its own');
	pg_assert_contains('pg_order_addresses_refunded(', $source, 'with the units refunded before they were sent');

	foreach (array('/includes/fn/widgets.php' => "\$_ov_part ? lang('Partially shipped')", '/includes/dashboard/widgets/widget_8.php' => "lang('Partially shipped')") as $file => $word) {
		$read = (string) pg_test_read_source(PG_FUNCTIONS_DIR . $file);
		pg_assert_contains('pg_orders_part_shipped(', $read, $file);
		pg_assert_contains($word, $read, $file);
	}
}
