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
