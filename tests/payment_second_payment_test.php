<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a payment taken beside the one an order keeps
 * (includes/payments/callback.php, includes/payments/paytr.php): the store is
 * told of it whatever became of the order, and an order of the same number in
 * another store on the same service account stays silent.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/payments/paytr.php');
require_once(PG_FUNCTIONS_DIR . '/includes/payments/callback.php');

// A signed PayTR message of a payment started at 1761720000 for order 42.
function payment_second_test_answer($started = 'yes', $changes = array())
{
	$post = array_merge(array('merchant_oid' => 'PG42T1761720000', 'status' => 'success', 'total_amount' => '12350', 'currency' => 'TL'), $changes);
	$post['hash'] = pg_payment_paytr_callback_hash($post, 'KEYkey', 'SALTsalt');
	$answer = pg_payment_answer('notify', pg_payment_paytr_notify_with(http_build_query($post), array('merchant_id' => '1', 'merchant_key' => 'KEYkey', 'merchant_salt' => 'SALTsalt')));

	if ($started !== null) {
		$answer['raw']['attempt_started'] = $started;
	}

	return $answer;
}

function payment_second_test_outcome($order, $started = 'yes', $currency = 'TRY')
{
	return pg_payment_notify_outcome('paytr', payment_second_test_answer($started), is_array($order)
		? $order + array('id' => '42', 'status' => 'complete', 'transaction_id' => 'PG42T1761730000', 'payment_method' => 'PayTR', 'total' => '12350', 'paid_at' => '1761730100', 'reference_code' => 'AB12CD34EF')
		: $order, $currency);
}

function test_payment_second_paytr_payment_is_told_whatever_became_of_the_order()
{
	$cases = array(
		'completed'              => array(array(), 'PG42T1761730000'),
		'exported'               => array(array('status' => 'exported'), 'PG42T1761730000'),
		'paid another way'       => array(array('transaction_id' => 'pi_3Abc', 'payment_method' => 'Credit/Debit Card'), 'pi_3Abc'),
		'cancelled'              => array(array('status' => 'cancelled'), 'PG42T1761730000'),
		'another total'          => array(array('status' => 'incomplete', 'total' => '9900', 'paid_at' => 0), 'PG42T1761730000'),
		'placed without payment' => array(array('transaction_id' => '', 'payment_method' => 'Offline Payment', 'paid_at' => 0), ''),
		'cancelled, paid before' => array(array('status' => 'cancelled', 'transaction_id' => ''), ''),
	);

	foreach ($cases as $label => $case) {
		$outcome = payment_second_test_outcome($case[0]);

		pg_assert_same('alerted', $outcome['status'], $label);
		pg_assert_same(200, $outcome['http'], $label);
		pg_assert_same('OK', pg_payment_callback_reply(payment_second_test_answer(), $outcome), $label);
		pg_assert_same(array($outcome['alert']), $outcome['log'], $label);
		pg_assert_true($outcome['second'], $label);
		pg_assert_false($outcome['complete'], $label);
		pg_assert_false($outcome['mark_paid'], $label);

		foreach (array('#42', '123.50 TRY', 'PG42T1761720000', $case[1]) as $part) {
			if ($part !== '') {
				pg_assert_contains($part, $outcome['alert'], $label);
			}
		}
	}

	pg_assert_same('alerted', payment_second_test_outcome(array('status' => 'incomplete', 'paid_at' => 0), 'yes', 'EUR')['status'], 'another currency');
}

// The order's own payment, and an earlier attempt for the total, are as they were.
function test_payment_second_leaves_the_own_payment_alone()
{
	pg_assert_same('nothing', payment_second_test_outcome(array('transaction_id' => 'PG42T1761720000'))['status']);
	pg_assert_same('complete', payment_second_test_outcome(array('status' => 'incomplete', 'paid_at' => 0))['status']);
	pg_assert_same('complete', payment_second_test_outcome(array('status' => 'incomplete', 'paid_at' => 0), 'no')['status']);
}

function test_payment_second_of_another_store_stays_silent()
{
	foreach (array(array(), array('status' => 'cancelled'), array('status' => 'cancelled', 'transaction_id' => '', 'paid_at' => 0), array('transaction_id' => ''),
		array('status' => 'incomplete', 'total' => '9900'), array('status' => 'incomplete', 'total' => '9900', 'transaction_id' => '')) as $order) {
		$outcome = payment_second_test_outcome($order, 'no');

		pg_assert_same('unknown_order', $outcome['status'], json_encode($order));
		pg_assert_same(array(), $outcome['log'], json_encode($order));
		pg_assert_same('', $outcome['alert'], json_encode($order));
	}

	pg_assert_same('unknown_order', payment_second_test_outcome(array('id' => '43'))['status'], 'another order');
	pg_assert_same('unknown_order', payment_second_test_outcome(null, 'no')['status']);
	pg_assert_same('unknown_order', payment_second_test_outcome(null, 'unknown')['status'], 'no order and no trace of one');
}

// The log was cleared after the payment started: it is told rather than kept quiet.
function test_payment_second_is_told_when_nobody_can_say()
{
	pg_assert_same('alerted', payment_second_test_outcome(array(), 'unknown')['status']);
}

function test_payment_second_of_a_deleted_order_is_told()
{
	$outcome = payment_second_test_outcome(null, 'yes');

	pg_assert_same('alerted', $outcome['status']);
	pg_assert_contains('#42', $outcome['alert']);
	pg_assert_contains('PG42T1761720000', $outcome['alert']);
}

// This store's attempts are told from another's by the Site Log line of their start.
function test_payment_second_reads_the_start_from_the_site_log()
{
	$asked = array();
	$logged = function ($found) use (&$asked) {
		return function ($number, $from, $to) use ($found, &$asked) {
			$asked = array($number, $from, $to);

			return $found;
		};
	};
	$reaches = function ($answer) {
		return function () use ($answer) {
			return $answer;
		};
	};
	$answer = payment_second_test_answer(null);

	pg_assert_same('yes', pg_payment_notify_attempt_started($answer, $logged(true), $reaches(false)));
	pg_assert_same('PG42T1761720000', $asked[0]);
	pg_assert_true(($asked[1] <= 1761720000) && ($asked[2] >= 1761720030), 'the line is written after PayTR answered');
	pg_assert_same('no', pg_payment_notify_attempt_started($answer, $logged(false), $reaches(true)));
	pg_assert_same('unknown', pg_payment_notify_attempt_started($answer, $logged(false), $reaches(false)));
	pg_assert_same('', pg_payment_notify_attempt_started(array('transaction_id' => 'pi_3Abc', 'raw' => array()), $logged(true), $reaches(true)), 'another driver');

	// The line that is looked for is the one the driver writes.
	$started = pg_payment_paytr_authorize_with(array('id' => '42', 'billing_email_address' => 'a@example.com'), 12350, array('ip' => '192.0.2.1'), array(
		'merchant_id' => '1', 'merchant_key' => 'KEYkey', 'merchant_salt' => 'SALTsalt', 'test_mode' => '0', 'currency' => 'TRY', 'lang' => 'en', 'ok_url' => 'https://example.com/a', 'fail_url' => 'https://example.com/b', 'time' => 1761720000,
	), function () {
		return array('status' => 200, 'body' => array('status' => 'success', 'token' => 'abc'), 'error' => '', 'errno' => 0);
	});
	pg_assert_contains('PG42T1761720000', $started['log'][0]);
}

// Stripe names the order's code itself: an order placed without a payment id is told too.
function test_payment_second_stripe_of_an_order_placed_without_a_payment()
{
	$answer = pg_payment_answer('notify', array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_3Abc', 'order_reference' => '42', 'amount' => 12350, 'log' => array('Stripe reports pi_3Abc'), 'raw' => array('currency' => 'TRY', 'reference_code' => 'AB12CD34EF')));
	$order = array('id' => '42', 'status' => 'complete', 'transaction_id' => '', 'payment_method' => 'Offline Payment', 'total' => '0', 'paid_at' => 0, 'reference_code' => 'AB12CD34EF');

	pg_assert_same('alerted', pg_payment_notify_outcome('stripe', $answer, $order, 'TRY')['status']);
	pg_assert_same('nothing', pg_payment_notify_outcome('stripe', $answer, array('reference_code' => 'ZZ') + $order, 'TRY')['status'], 'another store');
}

// Two frames paid at once: the message that finds the order completed by the
// other one's reads the order again.
function test_payment_second_message_that_loses_the_race()
{
	$source = pg_test_function_source('pg_payment_callback_receive');
	$lost = strpos($source, "\$completion['status'] === 'nothing'");

	pg_assert_true(($lost !== false) && ($lost < strpos($source, "\$outcome_now['second'] ? \$outcome_now : \$outcome")));
}
