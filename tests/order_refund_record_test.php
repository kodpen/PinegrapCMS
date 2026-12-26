<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a refund that got no clear answer and turns out to have paid
 * (includes/fn/order_refund_unclear.php): when View Order offers "The money
 * went out: record it only", that recording asks the payment service nothing
 * and books once, what it takes back, and what the service's later message
 * says. Also the used gift card the refund box of an amount and the cancel
 * box name.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/order_refund_rights.php');
require_once(PG_FUNCTIONS_DIR . '/includes/payments/callback.php');

// The stories of tests/helpers/order_refund_record_run.php, null without SQLite.
function order_refund_record_test_run()
{
	static $run = null;

	if (!extension_loaded('pdo_sqlite')) {
		return null;
	}

	if ($run === null) {
		$text = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/order_refund_record_run.php') . ' 2>&1');
		$run = json_decode((string) substr((string) strstr($text, '@@RESULT@@'), 10), true);
		pg_assert_true(is_array($run) && (strpos($text, '@@RESULT@@') === 0), 'the helper ran: ' . substr($text, 0, 600));
	}

	return $run;
}

function test_order_refund_record_is_offered_after_no_clear_answer_alone()
{
	$run = order_refund_record_test_run();

	if ($run === null) {
		return;
	}

	$offers = $run['offers'];
	pg_assert_same(null, $offers['no_refund'], 'no refund was tried');
	pg_assert_same(null, $offers['paid'], 'the service said it paid');
	pg_assert_same(null, $offers['refused'], 'the service said no');
	pg_assert_true(($offers['unclear']['id'] ?? 0) > 0, 'no clear answer');
	pg_assert_same('1.00', $offers['unclear']['amount'], 'with the amount that was sent');
	pg_assert_same('Bank', $offers['unclear']['service']);
	pg_assert_same($offers['unclear']['id'], $offers['then_refused']['id'] ?? null, 'a refusal after it does not say where the money is');
	pg_assert_same(null, $offers['then_paid'], 'sent again and paid');
	pg_assert_same(null, $offers['recorded'], 'recorded');
	pg_assert_same(null, $offers['recorded_clock_back'], 'recorded, and the clock was put back since');
	pg_assert_true(($offers['paid_then_unclear']['id'] ?? 0) > 0, 'a refund that was paid before it settles nothing');
	pg_assert_same(null, $offers['cancelled'], 'a cancelled order has its own way');
	pg_assert_same(null, $offers['nothing_left'], 'nothing is left to give back');
	pg_assert_same(null, $offers['long_ago'], 'too long ago');
	pg_assert_same(null, $offers['other_order'], 'order 105 is not order 5');
}

function test_order_refund_record_books_as_after_a_clear_answer()
{
	$run = order_refund_record_test_run();

	if ($run === null) {
		return;
	}

	$sent = $run['sent'];
	$recorded = $run['by_lines'];
	pg_assert_same(true, $recorded['ok'], json_encode($recorded));
	pg_assert_same(1, $recorded['calls'], 'the service was asked by the refund alone, not by the recording');

	foreach (array('refunded', 'lessons', 'patterns', 'member', 'cards', 'amounts') as $key) {
		pg_assert_same($sent[$key], $recorded[$key], $key . ' as after a refund the service answered');
	}

	pg_assert_same(array(30, '', 30, array('', 300, -1)), array($recorded['lessons'], $recorded['patterns'], $recorded['member'], $recorded['cards']));
	pg_assert_contains('lines:11=1,12=1,13=1', $recorded['notes'][0], 'the lines are noted as given back');
	pg_assert_contains('gift-cards:3', $recorded['notes'][0]);
}

function test_order_refund_record_once()
{
	$run = order_refund_record_test_run();

	if ($run === null) {
		return;
	}

	pg_assert_same(array(true, false), array_column($run['twice'], 'ok'), 'pressed twice');
	pg_assert_same(300, intval($run['twice'][1]['refunded']), 'booked once');
	pg_assert_same(1, count($run['twice'][1]['notes']));
	pg_assert_same(array(false, 'no_unclear_refund'), array($run['again']['ok'], $run['again']['code']), 'nor with what the order shows now');
	pg_assert_same(300, intval($run['again']['refunded']));

	foreach (array('never_offered', 'after_paid', 'other_id') as $case) {
		pg_assert_same('no_unclear_refund', $run[$case]['code'], $case);
		pg_assert_same($run[$case]['before'], $run[$case]['refunded'], $case . ': nothing is booked');
	}
}

function test_order_refund_record_never_passes_what_was_paid()
{
	$run = order_refund_record_test_run();

	if ($run === null) {
		return;
	}

	pg_assert_same('amount_exceeds_remaining', $run['too_much']['code']);
	pg_assert_same(0, intval($run['too_much']['refunded']));

	// 90.00 of the order was paid by the service, the rest by gift card.
	pg_assert_same('amount_exceeds_remaining', $run['card_part']['code'], 'what a gift card paid is not the service\'s');
	pg_assert_same(array(true, 9000), array($run['card_part_whole']['ok'], intval($run['card_part_whole']['refunded'])));

	pg_assert_same('amount_refused', $run['yen_part']['code'], 'yen have no decimals');
	pg_assert_same(array(true, 100000), array($run['yen']['ok'], intval($run['yen']['refunded'])));
	pg_assert_same(array(true, 1235), array($run['dinar']['ok'], intval($run['dinar']['refunded'])), 'three decimals');
}

// The money is gone, so a card used meanwhile cannot hold the recording back.
function test_order_refund_record_takes_the_unused_cards()
{
	$run = order_refund_record_test_run();

	if ($run === null) {
		return;
	}

	pg_assert_same('gift_card_spent', $run['used']['send']['code'], 'sending is refused as before');
	pg_assert_same(true, $run['used']['record']['ok']);
	pg_assert_same(array(-1, -1, ''), $run['used']['record']['cards'], 'the used one goes on');

	$box = $run['used']['box'];
	pg_assert_contains('****-****-****-0003', $box['refusal'], 'the refusal still holds the refund that would be sent');
	pg_assert_same(3, count($box['texts']));
	pg_assert_contains('10.00 was spent from it', implode(' ', $box['texts']));
	pg_assert_same(array(), $run['used']['box_send']['texts'], 'without the offer the box says the refusal alone');
}

function test_order_refund_used_cards_are_named()
{
	$run = order_refund_record_test_run();

	if ($run === null) {
		return;
	}

	pg_assert_same(array(), $run['spent']['none']);
	pg_assert_same(1, count($run['spent']['one']));
	pg_assert_contains('****-****-****-0003', $run['spent']['one'][0]);
	pg_assert_contains('10.00 was spent from it', $run['spent']['one'][0]);
	pg_assert_same(true, $run['spent']['whole']['ok'], 'and the whole amount is not held back by it');

	$effects = pg_order_cancel_effects(array('gift_cards' => 3, 'gift_cards_spent' => array(array('string' => 'Card A'), array('string' => 'Card B'))));
	$lines = array_values(array_filter($effects, function ($effect) {
		return $effect['key'] === 'gift_card_spent';
	}));
	pg_assert_same(array(array('string' => 'Card A'), array('string' => 'Card B')), array_column($lines, 'text'));
	pg_assert_same('warning', $lines[0]['tone']);
}

// The screen: the button only with the offer, and one handler, so one gate,
// for both.
function test_order_refund_record_on_the_screen()
{
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order.php');

	pg_assert_same(1, substr_count($screen, 'name="submit_payment_refund" value="record"'));
	pg_assert_same(1, preg_match('/\$refund_unclear = pg_order_refund_unclear\(/', $screen));
	pg_assert_contains('? pg_order_refund_record($order_id, $refund_ask,', $screen, 'the recording');
	pg_assert_contains(': pg_order_refund_send($order_id, $refund_ask)', $screen, 'and the refund that is sent take the same form');
	pg_assert_contains("pg_order_refund_by_lines(\$user)", $screen);
	pg_assert_contains('pg_order_refund_cards_spent_texts(', $screen, 'the cancel box names the used cards');
}

function test_order_refund_record_and_the_services_message()
{
	$answer = array('success' => true, 'status' => 'refunded', 'transaction_id' => 'pi_1', 'order_reference' => '5', 'amount' => 300, 'installments' => 0,
		'log' => array('Stripe reports a refund'), 'raw' => array('currency' => 'USD'));
	$order = array('id' => '5', 'status' => 'complete', 'transaction_id' => 'pi_1', 'payment_method' => 'Credit/Debit Card', 'total' => '9000', 'paid_at' => '1761600000', 'refunded_amount' => '300');

	pg_assert_same('nothing', pg_payment_notify_outcome('stripe', $answer, $order, 'USD')['status'], 'after the recording the message is known');

	$order['refunded_amount'] = '0';
	$outcome = pg_payment_notify_outcome('stripe', $answer, $order, 'USD');
	pg_assert_same('alerted', $outcome['status'], 'before it, it stays an alert');

	$said = pg_payment_notify_unclear_refund($outcome, array('id' => 8, 'at' => 1, 'amount' => '3.00', 'service' => 'Stripe'));
	pg_assert_contains('The money went out: record it only', $said['alert']);
	pg_assert_contains('The money went out: record it only', end($said['log']));
	pg_assert_same($outcome, pg_payment_notify_unclear_refund($outcome, null), 'nothing is said of it without one');
	pg_assert_contains('pg_payment_notify_unclear_refund($outcome, pg_order_refund_unclear(', pg_test_function_source('pg_payment_callback_receive'));
}
