<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the stock of a refund by lines (includes/fn/order_refund_stock.php):
 * the refunded units that have not left the shop go back once, a later cancel
 * gives only the rest, and a restore leaves them in the stock.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/stock_sales.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_restore_stock.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_stock.php');

function _order_refund_stock_source($path)
{
	return str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $path));
}

// Each story (lines as in order_cancel_stock_test.php), and by hand: what each
// refund offers, what it gives, then the stock (lamps, boxes) after the
// refunds, after the cancel and after the restore.
function _order_refund_stock_stories()
{
	$four = array('stock' => array(10, 20), 'lines' => array(array(1, 4, 0, 4), array(2, 2, 0, 2)));
	$sent = array('stock' => array(10, 20), 'number' => true);
	$sets = array('stock' => array(10, 30), 'lines' => array(array(4, 3, 0, 0, array(array(1, 2, 6), array(2, 1, 3)))));

	return array(
		'two of four'                       => array($four + array('refunds' => array(array(0, 2))), array(2), array(2), array(12, 20), array(14, 22), array(12, 20)),
		'the switch off'                    => array($four + array('refunds' => array(array(0, 2)), 'put' => false), array(2), array(0), array(10, 20), array(14, 22), array(12, 20)),
		'one, then two more'                => array($four + array('refunds' => array(array(0, 1), array(0, 2))), array(1, 2), array(1, 2), array(13, 20), array(14, 22), array(13, 20)),
		'a line whole, the other stays'     => array($four + array('refunds' => array(array(1, 2))), array(2), array(2), array(10, 22), array(14, 22), array(10, 22)),
		'three of four sent, two refunded'  => array($sent + array('lines' => array(array(1, 4, 3, 4)), 'refunds' => array(array(0, 2))), array(1), array(1), array(11, 20), array(11, 20), array(11, 20)),
		'all sent'                          => array($sent + array('lines' => array(array(1, 4, 4, 4)), 'refunds' => array(array(0, 2))), array(0), array(0), array(10, 20), array(10, 20), array(10, 20)),
		'two taken of four, two still wait' => array(array('stock' => array(0, 20), 'lines' => array(array(1, 4, 0, 2)), 'refunds' => array(array(0, 2))), array(0), array(0), array(0, 20), array(2, 20), array(0, 20)),
		'two taken of four, one still waits' => array(array('stock' => array(0, 20), 'lines' => array(array(1, 4, 0, 2)), 'refunds' => array(array(0, 3))), array(1), array(1), array(1, 20), array(2, 20), array(1, 20)),
		'one of three sets'                 => array($sets + array('refunds' => array(array(0, 1))), array(3), array(3), array(12, 31), array(16, 33), array(12, 31)),
		'an untracked line'                 => array(array('stock' => array(10, 20), 'lines' => array(array(3, 4, 0, 0)), 'refunds' => array(array(0, 2))), array(0), array(0), array(10, 20), array(10, 20), array(10, 20)),
		'a counter sale'                    => array(array('stock' => array(10, 20), 'type' => 'local', 'lines' => array(array(1, 4, null, 4)), 'refunds' => array(array(0, 2))), array(0), array(0), array(10, 20), array(14, 20), array(10, 20)),
		'a sale with no figure'             => array(array('stock' => array(10, 20), 'lines' => array(array(1, 2, 0, null)), 'refunds' => array(array(0, 1))), array(1), array(1), array(11, 20), array(12, 20), array(11, 20)),
		'cancelled meanwhile'               => array($four + array('status' => 'cancelled', 'refunds' => array(array(0, 2))), array(0), array(0), array(10, 20), array(14, 22), array(12, 20)),
		'a cancel runs at the same moment'  => array($four + array('locked' => true, 'refunds' => array(array(0, 2))), array(2), array(0), array(10, 20), array(14, 22), array(12, 20)),
	);
}

function test_order_refund_stock_stories()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$stories = _order_refund_stock_stories();
	$whole = $stories['two of four'][0] + array('whole' => true, 'put' => false);
	$file = tempnam(sys_get_temp_dir(), 'pgrs');
	file_put_contents($file, json_encode(array_map(function ($story) { return $story[0]; }, $stories) + array('whole' => $whole)));
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_cancel_stock_run.php') . ' < ' . escapeshellarg($file) . ' 2>&1');
	unlink($file);
	$parts = explode('@@RESULT@@', $output);
	$seen = (count($parts) === 2) ? json_decode($parts[1], true) : null;

	if (!is_array($seen) || (trim($parts[0]) !== '')) {
		throw new Exception('The helper failed: ' . $output);
	}

	foreach ($stories as $name => $story) {
		list(, $offers, $given, $refunded, $cancelled, $restored) = $story;
		$left = $seen[$name];

		pg_assert_same($offers, $left['refund offers'], $name . ': what the switch says');
		pg_assert_same($given, $left['refunds'], $name . ': what the refund gives');
		pg_assert_same($refunded, $left['refunded'], $name . ': the stock after the refund');
		pg_assert_same($cancelled, $left['cancelled'], $name . ': nothing goes back twice');
		pg_assert_same(array(array_sum($cancelled) - array_sum($restored), 0), array($left['again'], $left['restored']['short']), $name . ': what the restore asks');
		pg_assert_same($restored, $left['after restore'], $name . ': the refunded units stay');
		pg_assert_same($cancelled, $left['cancelled again'], $name . ': cancelled after the restore');
	}

	pg_assert_same(array('Order #1001: stock put back: 2 units.'), $seen['two of four']['log'], 'the order\'s log says it');
	pg_assert_same(array(), $seen['all sent']['log'], 'nothing back, no line');
	pg_assert_same(array(6), $seen['whole']['refund offers'], 'a refund of all that is left gives what the cancel gives');
}

function test_order_refund_stock_restore_with_settled_units()
{
	$row = array('asked' => 4, 'each' => 1, 'taken' => 1, 'returned' => 3);

	pg_assert_same(3, pg_stock_take_again_units($row, array('refunded' => 0), 0), 'no refund: all of it');
	pg_assert_same(1, pg_stock_take_again_units($row, array('refunded' => 2), 0), 'two refunded: the one still owed');
	pg_assert_same(3, pg_stock_take_again_units($row, array('refunded' => 1), 1), 'the unit a return settled is with nobody');
	pg_assert_same(0, pg_stock_take_again_units($row, array('refunded' => 4), 0));
}

function test_order_refund_stock_cancels_the_order_with_all_of_it()
{
	pg_assert_true(pg_order_refund_all_back(array('status' => 'complete', 'total' => 1000), 1000));
	pg_assert_false(pg_order_refund_all_back(array('status' => 'complete', 'total' => 1000), 999));
	pg_assert_false(pg_order_refund_all_back(array('status' => 'cancelled', 'total' => 1000), 1000));
	pg_assert_false(pg_order_refund_all_back(array('status' => 'complete', 'total' => 0), 0), 'units taken off a free order leave the others');

	$order = array('id' => 5, 'status' => 'complete', 'total' => 1000, 'refunded_amount' => 400);
	pg_assert_true(pg_order_refund_cancels(array('order' => $order, 'cents' => 600, 'by_lines' => null)), 'an amount, with what went back before');
	pg_assert_false(pg_order_refund_cancels(array('order' => $order, 'cents' => 599, 'by_lines' => null)));
	pg_assert_false(pg_order_refund_cancels(array('order' => $order, 'cents' => 600, 'refunded_total' => 900, 'by_lines' => null), true), 'the service gave less than was asked');
}

function test_order_refund_stock_says_why_a_paid_back_order_stands()
{
	$order = array('id' => 5, 'status' => 'complete', 'total' => 7000, 'refunded_amount' => 7000, 'gift_card_owed' => 0);

	pg_assert_same('', pg_order_refund_stands_text($order), 'no card paid anything that is still out');
	pg_assert_same('', pg_order_refund_stands_text(array('refunded_amount' => 6999, 'gift_card_owed' => 5000) + $order));
	pg_assert_same('', pg_order_refund_stands_text(array('status' => 'cancelled', 'gift_card_owed' => 5000) + $order), 'its banner says what is owed');
}

function test_order_refund_stock_units_kept()
{
	$items = array(array('id' => 1, 'price' => 5000, 'quantity' => 2), array('id' => 2, 'price' => 0, 'quantity' => 1));

	pg_assert_same(2, pg_order_refund_units_kept($items, array()), 'a free line is paid for by nobody');
	pg_assert_same(1, pg_order_refund_units_kept($items, array(1 => 1)), 'a line given back in part');
	pg_assert_same(0, pg_order_refund_units_kept($items, array(1 => 3)));
}

// The choice travels from the screen and the API to the write and, for a
// refund of all that is left, to the cancel; an amount is not asked.
function test_order_refund_stock_every_path()
{
	$refund = _order_refund_stock_source('includes/fn/order_refund.php');

	pg_assert_contains("'put_stock_back' => \$plan['put_stock_back'],", $refund, 'the attempt keeps it until it is settled');
	pg_assert_contains("(\$plan['put_stock_back'] !== false) && !\$plan['cancels']", $refund);
	pg_assert_contains("\$done['put_stock_back'] ?? null, null, null, \$cancel_booking);", $refund);
	pg_assert_contains('pg_order_refund_stock_back($plan[\'order\'], $points_lines, $log_user)', $refund, 'only a refund by lines that is noted');
}
