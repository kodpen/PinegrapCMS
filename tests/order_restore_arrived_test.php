<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a restored order that waited for goods when it was cancelled
 * (pg_order_stock_take_again()): what came in meanwhile goes to it, as it
 * goes to every order that waits, and the next cancel gives all of it back.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_order_restore_arrived_goods_go_to_the_order()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	// Lamps asked, taken by the sale, left in the stock and come in while
	// the order was cancelled; the stock after the restore and the cancel
	// that follows it.
	$stories = array(
		'none taken, five came in'        => array(array(2, 0, 0, 5), 3, 5),
		'one of three taken, five came in' => array(array(3, 1, 0, 5), 3, 6),
		'none taken, one of two came in'  => array(array(2, 0, 0, 1), 0, 1),
		'none taken, none came in'        => array(array(2, 0, 0, 0), 0, 0),
		'all taken, five came in'         => array(array(2, 2, 4, 5), 9, 11),
	);
	$cases = array_map(function ($story) {
		list($asked, $taken, $stock, $came) = $story[0];

		return array('stock' => array($stock, 0), 'lines' => array(array(1, $asked, 0, $taken)), 'came' => $came);
	}, $stories);
	$file = tempnam(sys_get_temp_dir(), 'pgra');
	file_put_contents($file, json_encode($cases));
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_cancel_stock_run.php') . ' < ' . escapeshellarg($file) . ' 2>&1');
	unlink($file);
	$parts = explode('@@RESULT@@', $output);
	$seen = (count($parts) === 2) ? json_decode($parts[1], true) : null;

	if (!is_array($seen) || (trim($parts[0]) !== '')) {
		throw new Exception('The helper failed: ' . $output);
	}

	foreach ($stories as $name => $story) {
		pg_assert_same($story[1], $seen[$name]['after restore'][0], $name . ': the stock after the restore');
		pg_assert_same($story[2], $seen[$name]['cancelled again'][0], $name . ': the stock after the next cancel');
	}
}

// The order stands again before its restore takes the stock: a delivery saved
// at that moment gives to it as to any order that waits. The restore then
// takes only what is still missing, or the units would leave the stock twice.
function test_order_restore_arrived_goods_given_meanwhile_are_not_taken_twice()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$file = tempnam(sys_get_temp_dir(), 'pgra');
	file_put_contents($file, json_encode(array('all taken' => array('stock' => array(4, 0), 'lines' => array(array(1, 2, 0, 2)), 'came' => 5, 'meanwhile' => true))));
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_cancel_stock_run.php') . ' < ' . escapeshellarg($file) . ' 2>&1');
	unlink($file);
	$parts = explode('@@RESULT@@', $output);
	$seen = (count($parts) === 2) ? json_decode($parts[1], true) : null;

	if (!is_array($seen)) {
		throw new Exception('The helper failed: ' . $output);
	}

	pg_assert_same(9, $seen['all taken']['after restore'][0], 'two of eleven lamps are out, not four');
	pg_assert_same(11, $seen['all taken']['cancelled again'][0], 'the next cancel brings all of them back');
	pg_assert_same(0, $seen['all taken']['restored']['short'], 'nothing is missing');
	pg_assert_same(2, $seen['all taken']['restored']['products'][0]['had'], 'and nothing is told as missing');
}
