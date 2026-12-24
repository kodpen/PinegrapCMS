<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a file bought as a pre-order (includes/fn/order_completion.php,
 * includes/fn/preorder.php): once the pre-order has ended, by its day or by
 * stock that came early, the folder opens with the order.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _preorder_file_access_run()
{
	static $result = null;

	if ($result === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/preorder_file_access_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$result = (count($parts) === 2) ? json_decode($parts[1], true) : null;

		if (!is_array($result) || (trim($parts[0]) !== '')) {
			throw new Exception('The helper failed: ' . $output);
		}
	}

	return $result;
}

function test_preorder_file_access_ended_preorder_opens_with_the_order()
{
	$run = _preorder_file_access_run();

	pg_assert_same(array(3 => $run['from_today']), $run['orders']['out now'], 'no pre-order');
	pg_assert_same(array(4 => $run['from_today']), $run['orders']['stock is in'], 'stock came early');
	pg_assert_same(array(4 => $run['from_today']), $run['orders']['day has come'], 'the day itself');
}
