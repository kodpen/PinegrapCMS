<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a booking's deposit paid again after a payment nobody knows the
 * result of (pg_booking_pay_charge()): one request at a time pays the order,
 * and the payment is asked about also when the booking's time is gone.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function booking_deposit_unanswered_test_run()
{
	static $run = null;

	if ($run === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/booking_deposit_unanswered_run.php') . ' 2>&1');
		$run = json_decode((string) substr((string) strstr($output, '@@RESULT@@'), 10), true);

		if (!is_array($run) || (strpos($output, '@@RESULT@@') !== 0)) {
			throw new Exception('The helper failed: ' . $output);
		}
	}

	return $run;
}

// The service's own message can complete the order while the visitor presses
// Pay: the order is read under its payment lock.
function test_booking_deposit_unanswered_one_request_at_a_time_pays()
{
	$run = booking_deposit_unanswered_test_run();

	pg_assert_same(array('failed', 'busy'), array($run['busy']['outcome'], $run['busy']['error']));
	pg_assert_same(array('lock 42'), $run['busy']['did'], 'nothing is asked or charged beside the other request');
	pg_assert_same('complete', $run['paid meanwhile']['outcome']);
	pg_assert_same(array('lock 42', 'read'), $run['paid meanwhile']['did']);
	pg_assert_same(array('lock 42', 'read', 'hold', 'ask', 'finish', 'read'), $run['held']['did']);
}
