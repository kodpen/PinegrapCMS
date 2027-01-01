<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the returned units that had not left the shop when their money
 * went back (includes/fn/return_refund_unsent.php): how many they are, that
 * the order does not ask for them again, and that they go back into stock
 * once, whatever is refunded, sent or cancelled after it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_refund_unsent.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_refund_stock.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/returns_stock_form.php');

function test_return_refund_unsent_units_of_a_line()
{
	$units = function ($ordered, $sent, $quantity, $others = array()) {
		return pg_return_unsent_units(array('known' => true, 'ordered' => $ordered, 'sent' => $sent), $quantity, $others);
	};

	pg_assert_same(1, $units(6, 0, 1), 'nothing sent yet');
	pg_assert_same(0, $units(6, 5, 1), 'one of the five sent');
	pg_assert_same(2, $units(6, 1, 3), 'one of three had been sent');
	pg_assert_same(1, $units(6, 5, 1, array('returned' => 5, 'unsent' => 0)), 'the five sent came back before');
	pg_assert_same(1, $units(6, 2, 2, array('returned' => 3, 'unsent' => 2)), 'one of the two sent is still with the buyer');
	pg_assert_same(0, $units(6, 6, 2), 'all sent');
	pg_assert_same(1, $units(6, 5, 3, array('returned' => 5)), 'never more than were left to send');
	pg_assert_same(null, pg_return_unsent_units(array('known' => false, 'ordered' => 6, 'sent' => 0), 1, array()), 'nobody knows what was sent');
	pg_assert_same(null, pg_return_unsent_units(array(), 1, array()), 'the line is not in the order any more');
}

// One shirt of two was sent and comes back; the other one is given up. The
// money of either may go back first.
function test_return_refund_unsent_which_return_names_the_sent_units()
{
	$first = function ($status, $stamps, $waived, $received) {
		return pg_return_unsent_names_sent($stamps + array('status' => $status, 'shipped_at' => 0, 'received_at' => 0, 'refunded_at' => 0), $waived, $received);
	};

	pg_assert_same(true, $first('refunded', array('refunded_at' => 5), false, true), 'refunded before');
	pg_assert_same(true, $first('received', array('received_at' => 5), false, true), 'its goods are here');
	pg_assert_same(true, $first('approved', array(), false, false), 'its goods are still to come, these are not wanted');
	pg_assert_same(false, $first('approved', array(), false, true), 'these came back, those did not');
	pg_assert_same(false, $first('approved', array(), true, false), 'neither is wanted');
	pg_assert_same(false, $first('rejected', array(), false, false), 'a rejected return names nothing');
	pg_assert_same(false, $first('given_back', array('received_at' => 5), false, false), 'the buyer has them again');
}

function test_return_refund_unsent_after_agrees_with_the_order()
{
	foreach (range(0, 4) as $sent) {
		foreach (range(1, 4) as $quantity) {
			foreach (array(0, 1, 2) as $by_lines) {
				foreach (array(true, false) as $paid) {
					$line = array('id' => 1, 'quantity' => 4, 'shipped_quantity' => $sent, 'show_shipped_quantity' => 1, 'refunded' => $by_lines);
					$before = pg_units_to_send(array('order_date' => 1), array($line), 1, 90)[1];
					$unsent = pg_return_unsent_units($before, $quantity, array());
					$stored = pg_units_to_send(array('order_date' => 1), array($line + array('returned' => $quantity, 'recorded' => $paid ? 0 : $quantity, 'unsent' => $unsent, 'apart' => $paid ? $quantity : 0)), 1, 90)[1];

					pg_assert_same($stored['refunded'], pg_return_unsent_after($before, array('refunded' => $by_lines), $quantity, $unsent, $paid)['refunded'], json_encode(array($sent, $quantity, $by_lines, $paid)));
				}
			}
		}
	}
}

// Each story: the case (helpers/order_cancel_stock_run.php), then by hand what
// each return kept, what its switch says and what went back; the units left to
// send; the stock (lamps, boxes) after the refunds, and after a cancel.
function _return_refund_unsent_stories()
{
	$six = array('stock' => array(10, 20), 'lines' => array(array(1, 6, 0, 6), array(2, 4, 0, 4)));
	$five = array('stock' => array(10, 20), 'number' => true, 'lines' => array(array(1, 6, 5, 6)));
	$sets = array('stock' => array(10, 30), 'lines' => array(array(4, 3, 0, 0, array(array(1, 2, 6), array(2, 1, 3)))));

	return array(
		'refunded, then the rest shipped'       => array($six + array('returns' => array(array(array(0 => 1, 1 => 2), array('ship' => array(0 => 5, 1 => 2))))), array(array(array(1, 2), 3, 3)), array(0, 0), array(11, 22), array(11, 22)),
		'nothing shipped after it'              => array($six + array('returns' => array(array(array(0 => 1, 1 => 2)))), array(array(array(1, 2), 3, 3)), array(5, 2), array(11, 22), array(16, 24)),
		'refunded without the goods'            => array($six + array('returns' => array(array(array(0 => 1), array('received' => false)))), array(array(array(1), 1, 1)), array(5, 4), array(11, 20), array(16, 24)),
		'the switch off'                        => array($six + array('returns' => array(array(array(0 => 1), array('put' => false)))), array(array(array(1), 1, 0)), array(5, 4), array(10, 20), array(16, 24)),
		'said to be in stock before the refund' => array($six + array('returns' => array(array(array(0 => 1), array('said' => 1)))), array(array(array(1), 0, 0)), array(5, 4), array(10, 20), array(15, 24)),
		'one of the five sent came back'        => array($five + array('returns' => array(array(array(0 => 1)))), array(array(array(0), 0, 0)), array(1), array(10, 20), array(11, 20)),
		'two came back, then the last one'      => array($five + array('returns' => array(array(array(0 => 5)), array(array(0 => 1)))), array(array(array(0), 0, 0), array(array(1), 1, 1)), array(0), array(11, 20), array(11, 20)),
		'part of it sent, the goods came back'  => array(array('lines' => array(array(1, 6, 4, 6))) + $five + array('returns' => array(array(array(0 => 5)))), array(array(array(1), 0, 0)), array(1), array(10, 20), array(12, 20)),
		'part of it sent, without the goods'    => array(array('lines' => array(array(1, 6, 4, 6))) + $five + array('returns' => array(array(array(0 => 5), array('received' => false)))), array(array(array(1), 1, 1)), array(1), array(11, 20), array(12, 20)),
		'the sent one is still on its way back' => array($five + array('returns' => array(array(array(0 => 1), array('received' => false, 'open' => 5)))), array(array(array(1), 1, 1)), array(0), array(11, 20), array(11, 20)),
		'the sent ones are here, not refunded'  => array($five + array('returns' => array(array(array(0 => 1), array('received' => false, 'open' => 5, 'arrived' => true)))), array(array(array(1), 1, 1)), array(0), array(11, 20), array(11, 20)),
		'it came back, another is only asked'   => array($five + array('returns' => array(array(array(0 => 1), array('open' => 5)))), array(array(array(0), 0, 0)), array(1), array(10, 20), array(11, 20)),
		'after a refund by lines'               => array($six + array('returns' => array(array(array(0 => 1), array('noted' => array(0 => 1))))), array(array(array(1), 1, 1)), array(4, 4), array(11, 20), array(16, 24)),
		'recorded after a refund by lines'      => array($six + array('returns' => array(array(array(0 => 1), array('noted' => array(0 => 1), 'amount' => 0)))), array(array(array(1), 1, 1)), array(5, 4), array(11, 20), array(16, 24)),
		'the same, in stock by that refund'     => array($six + array('returns' => array(array(array(0 => 1), array('noted' => array(0 => 1), 'noted_put' => true, 'amount' => 0)))), array(array(array(1), 0, 0)), array(5, 4), array(11, 20), array(16, 24)),
		'the money did not go out, then it did' => array($six + array('returns' => array(array(array(0 => 1), array('undone' => true)), array(array(0 => 1)))), array(array(array(null), 1, 0), array(array(1), 1, 1)), array(5, 4), array(11, 20), array(16, 24)),
		'one of three sets'                     => array($sets + array('returns' => array(array(array(0 => 1), array('ship' => array(0 => 2))))), array(array(array(1), 3, 3)), array(0), array(12, 31), array(12, 31)),
		'fewer taken than ordered'              => array(array('stock' => array(0, 20), 'lines' => array(array(1, 6, 0, 5)), 'returns' => array(array(array(0 => 1)))), array(array(array(1), 0, 0)), array(5), array(0, 20), array(5, 20)),
		'an untracked line'                     => array(array('stock' => array(10, 20), 'lines' => array(array(3, 4, 0, 0)), 'returns' => array(array(array(0 => 1)))), array(array(array(1), 0, 0)), array(3), array(10, 20), array(10, 20)),
		'a counter sale'                        => array(array('stock' => array(10, 20), 'type' => 'local', 'lines' => array(array(1, 4, null, 4)), 'returns' => array(array(array(0 => 1)))), array(array(array(0), 0, 0)), array(0), array(10, 20), null),
		'an old order nobody knows of'          => array(array('stock' => array(10, 20), 'days' => 200, 'lines' => array(array(1, 4, null, 4)), 'returns' => array(array(array(0 => 1)))), array(array(array(null), 0, 0)), array(0), array(10, 20), null),
	);
}

function test_return_refund_unsent_stories()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$stories = _return_refund_unsent_stories();
	$file = tempnam(sys_get_temp_dir(), 'pgru');
	file_put_contents($file, json_encode(array_map(function ($story) { return $story[0]; }, $stories)));
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_cancel_stock_run.php') . ' < ' . escapeshellarg($file) . ' 2>&1');
	unlink($file);
	$parts = explode('@@RESULT@@', $output);
	$seen = (count($parts) === 2) ? json_decode($parts[1], true) : null;

	if (!is_array($seen) || (trim($parts[0]) !== '')) {
		throw new Exception('The helper failed: ' . $output);
	}

	foreach ($stories as $name => $story) {
		list(, $returns, $to_send, $refunded, $cancelled) = $story;

		pg_assert_same($returns, $seen[$name]['returns'], $name . ': what each return kept, offered and gave');
		pg_assert_same($to_send, $seen[$name]['units left'], $name . ': left to send');
		pg_assert_same($refunded, $seen[$name]['refunded'], $name . ': the stock after the refund');

		if ($cancelled !== null) {
			pg_assert_same($cancelled, $seen[$name]['cancelled'], $name . ': nothing goes back twice');
			pg_assert_same($cancelled, $seen[$name]['cancelled again'], $name . ': cancelled after a restore');
		}
	}

	pg_assert_same(array('Order #1001: stock put back: 3 units.'), $seen['refunded, then the rest shipped']['log']);
}

function test_return_refund_unsent_goods_in_stock_asks_nothing_of_them()
{
	$lines = function ($unsent, $fit = null) {
		return pg_return_stock_lines_of(array(array('order_item_id' => 5, 'quantity' => 2, 'name' => 'Mug', 'fit_quantity' => $fit, 'unsent_quantity' => $unsent)),
			array(5 => array('product_id' => 7, 'stock_returned' => 2, 'stock_taken' => 4)), array(),
			array(7 => array('id' => 7, 'name' => 'M', 'short_description' => 'Mug', 'inventory' => '1', 'bundle' => '0', 'recycled' => '0')), array(), 0, false);
	};
	$value = function ($name, $default) { return $default; };

	pg_assert_same(array('unsent', 'ask', 'ask', 'ask'), array($lines(2)[5]['state'], $lines(1)[5]['state'], $lines(null)[5]['state'], $lines(2, 1)[5]['state']), 'wholly unsent and not said');

	$card = pg_return_stock_card_html($lines(2), array(), $value, '', false);
	pg_assert_contains(h(lang('These goods had not left the shop when they were refunded, so there is nothing to put into stock here.')), $card);
	pg_assert_true((strpos($card, '<form') === false) && (strpos($card, 'Nobody has said') === false), 'nothing to say about them');
	pg_assert_contains('Nobody has said', pg_return_stock_card_html($lines(1), array(), $value, '', false));
}

function test_return_refund_unsent_switch()
{
	pg_assert_same('', pg_return_unsent_stock_switch_html(0));
	pg_assert_contains(' checked', pg_return_unsent_stock_switch_html(2));
	pg_assert_true(strpos(pg_return_unsent_stock_switch_html(2, false), ' checked') === false, 'kept off after a refusal');
}
