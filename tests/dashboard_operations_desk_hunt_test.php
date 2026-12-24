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

// The widget's "All Orders" opens the unshipped orders over the lane's window,
// the link the card gives.
function test_dashboard_ops_shipping_link_opens_the_unshipped_orders()
{
	$now = mktime(12, 0, 0, 3, 10, 2026);
	$url = pg_dashboard_ops_shipping_list_url(30, $now);

	pg_assert_contains('view_orders.php?reset=true&advanced_filters=true&shipping_status=unshipped', $url);
	pg_assert_contains('stop_month=03&stop_day=10&stop_year=2026', $url);

	$widget = dashboard_operations_desk_hunt_test_source('includes/dashboard/widgets/widget_9.php');
	pg_assert_false(strpos($widget, 'href="view_orders.php?reset=true"') !== false, 'the widget opened every order of the month');
	pg_assert_contains('h(pg_dashboard_ops_shipping_list_url($window_days, time()))', $widget);
	pg_assert_contains("pg_dashboard_ops_shipping_list_url(\$shipping['window_days'], \$now)", dashboard_operations_desk_hunt_test_source('includes/dashboard/v2/cards/ops.php'));
}

/**
 * The ids of the sample orders the shipping lane's payment condition keeps,
 * run on an in-memory SQLite copy of the columns it reads. Null without
 * pdo_sqlite.
 *
 * @param array $orders id => array(payment_method, paid_at)
 * @return array|null
 */
function dashboard_operations_desk_hunt_test_paid_kept(array $orders)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$db = new PDO('sqlite::memory:');
	$db->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, payment_method TEXT NOT NULL DEFAULT '', paid_at INT NOT NULL DEFAULT 0, total INT NOT NULL DEFAULT 1000)");

	foreach ($orders as $id => $order) {
		$db->prepare('INSERT INTO orders (id, payment_method, paid_at) VALUES (?, ?, ?)')->execute(array($id, $order[0], $order[1]));
	}

	$st = $db->query('SELECT orders.id FROM orders WHERE (1 = 1)' . pg_dashboard_ops_shipping_paid_sql(true) . ' ORDER BY orders.id');
	pg_assert_true($st !== false, 'the condition runs');

	return $st ? array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)) : array();
}

function dashboard_operations_desk_hunt_test_paid_samples()
{
	return array(
		1 => array('Offline Payment', 0),
		2 => array('Offline Payment', 1765000000),
		3 => array('PayTR', 0),
		4 => array('Credit/Debit Card', 1765000000),
		5 => array('PayPal Checkout', 0),
		6 => array('', 0),
	);
}

// An unpaid bank transfer is not waiting to ship; the same order paid is.
// A card (PayTR, Credit/Debit Card), a PayPal payment still pending and an
// order with no payment method count as before. With the cod_code event off
// (the default here) every unpaid Offline Payment order waits for its money.
function test_dashboard_ops_shipping_leaves_out_an_unpaid_bank_transfer()
{
	$kept = dashboard_operations_desk_hunt_test_paid_kept(dashboard_operations_desk_hunt_test_paid_samples());

	if ($kept === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_false(in_array(1, $kept, true), 'an unpaid bank transfer is not counted');
	pg_assert_true(in_array(2, $kept, true), 'the bank transfer is counted once paid');
	pg_assert_same(array(2, 3, 4, 5, 6), $kept, 'every other payment method as before');

	// Without the paid_at column nothing is known to be unpaid.
	pg_assert_same('', pg_dashboard_ops_shipping_paid_sql(false));
}

/**
 * The ids the lane's payment condition keeps with the COD rule in it: the
 * sample orders carry erp_on_account.
 *
 * @param array $orders           id => array(payment_method, paid_at, erp_on_account),
 *                                each with a line to ship
 * @param bool  $cod_on           pg_cod_event_on()
 * @param bool  $on_account_known orders.erp_on_account exists
 * @return array|null
 */
function dashboard_operations_desk_hunt_test_cod_kept(array $orders, $cod_on, $on_account_known)
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return null;
	}

	$db = new PDO('sqlite::memory:');
	$db->exec("CREATE TABLE orders (id INTEGER PRIMARY KEY, payment_method TEXT NOT NULL DEFAULT '', paid_at INT NOT NULL DEFAULT 0, erp_on_account INT NOT NULL DEFAULT 0, total INT NOT NULL DEFAULT 1000)");
	$db->exec('CREATE TABLE order_items (order_id INT, ship_to_id INT)');

	foreach ($orders as $id => $order) {
		$db->prepare('INSERT INTO orders (id, payment_method, paid_at, erp_on_account) VALUES (?, ?, ?, ?)')->execute(array($id, $order[0], $order[1], $order[2]));
		$db->exec('INSERT INTO order_items VALUES (' . (int) $id . ', 1)');
	}

	$st = $db->query('SELECT orders.id FROM orders WHERE (1 = 1)' . pg_dashboard_ops_shipping_paid_sql(true, $cod_on, $on_account_known) . ' ORDER BY orders.id');
	pg_assert_true($st !== false, 'the condition runs');

	return $st ? array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN)) : array();
}

// While the cod_code event is on, an unpaid Offline Payment order is cash on
// delivery and waits to ship; one put on the ERP account still waits for its
// money. With the event off the bank-transfer rule holds exactly.
function test_dashboard_ops_shipping_keeps_an_unpaid_cod_order()
{
	$orders = array(
		1 => array('Offline Payment', 0, 0),
		2 => array('Offline Payment', 0, 1),
		3 => array('Offline Payment', 1765000000, 0),
		4 => array('Offline Payment', 1765000000, 1),
		5 => array('PayTR', 0, 0),
	);

	$on = dashboard_operations_desk_hunt_test_cod_kept($orders, true, true);

	if ($on === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(array(1, 3, 4, 5), $on, 'event on: the unpaid COD order ships, the unpaid account order waits');
	pg_assert_same(array(3, 4, 5), dashboard_operations_desk_hunt_test_cod_kept($orders, false, true), 'event off: every unpaid offline order waits');
	pg_assert_same(array(1, 2, 3, 4, 5), dashboard_operations_desk_hunt_test_cod_kept($orders, true, false), 'no erp_on_account column: every offline order is COD');
	pg_assert_same(pg_dashboard_ops_shipping_paid_sql(true), pg_dashboard_ops_shipping_paid_sql(true, false, true), 'event off is the bank-transfer rule');
	pg_assert_same('', pg_dashboard_ops_shipping_paid_sql(false, true, true));
}

// The condition sits in the lane's scope, which the count, the rows and the
// Next up card all read, so they cannot drift.
function test_dashboard_ops_shipping_paid_condition_is_in_the_shared_scope()
{
	$widget = dashboard_operations_desk_hunt_test_source('includes/dashboard/widgets/widget_9.php');
	pg_assert_contains("pg_dashboard_ops_shipping_paid_sql(pg_schema_has('orders', 'paid_at'), pg_cod_event_on(), pg_schema_has('orders', 'erp_on_account'))", $widget);
	pg_assert_same(1, substr_count($widget, 'pg_dashboard_ops_shipping_paid_sql(pg_schema_has('), 'read in one place');

	foreach (array('pg_dashboard_ops_shipping_summary', 'pg_dashboard_ops_shipments') as $function) {
		$body = substr($widget, strpos($widget, 'function ' . $function . '('));
		$body = substr($body, 0, strpos($body, "\n}\n"));
		pg_assert_contains('$scope = pg_dashboard_ops_shipping_scope();', $body, $function);
		pg_assert_contains('$sql_scope', $body, $function);
	}

	pg_assert_contains('pg_dashboard_ops_shipping_summary()', dashboard_operations_desk_hunt_test_source('includes/dashboard/v2/cards/queue.php'));
	pg_assert_contains('pg_dashboard_ops_shipping_summary()', dashboard_operations_desk_hunt_test_source('includes/dashboard/v2/cards/ops.php'));
}

// The lane's "All Orders" link is worked out from the same set: four orders
// waiting, the oldest an unpaid bank transfer. Left out of the count and the
// rows alike, the three that remain fill the three rows and no link shows;
// counted, it pushed the third out of the rows and the link showed.
function test_dashboard_ops_shipping_more_link_follows_the_paid_set()
{
	$orders = array(
		1 => array('Offline Payment', 0),
		2 => array('Offline Payment', 1765000000),
		3 => array('PayTR', 0),
		4 => array('Credit/Debit Card', 1765000000),
	);
	$kept = dashboard_operations_desk_hunt_test_paid_kept($orders);

	if ($kept === null) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	$shipments = array();
	foreach ($kept as $id) {
		$shipments[] = array('order_id' => $id, 'order_number' => (string) (1040 + $id), 'ship_to_name' => '', 'order_date' => $id, 'pending_quantity' => 1);
	}

	$rows_shown = array_slice($shipments, 0, PG_DASHBOARD_V2_OPS_ROWS);
	$lane = pg_dashboard_v2_ops_lane('ship', 'To ship', count($kept), pg_dashboard_v2_ops_ship_rows($rows_shown, 10), '', 'warn', 'All Orders', 'view_orders.php', 'Nothing', pg_dashboard_v2_ops_ship_orders_shown($shipments));
	pg_assert_same(3, count($kept));
	pg_assert_same('', $lane['more'], 'every paid order is in a row');
	pg_assert_same(2, $shipments[0]['order_id'], 'the unpaid transfer is not the first row');
}
