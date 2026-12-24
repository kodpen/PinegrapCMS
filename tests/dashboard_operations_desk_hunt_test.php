<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults fixed in the dashboard Operations Desk
 * (includes/dashboard/widgets/widget_9.php and
 * includes/dashboard/v2/cards/ops.php): a refund's wait counted from its
 * cancellation, the parcels lane's "All Orders" link while an order is left
 * out of the rows, the widget's link to the unshipped orders, and an unpaid
 * bank transfer kept out of the To ship lane.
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

if (!defined('PG_DASHBOARD_V2')) {
	define('PG_DASHBOARD_V2', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_9.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/run.php');
require_once(PG_FUNCTIONS_DIR . '/includes/dashboard/v2/cards/ops.php');

function dashboard_operations_desk_hunt_test_source($path)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);
}

// A week-old order cancelled an hour ago is not late; two days after the
// cancellation it is, as each row is marked.
function test_dashboard_ops_refund_late_counts_from_the_cancellation()
{
	$now = mktime(12, 0, 0, 3, 10, 2026);

	pg_assert_false(pg_dashboard_ops_refund_late($now - 3600, $now), 'cancelled an hour ago');
	pg_assert_true(pg_dashboard_ops_refund_late($now - 172800, $now), 'two days to the second');
	pg_assert_true(pg_dashboard_ops_refund_late($now - 5 * 86400, $now));
	pg_assert_false(pg_dashboard_ops_refund_late(0, $now), 'nothing waiting');
}

// The summary reads the earliest cancellation beside the earliest order date,
// and the card and the Next up card mark the lane from the cancellation.
function test_dashboard_ops_refund_tone_reads_the_cancellation()
{
	$widget = dashboard_operations_desk_hunt_test_source('includes/dashboard/widgets/widget_9.php');
	pg_assert_contains('MIN(COALESCE(NULLIF(cancelled_at, 0), order_date)) AS waiting_since', $widget);

	foreach (array('includes/dashboard/v2/cards/ops.php', 'includes/dashboard/v2/cards/queue.php') as $path) {
		$source = dashboard_operations_desk_hunt_test_source($path);
		pg_assert_contains("pg_dashboard_ops_refund_late(\$refunds['waiting_since'], \$now)", $source, $path);
		pg_assert_false(strpos($source, "\$refunds['oldest'] < (\$now - 172800)") !== false, $path . ' measures the wait from the order date');
	}
}

// Four orders waiting, one of them going to two addresses: the three rows
// show two orders, so the lane still offers the list.
function test_dashboard_v2_ops_ship_lane_offers_more_when_an_order_is_left_out()
{
	$shipments = array(
		array('order_id' => 7, 'order_number' => '1042', 'ship_to_name' => 'Ayşe Y.', 'order_date' => 1, 'pending_quantity' => 1),
		array('order_id' => 7, 'order_number' => '1042', 'ship_to_name' => 'Mehmet Y.', 'order_date' => 1, 'pending_quantity' => 1),
		array('order_id' => 8, 'order_number' => '1043', 'ship_to_name' => '', 'order_date' => 2, 'pending_quantity' => 2),
	);

	pg_assert_same(2, pg_dashboard_v2_ops_ship_orders_shown($shipments));
	pg_assert_same(0, pg_dashboard_v2_ops_ship_orders_shown(array()));

	$rows = pg_dashboard_v2_ops_ship_rows($shipments, 10);
	$lane = pg_dashboard_v2_ops_lane('ship', 'To ship', 3, $rows, '', 'warn', 'All Orders', 'view_orders.php', 'Nothing', pg_dashboard_v2_ops_ship_orders_shown($shipments));
	pg_assert_same('All Orders', $lane['more'], 'the third order is in no row');

	$lane = pg_dashboard_v2_ops_lane('ship', 'To ship', 2, $rows, '', 'warn', 'All Orders', 'view_orders.php', 'Nothing', pg_dashboard_v2_ops_ship_orders_shown($shipments));
	pg_assert_same('', $lane['more'], 'every order is in a row');

	// Without $shown a row is one item, as before.
	$lane = pg_dashboard_v2_ops_lane('stock', 'Out of stock', 3, array(array('text' => 'a'), array('text' => 'b'), array('text' => 'c')), '', 'bad', 'more', 'x', 'none');
	pg_assert_same('', $lane['more']);
}

// The widget's "All Orders" opens the orders to ship over the lane's window,
// the link the card gives.
function test_dashboard_ops_shipping_link_opens_the_unshipped_orders()
{
	$now = mktime(12, 0, 0, 3, 10, 2026);
	$url = pg_dashboard_ops_shipping_list_url(30, $now);

	pg_assert_contains('view_orders.php?reset=true&type=any&quick=to_ship', $url);
	pg_assert_contains('stop_month=03&stop_day=10&stop_year=2026', $url);

	$widget = dashboard_operations_desk_hunt_test_source('includes/dashboard/widgets/widget_9.php');
	pg_assert_false(strpos($widget, 'href="view_orders.php?reset=true"') !== false, 'the widget opened every order of the month');
	pg_assert_contains('h(pg_dashboard_ops_shipping_list_url($window_days, time()))', $widget);
	pg_assert_contains("pg_dashboard_ops_shipping_list_url(\$shipping['window_days'], \$now)", dashboard_operations_desk_hunt_test_source('includes/dashboard/v2/cards/ops.php'));
}

// The lane, the Next up card, the greeting and the pipeline count with the
// orders list's To ship, and open that list: no condition of their own.
function test_dashboard_counts_the_orders_to_ship_as_the_list()
{
	$widget = dashboard_operations_desk_hunt_test_source('includes/dashboard/widgets/widget_9.php');
	pg_assert_contains("pg_order_quick_to_ship_sql()", $widget);

	foreach (array('pg_dashboard_ops_shipping_summary', 'pg_dashboard_ops_shipments') as $function) {
		$body = substr($widget, strpos($widget, 'function ' . $function . '('));
		$body = substr($body, 0, strpos($body, "\n}\n"));
		pg_assert_contains('$scope = pg_dashboard_ops_shipping_scope();', $body, $function);
		pg_assert_contains("\$scope['sql']", $body, $function);
	}

	pg_assert_contains('pg_order_line_units_to_send_sql()', $widget, 'the packages');
	pg_assert_contains('pg_dashboard_ops_units_to_send($orders)', $widget, 'the units of a row');

	foreach (array('includes/dashboard/brief.php', 'includes/dashboard/v2/cards/pipeline.php') as $file) {
		$source = dashboard_operations_desk_hunt_test_source($file);
		pg_assert_contains('pg_order_to_ship_since(', $source, $file);
		pg_assert_false(strpos($source, 'shipped_quantity') !== false, $file . ' reads no quantity of its own');
	}

	pg_assert_contains('pg_order_to_ship_list_url(', dashboard_operations_desk_hunt_test_source('includes/dashboard/brief.php'));
	$queue = dashboard_operations_desk_hunt_test_source('includes/dashboard/v2/cards/queue.php');
	pg_assert_contains('pg_dashboard_ops_shipping_summary()', $queue);
	pg_assert_contains("pg_dashboard_ops_shipping_list_url(\$shipping['window_days'], \$now)", $queue);
	pg_assert_contains('pg_dashboard_ops_shipping_summary()', dashboard_operations_desk_hunt_test_source('includes/dashboard/v2/cards/ops.php'));
}
