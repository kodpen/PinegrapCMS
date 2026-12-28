<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the price of a set priced as the sum of its products once the
 * shop has moved to another base currency: worked out from prices of the new
 * base, it is never converted again, whichever request works it out; in a
 * currency without decimals it is whole.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _base_move_bundle_price_run($story)
{
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/base_move_bundle_price_run.php') . ' ' . escapeshellarg($story) . ' 2>&1');
	$parts = explode('@@RESULT@@', $output);
	$result = (count($parts) === 2) ? json_decode($parts[1], true) : null;

	if (!is_array($result) || (trim($parts[0]) !== '')) {
		throw new Exception('The helper failed: ' . $output);
	}

	return $result;
}

// Two pens at 6,046 and a chair at 45,397 yen less 10%: 51,740 yen. Taken for
// dollars, it became 7,830,864 yen.
function test_base_move_leaves_a_sets_sum_converted_once()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = _base_move_bundle_price_run('move');

	pg_assert_same(array(604600, 4539700, 5174000), $run['prices']);
	pg_assert_same(array('5174000 JPY'), $run['history']);
}

// $50.00 is 7,568 yen (7,567.50), so the set comes to 54,480 (54,479.70).
function test_base_move_import_of_the_old_base_leaves_a_sets_sum()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = _base_move_bundle_price_run('import');

	pg_assert_same(array(756800, 4539700, 5448000), $run['prices']);
	pg_assert_same(array('5448000 JPY'), $run['history']);
}

function test_base_without_decimals_keeps_a_sets_sum_whole()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = _base_move_bundle_price_run('fraction');

	pg_assert_same(array(604600, 4539700, 5174000), $run['prices']);
	pg_assert_same(array('5174000 JPY'), $run['history']);
}
