<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a return of pieces the order screen's refund by lines paid back
 * already: the return suggests nothing more for them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/return_exchange_order.php');

function test_return_units_refunded_by_lines_are_not_open()
{
	$sold = array(5 => 2, 6 => 3);

	pg_assert_same(array(5 => 0), pg_return_units_open(array(5 => 2), $sold, array(5 => array('screen' => 2))), 'both went back by lines');
	pg_assert_same(array(5 => 1, 6 => 3), pg_return_units_open(array(5 => 2, 6 => 3), $sold, array(5 => array('screen' => 1))), 'one of them, another line untouched');
	pg_assert_same(array(6 => 0), pg_return_units_open(array(6 => 1), $sold, array(6 => array('screen' => 2, 'paid' => 1))), 'two by lines and one by a return');
}

function test_return_units_other_pieces_stay_open()
{
	$sold = array(5 => 2, 6 => 3);

	pg_assert_same(array(6 => 1), pg_return_units_open(array(6 => 1), $sold, array(6 => array('screen' => 2))), 'may be the third piece');
	pg_assert_same(array(6 => 1), pg_return_units_open(array(6 => 1), $sold, array(6 => array('screen' => 2, 'recorded' => 2))), 'a return recorded with 0 names the same two');
	pg_assert_same(array(5 => 2), pg_return_units_open(array(5 => 2), $sold, array()), 'nothing went back');
	pg_assert_same(array(5 => 2), pg_return_units_open(array(5 => 2), $sold, array(5 => array('paid' => 2))), 'returns alone are the estimate\'s own count');
}

// The plan takes what went off the suggestion, and an exchange order cannot
// be paid with it again.
function test_return_units_refunded_by_lines_pay_no_exchange()
{
	$return = array('id' => 1, 'status' => 'approved', 'refunded_at' => 0, 'exchange_order_id' => 0);
	$plan = array('order' => array('status' => 'complete'), 'payment_waiting' => false, 'estimate' => 8335, 'went' => 8335, 'rest' => 0, 'credit_remaining' => 200000, 'kept' => array('whole' => array()));
	$lines = array(array('exchanges' => array(1)));

	pg_assert_same(lang('The money of this order went back already, so the return cannot pay for another one.'), pg_return_exchange_order_refusal($return, $plan, $lines, false));
	pg_assert_same('', pg_return_exchange_order_refusal($return, array('went' => 0, 'rest' => 8335) + $plan, $lines, false));

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/returns.php');
	// A unit the screen refunded came off two returns when one was freed.
	pg_assert_contains('$open = ($freed !== null) ? $quantities : pg_return_units_open(', $source);
	pg_assert_contains('$went = ($freed !== null) ? max(0, (int) $estimate - $freed - $given) : $went;', $source);
	pg_assert_contains('$rest = max(0, (int) $estimate - $went - $exchanged - $given);', $source);
	pg_assert_contains("(int) \$refund_plan['estimate'] > (int) \$refund_plan['went']", file_get_contents(PG_FUNCTIONS_DIR . '/view_return.php'));
}
