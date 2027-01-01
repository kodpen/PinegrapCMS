<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A refund beside money the order's ERP card paid back: which payments out
 * are money of their own (includes/erp/paid_back_apart.php), and what the
 * refund's plan, its words and a counter sale's window make of it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/paid_back_apart.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/store_credit_refunds.php');

// "person 3995, refund 3995, auto 3995" walked, as apart and ahead.
function order_refund_paid_back_test_walk($story, $before = 0)
{
	$moves = array();

	foreach (($story === '') ? array() : explode(', ', $story) as $step) {
		list($kind, $amount) = explode(' ', $step);
		$moves[] = array('kind' => $kind, 'amount' => (int) $amount);
	}

	return array_values(erp_paid_back_walk($moves, $before));
}

function test_order_refund_paid_back_tells_a_payment_from_a_refunds_record()
{
	$walk = 'order_refund_paid_back_test_walk';

	pg_assert_same(array(0, 0), $walk(''));
	pg_assert_same(array(0, 0), $walk('person 3995'), 'no refund yet: nothing it could be taken for');
	pg_assert_same(array(3995, 0), $walk('person 3995, refund 3995, auto 3995'), 'paid back first: the refund is other money');
	pg_assert_same(array(3995, 0), $walk('person 3995, refund 3995'), 'and the till did not pay it yet');
	pg_assert_same(array(3995, 0), $walk('person 3995, refund 3995, person 3995'), 'recorded by hand later');
	pg_assert_same(array(0, 0), $walk('refund 3995, person 3995'), 'the record of the refund before it');
	pg_assert_same(array(0, 0), $walk('refund 3995, person 3995, refund 1000, auto 1000'), 'and it stays that');
	pg_assert_same(array(2000, 0), $walk('refund 3995, person 5995, refund 1000'), 'what is beyond the refund');
	pg_assert_same(array(6000, 0), $walk('person 6000, refund 2165, auto 2165, refund 1000'), 'two refunds after it');
	pg_assert_same(array(0, 0), $walk('person 3995, first 3995'), 'a return\'s first refund recorded by hand asked no ceiling');
	pg_assert_same(array(3995, 0), $walk('person 3995, refund 1000, auto 1000, first 3995'), 'told apart once, it is no later refund\'s record');
	pg_assert_same(array(0, 0), $walk('person 3995, refund 1000, auto 1000, booked 3995'), 'the payment itself added to the refunded amount');
	pg_assert_same(array(0, 3995), $walk('auto 3995'), 'a refund the order does not know');
	pg_assert_same(array(0, 0), $walk('auto 3995, refund 3995'), 'until it does');
	pg_assert_same(array(0, 0), $walk('person 3995, refund 1000', 3995), 'an older refund no row names');
}

function test_order_refund_paid_back_reads_the_refunds_in_time()
{
	$row = function ($id, $amount, $type, $at, $notes = '') { return array('id' => $id, 'amount_cents' => $amount, 'refund_type' => $type, 'notes' => $notes, 'at' => $at); };
	$read = erp_paid_back_refunds(array(
		$row(1, 1000, 'refund', 50),
		$row(2, 2165, 'return', 60, 'Return request #7'),
		$row(3, 900, 'return_gift_card', 60, 'Return request #7'),
		$row(4, 2165, 'return_manual', 70, 'Return request #7'),
		$row(5, 500, 'return', 80, 'Return request #8'),
		$row(6, 700, 'return_credit', 90, 'Return request #9'),
		$row(7, 300, 'return', 95, 'Return request #9'),
		$row(8, 0, 'refund', 96),
		$row(9, 0, 'points', 97, 'points'),
		$row(10, 3995, 'refund', 98, 'Paid back from a till'),
		$row(11, 400, 'return_manual', 99, 'Return request #10'),
	), array(
		array('order_refund_id' => 2, 'created_at' => 60, 'amount' => 2165, 'status' => 'paid', 'ceiling' => '1'),
		array('order_refund_id' => 1, 'created_at' => 10, 'amount' => 1000, 'status' => 'paid'),
		array('order_refund_id' => 8, 'created_at' => 90, 'amount' => 1200, 'status' => 'refused'),
	));

	pg_assert_same(array('refund 1000 10', 'refund 2165 60', 'refund 2165 70', 'first 500 80', 'refund 300 95', 'booked 3995 98', 'first 400 99'),
		array_map(function ($move) { return $move['kind'] . ' ' . $move['amount'] . ' ' . $move['at']; }, $read['moves']), 'answered late, it counts from the moment it was asked; a first refund whose attempt says it asked what is left is none that did not');
	pg_assert_same(array(10525, 1200), array($read['counted'], $read['waits']));
}

function test_order_refund_paid_back_measure()
{
	$apart = function ($apart, $waits = 0) { return array('apart' => $apart, 'waits' => $waits); };

	pg_assert_same(3995, pg_credit_refund_sent_part(3995, 3995, 0, 7990, $apart(3995)), 'the refund made after it is in no till yet');
	pg_assert_same(3995, pg_credit_refund_sent_part(7990, 3995, 0, 7990, $apart(3995)), 'once it is');
	pg_assert_same(2835, 5000 - pg_credit_refund_sent_part(2165, 4330, 0, 5000, $apart(order_refund_paid_back_test_walk('person 2165, refund 4330')[0])), '93.30 less 21.65 by hand and a return of 43.30 through the service');
	pg_assert_same(0, pg_credit_refund_sent_part(3995, 3995, 0, 7990, $apart(0)), 'the record of that refund');
	pg_assert_same(2835, 5000 - pg_credit_refund_sent_part(2165, 4330, 4330, 5000, $apart(order_refund_paid_back_test_walk('person 2165')[0])), '93.30 less 43.30 as store credit and 21.65 by hand, whichever came first: a payment by hand records no credit');
	pg_assert_same(0, pg_credit_refund_sent_part(3995, 0, 0, 11985, $apart(0, 3995)), 'the till\'s payment for a refund that came back: the buyer has nothing');
	pg_assert_same(2000, pg_credit_refund_sent_part(3995, 3995, 0, 2000, $apart(3995)), 'never above what is owed');
}

// The plan behind View Order, the Site API and an assistant's card: 119.85
// paid, 39.95 or all of it paid back on the ERP card.
function test_order_refund_paid_back_holds_every_door()
{
	require_once(__DIR__ . '/order_refund_service_test.php');

	$send = function ($paid_back, $cents, $refunded = 0) {
		return order_refund_service_test_send(array(
			'order'  => array('total' => 11985, 'refunded_amount' => $refunded, 'paid_back' => $paid_back),
			'ask'    => array('cents' => $cents, 'refunded_was' => $refunded),
			'answer' => array('success' => true, 'refund_reference' => 're_7'),
		));
	};

	pg_assert_same(array(7990), $send(3995, 7990)['calls'], 'what is left');
	$more = $send(3995, 7991);
	pg_assert_same(array('amount_exceeds_remaining', array()), array($more['code'], $more['calls']), 'no cent more');
	pg_assert_contains('$39.95 of this order\'s money was already paid back to the customer from the ERP. At most $79.90 can still be refunded.', $more['error']);
	$none = $send(11985, 100);
	pg_assert_same(array('amount_exceeds_remaining', array()), array($none['code'], $none['calls']));
	pg_assert_contains('$119.85 of this order\'s money was already paid back to the customer from the ERP. There is nothing left to refund on this order.', $none['error']);
	pg_assert_same(array(3995), $send(3995, 3995, 3995)['calls'], 'beside a refund made before');
	pg_assert_same('amount_exceeds_remaining', $send(3995, 3996, 3995)['code']);
	pg_assert_same(array(11985), $send(0, 11985)['calls'], 'nothing paid back: as ever');
}

function test_order_refund_paid_back_is_asked_by_every_reader()
{
	pg_assert_contains('pg_order_refund_left(', pg_test_function_source('pg_order_refund_open'));
	pg_assert_contains('pg_order_refund_open(', pg_test_function_source('pg_order_refund_remaining'));
	pg_assert_contains('pg_order_refund_open(', pg_test_function_source('pg_order_refund_till_money'));
	pg_assert_contains('pg_order_refund_remaining(', pg_test_function_source('pg_refund_attempt_to_send_again'));
	pg_assert_contains('$refund_remaining_cents = $refund_open[\'left\'];', (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_order.php'));
}

// 119.85 paid: a refund of what is left beside 39.95 from the ERP card gives
// the last of the money back. Chosen lines end the order only with its goods.
function test_order_refund_paid_back_with_the_rest_cancels_the_order()
{
	require_once(__DIR__ . '/helpers/php_run.php');

	$run = pg_test_php_run(pg_test_function_source('pg_order_refund_all_back') . pg_test_function_source('pg_order_refund_cancels') . '
		function pg_order_gift_card_owed($id) { return 0; }
		function pg_order_refund_goods_left($plan, $noted) { return $plan["goods"]; }
		$is = function ($cents, $paid_back, $by_lines = null, $goods = false) { return pg_order_refund_cancels(array("order" => array("id" => 5, "status" => "complete", "total" => 11985, "refunded_amount" => 0), "cents" => $cents, "paid_back" => $paid_back, "by_lines" => $by_lines, "goods" => $goods)); };
		echo json_encode(array($is(7990, 3995), $is(7989, 3995), $is(7990, 3995, array(), true), $is(7990, 3995, array(), false), $is(11985, 0, array(), true), $is(0, 11985, array(), true)));');

	pg_assert_same(array(true, false, false, true, true, false), $run);
}
