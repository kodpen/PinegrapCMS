<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the one-use key code of an order that is cancelled or restored
 * (includes/fn/order_key_code.php): when the code is free again, when it
 * stays off, what a restore does with a code used meanwhile, and where the
 * order's code is written and read.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_export.php');

function _order_cancel_key_code_run()
{
	static $result = null;

	if ($result === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_cancel_key_code_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$result = (count($parts) === 2) ? json_decode($parts[1], true) : null;

		if (!is_array($result) || (trim($parts[0]) !== '')) {
			throw new Exception('The helper failed: ' . $output);
		}
	}

	return $result;
}

function test_order_cancel_key_code_freed_and_used_again()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	pg_assert_same(array('named' => 'Win-1', 'spent' => 0, 'freed' => 'Win-1', 'after the cancel' => 1, 'by' => 7,
		'told' => '', 'restored' => 0, 'again' => 'Win-1', 'after the second cancel' => 1), _order_cancel_key_code_run()['one order']);
}

function test_order_cancel_key_code_two_orders()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = _order_cancel_key_code_run();

	pg_assert_same(array('used by the next' => 0, 'told' => 'The one-use key code Win-1 was used by order #102 meanwhile, so it stays with that order.', 'restored' => 0,
		'the first still has it' => 0, 'neither' => 1), $run['used meanwhile']);
	pg_assert_same(array('one left' => 0, 'none left' => 1), $run['at once: first, second']);
	pg_assert_same(array('one left' => 0, 'none left' => 1), $run['at once: second, first']);
}

function test_order_cancel_key_code_stays_as_it_is()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = _order_cancel_key_code_run();

	pg_assert_same(0, $run['saved by staff after the order']);
	pg_assert_same(array('time' => 10, 'freed' => '', 'on' => 0), $run['off before the order'], 'the completion writes nothing on a code already off');
	pg_assert_same(array('told' => '', 'freed' => '', 'on' => 0), $run['off between the cancel and the restore']);
	pg_assert_same(0, $run['last day passed']);
	pg_assert_same(1, $run['last day today'], 'its last day still counts');
	pg_assert_same(array('named' => 'Win-1', 'on' => 1, 'freed' => '', 'told' => '', 'still on' => 1), $run['for many uses']);
	pg_assert_same(array('', ''), $run['deleted']);
	pg_assert_same(array('not spent' => 1, 'not freed' => 0, 'not held' => 1), $run['gave nothing']);
	pg_assert_same(array('freed' => '', 'on' => 0), $run['an older order']);
	pg_assert_same(array('freed' => '', 'told' => '', 'on' => 0), $run['before the upgrade']);
}

// Every cancel and restore goes through the two functions under the lock.
function test_order_cancel_key_code_called_under_the_lock()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');

	foreach (array('process_order_cancellation_locked' => "pg_order_key_code_move(\$order_id, 'free', \$user_id)", 'pg_order_restore_cancelled_locked' => "pg_order_key_code_move(\$order_id, 'take', ") as $function => $call) {
		$start = strpos($source, "\nfunction " . $function . '(');
		$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

		pg_assert_contains($call, $body, $function);
		pg_assert_true(strpos($body, 'mysqli_affected_rows') < strpos($body, $call), $function . ': only the request that moved the order');
	}
}

function test_order_cancel_key_code_written_with_the_order()
{
	$query = pg_order_complete_query(5, array('total' => 10, 'key_code' => 'Win-1'));

	pg_assert_contains('key_code = ?', $query['sql']);
	pg_assert_same(array('10', 'Win-1', 5), $query['params']);
}

function test_order_cancel_key_code_not_copied_and_erased()
{
	pg_assert_same(false, strpos((string) pg_test_read_source(PG_FUNCTIONS_DIR . '/order_history_reorder.php'), 'key_code'), 'Order Again');
	pg_assert_contains("'key_code'                 => '',", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/privacy.php'), 'an erased person');
}

function test_order_cancel_key_code_in_the_export()
{
	$look = array('billing' => array(), 'currency' => false);
	$with = pg_order_export_order_headings($look + array('key_code' => true));

	pg_assert_same('key_code', end($with), 'the last column');
	pg_assert_same(array_slice($with, 0, -1), pg_order_export_order_headings($look), 'the others keep their place');
}
