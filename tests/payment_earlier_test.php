<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a buyer who pays an order again whose earlier payment nobody
 * heard of (includes/fn/payment_earlier.php, the iyzico drivers' earlier()):
 * iyzico is asked about it first, by what the store kept, and it pays the
 * order, is given back, is let go or stops the new payment. No service is
 * reached: the stand-in of payment_iyzico_test.php answers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/payments/iyzico.php');
require_once(__DIR__ . '/payment_iyzico_test.php');
require_once(__DIR__ . '/payment_unanswered_test.php');

const PAYMENT_EARLIER_TOKEN = '8c1f0a52-7a0e-4f0e-9c3a-0d6f2f5b1a77';
const PAYMENT_EARLIER_REPORT = '/v2/reporting/payment/details';
const PAYMENT_EARLIER_PAGE = '/payment/iyzipos/checkoutform/auth/ecom/detail';

/* ---------------------------------------------------------------------------
   Fixtures
   --------------------------------------------------------------------------- */

// The database: one order and the rows its payments were started with.
class PaymentEarlierTestStore
{
	public $mark = '';
	public $rows = array();
	public $refuse = false;

	public function wait()
	{
		return array(
			'start' => function ($order, $mark) {
				if ($this->refuse || ($this->mark !== (string) $order['transaction_id'])) {
					return false;
				}

				$this->mark = $mark;

				return true;
			},
			'end'   => function ($order_id, $mark) {
				if ($this->mark !== $mark) {
					return false;
				}

				$this->mark = '';

				return true;
			},
			'close' => function ($key, $order_id, $unasked = false) {
				if (!isset($this->rows[$key]) || ($this->rows[$key]['payment_id'] === 'closed') || ($unasked && ($this->rows[$key]['payment_id'] !== null))) {
					return false;
				}

				$this->rows[$key]['payment_id'] = 'closed';

				return true;
			},
		);
	}

	public function keep()
	{
		return function ($row) {
			$this->rows[(string) $row['conversation_id']] = $row + array('payment_id' => null, 'age' => 60);
		};
	}

	public function row()
	{
		return function ($key, $order_id) {
			return isset($this->rows[$key]) ? $this->rows[$key] : null;
		};
	}
}

function payment_earlier_test_order($mark)
{
	return array('status' => 'incomplete', 'transaction_id' => $mark) + payment_iyzico_test_order();
}

// An order sent away with a payment of the given kind, $age seconds ago.
function payment_earlier_test_store($kind, $age = 60, $row = array())
{
	$store = new PaymentEarlierTestStore();
	$key = ($kind === 'page') ? PAYMENT_EARLIER_TOKEN : '555666777';
	$store->mark = pg_payment_iyzico_mark($kind, $key, '1023');
	$store->rows[$key] = $row + array('payment_id' => null, 'base_total_cents' => '10714', 'installment_charge_cents' => '0', 'age' => (string) $age);

	return $store;
}

function payment_earlier_test_paid($changes = array())
{
	return payment_iyzico_test_success($changes + array(
		'paymentId' => '24680', 'paymentStatus' => 'SUCCESS', 'fraudStatus' => 1, 'cardAssociation' => 'MASTER_CARD', 'lastFourDigits' => '0008',
		'installment' => 1, 'paidPrice' => 107.14, 'currency' => 'TRY', 'basketId' => '1023', 'token' => PAYMENT_EARLIER_TOKEN));
}

function payment_earlier_test_report($changes = array())
{
	return payment_iyzico_test_success(array('payments' => array($changes + array('paymentId' => '24680', 'paymentConversationId' => '555666777', 'paymentStatus' => 1, 'paymentRefundStatus' => 'NOT_REFUNDED', 'cancels' => array()))));
}

function payment_earlier_test_refused($code, $message = 'refused')
{
	return array('status' => 'failure', 'errorCode' => $code, 'errorMessage' => $message);
}

function payment_earlier_test_ask($store, $answers, &$http = null, $amount = 10714, $context = array(), $settings = array())
{
	$http = payment_iyzico_test_http($answers);

	return pg_payment_answer('earlier', pg_payment_iyzico_earlier_with(payment_earlier_test_order($store->mark), $amount, $context,
		payment_iyzico_test_settings($settings), $store->row(), $store->wait()));
}

function payment_earlier_test_kinds($paid, $more = array())
{
	return array(
		'card' => array('/payment/detail' => $paid) + $more,
		'bank' => array('/payment/detail' => $paid) + $more,
		'page' => array(PAYMENT_EARLIER_PAGE => $paid) + $more,
	);
}

function payment_earlier_test_is_unclear($answer, $label)
{
	pg_assert_false($answer['success'], $label);
	pg_assert_true($answer['unclear'], $label . ': the staff are told');
	pg_assert_same(lang('No answer came from the payment service, so your payment may have been taken. Please do not pay again before the store has checked it.'), $answer['error'], $label);
	pg_assert_contains('#438', end($answer['log']), $label);
}

/* ---------------------------------------------------------------------------
   The mark and who is asked
   --------------------------------------------------------------------------- */

function test_payment_earlier_mark()
{
	foreach (array(
		'iyzico-card-123456789-1023'          => array('card', 123456789, '1023'),
		'iyzico-bank-123456789-booking-17'    => array('bank', '123456789', 'booking-17'),
		'iyzico-page-' . PAYMENT_EARLIER_TOKEN => array('page', PAYMENT_EARLIER_TOKEN, ''),
	) as $mark => $parts) {
		pg_assert_same($mark, pg_payment_iyzico_mark($parts[0], $parts[1], $parts[2]));
		pg_assert_same(array('kind' => $parts[0], 'key' => (string) $parts[1], 'basket_id' => $parts[2]), pg_payment_iyzico_mark_parts($mark));
		pg_assert_true(strlen($mark) <= 50, 'orders.transaction_id holds it');
	}

	pg_assert_same('', pg_payment_iyzico_mark('page', str_repeat('a', 60)), 'never cut short');

	foreach (array('', '24680', 'pi_1Old', 'PG438T1790000000', 'iyzico-', 'iyzico-card-x-1', null, array()) as $other) {
		pg_assert_same(null, pg_payment_iyzico_mark_parts($other));
	}
}

function test_payment_earlier_driver_is_told_by_the_payment_itself()
{
	$order = array('status' => 'incomplete', 'payment_method' => 'Credit/Debit Card');

	foreach (array('iyzico-card-123456789-1' => 'iyzico', 'iyzico-bank-123456789-1' => 'iyzico', 'iyzico-page-abc' => 'pay_with_iyzico', 'pi_1Old' => 'stripe',
		'' => '', '24680' => '', 'PG438T1790000000' => 'paytr', '5O190127TN364715T' => '') as $payment => $driver) {
		pg_assert_same($driver, pg_payment_earlier_driver(array('transaction_id' => (string) $payment) + $order), (string) $payment);
	}

	pg_assert_same('paypal', pg_payment_earlier_driver(array('status' => 'incomplete', 'payment_method' => 'PayPal Checkout', 'transaction_id' => '5O190127TN364715T')));
	pg_assert_same('', pg_payment_earlier_driver(array('status' => 'complete', 'transaction_id' => 'pi_1Old')), 'a placed order is left alone');
	pg_assert_same('', pg_payment_earlier_driver(null));
}

function test_payment_earlier_whoever_takes_the_payment_now()
{
	$asked = array();
	$ask = function ($transaction_id, $key, $answer, $changed = true) use (&$asked) {
		$asked = array();

		return pg_payment_earlier(payment_earlier_test_order($transaction_id) + array('payment_method' => ''), 10714, $key, array('pay_with_iyzico' => array('token' => 't')), array(
			'call'   => function ($driver, $args) use (&$asked, $answer) {
				$asked[] = array($driver, $args[1], $args[2]);

				return pg_payment_answer('earlier', $answer);
			},
			'change' => function ($id, $from, $to) use (&$asked, $changed) {
				$asked[] = array($id, $from, $to);

				return $changed;
			},
		));
	};

	// The shop has Stripe now, or the buyer pays by bank transfer.
	foreach (array('stripe', 'iyzico', 'pay_with_iyzico', '') as $key) {
		$result = $ask('iyzico-page-t', $key, array('success' => true, 'status' => 'paid', 'transaction_id' => '24680', 'amount' => 10714));
		pg_assert_same('pay_with_iyzico', $result['driver'], $key);
		pg_assert_same('Pay With Iyzico', $result['method'], $key);
		pg_assert_same('24680', $result['answer']['transaction_id'], $key);
		pg_assert_same(array(array('pay_with_iyzico', 10714, array('driver' => $key, 'state' => array('token' => 't')))), $asked, $key);
	}

	$result = $ask('iyzico-bank-123456789-1', 'stripe', array('success' => true, 'status' => 'none', 'log' => array('gone')));
	pg_assert_same(null, $result['answer']);
	pg_assert_same('', $result['order']['transaction_id'], 'the next payment starts from nothing');
	pg_assert_same(array('gone'), $result['log']);
	pg_assert_same(array(438, 'iyzico-bank-123456789-1', ''), $asked[1]);

	// Another request let it go first: that one starts the new payment.
	$result = $ask('iyzico-bank-123456789-1', 'iyzico', array('success' => true, 'status' => 'none'), false);
	pg_assert_same(pg_payment_wait_busy_sentence(), $result['answer']['error']);

	// The return may still come: what the visit keeps for it stays.
	$result = $ask('iyzico-page-t', 'iyzico', array('success' => false, 'error' => 'x'));
	pg_assert_same(array('token' => 't'), $result['answer']['state']);

	// Stripe asks about its own in authorize(); for any other it is asked here.
	pg_assert_same(null, $ask('pi_1Old', 'stripe', array())['answer']);
	pg_assert_same(array(), $asked);
	$result = $ask('pi_1Old', 'iyzico', array('success' => true, 'status' => 'none'));
	pg_assert_same('stripe', $asked[0][0]);
	pg_assert_same('pi_1Old', $result['order']['transaction_id'], 'a late message of Stripe still finds the order');
}

/* ---------------------------------------------------------------------------
   What iyzico says of it
   --------------------------------------------------------------------------- */

function test_payment_earlier_taken_payment_pays_the_order()
{
	foreach (payment_earlier_test_kinds(payment_earlier_test_paid(), array(PAYMENT_EARLIER_REPORT => payment_earlier_test_report())) as $kind => $answers) {
		// However long ago, and for a bank's payment also after its return got no answer.
		foreach (array(60, 90000) as $age) {
			$store = payment_earlier_test_store($kind, $age, array('payment_id' => ''));
			$answer = payment_earlier_test_ask($store, $answers, $http);

			pg_assert_true($answer['success'], $kind);
			pg_assert_same('paid', $answer['status'], $kind);
			pg_assert_same('24680', $answer['transaction_id'], $kind);
			pg_assert_same(10714, $answer['amount'], $kind);
			pg_assert_contains('not charged again', $answer['log'][0], $kind);
			pg_assert_same(array(array_keys($answers)[0], PAYMENT_EARLIER_REPORT), array_column($http->posts, 'path'), $kind . ': only questions');
		}
	}

	// Only what the store kept is asked with.
	$store = payment_earlier_test_store('card');
	payment_earlier_test_ask($store, array('/payment/detail' => payment_earlier_test_paid(), PAYMENT_EARLIER_REPORT => payment_earlier_test_report()), $http);
	pg_assert_same('555666777', $http->posts[0]['body']['paymentConversationId']);
	pg_assert_false(isset($http->posts[0]['body']['paymentId']));
}

function test_payment_earlier_instalments_are_paid_as_they_were_taken()
{
	$store = payment_earlier_test_store('card', 60, array('installment_charge_cents' => '300'));
	$answer = payment_earlier_test_ask($store, array('/payment/detail' => payment_earlier_test_paid(array('installment' => 3, 'paidPrice' => 110.14)), PAYMENT_EARLIER_REPORT => payment_earlier_test_report()));
	pg_assert_same(11014, $answer['amount']);
	pg_assert_same(3, $answer['installments']);

	$store = payment_earlier_test_store('page');
	$answer = payment_earlier_test_ask($store, array(PAYMENT_EARLIER_PAGE => payment_earlier_test_paid(array('installment' => 3, 'paidPrice' => 112.00)), PAYMENT_EARLIER_REPORT => payment_earlier_test_report()));
	pg_assert_same(11200, $answer['amount'], 'the page added its own charge');
}

function test_payment_earlier_protected_currency()
{
	$settings = array('protected_currency' => 'USD', 'protected_rate' => 0.025);
	$answers = array('/payment/detail' => payment_earlier_test_paid(array('paidPrice' => 2.68, 'currency' => 'USD')), PAYMENT_EARLIER_REPORT => payment_earlier_test_report());
	$answer = payment_earlier_test_ask(payment_earlier_test_store('card'), $answers, $http, 10714, array(), $settings);
	pg_assert_same('paid', $answer['status']);
	pg_assert_same(10714, $answer['amount'], 'the order keeps its own total');

	payment_earlier_test_is_unclear(payment_earlier_test_ask(payment_earlier_test_store('card'), $answers), 'the protected currency was switched off meanwhile');
}

function test_payment_earlier_another_payment_is_neither_taken_nor_given_back()
{
	foreach (array(
		'another basket'   => array('basketId' => '77'),
		'another amount'   => array('paidPrice' => 99.00),
		'another currency' => array('currency' => 'USD'),
		'no payment id'    => array('paymentId' => null),
	) as $label => $changes) {
		foreach (array('card', 'bank') as $kind) {
			$answer = payment_earlier_test_ask(payment_earlier_test_store($kind), array('/payment/detail' => payment_earlier_test_paid($changes), '/payment/cancel' => payment_iyzico_test_success()), $http);
			payment_earlier_test_is_unclear($answer, $kind . ' ' . $label);
			pg_assert_same(array('/payment/detail'), array_column($http->posts, 'path'), $label);
		}
	}

	foreach (array(array('token' => 'another'), array('currency' => 'EUR'), array('paidPrice' => 50.00)) as $changes) {
		$answer = payment_earlier_test_ask(payment_earlier_test_store('page'), array(PAYMENT_EARLIER_PAGE => payment_earlier_test_paid($changes)), $http);
		payment_earlier_test_is_unclear($answer, 'page');
		pg_assert_same(1, count($http->posts));
	}
}

function test_payment_earlier_payment_for_another_total_is_given_back()
{
	foreach (payment_earlier_test_kinds(payment_earlier_test_paid(), array(PAYMENT_EARLIER_REPORT => payment_earlier_test_report())) as $kind => $answers) {
		$store = payment_earlier_test_store($kind);
		$answer = payment_earlier_test_ask($store, $answers + array('/payment/cancel' => payment_iyzico_test_success(array('paymentId' => '24680'))), $http, 12000);
		pg_assert_same('none', $answer['status'], $kind . ': the new payment goes on');
		pg_assert_same('closed', reset($store->rows)['payment_id'], $kind);
		pg_assert_same('/payment/cancel', end($http->posts)['path'], $kind);
		pg_assert_same('24680', end($http->posts)['body']['paymentId'], $kind);

		// The next day iyzico refuses the cancel: the whole amount is refunded.
		$answer = payment_earlier_test_ask(payment_earlier_test_store($kind), $answers + array(
			'/payment/cancel'       => payment_earlier_test_refused('5093'),
			'/v2/payment/refund'    => payment_iyzico_test_success(array('paymentId' => '24680')),
		), $http, 12000);
		pg_assert_same('none', $answer['status'], $kind . ': refunded');
		pg_assert_same('107.14', (string) end($http->posts)['body']['price'], $kind);
	}
}

function test_payment_earlier_payment_that_cannot_be_given_back_stops_the_new_one()
{
	$answers = array('/payment/detail' => payment_earlier_test_paid(), PAYMENT_EARLIER_REPORT => payment_earlier_test_report());
	$cases = array(
		'both refused'        => array(array('/payment/cancel' => payment_earlier_test_refused('5093'), '/v2/payment/refund' => payment_earlier_test_refused('5094')), true),
		'cancel not answered' => array(array('/payment/cancel' => payment_silent_test_iyzico_curl()), false),
		'cancel unreadable'   => array(array('/payment/cancel' => '<html>502</html>'), false),
	);

	foreach ($cases as $label => $case) {
		$store = payment_earlier_test_store('card');
		$answer = payment_earlier_test_ask($store, $answers + $case[0], $http, 12000);
		pg_assert_false($answer['success'], $label);
		pg_assert_true($answer['unclear'], $label . ': the staff are told');
		pg_assert_contains('could not be given back automatically', $answer['error'], $label);
		pg_assert_contains('MANUAL REFUND REQUIRED', end($answer['log']), $label);
		pg_assert_contains('#438', end($answer['log']), $label);
		pg_assert_same(null, $store->rows['555666777']['payment_id'], $label . ': the wait goes on');
		pg_assert_same($case[1], in_array('/v2/payment/refund', array_column($http->posts, 'path'), true), $label . ': a refund only after a cancel iyzico refused');
	}
}

function test_payment_earlier_payment_given_back_at_iyzico_is_over()
{
	foreach (array(array('paymentRefundStatus' => 'TOTALLY_REFUNDED'), array('paymentRefundStatus' => 'PARTIALLY_REFUNDED'), array('cancels' => array(array('refundId' => '1')))) as $changes) {
		foreach (array(10714, 12000) as $amount) {
			$answer = payment_earlier_test_ask(payment_earlier_test_store('card'), array('/payment/detail' => payment_earlier_test_paid(), PAYMENT_EARLIER_REPORT => payment_earlier_test_report($changes)), $http, $amount);
			pg_assert_same('none', $answer['status']);
			pg_assert_same(2, count($http->posts));
		}
	}
}

function test_payment_earlier_refused_payment_is_let_go()
{
	foreach (payment_earlier_test_kinds(payment_earlier_test_paid(array('paymentStatus' => 'FAILURE'))) as $kind => $answers) {
		$store = payment_earlier_test_store($kind);
		pg_assert_same('none', payment_earlier_test_ask($store, $answers)['status'], $kind);
		pg_assert_same('closed', reset($store->rows)['payment_id'], $kind);
	}

	pg_assert_same('none', payment_earlier_test_ask(payment_earlier_test_store('card'), array('/payment/detail' => payment_earlier_test_paid(array('fraudStatus' => -1))))['status'], 'rejected as fraud');
}

function test_payment_earlier_no_answer_starts_nothing()
{
	$lost = payment_silent_test_iyzico_lost() + array(
		'never reached'  => payment_silent_test_iyzico_curl(7, 'Failed to connect'),
		'refused keys'   => payment_earlier_test_refused('1001'),
		'signature'      => payment_earlier_test_refused('1000'),
		'system error'   => payment_earlier_test_refused('100001'),
	);

	foreach (array('card', 'bank', 'page') as $kind) {
		foreach ($lost as $label => $body) {
			foreach (array(60, 90000) as $age) {
				$store = payment_earlier_test_store($kind, $age);
				$answer = payment_earlier_test_ask($store, array('/payment/detail' => $body, PAYMENT_EARLIER_PAGE => $body), $http, 10714, array('state' => array('kept' => 1)));
				payment_earlier_test_is_unclear($answer, $kind . ' ' . $label);
				pg_assert_same(array('kept' => 1), $answer['state'], $kind . ' ' . $label);
				pg_assert_same(null, reset($store->rows)['payment_id'], $kind . ' ' . $label . ': the wait is kept');
			}

			// Taken, but whether it was given back is not said.
			$answer = payment_earlier_test_ask(payment_earlier_test_store($kind), array('/payment/detail' => payment_earlier_test_paid(), PAYMENT_EARLIER_PAGE => payment_earlier_test_paid(), PAYMENT_EARLIER_REPORT => $body));
			payment_earlier_test_is_unclear($answer, $kind . ' report ' . $label);
		}
	}

	$answer = payment_earlier_test_ask(payment_earlier_test_store('card'), array(), $http, 10714, array(), array('api_key' => ''));
	payment_earlier_test_is_unclear($answer, 'no keys');
	pg_assert_same(0, count($http->posts));
}

function test_payment_earlier_bank_page_left_open_is_withdrawn()
{
	foreach (array(
		'at the bank'     => array('/payment/detail' => payment_earlier_test_paid(array('paymentStatus' => 'INIT_THREEDS'))),
		'back from it'    => array('/payment/detail' => payment_earlier_test_paid(array('paymentStatus' => 'CALLBACK_THREEDS'))),
		'not known there' => array('/payment/detail' => payment_earlier_test_refused('5087'), PAYMENT_EARLIER_REPORT => payment_iyzico_test_success(array('payments' => array()))),
	) as $label => $answers) {
		// The store never asked iyzico to take it: closed, it never will.
		$store = payment_earlier_test_store('bank');
		pg_assert_same('none', payment_earlier_test_ask($store, $answers)['status'], $label);
		pg_assert_same('closed', $store->rows['555666777']['payment_id'], $label . ': a late return finds the row taken');

		// It was asked, and the answer was lost: iyzico may still be at it.
		foreach (array('', '24680') as $sent) {
			payment_earlier_test_is_unclear(payment_earlier_test_ask(payment_earlier_test_store('bank', 60, array('payment_id' => $sent)), $answers), $label . ' sent');
			pg_assert_same('none', payment_earlier_test_ask(payment_earlier_test_store('bank', 3000, array('payment_id' => $sent)), $answers)['status'], $label . ' long ago');
		}
	}
}

function test_payment_earlier_direct_payment_iyzico_does_not_know()
{
	$empty = payment_iyzico_test_success(array('payments' => array()));
	$answers = array('/payment/detail' => payment_earlier_test_refused('5087'), PAYMENT_EARLIER_REPORT => $empty);
	payment_earlier_test_is_unclear(payment_earlier_test_ask(payment_earlier_test_store('card'), $answers), 'it may still be under way');
	pg_assert_same('none', payment_earlier_test_ask(payment_earlier_test_store('card', 3000), $answers)['status'], 'it never arrived');

	// Another refusal does not say that there is none.
	payment_earlier_test_is_unclear(payment_earlier_test_ask(payment_earlier_test_store('card', 3000), array('/payment/detail' => payment_earlier_test_refused('5002'), PAYMENT_EARLIER_REPORT => $empty)), 'the question was refused');
}

function test_payment_earlier_report_finds_what_the_detail_does_not()
{
	$http = null;
	$store = payment_earlier_test_store('card');
	$answers = array('/payment/detail' => payment_earlier_test_refused('5002'), PAYMENT_EARLIER_REPORT => payment_earlier_test_report());
	payment_earlier_test_is_unclear(payment_earlier_test_ask($store, $answers, $http), 'the detail never answers');
	pg_assert_same('24680', $http->posts[2]['body']['paymentId'], 'asked by the id the report gave');

	$answers[PAYMENT_EARLIER_REPORT] = payment_earlier_test_report(array('paymentConversationId' => '1'));
	payment_earlier_test_ask($store, $answers, $http);
	pg_assert_same(2, count($http->posts), 'a line of another conversation is not looked at');
}

function test_payment_earlier_open_page()
{
	$state = array('token' => PAYMENT_EARLIER_TOKEN, 'page_url' => 'https://sandbox-ode.iyzico.com/?token=x', 'base_total_cents' => 10714);
	$unpaid = array(PAYMENT_EARLIER_PAGE => payment_earlier_test_refused('5115'));
	$again = array('driver' => 'pay_with_iyzico', 'state' => $state);

	// The same way and total: the same page, not a second one.
	$store = payment_earlier_test_store('page');
	$answer = payment_earlier_test_ask($store, $unpaid, $http, 10714, $again);
	pg_assert_same('redirect', $answer['status']);
	pg_assert_same($state['page_url'], $answer['redirect_url']);
	pg_assert_same($store->mark, $answer['transaction_id']);
	pg_assert_same($state, $answer['state']);
	pg_assert_same(1, count($http->posts));

	foreach (array(
		'another method'       => array(10714, array('driver' => 'iyzico', 'state' => $state), $unpaid, 60),
		'another total'        => array(12000, $again, $unpaid, 60),
		'another visit'        => array(10714, array('driver' => 'pay_with_iyzico', 'state' => array()), $unpaid, 60),
		'about to end'         => array(10714, $again, $unpaid, 1700),
		'at the bank from it'  => array(10714, $again, array(PAYMENT_EARLIER_PAGE => payment_earlier_test_paid(array('paymentStatus' => 'INIT_THREEDS'))), 60),
	) as $label => $case) {
		$store = payment_earlier_test_store('page', $case[3]);
		$answer = payment_earlier_test_ask($store, $case[2], $http, $case[0], $case[1]);
		pg_assert_false($answer['success'], $label);
		pg_assert_false($answer['unclear'], $label . ': nothing for the staff');
		$until = time() - $case[3] + pg_payment_iyzico_open_seconds();
		pg_assert_true((strpos($answer['error'], date('H:i', $until)) !== false) || (strpos($answer['error'], date('H:i', $until - 1)) !== false), $label . ': until when: ' . $answer['error']);
		pg_assert_same($case[1]['state'], $answer['state'], $label . ': the page may still bring the buyer back');
		pg_assert_same(null, $store->rows[PAYMENT_EARLIER_TOKEN]['payment_id'], $label);

		// Its time is over.
		pg_assert_same('none', payment_earlier_test_ask(payment_earlier_test_store('page', 2200), $case[2], $http, $case[0], $case[1])['status'], $label . ' over');
	}
}

/* ---------------------------------------------------------------------------
   The payments keep and let go of their mark
   --------------------------------------------------------------------------- */

function payment_earlier_test_authorize($store, $answers, &$http, $payment = array())
{
	$http = payment_iyzico_test_http($answers);

	return pg_payment_answer('authorize', pg_payment_iyzico_authorize_with(payment_earlier_test_order(''), 10714, payment_iyzico_test_payment($payment), payment_iyzico_test_settings(), $store->keep(), $store->wait()));
}

function test_payment_earlier_direct_payment_leaves_its_mark_before_it_is_sent()
{
	// Nobody answers: the order remembers what to ask about.
	$store = new PaymentEarlierTestStore();
	$answer = payment_earlier_test_authorize($store, array('/payment/auth' => payment_silent_test_iyzico_curl()), $http);
	pg_assert_true($answer['unclear']);
	pg_assert_same('iyzico-card-' . $http->posts[0]['body']['conversationId'] . '-1023', $store->mark);
	pg_assert_same(10714, reset($store->rows)['base_total_cents']);

	// The second try finds the first one's payment.
	$conversation = (string) $http->posts[0]['body']['conversationId'];
	$answer = payment_earlier_test_ask($store, array('/payment/detail' => payment_earlier_test_paid(), PAYMENT_EARLIER_REPORT => payment_earlier_test_report()), $http);
	pg_assert_same('24680', $answer['transaction_id']);
	pg_assert_same($conversation, $http->posts[0]['body']['paymentConversationId']);

	// Refused: nothing to remember.
	foreach (array(payment_earlier_test_refused('10051'), payment_earlier_test_paid(array('fraudStatus' => -1)), payment_silent_test_iyzico_curl(7)) as $refused) {
		$store = new PaymentEarlierTestStore();
		pg_assert_false(payment_earlier_test_authorize($store, array('/payment/auth' => $refused), $http)['success']);
		pg_assert_same('', $store->mark);
		pg_assert_same('closed', reset($store->rows)['payment_id']);
	}

	// Another request paid meanwhile: iyzico is not asked at all.
	$store = new PaymentEarlierTestStore();
	$store->refuse = true;
	$answer = payment_earlier_test_authorize($store, array('/payment/auth' => payment_earlier_test_paid()), $http);
	pg_assert_same(pg_payment_wait_busy_sentence(), $answer['error']);
	pg_assert_same(array(), $http->posts);
}

function test_payment_earlier_redirects_name_the_payment()
{
	$store = new PaymentEarlierTestStore();
	$answer = payment_earlier_test_authorize($store, array('/payment/3dsecure/initialize' => payment_iyzico_test_success(array('threeDSHtmlContent' => base64_encode('<form></form>')))), $http, array('threeds' => true));
	pg_assert_same('redirect', $answer['status']);
	pg_assert_same($store->mark, $answer['transaction_id'], 'the order keeps it with its total and method');
	pg_assert_same('bank', pg_payment_iyzico_mark_parts($store->mark)['kind']);

	$http = payment_iyzico_test_http(array('/payment/pay-with-iyzico/initialize' => payment_iyzico_test_success(array('token' => PAYMENT_EARLIER_TOKEN, 'payWithIyzicoPageUrl' => 'https://sandbox-ode.iyzico.com/?token=x'))));
	$store = new PaymentEarlierTestStore();
	$answer = pg_payment_answer('authorize', pg_payment_pay_with_iyzico_authorize_with(payment_earlier_test_order(''), 10714, payment_iyzico_test_payment(), payment_iyzico_test_settings(), $store->keep(), $store->wait()));
	pg_assert_same('iyzico-page-' . PAYMENT_EARLIER_TOKEN, $answer['transaction_id']);
	pg_assert_same($store->mark, $answer['transaction_id']);
	pg_assert_same(10714, $store->rows[PAYMENT_EARLIER_TOKEN]['base_total_cents']);
}

function test_payment_earlier_return_lets_go_only_of_what_is_over()
{
	$return = function ($store, $answers) {
		payment_iyzico_test_http($answers);
		$row = array('id' => '1', 'order_id' => '438') + $store->rows['555666777'];

		return pg_payment_answer('complete', pg_payment_iyzico_complete_with(payment_earlier_test_order($store->mark), 10714,
			array('conversationId' => '555666777', 'paymentId' => '24680', 'status' => 'success', 'mdStatus' => '1'), array(), payment_iyzico_test_settings(),
			function () use ($row) {
				return $row;
			}, function () {
				return true;
			}, null, $store->wait()));
	};

	$store = payment_earlier_test_store('bank');
	pg_assert_false($return($store, array('/payment/3dsecure/auth' => payment_earlier_test_refused('10051')))['success']);
	pg_assert_same('', $store->mark, 'refused at the first request');

	$store = payment_earlier_test_store('bank', 60, array('payment_id' => ''));
	$mark = $store->mark;
	pg_assert_false($return($store, array('/payment/3dsecure/auth' => payment_earlier_test_refused('10051')))['success']);
	pg_assert_same($mark, $store->mark, 'an earlier request got no answer: iyzico is asked at the next try');

	$store = payment_earlier_test_store('bank');
	pg_assert_true($return($store, array('/payment/3dsecure/auth' => payment_silent_test_iyzico_curl()))['unclear']);
	pg_assert_same($mark, $store->mark, 'nobody knows');

	$page = function ($store, $answer) {
		payment_iyzico_test_http(array(PAYMENT_EARLIER_PAGE => $answer));

		return pg_payment_answer('complete', pg_payment_pay_with_iyzico_complete_with(payment_earlier_test_order($store->mark), 10714, array('token' => PAYMENT_EARLIER_TOKEN),
			array('token' => PAYMENT_EARLIER_TOKEN, 'order_id' => 438, 'base_total_cents' => 10714, 'conversation_id' => 5), payment_iyzico_test_settings(), $store->wait()));
	};

	$store = payment_earlier_test_store('page');
	pg_assert_same(array(), $page($store, payment_earlier_test_paid(array('paymentStatus' => 'FAILURE')))['state']);
	pg_assert_same('', $store->mark);

	$store = payment_earlier_test_store('page');
	pg_assert_same(PAYMENT_EARLIER_TOKEN, $page($store, payment_earlier_test_paid(array('paymentStatus' => 'INIT_THREEDS')))['state']['token'], 'the page can still be paid');
	pg_assert_true($store->mark !== '');
}

/* ---------------------------------------------------------------------------
   Every way to pay asks first
   --------------------------------------------------------------------------- */

function test_payment_earlier_is_asked_before_every_way_to_pay()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php');
	$asked = strpos($source, 'pg_payment_earlier($payment_order');
	pg_assert_true(($asked !== false) && ($asked < strpos($source, "pg_payment_call(\$payment_driver, 'authorize'")));
	pg_assert_true($asked < strpos($source, "if ((\$nonrecurring_transaction == TRUE) && (\$payment_driver === ''))"), 'the gateways without a driver too');
	pg_assert_true(strpos($source, 'pg_payment_order_lock($payment_order_id)') < $asked);

	// A form's fee and a booking's deposit offer the hosted card and the
	// drivers with a switch of their own, none of iyzico's.
	pg_assert_false(isset(pg_payment_driver_methods()['Pay With Iyzico']));
	pg_assert_false(pg_payment_can('iyzico', 'hosted_fields'));
}

function test_payment_earlier_mark_is_no_payment_in_the_panel()
{
	$panel = pg_payment_provider_panel(array('payment_method' => 'Pay With Iyzico', 'transaction_id' => 'iyzico-page-' . PAYMENT_EARLIER_TOKEN), 'Iyzipay', 'live');
	pg_assert_same('https://merchant.iyzipay.com/dashboard', $panel['url']);
	pg_assert_same('https://merchant.iyzipay.com/transactions/24680', pg_payment_provider_panel(array('payment_method' => 'Pay With Iyzico', 'transaction_id' => '24680'), 'Iyzipay', 'live')['url']);
}
