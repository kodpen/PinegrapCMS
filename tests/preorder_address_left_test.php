<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an address that got a part of its goods, or its money back for
 * them, while an advance order of it waits for its day, and for the place a
 * refund gives back in a limited pre-order (includes/fn/preorder.php), on an
 * in-memory SQLite copy of the tables.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function preorder_address_left_test_run()
{
	static $answer = null;

	if ($answer === null) {
		$out = array();
		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/preorder_address_left_run.php') . ' 2>&1', $out);
		$answer = json_decode((string) end($out), true);

		if (!is_array($answer)) {
			throw new Exception(implode("\n", $out));
		}
	}

	return $answer;
}

function test_preorder_address_left_waits_once_the_rest_went()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(array(
		'game alone' => true,
		'game and extra' => false,
		'extra sent' => true,
		'extra refunded' => true,
		'extra sent in part' => false,
		'extra part sent, rest refunded' => true,
		'a sent extra came back, one is left' => false,
		'extra alone' => false,
		'both sent' => true,
		'one of three refunded, two came' => false,
		'one of three refunded, one came' => true,
		'one sent, one refunded, the last is here' => false,
		'one sent and returned, two to come' => true,
		'refunded and returned unsent, two came' => false,
		'one of two sets refunded, the other is here' => false,
		'one of two sets refunded, half of the other came' => true,
	), preorder_address_left_test_run()['waits']);
}

// A line whose units all went back is neither waited for nor to be sent: else
// a buyer was offered a return of goods that never left.
function test_preorder_address_left_waits_for_no_refunded_line()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(array(
		'both wait' => array('2027-09-01', true),
		'the later one refunded' => array('2027-05-15', true),
		'the extra refunded, never sent' => array('2027-05-15', true),
		'the extra is to be sent' => array('2027-05-15', false),
		'one of two extras refunded' => array('2027-05-15', false),
	), preorder_address_left_test_run()['wait']);

	pg_assert_contains("pg_order_line_units_left_sql('order_items')", pg_test_function_source('erp_waybill_addresses_preorder'), 'nor on the delivery notes');
}

// The place is given back for what was never sent, once for a unit that a
// return names too.
function test_preorder_address_left_refund_frees_the_place()
{
	if (!class_exists('PDO') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		pg_assert_true(true, 'no pdo_sqlite on this runner');
		return;
	}

	pg_assert_same(array(
		'two games' => 2,
		'one of two refunded' => 1,
		'both refunded' => 0,
		'both sent, one refunded' => 2,
		'refunded and returned' => 1,
		'a set of two, refunded' => 0,
	), preorder_address_left_test_run()['sold']);

	pg_assert_contains("'refunds' => pg_schema_has('order_refunds', 'notes')", pg_test_function_source('pg_preorder_sold_counts'));
}
