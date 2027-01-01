<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the units a cancel put back and a restore could not take again:
 * they stay recorded on the line, so a return of the order puts them into
 * the stock no second time, and the next cancel and restore give and take
 * each unit once.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_kept_later.php');

function _order_restore_missed_units_play(array $cases)
{
	$file = tempnam(sys_get_temp_dir(), 'pgrm');
	file_put_contents($file, json_encode($cases));
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_cancel_stock_run.php') . ' < ' . escapeshellarg($file) . ' 2>&1');
	unlink($file);
	$parts = explode('@@RESULT@@', $output);
	$seen = (count($parts) === 2) ? json_decode($parts[1], true) : null;

	if (!is_array($seen) || (trim($parts[0]) !== '')) {
		throw new Exception('The helper failed: ' . $output);
	}

	return $seen;
}

// Lamps, both sent and both put back by the cancel; some are sold to somebody
// else before the restore. A row is what the line holds and what is still
// recorded as put back.
function test_order_restore_missed_units_stay_recorded()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$two = array('stock' => array(0, 0), 'type' => 'local', 'sent' => true, 'came' => 0, 'asks' => true, 'lines' => array(array(1, 2, null, 2)));
	$sets = array('lines' => array(array(4, 2, null, null, array(array(1, 1, 2), array(2, 1, 2))))) + $two;
	$seen = _order_restore_missed_units_play(array(
		'none taken again'  => array('sold' => 2, 'later' => 0) + $two,
		'one taken again'   => array('sold' => 1, 'later' => 1) + $two,
		'all taken again'   => array('sold' => 0, 'later' => 0) + $two,
		'a set, no lamp'    => array('sold' => 2, 'later' => 2) + $sets,
		'a set, one lamp'   => array('sold' => 1, 'later' => 0) + $sets,
		'sent, two came in' => array('sold' => 2, 'later' => 2) + $two,
	));

	// The row after the restore; what a return of both, of one, and of
	// another one after it are told.
	$stories = array(
		'none taken again' => array(array(array(0, 2)), array('cancelled', array(), 1), 'cancelled', 'cancelled'),
		'one taken again'  => array(array(array(1, 1)), array('cancelled', array('1' => 1), 1), 'ask', 'cancelled'),
		'all taken again'  => array(array(array(2, 0)), array('ask', null, 0), 'ask', 'ask'),
		'a set, no lamp'   => array(array(array(0, 2), array(2, 0)), array('cancelled', array('2' => 2), 0), 'cancelled', 'cancelled'),
		'a set, one lamp'  => array(array(array(1, 1), array(2, 0)), array('cancelled', array('1' => 1, '2' => 2), 0), 'ask', 'cancelled'),
	);

	foreach ($stories as $name => $story) {
		$asks = $seen[$name]['asks'];
		pg_assert_same($story[0], $seen[$name]['rows']['restored'], $name . ': taken and still put back');
		pg_assert_same($story[1], $asks['all'], $name . ': a return of both');
		pg_assert_same(array($story[2], $story[3]), array($asks['one'][0], $asks['another'][0]), $name . ': one unit, then the other');
	}

	pg_assert_same(array(0, 1), array($seen['one taken again']['asks']['one'][2], $seen['one taken again']['asks']['another'][2]), 'the report of returned goods counts by the same rule');
	pg_assert_same(array(2, 1, 1), array($seen['none taken again']['restored']['short'], $seen['one taken again']['restored']['short'], $seen['one taken again']['restored']['products'][0]['had']), 'the restore says what is missing');

	// The next cancel gives only what the restore took, and a second restore
	// asks for all that was put back.
	pg_assert_same(array(0, 0), $seen['none taken again']['cancelled again'], 'nothing was taken, nothing goes back');
	pg_assert_same(array(1, 0), $seen['one taken again']['cancelled again'], 'the one it had');
	pg_assert_same(array(array(0, 2)), $seen['one taken again']['rows']['cancelled again'], 'two put back in all, not three');

	foreach (array('one taken again' => array(0, 0), 'sent, two came in' => array(0, 0), 'a set, no lamp' => array(0, 0)) as $name => $stock) {
		pg_assert_same($stock, $seen[$name]['after second restore'], $name . ': the second restore takes both');
		pg_assert_same(array(2, 0), $seen[$name]['rows']['restored again'][0], $name . ': nothing is left in the record');
		pg_assert_same(2, $seen[$name]['cancelled a third time'][0], $name . ': and the third cancel gives two');
	}
}

// Goods given to the restored order as to any order that waits make up for
// the units its restore missed.
function test_order_restore_missed_units_come_with_later_goods()
{
	pg_assert_same('stock_returned = NULLIF(GREATEST(0, CAST(COALESCE(stock_returned, 0) AS SIGNED) - 2), 0)', pg_stock_returned_taken_sql(2));

	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	// All three lamps were put back, one unit was refunded before; two come
	// in while the restore runs.
	$seen = _order_restore_missed_units_play(array(
		'given meanwhile' => array('stock' => array(0, 0), 'lines' => array(array(1, 2, 0, 2)), 'came' => 0, 'meanwhile' => true),
		'one refunded'    => array('stock' => array(0, 0), 'lines' => array(array(1, 3, 0, 3)), 'refunds' => array(array(0, 1)), 'came' => 0, 'sold' => 2),
	));
	pg_assert_same(array(array(2, 0)), $seen['given meanwhile']['rows']['restored'], 'taken once, nothing left in the record');
	pg_assert_same(array(array(1, 2)), $seen['one refunded']['rows']['restored'], 'the refunded unit and the missed one');
	pg_assert_same(1, $seen['one refunded']['restored']['short'], 'only the missed one is short');
}

// What the return's screen and the API say, with the way out by hand.
function test_order_restore_missed_units_the_sentence()
{
	$line = function ($returned, $taken) {
		return pg_return_stock_lines_of(array(array('order_item_id' => 5, 'quantity' => 2, 'name' => 'Lamp')),
			array(5 => array('product_id' => 7, 'stock_returned' => $returned, 'stock_taken' => $taken)), array(),
			array(7 => array('id' => 7, 'name' => 'L', 'short_description' => 'Lamp', 'inventory' => '1', 'bundle' => '0', 'recycled' => '0')), array(), 0, false)[5];
	};

	pg_assert_same(lang('These goods went back into stock when the order was cancelled. If other goods came back, correct the stock by hand on the product\'s own screen.'), pg_return_stock_state_text($line(2, 0)));
	pg_assert_contains('1 × Lamp', pg_return_stock_state_text($line(1, 1)), 'how many may still go in');
	pg_assert_false(pg_return_stock_check(array(5 => $line(1, 1)), array(5 => array('fit_quantity' => 1)), array())['ok'], 'a return of two is refused whole');
	$card = pg_return_stock_card_html(array(5 => $line(2, 0)), array(), function ($name, $default) { return $default; }, '', false);
	pg_assert_true((strpos($card, '<form') === false) && (strpos($card, 'Nobody has said') === false), 'the card says where they are, not that nobody did');
	pg_assert_same('ask', $line(null, 0)['state'], 'sold past the stock, never cancelled');
}

// A pre-order restored with a part of its units waits for the others.
function test_order_restore_missed_units_keep_a_pre_order_waiting()
{
	pg_assert_same(false, strpos(pg_preorder_line_waits_sql('2026-12-31', true), 'stock_returned'));
}
