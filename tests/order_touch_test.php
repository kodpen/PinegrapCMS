<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the order's last-change stamp (pg_order_touch_sql(),
 * includes/fn/order_status.php): every writer that changes what
 * GET /orders/{id} shows moves orders.last_modified_timestamp, so
 * GET /orders?modified_since= finds the order again. The writers run
 * queries, so their source is read: each UPDATE of the orders table in them
 * sets the stamp before its WHERE.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/orders.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/orders.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// The UPDATE statements of the orders table in a piece of code, each from
// "UPDATE orders" to its WHERE.
function order_touch_test_updates($code)
{
	preg_match_all('/UPDATE orders\b(.*?)\bWHERE\b/s', $code, $matches);

	return $matches[1];
}

function order_touch_test_assert_touched($code, $label, $expected_count)
{
	$updates = order_touch_test_updates($code);

	pg_assert_same($expected_count, count($updates), $label . ': the orders UPDATEs found');

	foreach ($updates as $n => $update) {
		pg_assert_true(strpos($update, 'pg_order_touch_sql()') !== false, $label . ': UPDATE ' . ($n + 1) . ' moves the stamp');
	}
}

function test_order_touch_sql()
{
	pg_assert_same('last_modified_timestamp = UNIX_TIMESTAMP()', pg_order_touch_sql(), 'the stamp takes the database\'s clock');
}

function test_order_touch_cancellation_and_refund_outcome()
{
	// The cancellation itself and its refund outcome.
	order_touch_test_assert_touched(pg_test_function_source('process_order_cancellation_locked'), 'cancellation', 2);
}

function test_order_touch_restore()
{
	// One guarded statement moves the order and clears the cancellation.
	pg_assert_true(strpos(pg_test_function_source('pg_order_restore_cancelled_locked'), 'db(pg_order_restore_sql(') !== false, 'restore: written through pg_order_restore_sql()');
	order_touch_test_assert_touched(pg_test_function_source('pg_order_restore_cancelled_locked'), 'restore', 0);
	order_touch_test_assert_touched(pg_test_function_source('pg_order_restore_sql'), 'restore SQL', 1);
}

function test_order_touch_api_status_and_notes()
{
	// The handler writes through api_orders_update_sql(), which guards a
	// status move with the status the order was read with.
	pg_assert_true(strpos(pg_test_function_source('api_orders_update'), 'api_orders_update_sql(') !== false, 'API status and notes: written through api_orders_update_sql()');
	order_touch_test_assert_touched(pg_test_function_source('api_orders_update'), 'API status and notes', 0);
	order_touch_test_assert_touched(pg_test_function_source('api_orders_update_sql'), 'API status and notes SQL', 1);
}

function test_order_touch_workspace_status_and_fields()
{
	order_touch_test_assert_touched(pg_test_function_source('ws_change_write_order'), 'Workspace order writer', 2);
}

function test_order_touch_list_status_cell()
{
	order_touch_test_assert_touched(pg_test_function_source('pg_order_quick_update'), 'order list status cell', 1);
}

function test_order_touch_operator_refund_mark_and_exports()
{
	// Screens and the ShipWorks feed are scripts, read whole.
	// The exports (view_orders.php, shipworks.php) write through
	// pg_order_export_mark_sql().
	foreach (array('view_order.php' => 1) as $file => $count) {
		order_touch_test_assert_touched(file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file, $count);
	}

	order_touch_test_assert_touched(pg_test_function_source('pg_order_export_mark_sql'), 'export mark', 1);
	order_touch_test_assert_touched(pg_test_function_source('pg_order_unmark_paid_sql'), 'payment taken back', 1);
	order_touch_test_assert_touched(pg_test_function_source('pg_order_mark_paid'), 'payment arrived', 1);
	order_touch_test_assert_touched(pg_test_function_source('pg_order_gift_card_short_paid'), 'the gift cards\' part arrived', 1);
	order_touch_test_assert_touched(pg_test_function_source('pg_order_refund_mark_processed'), 'refund marked as processed', 1);
}

// A marketplace's cancel the order only takes note of (a line cancelled after
// it shipped or was invoiced, a cancellation that failed) changes the
// marketplace_notes GET /orders/{id} answers, so it moves the stamp: a client
// walking modified_since finds the note that asks for action.
function test_order_touch_marketplace_notes()
{
	order_touch_test_assert_touched(pg_test_function_source('mp_order_line_cancel_warn'), 'marketplace line cancel warned', 1);
	order_touch_test_assert_touched(pg_test_function_source('mp_order_note'), 'marketplace order note', 1);
}

// Money given back changes the refunded_amount GET /orders/{id} answers: a
// return refund and a cancelled order's store credit move the stamp as the
// order screen's own refund does.
function test_order_touch_return_and_store_credit_refunds()
{
	order_touch_test_assert_touched(pg_test_function_source('pg_return_refund'), 'return refund', 1);
	order_touch_test_assert_touched(pg_test_function_source('pg_credit_refund_cancelled_order_locked'), 'cancelled order given as store credit', 4);
}

// A client walking GET /orders?modified_since= finds an order once its bank
// transfer is recorded: the statement pg_order_mark_paid() runs, then the
// filter the list runs, on the same row.
function test_order_marked_paid_appears_in_modified_since()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'SQLite is not available here');
		return;
	}

	$found = preg_match('/\bdb\(("UPDATE orders SET paid_at = .*?)\);/s', pg_test_function_source('pg_order_mark_paid'), $match);
	pg_assert_same(1, $found, 'the UPDATE of pg_order_mark_paid()');

	$order_id = 9;
	$update = str_replace('UNIX_TIMESTAMP()', (string) time(), eval('return ' . $match[1] . ';'));

	$pdo = new PDO('sqlite::memory:');
	$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
	$pdo->exec('CREATE TABLE orders (id INTEGER, paid_at INTEGER, status TEXT, last_modified_timestamp INTEGER)');
	$pdo->exec("INSERT INTO orders VALUES (9, 0, 'complete', 1000), (10, 0, 'complete', 1000)");

	$where = api_orders_list_where(array('modified_since' => time() - 60), null);
	$list = 'SELECT id FROM orders WHERE ' . (is_array($where) ? implode(' AND ', $where) : $where);

	pg_assert_same(array(), $pdo->query($list)->fetchAll(PDO::FETCH_COLUMN), 'nothing changed yet');

	$pdo->exec($update);

	pg_assert_same(array('9'), array_map('strval', $pdo->query($list)->fetchAll(PDO::FETCH_COLUMN)), 'the paid order is listed, the other is not');
}
