<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the subscriptions My Account lists (pg_subscription_customer_rows()):
 * every one that can still charge the customer, first and never cut, then the
 * newest cancelled and ended ones; what each row says; and that the number of
 * queries does not grow with the list. Read over an in-memory SQLite database
 * in a process of its own (tests/helpers/subscriptions_customer_rows_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// null when PHP cannot be started again or has no SQLite.
function subscriptions_customer_rows_test_run($parts)
{
	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '') || !extension_loaded('pdo_sqlite')) {
		return null;
	}

	$lines = array();
	$code = 1;
	@exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr ' . escapeshellarg(__DIR__ . '/helpers/subscriptions_customer_rows_run.php') . ' '
		. escapeshellarg((string) json_encode($parts)) . ' 2>&1', $lines, $code);
	$result = json_decode(implode("\n", $lines), true);

	if (($code !== 0) || !is_array($result)) {
		throw new Exception('the run failed: ' . implode("\n", $lines));
	}

	return $result;
}

// The states come from the rules of the renewal: what it charges, and what
// may go back to being charged.
function test_subscription_charging_statuses_follow_the_renewal()
{
	pg_assert_same(array('active', 'past_due', 'paused'), pg_subscription_renewal_charging_statuses());

	foreach (pg_subscription_statuses() as $status) {
		$row = array('status' => $status, 'next_charge_at' => 1);
		$can = pg_subscription_renewal_is_due($row, time()) || pg_subscription_transition_allowed($status, 'active');
		pg_assert_same($can, in_array($status, pg_subscription_renewal_charging_statuses(), true), $status);
	}
}

// Every kind that still charges stands before newer ones that are over, and
// none is cut.
function test_subscription_list_keeps_every_charging_one()
{
	$run = subscriptions_customer_rows_test_run(array(
		array('active', 60), array('paused', 1), array('past_due', 1), array('held', 1), array('ended', 40), array('cancelled', 20),
	));

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	pg_assert_same(array_merge(range(63, 1), range(123, 74)), array_column($run['rows'], 'id'));
	pg_assert_same(array('active', 'past_due', 'paused', 'active'), array_slice(array_column($run['rows'], 'status'), 0, 4));
	pg_assert_same(array(50, 60), array($run['listed'], $run['total']), 'the 50 counts the ones that are over');
	pg_assert_contains('50 of 60', $run['note']);
	pg_assert_contains('Every subscription that can still charge you is listed', $run['note']);
}

function test_subscription_list_says_nothing_while_all_are_listed()
{
	foreach (array(array(), array(array('active', 70)), array(array('active', 70), array('ended', 50)), array(array('ended', 1))) as $parts) {
		$run = subscriptions_customer_rows_test_run($parts);

		if ($run === null) {
			pg_assert_true(true, 'PHP cannot be started again here');
			return;
		}

		pg_assert_same(array_sum(array_column($parts, 1)), count($run['rows']));
		pg_assert_same('', $run['note']);
		pg_assert_same($run['listed'], $run['total']);
	}
}

// What a row says when the rows are read together: its own last event but the
// shop's check of the VAT id, its last renewal, its price notice and its address.
function test_subscription_list_row_says_its_own()
{
	$run = subscriptions_customer_rows_test_run(array(array('active', 3), array('ended', 1)));

	if ($run === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	$rows = array_column($run['rows'], null, 'id');

	foreach (array(1, 2, 3) as $id) {
		pg_assert_same('Coffee box', $rows[$id]['product']);
		pg_assert_same('price_notice 400', $rows[$id]['last']);
		pg_assert_same('renewed paid ' . $id, $rows[$id]['renewal']);
		pg_assert_same(1200, $rows[$id]['price']);
	}

	pg_assert_same('Delivery address: Chosen Street 1', $rows[1]['address'], 'the chosen entry');
	pg_assert_same('Delivery address: First Street 2, Alsancak', $rows[2]['address'], 'an entry of another customer is not used');
	pg_assert_true($rows[2]['note'] !== '', 'and that is said');
	pg_assert_same('Delivery address: First Street 3, Alsancak', $rows[3]['address'], 'the first order');
	pg_assert_same('', $rows[3]['note']);
	pg_assert_same('', $rows[4]['address'], 'an ended one is sent nowhere');
}

function test_subscription_list_queries_do_not_grow()
{
	$small = subscriptions_customer_rows_test_run(array(array('active', 3), array('ended', 50)));

	if ($small === null) {
		pg_assert_true(true, 'PHP cannot be started again here');
		return;
	}

	$large = subscriptions_customer_rows_test_run(array(array('active', 1000), array('ended', 60)));

	pg_assert_same(1050, count($large['rows']));
	pg_assert_same($small['asked'], $large['asked']);
	pg_assert_same(1, $large['asked']['count']);
}
