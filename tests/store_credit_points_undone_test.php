<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the reward points of a return whose refund had no answer when its
 * order was cancelled (includes/fn/store_credit_points_undone.php and
 * pg_credit_points_lines_refunded()): the cancellation leaves those units
 * out, and what becomes of the refund takes them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_points_of_a_return_without_an_answer_go_back_with_a_cancelled_order()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$text = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/return_points_cancelled_run.php') . ' 2>&1');
	$run = json_decode((string) substr((string) strstr($text, '@@RESULT@@'), 10), true);
	pg_assert_true(is_array($run) && (strpos($text, '@@RESULT@@') === 0), 'the helper ran: ' . substr($text, 0, 600));

	$record = 'Reward points taken by the cancellation: %d user:7';

	pg_assert_same(40, $run['cancelled'], 'the cancellation leaves the unit under way');
	pg_assert_same(array(0, array(sprintf($record, 80)), 80), $run['paid'], 'paid: its points go as well, and a restore gives the others alone');
	pg_assert_same(array(0, array(sprintf($record, 120)), 120, 0), $run['not_paid'], 'not paid: they go with the cancellation, back with the restore, and again with the next');
	pg_assert_same(array(120, array()), $run['whole']);
	pg_assert_same(array(0, array(sprintf($record, 120)), 120), $run['whole_not_paid'], 'with no record to add to, one is written');
	pg_assert_same(array(120, array()), $run['stands'], 'an order that stands keeps them');
	pg_assert_same(0, $run['screen'], 'a refund by lines of a cancelled order takes nothing more');
	pg_assert_same(array(0, array(sprintf($record, 90)), 90), $run['short'], 'only what the customer gave is recorded');
	pg_assert_same(array('paid' => array(120, array()), 'not_paid' => array(120, array())), $run['merged'], 'a sale that came with a merge gave none');
}

function test_points_of_a_return_undone_are_asked_for_at_both_doors()
{
	foreach (array('returns' => 'pg_return_refund', 'order_refund_attempts' => 'pg_refund_attempt_not_paid') as $module => $function) {
		$source = (string) strstr((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $module . '.php'), 'function ' . $function . '(');
		pg_assert_contains('pg_credit_points_return_undone(', (string) substr($source, 0, (int) strpos($source, "\n}")), $function);
	}
}
