<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a program that follows the shop from outside finds in the
 * lists it catches up from (GET /orders?modified_since=, GET /returns
 * ?modified_since=, GET /subscriptions?updated_since=): a record whose answer
 * changed has a new stamp. The writers run queries, so their source is read
 * (helpers/source_reader.php), as tests/order_touch_test.php does.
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

// What a runner under helpers/ prints, or null where a process cannot be
// started or SQLite is missing.
function pg_test_outside_run($file)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '') || !class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'SQLite or exec() is not available here');

		return null;
	}

	$lines = array();
	$code = 1;
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/' . $file) . ' 2>&1', $lines, $code);
	$out = json_decode(implode("\n", $lines), true);
	pg_assert_true(($code === 0) && is_array($out), $file . ' answers: ' . implode("\n", $lines));

	return is_array($out) ? $out : null;
}

// The one place a parcel's row is written, and the ones that mark it
// delivered and remove it: each tells its order, and a write that changed
// nothing (a tracking job's same answer again) does not.
function test_outside_system_reads_an_order_again_when_its_parcel_moved()
{
	$record = pg_test_function_source('pg_shipment_record');

	pg_assert_same(2, substr_count($record, 'pg_shipment_order_touch($order_id)'), 'pg_shipment_record(): a parcel changed, a new parcel');
	pg_assert_true(strpos($record, 'if ($changed) {') !== false, 'only a parcel whose row changed');
	pg_assert_true(strpos(pg_test_function_source('pg_shipment_delivered'), 'if ($changed || $announce) {') !== false, 'the first arrival, also one that announces nothing');
	pg_assert_same(1, substr_count(pg_test_function_source('pg_shipment_delivered'), 'pg_shipment_order_touch($order_id)'), 'pg_shipment_delivered()');
	pg_assert_same(1, substr_count(pg_test_function_source('pg_shipment_prune'), 'pg_shipment_order_touch('), 'pg_shipment_prune()');
	pg_assert_true(strpos(pg_test_function_source('pg_shipment_order_touch'), 'pg_order_touch_sql()') !== false, 'by the stamp of every order write');
}

// A basket's stamp says when its visitor was last there.
function test_outside_system_stamp_leaves_baskets()
{
	pg_assert_same("last_modified_timestamp = CASE WHEN status = 'incomplete' THEN last_modified_timestamp ELSE UNIX_TIMESTAMP() END", pg_order_touch_placed_sql(), 'placed orders only');
}

// A person is erased: whoever keeps a copy of their orders, returns,
// statements of withdrawal and subscriptions is told to read them again.
function test_outside_system_reads_what_an_erasure_emptied()
{
	$out = pg_test_outside_run('privacy_erase_stamped_run.php');

	if ($out === null) {
		return;
	}

	pg_assert_same(array('1' => array('', 900), '2' => array('', 100), '3' => array('b@example.test', 100)), $out['orders'], 'the placed order, not the basket, not another buyer\'s');

	foreach (array('order_returns', 'order_withdrawals', 'subscriptions') as $table) {
		pg_assert_same(array('1' => array('', 900), '2' => array('b@example.test', 100)), $out[$table], $table . ', found again though the address that found it is gone');
	}

	pg_assert_same(array('1' => array('', 100), '2' => array('b@example.test', 100)), $out['ship_tos'], 'a table without a list to catch up from');
	pg_assert_same(1, substr_count(pg_test_function_source('pg_privacy_erase_run'), 'pg_privacy_erase_stamped($table, $where,'), 'every section is written through it');
}

// An exchange order cancelled or restored: the return that paid it no longer
// names it, or names it again.
function test_outside_system_reads_the_return_of_a_cancelled_exchange_order()
{
	$changed = pg_test_function_source('pg_return_kept_exchange_changed');
	$touch = strpos($changed, "pg_return_touch_sql() . \" WHERE exchange_order_id = '\"");

	pg_assert_true($touch !== false, 'every return of the order');
	pg_assert_true($touch < strpos($changed, 'pg_return_stock_parts_ready()'), 'also one without a set whose parts were kept');
}

// The notice of another price is the one event that changes the subscription's
// answer (new_amount) without a write of its row.
function test_outside_system_reads_a_subscription_whose_price_was_told()
{
	$write = pg_test_function_source('pg_subscription_event_write');

	pg_assert_true(strpos($write, "if (\$row['kind'] === 'price_notice') {") !== false, 'the notice alone');
	pg_assert_true(strpos($write, 'UPDATE subscriptions SET updated_at = ? WHERE id = ?') !== false, 'moves updated_at');
	pg_assert_true(strpos($write, 'mysqli_insert_id(db::$con)') < strpos($write, 'UPDATE subscriptions SET updated_at'), 'the event\'s id is read first');
}
