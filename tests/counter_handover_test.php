<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A pre-order sold at the counter waits for its hand-over: its mark, what
 * can be handed over now and what a line's bundle components hold back
 * (includes/fn/counter_handover.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/pack_line_state.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/counter_handover.php');

function _counter_handover_state($item_id, $units, $waits)
{
	return array('item_id' => $item_id, 'units' => $units, 'waits' => $waits, 'preorder' => '', 'trial' => 0, 'product_id' => 1, 'gone' => false);
}

function _counter_handover_units($ordered, $sent, $refunded = 0)
{
	return array('ordered' => $ordered, 'sent' => $sent, 'refunded' => $refunded, 'to_send' => $ordered - $sent - $refunded, 'known' => true);
}

function test_counter_handover_condition()
{
	pg_assert_same('(1 = 0)', pg_counter_line_waits_sql('order_items', 'orders', false), 'before the upgrade nothing waits');
	pg_assert_contains("o.type = 'local'", pg_counter_line_waits_sql('oi', 'o', true));
}

function test_counter_handover_units_that_wait()
{
	pg_assert_same(array(5 => 3), pg_pack_lines_waiting(array(_counter_handover_state(5, 4, 3)), array(5 => _counter_handover_units(4, 0))), 'a line');
	pg_assert_same(array(), pg_pack_lines_waiting(array(_counter_handover_state(5, 4, 0)), array(5 => _counter_handover_units(4, 0))), 'all here');
	pg_assert_same(array(5 => 2), pg_pack_lines_waiting(array(_counter_handover_state(5, 12, 4), _counter_handover_state(5, 4, 1)), array(5 => _counter_handover_units(4, 0))),
		'a set waits with the component that misses the most sets');
	pg_assert_same(array(5 => 1), pg_pack_lines_waiting(array(_counter_handover_state(5, 9, 1)), array(5 => _counter_handover_units(4, 1, 1))), 'one of three in a set holds the whole set');
	pg_assert_same(array(5 => 2), pg_pack_lines_waiting(array(_counter_handover_state(5, 4, 4)), array(5 => _counter_handover_units(4, 2))), 'never more than is to send');
}

function test_counter_handover_lines()
{
	$lines = array(array('id' => 5, 'name' => 'Riesling'), array('id' => 6, 'name' => 'Merlot'), array('id' => 7, 'name' => 'Port'));
	$units = array(5 => _counter_handover_units(4, 0), 6 => _counter_handover_units(2, 2), 7 => _counter_handover_units(3, 1));

	$out = pg_counter_handover_of($lines, $units, array(5 => 4, 7 => 1));

	pg_assert_same(array(5, 7), array_keys($out), 'a line handed over is done');
	pg_assert_same(array(0, 4), array($out[5]['ready'], $out[5]['waits']));
	pg_assert_same(array(1, 1), array($out[7]['ready'], $out[7]['waits']));
}

function _counter_handed_line($quantity, $sent, array $refunds = array())
{
	return array('id' => 5, 'quantity' => $quantity, 'shipped_quantity' => $sent, 'show_shipped_quantity' => 1, 'preorder_date' => '2026-12-01') + $refunds;
}

function test_counter_take_back_units()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/units_to_send.php');

	pg_assert_same(4, pg_counter_take_back_most(_counter_handed_line(4, 4), 0), 'a line handed over whole');
	pg_assert_same(1, pg_counter_take_back_most(_counter_handed_line(4, 1), 0), 'never below zero');
	pg_assert_same(0, pg_counter_take_back_most(_counter_handed_line(4, 0), 0), 'nothing was handed over');
	pg_assert_same(3, pg_counter_take_back_most(_counter_handed_line(4, 4), 1), 'a return that is open holds one');
	pg_assert_same(0, pg_counter_take_back_most(_counter_handed_line(2, 2), 2), 'the buyer brought all of it back');
	pg_assert_same(0, pg_counter_take_back_most(_counter_handed_line(2, 1), 2), 'a return of more than was handed over');
	pg_assert_same(3, pg_counter_take_back_most(_counter_handed_line(4, 4, array('refunded' => 0, 'returned' => 1)), 1), 'a return that was paid');
	pg_assert_same(3, pg_counter_take_back_most(_counter_handed_line(4, 3, array('refunded' => 1, 'returned' => 0)), 0), 'the refunded unit was never handed over');
	pg_assert_same(0, pg_counter_take_back_most(_counter_handed_line(4, 4, array('refunded' => 1, 'returned' => 0)), 0), 'a refunded unit waits for nobody');
}

function test_counter_take_back_button()
{
	pg_assert_same('', pg_counter_take_back_button(null));
	pg_assert_same('', pg_counter_take_back_button(array('id' => 5, 'name' => 'Port', 'most' => 0)));
	pg_assert_contains('hand_over_goods.php?take_back=1&amp;order_item_id=5', pg_counter_take_back_button(array('id' => 5, 'name' => 'Port', 'most' => 2)));
	pg_assert_contains('Nothing of this line', pg_counter_take_back_refusal(1, null));
	pg_assert_contains('a return or a refund', pg_counter_take_back_refusal(1, array('most' => 0)));
}

// Goods do not leave the shop before the buyer approved their proof.
function test_counter_handover_waits_for_a_proof()
{
	$units = array(5 => _counter_handover_units(2, 0));
	$out = pg_counter_handover_of(array(array('id' => 5, 'name' => 'Mug', 'proof_waits' => '1')), $units, array());

	pg_assert_same(0, $out[5]['ready']);
	pg_assert_same('', pg_counter_handover_button($out[5]));
	pg_assert_contains('proof of Mug', pg_counter_handover_none_text($out[5]));
	pg_assert_same(2, pg_counter_handover_of(array(array('id' => 5, 'name' => 'Mug', 'proof_waits' => '0')), $units, array())[5]['ready']);
	pg_assert_contains('Nothing of this line', pg_counter_handover_none_text(null));
}

function test_counter_handover_words()
{
	$texts = array('waits' => '1 on back order, not in yet', 'trial' => 'Trial, not paid yet');

	pg_assert_same(array('ready' => 'To hand over: 2'), pg_counter_handover_texts(array('ready' => 2, 'waits' => 0), array()));
	pg_assert_same(array('waits' => $texts['waits']), pg_counter_handover_texts(array('ready' => 0, 'waits' => 1), $texts));
	pg_assert_same(array('ready' => 'To hand over: 1', 'waits' => $texts['waits']), pg_counter_handover_texts(array('ready' => 1, 'waits' => 1), $texts));
}

// All Orders' filter keeps the sales View Order offers "Hand over the goods"
// on, over named sales and several hundred drawn ones.
function test_counter_order_ready_is_what_view_order_says()
{
	if (!function_exists('exec') || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
		return;
	}

	$out = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/counter_order_ready_run.php') . ' 2>&1', $out);
	$run = json_decode(implode("\n", $out), true);

	pg_assert_true(is_array($run), 'the run answers: ' . substr(implode(' ', $out), 0, 300));
	pg_assert_same(
		array('all came in', 'one of three came in', 'one of two lines came in', 'no stock kept, out', 'set, every component here for one'),
		array_values(array_filter($run['listed'], function ($name) {
			return strpos($name, 'drawn') !== 0;
		})),
		'the named sales'
	);
	pg_assert_same($run['shown'], $run['listed'], 'every sale is told the same');
	pg_assert_true(count($run['listed']) > 100 && count($run['listed']) < $run['asked'] - 100, 'both answers come up often');
}

function test_counter_order_ready_before_the_upgrade()
{
	pg_assert_same('(1 = 0)', pg_counter_order_ready_sql('2026-12-30', 'orders', false));
}

function test_counter_order_ready_quick_filter()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_list_figures.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_list_late_counts.php');

	pg_assert_contains('quick=hand_over">' . lang('To hand over') . ' <span class="pg-seg-count pg-tabular">2<', pg_order_list_quick_html('', array('n_hand_over' => 2)));
	pg_assert_contains('is-active" aria-current="true" href="view_orders.php?quick=hand_over"', pg_order_list_quick_html('hand_over', array('n_hand_over' => 0)), 'while it is on');
	pg_assert_false(strpos(pg_order_list_quick_html('', array('n_hand_over' => 0)), 'hand_over') !== false, 'not offered to a shop without such a sale');

	$cell = function ($held, $n) {
		return array('bucket' => 'a', 'in_status' => '1', 'in_type' => '1', 'awaiting' => '0', 'proof' => '0', 'no_certificate' => '0', 'hand_over' => $held, 'stage' => '0', 'n' => $n, 'total' => $n * 100, 'refunded' => 0, 'other_currency' => 0);
	};
	$on = pg_order_list_figures(array($cell('1', '2'), $cell('0', '5')), 'hand_over');
	pg_assert_same(array(2, 200, 2, 7), array($on['n'], $on['total'], $on['quick']['n_hand_over'], $on['quick']['n_all']), 'the list while the filter is on');

	$late = 'hidden href="view_orders.php?quick=hand_over';
	pg_assert_contains($late, pg_order_list_quick_late_html('', array('n_all' => 9), 'abc', true), 'hidden until one is counted');
	pg_assert_false(strpos(pg_order_list_quick_late_html('hand_over', array('n_all' => 9), 'abc', true), $late) !== false, 'shown while it is on');
}

// A refund sent at the same moment may be of the units on the counter: the
// hand-over waits for it, as taking one back does.
function test_counter_hand_over_waits_for_a_refund()
{
	require_once(__DIR__ . '/helpers/php_run.php');

	$run = pg_test_php_run(<<<'PHP'
define('PG_FUNCTIONS_DIR', $pg_dir);
$held = true;
$asked = array();
function lang($text) { return is_array($text) ? $text['string'] : $text; }
function e($text) { return $text; }
function pg_schema_has($table, $column = null) { return true; }
function pg_order_item_preorder_ready() { return false; }
function db_item($sql) { global $asked; $asked[] = 'read'; return array(); }
function db_value($sql) {
	global $held, $asked;

	if (preg_match("/(GET|RELEASE)_LOCK\('([a-z_]+)/", $sql, $found)) {
		$asked[] = $found[1] . ' ' . $found[2];
		return ($held && (strpos($found[2], 'refund') !== false)) ? '0' : '1';
	}

	return (strpos($sql, 'DATABASE()') !== false) ? 'shop@host' : '9';
}
require PG_FUNCTIONS_DIR . '/includes/fn/returns.php';
require PG_FUNCTIONS_DIR . '/includes/fn/payments.php';
require PG_FUNCTIONS_DIR . '/includes/fn/counter_handover.php';
$busy = array(pg_counter_hand_over(5, 1, 0, 'x'), $asked);
$held = false;
$asked = array();
echo json_encode(array($busy, array(pg_counter_hand_over(5, 1, 0, 'x'), $asked)));
PHP
	);

	if ($run === null) {
		return;
	}

	pg_assert_true(!isset($run['error']), (string) ($run['error'] ?? ''));
	pg_assert_contains('Try again in a moment', $run[0][0]);
	pg_assert_true(!in_array('read', $run[0][1], true), 'nothing is read, nothing is written while the refund runs');
	pg_assert_contains('The order changed', $run[1][0]);
	pg_assert_same(array('GET', 'GET', 'read', 'RELEASE', 'RELEASE'), array_map(function ($word) { return strtok($word, ' '); }, $run[1][1]), 'read between the locks');
}
