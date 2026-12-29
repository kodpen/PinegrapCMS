<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the units money went back for, read for many orders at once:
 * pg_orders_units_refunded() (includes/fn/units_to_send.php) and
 * pg_credit_points_orders_counted() (includes/fn/store_credit_points.php),
 * run by tests/helpers/orders_units_refunded_run.php.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The run's answer, null where SQLite or a second PHP cannot be had.
function orders_units_refunded_test_run()
{
	static $answer = false;

	if ($answer === false) {
		$answer = null;

		if (extension_loaded('pdo_sqlite') && function_exists('exec') && (PHP_BINARY !== '')) {
			exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/orders_units_refunded_run.php') . ' 2>&1', $lines);
			$answer = json_decode(implode("\n", $lines), true);
			pg_assert_true(is_array($answer), 'the run answers: ' . implode("\n", $lines));
		}
	}

	return $answer;
}

function test_orders_units_refunded_each_kind_of_refund()
{
	if (!($run = orders_units_refunded_test_run())) {
		return;
	}

	// [order, [line, refunded, returned, recorded], …]
	pg_assert_same(array(
		array(1, array(11, 0, 4, 1), array(12, 0, 1, 0), array(13, 0, 1, 1)),
		array(2, array(21, 2, 2, 2)),
		array(6, array(61, 2, 0, 0)),
		array(10, array(102, 3, 0, 0), array(101, 1, 0, 0)),
	), $run['few'], 'several returns, a 0 return after a refund by lines, an invoiced order; not a cancel, an open return, a note without lines or an old invoiced refund');
	pg_assert_true($run['twice'], 'an order named twice counts once');
	pg_assert_same(array(array(), 0), $run['empty'], 'no order, no query');
	pg_assert_same(array(array(), array()), $run['failed'], 'a failed query counts nothing');
}

function test_orders_units_refunded_two_queries_for_all_orders()
{
	if (!($run = orders_units_refunded_test_run())) {
		return;
	}

	pg_assert_same(2, $run['few_queries'], 'ten orders');
	pg_assert_same(10, $run['many']['all']['queries'], '2,200 orders, two for every 500');
	pg_assert_true($run['many']['all']['longest'] <= 500, 'no list of ids without end');
}

function test_orders_units_refunded_with_the_units_that_never_left()
{
	if (!($run = orders_units_refunded_test_run())) {
		return;
	}

	pg_assert_same(array('refunded' => 0, 'returned' => 4, 'recorded' => 1, 'unsent' => 2, 'apart' => 1), $run['unsent'][1][11], 'the return without money is not apart from a refund by lines');
	pg_assert_same(array(false, false), array(isset($run['unsent'][1][12]['unsent']), isset($run['unsent'][2][21]['unsent'])), 'a line that kept nothing says so');
}

function test_orders_units_refunded_same_as_an_order_at_a_time()
{
	if (!($run = orders_units_refunded_test_run())) {
		return;
	}

	foreach ($run['many'] as $missing => $many) {
		pg_assert_true($many['same'] && ($many['orders'] > 200), 'the same lines, units and order of lines; missing: ' . $missing . ', orders: ' . $many['orders']);
	}
}

function test_orders_units_refunded_one_order_as_before()
{
	if (!($run = orders_units_refunded_test_run())) {
		return;
	}

	pg_assert_same(array(array(21 => array('recorded' => 2, 'screen' => 2)), 2), $run['one'], 'two queries, whole numbers by kind');
	pg_assert_same(array(array(21 => array('screen' => 2)), 2), $run['one_except'], 'without the return being refunded');
	pg_assert_same(array(array(), 2), $run['one_none'], 'an order with neither');
}
