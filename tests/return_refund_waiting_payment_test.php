<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the refund of a return whose order still waits for its payment
 * (pg_return_refund_payment_left(), includes/fn/returns.php): only what gift
 * cards or store credit paid can go back, on the screen and in the API.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/returns.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_return_refund_waiting_payment_left()
{
	pg_assert_same(14688, pg_return_refund_payment_left(14688, 0, false), 'a paid order');
	pg_assert_same(4688, pg_return_refund_payment_left(14688, 10000, false), 'less what went back');
	pg_assert_same(0, pg_return_refund_payment_left(14688, 20000, false), 'never below 0');
	pg_assert_same(0, pg_return_refund_payment_left(14688, 0, true), 'nothing while the payment has not arrived');
}

// Only the part already paid can be refunded.
function test_return_refund_waiting_payment_split()
{
	$left = pg_return_refund_payment_left(14688, 0, true);

	pg_assert_same(array('payment' => 0, 'gift_card' => 15414), pg_return_refund_split('credit', 15414, $left, 15612), 'given out of the store credit part');
	pg_assert_same(null, pg_return_refund_split('manual', 15613, $left, 15612), 'nothing beyond it');
	pg_assert_same(array('payment' => 0, 'gift_card' => 0), pg_return_refund_split('manual', 0, $left, 0), 'the return can still be marked with 0');
}

function test_return_refund_waiting_payment_plan_and_refusal()
{
	$plan = pg_test_function_source('pg_return_refund_plan');

	pg_assert_contains('pg_return_refund_payment_waiting($order)', $plan);
	pg_assert_contains("'payment_waiting'", $plan);
	pg_assert_contains('pg_return_refund_waiting_text($plan)', pg_test_function_source('pg_return_refund'));
	pg_assert_contains('pg_return_refund_waiting_text($refund_plan)', (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_return.php'));
}

// The most a recorded refund may give: the payment part and the gift card part
// of an order row whose cards were asked for more than they gave.
function return_refund_waiting_payment_limit(array $order, $cards_gave)
{
	$order += array('payment_method' => 'Offline Payment', 'transaction_id' => '', 'paid_at' => 0, 'status' => 'complete', 'total' => 6000, 'refunded_amount' => 0);

	return pg_return_refund_payment_left($order['total'], $order['refunded_amount'], pg_return_refund_payment_waiting($order))
		+ pg_order_gift_card_owed_amount($cards_gave, 0);
}

function test_return_refund_waiting_payment_short_gift_card()
{
	$short = array('gift_card_discount' => 4000, 'gift_card_short' => 1000);

	pg_assert_same(9000, return_refund_waiting_payment_limit($short + array('payment_method' => 'Credit/Debit Card', 'transaction_id' => 'ch_1', 'paid_at' => 1), 3000), 'the card payment arrived: it and what the cards gave');
	pg_assert_same(9000, return_refund_waiting_payment_limit($short + array('paid_at' => 1), 3000), 'the transfer arrived');
	pg_assert_same(3000, return_refund_waiting_payment_limit($short, 3000), 'neither arrived: what the cards gave');
}

function test_return_refund_waiting_payment_methods()
{
	$cod = array('payment_method' => 'Offline Payment', 'erp_on_account' => 0);
	pg_assert_same(true, pg_order_is_cod($cod['payment_method'], $cod['erp_on_account'], true, true), 'the row is cash on delivery');
	pg_assert_same(0, return_refund_waiting_payment_limit($cod, 0), 'cash on delivery');
	// The checkout writes On Account as an offline payment with erp_on_account.
	pg_assert_same(0, return_refund_waiting_payment_limit(array('erp_on_account' => 1), 0), 'written to an account');
	pg_assert_same(0, return_refund_waiting_payment_limit(array('payment_method' => 'PayPal Checkout'), 0), 'pending at PayPal');
	pg_assert_same(6000, return_refund_waiting_payment_limit(array('erp_on_account' => 1, 'paid_at' => 1), 0), 'recorded later: opens by itself');

	pg_assert_same(false, pg_return_refund_payment_waiting(array('total' => 0, 'payment_method' => 'Offline Payment', 'paid_at' => 0, 'status' => 'complete')), 'nothing to pay, nothing to wait for');
	pg_assert_same(false, pg_return_refund_payment_waiting(array('total' => 6000, 'payment_method' => 'Offline Payment', 'status' => 'complete')), 'a site without paid_at');
}

function test_return_refund_waiting_payment_api()
{
	$plan = array('driver' => '', 'remaining' => 0, 'gift_card_owed' => 15612, 'payment_waiting' => true, 'order' => array('status' => 'complete'));
	$row = array('id' => 5, 'order_id' => 13, 'status' => 'received');

	$refused = api_return_action_check($row, array('action' => 'refund', 'amount' => 20000, 'method' => 'manual'), array('plan' => $plan));
	pg_assert_same(false, $refused['ok'], 'above the store credit part');
	pg_assert_contains('Payment Received', json_encode($refused));

	$allowed = api_return_action_check($row, array('action' => 'refund', 'amount' => 15414, 'method' => 'manual'), array('plan' => $plan));
	pg_assert_same(true, $allowed['ok'], 'within it');
}
