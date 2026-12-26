<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the locks a return's refund runs under: the order's return lock,
 * then its payment refund lock, which the order screen's refund and a store
 * credit refund take too, so the money left (orders.total - refunded_amount)
 * a return's refund checks cannot change before it is written. Nobody takes
 * the two the other way round. The refund paths are checked by their source.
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

function return_refund_lock_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
}

// The body of one function, from its declaration to the next one's.
function return_refund_lock_function($source, $name)
{
	$start = strpos($source, 'function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\nfunction ", $start + 1);

	return ($end === false) ? substr($source, $start) : substr($source, $start, $end - $start);
}

// Return lock first, payment refund lock second, both of the same order and database.
function test_return_refund_lock_names_order()
{
	$names = pg_return_refund_lock_names(42, 'shop@localhost');

	pg_assert_same(array(pg_return_lock_name(42, 'shop@localhost'), pg_payment_refund_lock_name(42, 'shop@localhost')), $names);
	pg_assert_same('pg_return_' . md5('shop@localhost') . '_42', $names[0], 'the return lock first');
	pg_assert_same('pg_refund_' . md5('shop@localhost') . '_42', $names[1], 'the payment refund lock second');
	pg_assert_true(strlen($names[0]) <= 64, 'GET_LOCK names stop at 64 characters');
}

// The cap decision made on the money left read under both locks: a refund the
// order screen wrote meanwhile leaves less, and the return's refund is refused.
function test_return_refund_cap_uses_money_left_under_the_lock()
{
	// 100.00 paid, nothing refunded yet: the whole amount fits.
	pg_assert_same(array('payment' => 10000, 'gift_card' => 0), pg_return_refund_split('manual', 10000, 10000, 0));

	// The screen refunded 100.00 first: nothing is left, for any method.
	foreach (array('manual', 'credit', 'driver') as $method) {
		pg_assert_same(null, pg_return_refund_split($method, 10000, 0, 0), $method . ' refused');
	}

	// 40.00 refunded first: 60.00 fits, 60.01 does not.
	pg_assert_same(array('payment' => 6000, 'gift_card' => 0), pg_return_refund_split('credit', 6000, 6000, 0));
	pg_assert_same(null, pg_return_refund_split('credit', 6001, 6000, 0));
}

// pg_return_refund() takes both locks, the payment one waiting, before it
// reads the return and the money left, and lets go of both on every exit.
function test_return_refund_takes_both_locks_before_the_read()
{
	$body = return_refund_lock_function(return_refund_lock_source('includes/fn/returns.php'), 'pg_return_refund');

	pg_assert_true($body !== '', 'pg_return_refund() is found');

	$names = strpos($body, 'pg_return_refund_lock_names(');
	$return_lock = strpos($body, "GET_LOCK('\" . e(\$lock) . \"', 5)");
	$payment_lock = strpos($body, 'pg_payment_refund_locks_take(array($payment_lock), pg_payment_refund_lock_wait())');
	$read = strpos($body, 'pg_return_load($return[\'id\'])');
	$plan = strpos($body, 'pg_return_refund_plan($return)');
	$write = strpos($body, 'pg_return_refund_book(');

	pg_assert_true($names !== false, 'the lock names come in their order');
	pg_assert_true(($return_lock !== false) && ($payment_lock > $return_lock), 'return lock, then payment refund lock');
	pg_assert_true(($read > $payment_lock) && ($plan > $read) && ($write > $plan), 'the money left is read under both locks');
	pg_assert_contains('pg_payment_refund_locks_release(array($lock, $payment_lock))', $body, 'both locks let go');
	pg_assert_contains('pg_payment_refund_locks_release(array($lock));', $body, 'the return lock let go when the payment lock is busy');
	pg_assert_same(0, preg_match('/RELEASE_LOCK\(\'" \. e\(\$lock\)/', $body), 'no exit lets go of the return lock alone while holding both');
}

// The store credit refund of a cancelled order reads the order under the
// payment refund lock and takes no return lock.
function test_store_credit_refund_takes_the_payment_lock()
{
	$source = return_refund_lock_source('includes/fn/store_credit_refunds.php');
	$outer = return_refund_lock_function($source, 'pg_credit_refund_cancelled_order');
	$locked = return_refund_lock_function($source, 'pg_credit_refund_cancelled_order_locked');

	$take = strpos($outer, 'pg_payment_refund_locks_take(array($lock), pg_payment_refund_lock_wait())');
	$work = strpos($outer, 'pg_credit_refund_cancelled_order_locked(');
	$release = strpos($outer, 'pg_payment_refund_locks_release(array($lock))');

	pg_assert_contains('pg_payment_refund_lock_name(', $outer, 'the payment refund lock');
	pg_assert_true(($take !== false) && ($work > $take) && ($release > $work), 'taken before the work, let go after it');
	pg_assert_contains('UPDATE orders SET refunded_amount = COALESCE(refunded_amount, 0) +', $locked, 'the write is in the locked part');
	pg_assert_same(false, strpos($source, 'pg_return_lock_name('), 'no return lock');
}

// No path holding the payment refund lock goes on to take a return lock.
function test_no_return_lock_after_the_payment_lock()
{
	$screen = return_refund_lock_source('view_order.php');
	$start = strpos($screen, "submitted the refund modal");
	$end = ($start === false) ? false : strpos($screen, "get_field_value('submit_mark_paid') == 'paid'", $start);

	pg_assert_true(($start !== false) && ($end !== false), 'the order screen refund is found');

	$handler = substr($screen, $start, $end - $start) . return_refund_lock_source('includes/fn/order_refund.php');

	pg_assert_contains('pg_payment_refund_locks_take(array($lock), 0)', $handler, 'the screen keeps its lock without waiting');

	// A settled attempt of a return takes both locks, the return's first.
	pg_assert_contains('pg_return_refund_lock_names($order_id) : array(pg_payment_refund_lock_name($order_id))', return_refund_lock_source('includes/fn/order_refund_attempts.php'));

	foreach (array('pg_return_lock_name(', 'pg_return_refund(') as $call) {
		pg_assert_same(false, strpos($handler, $call), 'order screen refund: ' . $call);
		pg_assert_same(false, strpos(return_refund_lock_source('includes/payments/callback.php'), $call), 'refund message: ' . $call);
	}

	$cancel = return_refund_lock_function(return_refund_lock_source('includes/fn/ecommerce.php'), 'process_order_cancellation_locked');

	pg_assert_contains('pg_payment_refund_locks_take(array($void_lock), 0)', $cancel, 'the void does not wait');
	pg_assert_same(false, strpos($cancel, 'pg_return_lock_name('), 'the cancellation takes no return lock');
}
