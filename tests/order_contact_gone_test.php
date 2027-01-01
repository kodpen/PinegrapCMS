<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The contact of an order that becomes a sale again after its contact was
 * deleted (includes/fn/order_contact_gone.php), and the places that ask for
 * it.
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

function _order_contact_gone_result()
{
	static $result = null;

	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	if ($result === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_contact_gone_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output, 2);
		$result = isset($parts[1]) ? json_decode($parts[1], true) : null;
		$result = is_array($result) ? $result : array('orders' => array(), 'contacts' => array(), 'said' => array(), 'output' => $output);
		pg_assert_same('', $result['output'] ?? '', 'the run ended');
	}

	return $result;
}

function test_order_contact_that_is_there_stays()
{
	$result = _order_contact_gone_result();

	if ($result === null) {
		return;
	}

	$orders = $result['orders'];

	pg_assert_same(array(1, 1, 1), $orders[10], 'nothing changes');
	pg_assert_same(array(0, 0, 0), $orders[11], 'a walk-in sale has none');
	pg_assert_same(array(0, 0, 0), $orders[20], 'no such order');
	pg_assert_same(array(4, 4, 4), $orders[17], 'an order made after the number went to them');
	pg_assert_same(array(4, 4, 4), $orders[18], 'a cart has no day yet');
}

function test_order_contact_gone_is_its_buyers()
{
	$result = _order_contact_gone_result();

	if ($result === null) {
		return;
	}

	$orders = $result['orders'];

	pg_assert_same(array(6, 6, 6), $orders[12], 'the contact of the account that ordered');
	pg_assert_same(array(7, 7, 7), $orders[13], 'the account of a counter sale is who rang it up');
	pg_assert_same(array(8, 8, 8), $orders[14], 'an account whose contact is gone too');
	pg_assert_same(array(9, 9, 9), $orders[16], 'not whoever has the number today');
	pg_assert_same(array(
		array(7, 'Ada', 'ada@example.test', 'Izmir', 0, 1),
		array(8, 'Ece', 'ece@example.test', 'Izmir', 0, 1),
		array(9, 'Mine', 'mine@example.test', 'Izmir', 0, 1),
	), json_decode(json_encode($result['contacts'], JSON_NUMERIC_CHECK), true), 'made once each from the bill, asked about no mailing');
	pg_assert_same(array('create 7', 'group 9 7', 'create 8', 'group 9 8', 'create 9', 'group 9 9'), $result['said']);
	pg_assert_same(array(array(50, 6), array(51, 8)), json_decode(json_encode($result['accounts'], JSON_NUMERIC_CHECK), true), 'an account without a contact keeps the new one');
}

function test_order_contact_of_nobody_is_not_made()
{
	$result = _order_contact_gone_result();

	if ($result === null) {
		return;
	}

	$orders = $result['orders'];

	pg_assert_same(array(0, 3, 0), $orders[15], 'an erased person');
	pg_assert_same(array(0, 3, 0), $orders[19], 'a bill that names nobody');
}

// What makes a sale of an older order asks for its contact first.
function test_order_contact_gone_is_asked()
{
	pg_assert_contains("\$order['contact_id'] = pg_order_contact_there((int) \$order['id'])", pg_test_function_source('pg_subscription_renewal_order_write'), 'a renewal');
	pg_assert_contains("'contact_id'       => pg_order_contact_there((int) \$order['id'])", pg_test_function_source('pg_order_follow_columns'), 'an order that follows another');
	pg_assert_contains("'contact_id'       => (int) \$written['contact_id']", pg_test_function_source('pg_order_follow_complete'), 'and its completion');
	pg_assert_contains('pg_order_contact_there($order_id)', pg_test_function_source('pg_order_restore_cancelled_locked'), 'a cancelled order restored');
}
