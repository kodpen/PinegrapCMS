<?php
/**
 *
 * Pinegrap - Kodpen Web Solution Framework
 *
 * Tests for the rule that an order whose payment has started keeps its
 * customer and its billing details (includes/fn/order_under_payment.php): what
 * each service's answer counts as, that only reading is done while a payment
 * may still come, how often a service is asked, and every place that writes
 * the customer or the billing details.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/payments/paytr.php');
require_once(PG_FUNCTIONS_DIR . '/includes/payments/stripe.php');
require_once(PG_FUNCTIONS_DIR . '/includes/payments/paypal.php');
require_once(PG_FUNCTIONS_DIR . '/includes/payments/iyzico.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_under_payment.php');
require_once(__DIR__ . '/payment_iyzico_test.php');
require_once(__DIR__ . '/payment_earlier_test.php');

const ORDER_UNDER_PAYMENT_NOW = 1761720000;

/* ---------------------------------------------------------------------------
   What each service's answer counts as
   --------------------------------------------------------------------------- */

function order_under_payment_test_paytr($status, $age, &$asked = null)
{
	$asked = array();
	$order = array('id' => '42', 'status' => 'incomplete', 'transaction_id' => 'PG42T' . (ORDER_UNDER_PAYMENT_NOW - $age), 'payment_method' => 'PayTR', 'total' => '12350');
	$settings = array('merchant_id' => '1', 'merchant_key' => 'K', 'merchant_salt' => 'S', 'currency' => 'TRY', 'test_mode' => '0', 'time' => ORDER_UNDER_PAYMENT_NOW);

	return pg_payment_answer('look', pg_payment_paytr_look_with($order, 12350, $settings, function ($fields, $endpoint) use ($status, &$asked) {
		$asked[] = $endpoint;

		return is_array($status) ? array('status' => 200, 'body' => $status, 'error' => '', 'errno' => 0) : array('status' => 0, 'body' => null, 'error' => 'timed out', 'errno' => 28);
	}));
}

function test_order_under_payment_paytr_answers()
{
	$paid = array('status' => 'success', 'payment_amount' => '123.50', 'payment_total' => '123.50', 'currency' => 'TL', 'taksit' => '0', 'returns' => array());
	$unpaid = array('status' => 'error', 'err_no' => '004', 'err_msg' => 'x');

	foreach (array(
		'on the page'         => array($unpaid, 60, 'waiting'),
		'page nearly over'    => array($unpaid, 34 * 60, 'waiting'),
		'page over'           => array($unpaid, 36 * 60, 'none'),
		'paid'                => array($paid, 60, 'paid'),
		'paid, heard late'    => array($paid, 86400, 'paid'),
		'another total'       => array(array('payment_amount' => '99.00', 'payment_total' => '99.00') + $paid, 60, 'waiting'),
		'given back in part'  => array(array('returns' => array(array('return_amount' => '20.00'))) + $paid, 60, 'waiting'),
		'given back'          => array(array('returns' => array(array('return_amount' => '123.50'))) + $paid, 60, 'none'),
		'no answer'           => array(null, 86400, ''),
		'inquiry refused'     => array(array('status' => 'error', 'err_no' => '001', 'err_msg' => 'token'), 86400, ''),
	) as $label => $case) {
		pg_assert_same($case[2], order_under_payment_test_paytr($case[0], $case[1], $asked)['status'], $label);
		pg_assert_same(array('status'), $asked, $label . ': only read');
	}
}

// A shop in euro.
function order_under_payment_test_stripe($intent, $age, &$asked = null, $status = 200)
{
	$asked = array();
	$order = array('id' => '438', 'status' => 'incomplete', 'transaction_id' => 'pi_3Abc', 'payment_method' => 'Credit/Debit Card', 'total' => '4714');
	$settings = array('publishable_key' => 'pk', 'secret_key' => 'sk', 'link' => false, 'currency' => 'eur', 'capture' => 'automatic', 'locale' => 'de', 'time' => ORDER_UNDER_PAYMENT_NOW);

	return pg_payment_answer('look', pg_payment_stripe_look_with($order, 4714, $settings, function ($key, $method, $path) use ($intent, $age, $status, &$asked) {
		$asked[] = $method . ' ' . $path;

		if ($intent === null) {
			return array('status' => $status === 200 ? 0 : $status, 'body' => ($status === 200) ? null : array('error' => array('message' => 'x')), 'error' => 'x', 'errno' => 28);
		}

		return array('status' => 200, 'error' => '', 'errno' => 0, 'body' => $intent + array('id' => 'pi_3Abc', 'object' => 'payment_intent', 'amount' => 4714, 'currency' => 'eur', 'created' => ORDER_UNDER_PAYMENT_NOW - $age,
			'metadata' => array('order_id' => '438'), 'latest_charge' => array('amount_refunded' => 0, 'refunded' => false),
			'payment_method' => array('id' => 'pm_1', 'card' => array('brand' => 'visa', 'last4' => '4242', 'exp_month' => 12, 'exp_year' => 2030))));
	}));
}

function test_order_under_payment_stripe_answers()
{
	$bank = array('status' => 'requires_action', 'next_action' => array('type' => 'redirect_to_url'));

	foreach (array(
		'at the bank'          => array($bank, 60, 'waiting'),
		'left at the bank'     => array($bank, 36 * 60, 'none'),
		'debit under way'      => array(array('status' => 'processing'), 5 * 86400, 'waiting'),
		'voucher'              => array(array('status' => 'requires_action', 'next_action' => array('type' => 'multibanco_display_details')), 3 * 86400, 'waiting'),
		'transfer'             => array(array('status' => 'requires_action', 'next_action' => array('type' => 'display_bank_transfer_instructions')), 9 * 86400, 'waiting'),
		'a step not known yet' => array(array('status' => 'requires_action', 'next_action' => array('type' => 'something_new')), 86400, 'waiting'),
		'refused'              => array(array('status' => 'requires_payment_method', 'last_payment_error' => array('code' => 'card_declined')), 60, 'none'),
		'card not confirmed'   => array(array('status' => 'requires_payment_method'), 60, 'none'),
		'a state not known yet' => array(array('status' => 'something_new'), 60, ''),
		'cancelled'            => array(array('status' => 'canceled'), 60, 'none'),
		'paid'                 => array(array('status' => 'succeeded'), 86400, 'paid'),
		'held'                 => array(array('status' => 'requires_capture'), 86400, 'authorized'),
		'another total'        => array(array('status' => 'succeeded', 'amount' => 9900), 60, 'waiting'),
		'given back'           => array(array('status' => 'succeeded', 'latest_charge' => array('amount_refunded' => 4714, 'refunded' => true)), 60, 'none'),
		'no answer'            => array(null, 86400, ''),
	) as $label => $case) {
		$answer = order_under_payment_test_stripe($case[0], $case[1], $asked);
		pg_assert_same($case[2], $answer['status'], $label);
		pg_assert_same(array(), array_values(preg_grep('/^GET /', $asked, PREG_GREP_INVERT)), $label . ': only read');
		pg_assert_same(in_array($label, array('left at the bank', 'card not confirmed'), true), !empty($answer['raw']['withdraw']), $label);
	}

	pg_assert_same('none', order_under_payment_test_stripe(null, 60, $asked, 404)['status'], 'not on this account');
	pg_assert_same('', order_under_payment_test_stripe(null, 60, $asked, 401)['status'], 'the keys are refused');
}

function test_order_under_payment_paypal_answers()
{
	$order = array('id' => '42', 'status' => 'incomplete', 'transaction_id' => '5O190127TN364715T', 'payment_method' => 'PayPal Checkout', 'total' => '4714');
	$capture = function ($status, $value = '47.14') {
		return array('status' => 'COMPLETED', 'purchase_units' => array(array('custom_id' => '42', 'payments' => array('captures' => array(
			array('id' => '3C679366HH908993F', 'status' => $status, 'amount' => array('currency_code' => 'USD', 'value' => $value)))))));
	};
	$unit = array('purchase_units' => array(array('custom_id' => '42', 'amount' => array('currency_code' => 'USD', 'value' => '47.14'))));

	foreach (array(
		'on the page'      => array(array('status' => 'PAYER_ACTION_REQUIRED') + $unit, 60, 'waiting'),
		'approved'         => array(array('status' => 'APPROVED') + $unit, 60, 'waiting'),
		'left'             => array(array('status' => 'CREATED') + $unit, 36 * 60, 'none'),
		'under review'     => array($capture('PENDING'), 5 * 86400, 'waiting'),
		'paid'             => array($capture('COMPLETED'), 86400, 'paid'),
		'another total'    => array($capture('COMPLETED', '10.00'), 60, 'waiting'),
		'declined'         => array($capture('DECLINED'), 60, 'none'),
		'given back'       => array($capture('REFUNDED'), 60, 'none'),
		'voided'           => array(array('status' => 'VOIDED') + $unit, 60, 'none'),
		'no answer'        => array(null, 86400, ''),
	) as $label => $case) {
		$asked = array();
		$answer = pg_payment_answer('look', pg_payment_paypal_look_with($order, 4714, array('client_id' => 'a', 'client_secret' => 'b', 'currency' => 'USD', 'mode' => 'test', 'time' => ORDER_UNDER_PAYMENT_NOW), function () use ($case, &$asked) {
			$asked[] = implode(' ', array_filter(func_get_args(), 'is_string'));

			return ($case[0] === null)
				? array('status' => 0, 'body' => null, 'error' => 'timed out', 'errno' => 28)
				: array('status' => 200, 'error' => '', 'errno' => 0, 'body' => $case[0] + array('id' => '5O190127TN364715T', 'create_time' => gmdate('Y-m-d\TH:i:s\Z', ORDER_UNDER_PAYMENT_NOW - $case[1])));
		}, 'token'));
		pg_assert_same($case[2], $answer['status'], $label);
		pg_assert_same(array(), array_values(preg_grep('/POST/', $asked)), $label . ': only read');
	}
}

function test_order_under_payment_iyzico_answers()
{
	$paid = payment_earlier_test_paid();
	$failed = payment_iyzico_test_success(array('paymentStatus' => 'FAILURE', 'fraudStatus' => 0, 'token' => PAYMENT_EARLIER_TOKEN));

	foreach (array(
		array('page', 60, array(PAYMENT_EARLIER_PAGE => $paid, PAYMENT_EARLIER_REPORT => payment_earlier_test_report()), 'paid'),
		array('page', 60, array(PAYMENT_EARLIER_PAGE => payment_earlier_test_refused('5123')), 'waiting'),
		array('page', 60, array(PAYMENT_EARLIER_PAGE => $failed), 'none'),
		array('page', 60, array(PAYMENT_EARLIER_PAGE => payment_silent_test_iyzico_curl()), ''),
		array('bank', 60, array('/payment/detail' => $paid, PAYMENT_EARLIER_REPORT => payment_earlier_test_report()), 'paid'),
		array('bank', 60, array('/payment/detail' => $failed), 'none'),
		array('bank', 86400, array('/payment/detail' => payment_silent_test_iyzico_curl()), ''),
	) as $i => $case) {
		$store = payment_earlier_test_store($case[0], $case[1]);
		$http = payment_iyzico_test_http($case[2]);
		$before = $store->rows;
		$answer = pg_payment_answer('look', pg_payment_iyzico_look_with(payment_earlier_test_order($store->mark), 10714, payment_iyzico_test_settings(), $store->row()));
		pg_assert_same($case[3], $answer['status'], 'case ' . $i . ' ' . $answer['error']);
		pg_assert_same($before, $store->rows, 'case ' . $i . ': its row stays open');

		foreach ($http->posts as $post) {
			pg_assert_same(0, preg_match('#/(cancel|refund)#', (string) json_encode($post['url'] ?? '')), 'case ' . $i . ': nothing is given back');
		}
	}

	$store = payment_earlier_test_store('page', 60);
	payment_iyzico_test_http(array(PAYMENT_EARLIER_PAGE => $paid, PAYMENT_EARLIER_REPORT => payment_earlier_test_report()));
	$answer = pg_payment_answer('look', pg_payment_iyzico_look_with(payment_earlier_test_order($store->mark), 9900, payment_iyzico_test_settings(), $store->row()));
	pg_assert_same('waiting', $answer['status'], 'taken for another total');
}

/* ---------------------------------------------------------------------------
   The question
   --------------------------------------------------------------------------- */

// $GLOBALS['order_under_payment_did'] collects what was done, in order.
function order_under_payment_test_ask($look, $changes = array(), $io = array(), $again = false)
{
	$GLOBALS['order_under_payment_did'] = array();
	$did = function ($what, $answer = null) {
		return function () use ($what, $answer) {
			$GLOBALS['order_under_payment_did'][] = $what;

			return $answer;
		};
	};
	$order = ($changes === null) ? null : $changes + array('id' => '42', 'status' => 'incomplete', 'order_number' => null, 'transaction_id' => 'pi_3Abc', 'payment_method' => 'Credit/Debit Card', 'total' => '4714');

	return pg_order_under_payment(42, $io + array(
		'now'      => ORDER_UNDER_PAYMENT_NOW,
		'lock'     => $did('lock', true),
		'unlock'   => $did('unlock'),
		'order'    => function () use ($order) {
			return $order;
		},
		'look'     => $did('look', pg_payment_answer('look', $look)),
		'earlier'  => $did('earlier', array('answer' => null, 'log' => array())),
		'complete' => $did('complete', array('status' => 'completed', 'order_number' => '1001', 'reason' => '')),
		'record'   => $did('record'),
		'log'      => $did('log'),
		'alert'    => $did('alert'),
		'kept'     => $did('kept', ''),
		'keep'     => $did('keep'),
	), $again);
}

function test_order_under_payment_four_answers()
{
	$did = function () {
		return $GLOBALS['order_under_payment_did'];
	};

	pg_assert_same('free', order_under_payment_test_ask(array('success' => true, 'status' => 'none')));
	pg_assert_same(array('lock', 'kept', 'look', 'keep'), $did(), 'refused: the lock stays for the write');

	pg_assert_same('open', order_under_payment_test_ask(array('success' => true, 'status' => 'waiting')));
	pg_assert_same(array('lock', 'kept', 'look', 'keep', 'unlock'), $did(), 'still open: nothing is ended');

	pg_assert_same('open', order_under_payment_test_ask(array('success' => false, 'unclear' => true, 'error' => 'x')));
	pg_assert_same(array('lock', 'kept', 'look', 'keep', 'unlock'), $did(), 'no answer');

	foreach (array('paid', 'authorized') as $status) {
		pg_assert_same('taken', order_under_payment_test_ask(array('success' => true, 'status' => $status, 'transaction_id' => 'pi_3Abc', 'amount' => 4714, 'log' => array('x'))));
		pg_assert_same(array('lock', 'kept', 'look', 'log', 'complete', 'record', 'unlock'), $did(), $status);
	}
}

function test_order_under_payment_without_a_payment_asks_nobody()
{
	pg_assert_same('free', order_under_payment_test_ask(null, array('transaction_id' => '')));
	pg_assert_same(array('lock'), $GLOBALS['order_under_payment_did']);
	pg_assert_same('free', order_under_payment_test_ask(null, null), 'an order that is gone');

	foreach (array(array('status' => 'complete'), array('order_number' => '1001')) as $changes) {
		pg_assert_same('taken', order_under_payment_test_ask(null, $changes));
		pg_assert_same(array('lock', 'unlock'), $GLOBALS['order_under_payment_did']);
	}
}

// The request that pays the order, or hears of it, holds the lock.
function test_order_under_payment_waits_for_the_request_that_pays()
{
	pg_assert_same('open', order_under_payment_test_ask(null, array(), array('lock' => function () {
		return false;
	})));
	pg_assert_same(array(), $GLOBALS['order_under_payment_did']);
}

// A payment over by the clock is ended at its service first.
function test_order_under_payment_ends_one_that_ran_out()
{
	$over = array('success' => true, 'status' => 'none', 'raw' => array('withdraw' => true));

	pg_assert_same('free', order_under_payment_test_ask($over));
	pg_assert_same(array('lock', 'kept', 'look', 'earlier', 'keep'), $GLOBALS['order_under_payment_did']);

	foreach (array(
		'open'  => array('success' => false, 'unclear' => true, 'error' => 'x'),
		'taken' => array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_3Abc', 'amount' => 4714),
	) as $state => $answer) {
		pg_assert_same($state, order_under_payment_test_ask($over, array(), array('earlier' => function () use ($answer) {
			return array('answer' => pg_payment_answer('earlier', $answer), 'log' => array());
		})), 'paid or unknown in between');
	}
}

function test_order_under_payment_that_cannot_be_completed_stays_closed()
{
	$state = order_under_payment_test_ask(array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_3Abc', 'amount' => 4714), array(), array('complete' => function () {
		return array('status' => 'refused', 'reason' => 'no stock', 'order_number' => '');
	}));
	pg_assert_same('open', $state);
	pg_assert_same(array('lock', 'kept', 'look', 'log', 'alert', 'keep', 'unlock'), $GLOBALS['order_under_payment_did']);
}

// A link opened again and again asks the service once a minute.
function test_order_under_payment_asks_once_a_minute()
{
	$order = array('id' => '42', 'transaction_id' => 'pi_test_' . uniqid());
	$file = pg_order_under_payment_file($order);

	pg_assert_same('', pg_order_under_payment_kept($order, 1000));
	pg_assert_true(pg_order_under_payment_keep($order, 'open', 1000));
	pg_assert_same(array('open', 'open', ''), array(pg_order_under_payment_kept($order, 1000), pg_order_under_payment_kept($order, 1059), pg_order_under_payment_kept($order, 1060)));
	pg_assert_same('', pg_order_under_payment_kept(array('transaction_id' => 'pi_next') + $order, 1001), 'the next payment is asked about');
	pg_assert_same(false, strpos($file, 'pi_test_'), 'the file does not name the payment');
	@unlink($file);

	$kept = array('kept' => function () {
		return 'open';
	});
	pg_assert_same('open', order_under_payment_test_ask(null, array(), $kept));
	pg_assert_same(array('lock', 'unlock'), $GLOBALS['order_under_payment_did']);
	order_under_payment_test_ask(array('success' => true, 'status' => 'none'), array(), $kept, true);
	pg_assert_true(in_array('look', $GLOBALS['order_under_payment_did'], true), 'the visit that has just been to the service');
}

/* ---------------------------------------------------------------------------
   Whose payment, and the doors
   --------------------------------------------------------------------------- */

function test_order_under_payment_visit_that_started_it()
{
	pg_assert_true(pg_order_payment_is_ours(42, array('payment_started' => array(42 => 1))));
	pg_assert_true(pg_order_payment_is_ours(42, array('payment_state' => array('stripe' => array('order_id' => 42)))));
	pg_assert_true(pg_order_payment_is_ours(42, array('pay_with_iyzico_order_id' => '42')));
	pg_assert_true(pg_order_payment_is_ours(42, array('payment_documents' => array('order_id' => 42, 'types' => array()))));

	foreach (array(null, array(), array('order_id' => 42), array('payment_started' => array(43 => 1)), array('payment_state' => array('stripe' => array('order_id' => 43), 'paytr' => 'x'))) as $shop) {
		pg_assert_false(pg_order_payment_is_ours(42, $shop), json_encode($shop));
	}

	pg_assert_false(pg_order_payment_is_ours(0, array('payment_started' => array(0 => 1))));
}

// The sentence names no order, amount or person; the account's own says it is
// the visitor's payment.
function test_order_under_payment_sentences()
{
	pg_assert_true(pg_order_under_payment_sentence(true) !== pg_order_under_payment_sentence(false));
	pg_assert_contains('try again later', pg_order_under_payment_sentence(false));
	pg_assert_contains('try again later', pg_order_under_payment_sentence(true));
}

// A charge of a service nobody can ask: there is no payment to finish, and a
// new cart paid meanwhile would be a second one.
function test_order_under_payment_sentence_of_a_payment_without_an_answer()
{
	$mark = 'unanswered-sage-1798700000';

	pg_assert_contains('do not pay again', pg_order_under_payment_sentence(true, $mark, 1798700301));
	pg_assert_same(pg_order_under_payment_sentence(true), pg_order_under_payment_sentence(true, $mark, 1798700300), 'its request may still run');
	pg_assert_same(pg_order_under_payment_sentence(false), pg_order_under_payment_sentence(false, $mark, 1798700300), 'its request may still run');
	pg_assert_same(pg_order_under_payment_sentence(true), pg_order_under_payment_sentence(true, 'pi_3Abc', 1798786400));
	pg_assert_contains("SELECT user_id, transaction_id FROM orders", (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_under_payment.php'));
}

// Whoever is not signed in to the account reads why the cart is closed, with
// the browser's cookie or by a link alike, and nothing of the payment itself.
function test_order_under_payment_guest_reads_why_an_unanswered_cart_is_closed()
{
	foreach (array('guest', 'account') as $who) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/unanswered_cart_sentence_run.php') . ' ' . $who . ' 2>&1');
		$run = json_decode((string) substr((string) strstr($output, '@@RESULT@@'), 10), true);

		if (!is_array($run) || (strpos($output, '@@RESULT@@') !== 0)) {
			throw new Exception('The helper failed: ' . $output);
		}

		foreach (array('cookie', 'link') as $way) {
			list($opened, $text) = $run['unanswered'][$way];
			pg_assert_same(false, $opened, $who . ', ' . $way);
			pg_assert_same(array(false, pg_order_under_payment_sentence($who === 'account')), $run['going on'][$way], $who . ', ' . $way . ': the payment is going on');

			if ($who === 'account') {
				pg_assert_contains('your payment may have been taken', $text, $way);
				continue;
			}

			pg_assert_contains('the store is checking a payment', $text, $way);
			pg_assert_contains('If you paid', $text, $way);

			foreach (array('right now', 'try again later', 'taken', 'Sage', 'service') as $not) {
				pg_assert_false(strpos($text, $not) !== false, $way . ' does not say: ' . $not);
			}
		}
	}
}

function test_order_under_payment_note_is_said_once()
{
	$session = $_SESSION ?? null;
	$_SESSION = array();
	pg_order_under_payment_note('the link');
	pg_order_under_payment_note('the own cart');
	pg_assert_same(array('the link', ''), array(pg_order_under_payment_note(), pg_order_under_payment_note()));
	$_SESSION['ecommerce']['under_payment_note'] = array('text' => 'old', 'at' => time() - 61);
	pg_assert_same('', pg_order_under_payment_note(), 'a minute later the payment may be settled');
	$_SESSION = $session;
}

// A page being drawn is no form: it writes the billing details of an order
// somebody else is paying only once nothing can come of the payment.
function test_order_under_payment_billing_of_a_drawn_page()
{
	$session = $_SESSION ?? array();
	$_SESSION = array();
	$bill = function ($look) {
		$did = array();
		$wrote = pg_order_under_payment_bill(42, function () use (&$did) {
			$did[] = 'write';
		}, array(
			'lock'   => function () use (&$did) { $did[] = 'lock'; return true; },
			'unlock' => function () use (&$did) { $did[] = 'unlock'; },
			'order'  => function () { return array('id' => '42', 'status' => 'incomplete', 'order_number' => null, 'transaction_id' => 'pi_3Abc', 'payment_method' => 'Credit/Debit Card', 'total' => '4714'); },
			'look'   => function () use ($look) { return pg_payment_answer('look', $look); },
			'kept'   => function () { return ''; },
			'keep'   => function () { return true; },
			'let_go' => function () { return true; },
			'mine'   => function () { return pg_order_payment_is_ours(42, $_SESSION['ecommerce'] ?? array()); },
		));

		return array($wrote, $did);
	};

	pg_assert_same(array(false, array('lock', 'unlock')), $bill(array('success' => true, 'status' => 'waiting')));
	pg_assert_same(array(false, array('lock', 'unlock')), $bill(array('success' => false)), 'no answer');
	pg_assert_same(array(true, array('lock', 'write', 'unlock')), $bill(array('success' => true, 'status' => 'none')));

	pg_order_payment_started_here(42);
	pg_assert_same(array(true, array('write')), $bill(array('success' => true, 'status' => 'waiting')), 'the visit that pays');
	$_SESSION = $session;
}

function test_order_under_payment_every_door_asks()
{
	$read = function ($file, $from = '') {
		$code = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		return ($from === '') ? $code : substr($code, (int) strpos($code, $from));
	};

	foreach (array(
		array('includes/fn/cart_link_owner.php', 'function pg_cart_link_open(', 'pg_order_under_payment_door(', "['order_id'] = \$order_id"),
		array('includes/fn/cart_saved.php', 'function pg_cart_saved_open_own(', 'pg_order_under_payment_door(', "['order_id'] = \$order_id"),
		array('includes/fn/cart_saved.php', 'function pg_cart_saved_open()', 'if (!$opened)', 'pg_stock_hold_release_left('),
		array('includes/fn/widgets_express_order.php', 'function _eo_restore_cart_from_reference_code(', 'pg_order_under_payment_door(', "['order_id'] = \$new_oid"),
		array('order_history_retrieve_order.php', '', 'pg_order_under_payment_door(', 'UPDATE ship_tos'),
		array('connect_user_to_order.php', '', 'pg_order_under_payment_may_bind(', '"UPDATE orders'),
		array('includes/fn/ecommerce.php', 'function initialize_order(', 'pg_order_under_payment_may_bind(', 'UPDATE orders SET user_id'),
		array('includes/fn/widgets_cart.php', 'function pg_express_order_tax_pass(', 'pg_order_under_payment_bill(', 'UPDATE orders SET billing_country'),
		array('includes/fn/vat_checkout.php', 'function pg_vat_order_recheck(', 'pg_order_under_payment_bill(', 'pg_vat_order_write('),
		array('includes/workspace/changes.php', 'function ws_change_write_order(', 'pg_order_under_payment(', "'po_number', 'custom_field_1', 'custom_field_2') as"),
	) as $door) {
		$code = $read($door[0], $door[1]);
		$ask = strpos($code, $door[2]);
		pg_assert_true(($ask !== false) && ($ask < strpos($code, $door[3])), $door[0] . ' ' . $door[1]);
	}

	pg_assert_contains('pg_order_under_payment_visit($posted_order, $_GET);', $read('init.php'));
	pg_assert_contains('pg_order_payment_started_here(', $read('includes/payments/driver.php'));
}

// A form sent while the service has the money completes the order there and
// then, receipt and points and stock with it: init.php asks only once what a
// receipt is printed with is defined. Before, the request ended in the middle
// of the completion and the order stood complete without the rest.
function test_order_under_payment_is_asked_once_prices_can_be_printed()
{
	$code = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/init.php');
	$asked = strpos($code, 'pg_order_under_payment_visit(');

	pg_assert_true($asked !== false);

	foreach (array('VISITOR_CURRENCY_CODE_FOR_OUTPUT', 'VISITOR_CURRENCY_SYMBOL', 'VISITOR_CURRENCY_EXCHANGE_RATE', 'VISITOR_MARKET_ID', 'VISITOR_MARKET_ROUNDING') as $name) {
		pg_assert_true(strrpos($code, "define('" . $name . "'") < $asked, $name);
	}
}

// Each driver that can be asked what became of an earlier payment can be
// asked without anything being ended.
function test_order_under_payment_every_driver_can_only_look()
{
	foreach (array('stripe', 'paypal', 'paytr', 'iyzico', 'pay_with_iyzico') as $driver) {
		pg_assert_true(function_exists('pg_payment_' . $driver . '_look'), $driver);
	}

	pg_assert_same(array('paid', 'authorized', 'waiting', 'none'), pg_payment_operation_statuses('look'));
}
