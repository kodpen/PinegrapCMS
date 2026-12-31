<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the goods of an order that goes, wholly or in part, while other
 * orders wait for the same product (includes/fn/stock_waiting.php,
 * includes/fn/order_delete_stock.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function goods_kept_waiting_test_run()
{
	static $answer = null;

	if ($answer === null) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/goods_kept_waiting_run.php') . ' 2>&1');
		$parts = explode('@@RESULT@@', $output);
		$answer = (count($parts) === 2) ? json_decode($parts[1], true) : null;

		if (!is_array($answer) || (trim($parts[0]) !== '')) {
			$answer = null;
			throw new Exception('The helper failed: ' . $output);
		}
	}

	return $answer;
}

function goods_kept_waiting_test_compare(array $stories)
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	foreach ($stories as $name => $expected) {
		pg_assert_same(array_combine(array('on sale', 'told', 'held'), $expected), goods_kept_waiting_test_run()[$name], $name);
	}
}

// Units on sale, what the shop was told is on sale, and what the lines left hold.
function test_goods_kept_waiting_a_deleted_order_leaves_them_to_those_that_wait()
{
	goods_kept_waiting_test_compare(array(
		'deleted, two wait'           => array(0, array(0), array(2, 1)),
		'deleted, one waits for less' => array(2, array(2), array(1)),
		'deleted, it waited itself'   => array(0, array(0), array(1)),
		'a deleted set'               => array(1, array(1), array(1)),
		'deleted, nobody waits'       => array(3, array(3), array(2)),
	));
}
