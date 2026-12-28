<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for read_watch's kind orders_waiting
 * (includes/workspace/watch_orders.php): which orders are late and in what
 * order, what a row tells and what it leaves out, whom it is told to, and
 * where a single order's ship-by day stands.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/watch_reads.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/watch_figures.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/watch_orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/pick_pack.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_currency.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function workspace_watch_orders_address($order_id, $ship_by, $shipped = false)
{
	return array('order_id' => $order_id, 'ship_by' => $ship_by, 'shipped' => $shipped, 'units' => 1);
}

function workspace_watch_orders_row($id)
{
	return array('id' => $id, 'order_number' => (string) (9000 + $id), 'order_date' => 1798300000 + $id, 'total' => 2500, 'charged_currency' => '');
}

function test_workspace_watch_orders_late()
{
	$today = mktime(0, 0, 0, 12, 28, 2026);
	$day = function ($back) {
		return mktime(0, 0, 0, 12, 28 - $back, 2026);
	};
	$late = ws_watch_orders_late_of(array(
		workspace_watch_orders_address(5, $day(1)),
		workspace_watch_orders_address(9, $day(3)),
		// Two addresses: the older day is the order's.
		workspace_watch_orders_address(7, $day(-2)),
		workspace_watch_orders_address(7, $day(6)),
		workspace_watch_orders_address(7, $day(2)),
		workspace_watch_orders_address(2, $day(3)),
		// Sent, due today, due later, no day known.
		workspace_watch_orders_address(11, $day(8), true),
		workspace_watch_orders_address(12, $today),
		workspace_watch_orders_address(13, $day(-1)),
		workspace_watch_orders_address(14, 0),
	), $today);

	pg_assert_same(array(7 => $day(6), 2 => $day(3), 9 => $day(3), 5 => $day(1)), $late);
	pg_assert_same(array(), ws_watch_orders_late_of(array(), $today));
}

function test_workspace_watch_orders_told()
{
	$ids = range(1, WS_WATCH_ROWS + 4);
	$late = array_fill_keys($ids, mktime(0, 0, 0, 12, 20, 2026));
	$rows = array();

	foreach (array_slice($ids, 0, WS_WATCH_ROWS) as $id) {
		$rows[$id] = workspace_watch_orders_row($id);
	}

	$told = ws_watch_orders_told(array('unpaid' => '3', 'day_old' => '2', 'on_delivery' => '1'), array(workspace_watch_orders_row(40), workspace_watch_orders_row(41)), $late, $rows);

	pg_assert_same('some', $told['state']);
	pg_assert_same(array(3, 2, 1, 1), array($told['unpaid']['count'], $told['unpaid']['placed_more_than_a_day_ago'], $told['unpaid']['paid_at_the_door_or_on_account'], $told['unpaid']['not_listed']));
	pg_assert_same(array(WS_WATCH_ROWS + 4, WS_WATCH_ROWS, 4), array($told['past_ship_by']['count'], count($told['past_ship_by']['orders']), $told['past_ship_by']['not_listed']));

	// A number, a day, an amount, and the ship-by day of a late one: nothing else.
	pg_assert_same(array('id', 'order_number', 'placed', 'amount'), array_keys($told['unpaid']['orders'][0]));
	pg_assert_same(array('id', 'order_number', 'placed', 'amount', 'ship_by'), array_keys($told['past_ship_by']['orders'][0]));
	pg_assert_same(array(1, '9001', '2026-12-20'), array($told['past_ship_by']['orders'][0]['id'], $told['past_ship_by']['orders'][0]['order_number'], $told['past_ship_by']['orders'][0]['ship_by']));
	pg_assert_contains('25', $told['past_ship_by']['orders'][0]['amount']);

	$none = ws_watch_orders_told(array('unpaid' => null, 'day_old' => null, 'on_delivery' => '4'), array(), array(), array());
	pg_assert_same(array('none', 0, 0, 4), array($none['state'], $none['unpaid']['count'], $none['past_ship_by']['count'], $none['unpaid']['paid_at_the_door_or_on_account']));
}

function test_workspace_watch_orders_read_with_the_orders_permission()
{
	$kind = ws_watch_kinds()['orders_waiting'];
	pg_assert_same(array('orders:read', false), array($kind['scope'], $kind['opens']));
	pg_assert_false(ws_outside_words_tool('read_watch', array('kind' => 'orders_waiting')), 'nothing of it is a buyer\'s text');
	pg_assert_true(ws_outside_words_tool('read_record', array('type' => 'order', 'id' => 4)), 'an opened order is');

	// One rule with the screens: the list's quick filter and the waves' day.
	$source = pg_test_function_source('ws_watch_orders');
	pg_assert_contains("pg_order_list_quick_sql('awaiting_payment'", $source);
	pg_assert_contains('pg_pick_waiting_addresses()', $source);

	foreach (array('first_name', 'last_name', 'billing', 'ship_to_name', 'email', 'address_1') as $part) {
		pg_assert_false(strpos($source, $part) !== false, $part . ' is not read');
	}
}

function test_workspace_watch_orders_ship_by_of_one_order()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/ai_record_note.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_customers.php');

	pg_assert_same('2026-12-21', ws_keeper_customer_record(array('name' => 'Order #9002', 'ship_by' => '2026-12-21', 'about' => 'Jo Doe'), 'order')['ship_by']);
	pg_assert_contains('ws_watch_order_ship_by(', pg_test_function_source('ws_ai_record_noted'));
	// Without a database an order is told as it came.
	$out = pg_test_php_run("define('PG_FUNCTIONS_DIR', \$pg_dir); define('ECOMMERCE', true); class db { public static \$con = null; }\n"
		. "require PG_FUNCTIONS_DIR . '/includes/workspace/ai_record_note.php'; echo json_encode(ws_ai_record_noted(array('tag' => '<#order:3>'), 'order', 3, array()));");
	pg_assert_same(true, ($out === null) || (isset($out['note']) && !isset($out['ship_by'])), json_encode($out));
	pg_assert_same(false, isset(ws_ai_record_noted(array('tag' => '<#page:3>'), 'page', 3, array())['ship_by']));
}

// A number of orders and one of them by name are told as that number.
function test_workspace_watch_orders_named_beside_their_number()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/workspace/site_keeper_report.php');
	$codes = ws_keeper_report_codes()['saw'];
	$line = function ($code, $id, $count) {
		return array('code' => $code, 'type' => $id ? 'order' : '', 'id' => $id, 'count' => $count, 'about' => '');
	};

	pg_assert_same(array($codes['order_late'] . ' (14): ' . lang('Order') . ' 9002, …'), ws_keeper_report_sentences(array($line('order_late', 0, 14), $line('order_late', 2, 1)), $codes, array(2 => 9002)));
	pg_assert_same(array($codes['order_late'] . ' (2): ' . lang('Order') . ' 9002, ' . lang('Order') . ' 9003'), ws_keeper_report_sentences(array($line('order_late', 2, 1), $line('order_late', 3, 1)), $codes, array(2 => 9002, 3 => 9003)));
	pg_assert_same(array($codes['order_unpaid'] . ' (3)'), ws_keeper_report_sentences(array($line('order_unpaid', 0, 3)), $codes, array()));
}
