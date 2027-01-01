<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the lock a cancellation and a Restore of one order run under
 * (includes/fn/ecommerce.php): its name, what a restore answers from the
 * status read under it, that both functions do their work under it and let it
 * go on every way out, and the callers' words when it was busy.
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

/**
 * A function's code without its comments.
 *
 * @param string $name
 * @return string
 */
function pg_test_order_lock_code($name)
{
	return implode('', array_map('pg_test_source_text', pg_test_source_tokens(pg_test_function_source($name))));
}

// One name per order and database, apart from the payment refund lock's.
function test_order_cancel_lock_name()
{
	$name = pg_order_cancel_lock_name(42, 'shop@localhost');

	pg_assert_same($name, pg_order_cancel_lock_name('42', 'shop@localhost'), 'the same order');
	pg_assert_true(strlen($name) <= 64, 'GET_LOCK names stop at 64 characters');
	pg_assert_true(strlen(pg_order_cancel_lock_name(PHP_INT_MAX, 'shop@localhost')) <= 64, 'the longest id too');
	pg_assert_true($name !== pg_order_cancel_lock_name(43, 'shop@localhost'), 'another order');
	pg_assert_true($name !== pg_order_cancel_lock_name(42, 'other@localhost'), 'another database');
	pg_assert_true($name !== pg_payment_refund_lock_name(42, 'shop@localhost'), 'not the refund lock');
}

// The customer's cancel waits for a shipment being marked at the same moment:
// without it the goods were handed over, the money given back and the units put
// back into the stock. Staff may cancel an order that left.
function test_order_cancel_by_the_customer_waits_for_the_ship_mark()
{
	$code = pg_test_order_lock_code('process_order_cancellation');
	$asked = strpos($code, 'if (!$is_admin)');
	$ship = strpos($code, 'pg_order_ship_mark_lock($order_id)');
	$work = strpos($code, 'process_order_cancellation_locked(');
	$finally = strpos($code, 'finally');

	pg_assert_true(($asked !== false) && ($ship !== false), 'the customer alone takes the lock');
	pg_assert_true((strpos($code, 'pg_order_cancel_lock($order_id)') < $asked) && ($asked < $ship) && ($ship < $work), 'the cancel lock is the outermost one');
	pg_assert_contains('pg_order_ship_mark_unlock($order_id);', substr($code, (int) $finally), 'let go on every way out');
}

// What a restore does, by the status read again under the lock.
function test_order_restore_decision()
{
	pg_assert_same('restore', pg_order_restore_decision(true, 'cancelled'), 'cancelled under the lock');

	foreach (array('complete', 'exported', 'incomplete', '', null, false) as $status) {
		pg_assert_same('refuse', pg_order_restore_decision(true, $status), 'status ' . var_export($status, true));
	}

	pg_assert_same('busy', pg_order_restore_decision(false, 'cancelled'), 'without the lock no status is trusted');
	pg_assert_same('busy', pg_order_restore_decision(false, 'complete'), 'without the lock, whatever was read');
}

// Each function takes the lock before it reads the order, does its work
// under it and lets it go on every way out; without it nothing is done.
function test_order_cancel_and_restore_run_under_the_lock()
{
	foreach (array('process_order_cancellation', 'pg_order_restore_cancelled') as $name) {
		$code = pg_test_order_lock_code($name);
		$lock = strpos($code, 'pg_order_cancel_lock($order_id)');
		$busy = strpos($code, "'busy'");
		$work = strpos($code, $name . '_locked(');
		$finally = strpos($code, 'finally');

		pg_assert_true(($lock !== false) && ($busy !== false) && ($work !== false) && ($finally !== false), $name . ' has its parts');
		pg_assert_true(($lock < $busy) && ($busy < $work) && ($work < $finally), $name . ': lock, refusal, work, release');
		pg_assert_contains('pg_order_cancel_unlock($order_id);', substr($code, (int) $finally), $name . ' lets the lock go on every way out');

		$read = strpos($code, 'SELECT status');
		pg_assert_true(($read === false) || ($lock < $read), $name . ': the status is read under the lock');
	}

	pg_assert_contains('pg_order_restore_decision(', pg_test_order_lock_code('pg_order_restore_cancelled'), 'the restore decides by the pure rule');
}

// The payment refund lock is taken only inside this lock, and the work has
// no other way in.
function test_order_cancel_lock_order()
{
	pg_assert_contains('pg_payment_refund_lock_name(', pg_test_order_lock_code('process_order_cancellation_locked'), 'the refund lock inside');
	pg_assert_true(strpos(pg_test_order_lock_code('process_order_cancellation'), 'pg_payment_refund_lock_name(') === false, 'not beside this lock');

	foreach (array('process_order_cancellation_locked(', 'pg_order_restore_cancelled_locked(') as $call) {
		$count = 0;
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS)) as $file) {
			if ($file->getExtension() === 'php') {
				$count += substr_count((string) file_get_contents($file->getPathname()), $call);
			}
		}
		pg_assert_same(2, $count, $call . ' its definition and one call');
	}
}

// Every caller tells that the order was busy.
function test_order_cancel_busy_is_told_by_every_caller()
{
	$root = PG_FUNCTIONS_DIR . '/';

	$api = pg_test_read_source($root . 'includes/api/resources/orders.php');
	pg_assert_contains("\$outcome['status'] === 'busy'", $api, 'API: a busy cancel');
	pg_assert_contains("\$restore_refusal === 'busy'", $api, 'API: a busy restore');
	pg_assert_same(2, substr_count($api, "api_fail(409, 'order_busy', pg_order_cancel_busy_message(), 'status')"), 'API: one answer for both');

	$list = pg_test_read_source($root . 'edit_orders.php');
	pg_assert_true(preg_match("/case 'shipped':\s+case 'busy':\s+\\\$bulk_left\[\\\$res\['status'\]\]\[\] = /", $list) === 1, 'Orders list: named as busy');

	pg_assert_contains("'busy' => pg_order_cancel_busy_message()", pg_test_read_source($root . 'includes/workspace/changes.php'), 'the Workspace');
	pg_assert_contains("\$response['status'] ?? '') === 'busy'", pg_test_read_source($root . 'job.php'), 'the unpaid transfer job logs it');
	pg_assert_contains("mp_order_note(\$map, (string)\$outcome['message']);", pg_test_read_source($root . 'includes/api/outbound/orders.php'), 'a marketplace cancel notes it');
}
