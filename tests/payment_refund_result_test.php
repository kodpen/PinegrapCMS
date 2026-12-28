<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a refund's own name at the payment service (orders row key
 * refund_key) and for refund_result(), which asks what became of a refund
 * whose answer was lost and never sends one: the shared reading
 * (pg_payment_refund_found()) and each driver's question, with stand-ins for
 * the services.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

foreach (array('stripe', 'paypal', 'paytr', 'iyzico') as $payment_refund_result_driver) {
	require_once(PG_FUNCTIONS_DIR . '/includes/payments/' . $payment_refund_result_driver . '.php');
}

pg_payment_iyzico_sdk();

if (!class_exists('PaymentRefundResultHttp', false)) {
	// Stands in for iyzico's HTTP client.
	class PaymentRefundResultHttp implements \Iyzipay\HttpClient
	{
		public $body = '';
		public $calls = array();

		public function get($url) { return $this->answer('GET', $url, ''); }
		public function getV2($url, $header) { return $this->answer('GET', $url, ''); }
		public function post($url, $header, $content) { return $this->answer('POST', $url, $content); }
		public function put($url, $header, $content) { return $this->answer('PUT', $url, $content); }
		public function delete($url, $header, $content = null) { return $this->answer('DELETE', $url, $content); }

		private function answer($method, $url, $content)
		{
			$this->calls[] = array('method' => $method, 'url' => $url, 'content' => json_decode((string) $content, true));

			return $this->body;
		}
	}
}

function payment_refund_result_test_key()
{
	return str_repeat('a1', 20);
}

function payment_refund_result_test_sent($changes = array())
{
	return array_merge(array('key' => payment_refund_result_test_key(), 'amount' => 2000, 'at' => 1766700000), $changes);
}

// A caller for Stripe, PayPal or PayTR that answers from a list by the
// path's (PayTR: the endpoint's) name and keeps each call's arguments.
function payment_refund_result_test_http($answers)
{
	$GLOBALS['payment_refund_result_calls'] = array();

	return function () use ($answers) {
		$arguments = func_get_args();
		$GLOBALS['payment_refund_result_calls'][] = $arguments;

		foreach ($answers as $name => $answer) {
			foreach ($arguments as $argument) {
				if (is_string($argument) && (substr($argument, -strlen($name)) === $name)) {
					return array('status' => $answer[0], 'body' => $answer[1], 'error' => $answer[2] ?? '', 'errno' => 0);
				}
			}
		}

		return array('status' => 0, 'body' => null, 'error' => 'Timed out', 'errno' => 28);
	};
}

function payment_refund_result_test_methods()
{
	$methods = array();

	foreach ($GLOBALS['payment_refund_result_calls'] as $call) {
		foreach ($call as $argument) {
			if (in_array($argument, array('GET', 'POST'), true)) {
				$methods[] = $argument;
			}
		}
	}

	return $methods;
}

/* ---------------------------------------------------------------------------
   The shared reading
   --------------------------------------------------------------------------- */

function test_payment_refund_result_is_an_operation_of_the_contract()
{
	pg_assert_same(2, pg_payment_operations()['refund_result'] ?? null);
	pg_assert_same(array('refunded', 'pending', 'failed', 'none'), pg_payment_operation_statuses('refund_result'));

	foreach (array('stripe', 'paypal', 'paytr', 'iyzico', 'pay_with_iyzico') as $driver) {
		pg_assert_true(pg_payment_can($driver, 'refund_result'), $driver);
	}
}

function test_payment_refund_result_reads_the_refund_by_its_own_name()
{
	$key = payment_refund_result_test_key();
	$ours = array('key' => $key, 'amount' => 2000, 'state' => 'refunded', 'reference' => 're_1', 'at' => 1766700005);
	$cases = array(
		'made'                          => array(array($ours), 'refunded', 're_1'),
		'on its way'                    => array(array(array('state' => 'pending') + $ours), 'pending', 're_1'),
		'made, and it failed there'     => array(array(array('state' => 'failed') + $ours), 'failed', 're_1'),
		'no refund at all'              => array(array(), 'none', ''),
		'another refund of the store'   => array(array(array('key' => str_repeat('b2', 20)) + $ours), 'none', ''),
		'one by hand of another amount' => array(array(array('key' => '', 'amount' => 500) + $ours), 'none', ''),
		'one by hand from before'       => array(array(array('key' => '', 'at' => 1766600000) + $ours), 'none', ''),
		'one by hand that failed'       => array(array(array('key' => '', 'state' => 'failed') + $ours), 'none', ''),
		'ours in two parts'             => array(array(array('amount' => 1500) + $ours, array('amount' => 500, 'reference' => 're_2') + $ours), 'refunded', 're_1'),
	);

	foreach ($cases as $label => $case) {
		$answer = pg_payment_answer('refund_result', pg_payment_refund_found(payment_refund_result_test_sent(), $case[0]));
		pg_assert_same(array(true, $case[1], $case[2]), array($answer['success'], $answer['status'], $answer['refund_reference']), $label);
	}
}

// Whatever cannot be told apart is left to a person.
function test_payment_refund_result_does_not_guess()
{
	$ours = array('key' => payment_refund_result_test_key(), 'amount' => 2000, 'state' => 'refunded', 'reference' => 're_1', 'at' => 1766700005);
	$cases = array(
		'one by hand of the same amount since'       => array(array('key' => '') + $ours),
		'the same, with no time given'               => array(array('key' => '', 'at' => null) + $ours),
		'one without a name and an amount'           => array(array('key' => '', 'amount' => null) + $ours),
		'ours with another amount'                   => array(array('amount' => 1000) + $ours),
		'ours with a state that says nothing'        => array(array('state' => '') + $ours),
		'one part of ours made and the other failed' => array(array('amount' => 1000) + $ours, array('amount' => 1000, 'state' => 'failed') + $ours),
	);

	foreach ($cases as $label => $refunds) {
		$answer = pg_payment_answer('refund_result', pg_payment_refund_found(payment_refund_result_test_sent(), $refunds));
		pg_assert_same(array(false, true), array($answer['success'], $answer['unclear']), $label);
	}

	$cut = pg_payment_answer('refund_result', pg_payment_refund_found(payment_refund_result_test_sent(), array(), false));
	pg_assert_same(true, $cut['unclear'], 'a list that is not whole does not say that there is none');

	$nameless = pg_payment_answer('refund_result', pg_payment_refund_found(payment_refund_result_test_sent(array('key' => '')), array(array('key' => '') + $ours)));
	pg_assert_same(true, $nameless['unclear'], 'a refund sent without a name is never found by the empty one');
}

/* ---------------------------------------------------------------------------
   Stripe
   --------------------------------------------------------------------------- */

function payment_refund_result_test_stripe_settings()
{
	return array('publishable_key' => 'pk_test_1', 'secret_key' => 'sk_test_1', 'link' => false, 'currency' => 'try', 'capture' => 'automatic', 'locale' => 'en');
}

function test_payment_refund_result_stripe()
{
	$key = payment_refund_result_test_key();
	$order = array('id' => '5', 'transaction_id' => 'pi_3Abc', 'refunded_amount' => '0', 'refund_key' => $key);
	$settings = payment_refund_result_test_stripe_settings();

	pg_payment_stripe_refund_with($order, 2000, $settings, payment_refund_result_test_http(array('/v1/refunds' => array(200, array('id' => 're_1', 'status' => 'succeeded', 'amount' => 2000)))));
	$call = $GLOBALS['payment_refund_result_calls'][0];
	pg_assert_same('pg-refund-' . $key, $call[4], 'the idempotency key');
	pg_assert_same(array('order_id' => '5', 'refund_key' => $key), $call[3]['metadata'], 'and the name it is found by');

	$ask = function ($body, $status = 200, $changes = array()) use ($order, $settings) {
		return pg_payment_answer('refund_result', pg_payment_stripe_refund_result_with($changes + $order, payment_refund_result_test_sent(), $settings,
			payment_refund_result_test_http(array('/v1/refunds' => array($status, $body)))));
	};
	$refund = array('id' => 're_1', 'status' => 'succeeded', 'amount' => 2000, 'currency' => 'try', 'created' => 1766700005, 'metadata' => array('refund_key' => $key));

	$made = $ask(array('object' => 'list', 'has_more' => false, 'data' => array($refund)));
	pg_assert_same(array('refunded', 're_1', 2000), array($made['status'], $made['refund_reference'], $made['amount']));
	pg_assert_same(array('GET'), payment_refund_result_test_methods(), 'it only asks');
	pg_assert_same(array('payment_intent' => 'pi_3Abc', 'limit' => 100), $GLOBALS['payment_refund_result_calls'][0][3]);

	$ask(array('object' => 'list', 'has_more' => false, 'data' => array()), 200, array('transaction_id' => 'ch_1Old'));
	pg_assert_same('ch_1Old', $GLOBALS['payment_refund_result_calls'][0][3]['charge'] ?? null, 'a classic charge');

	foreach (array('pending' => 'pending', 'failed' => 'failed', 'canceled' => 'failed') as $status => $expected) {
		pg_assert_same($expected, $ask(array('object' => 'list', 'has_more' => false, 'data' => array(array('status' => $status) + $refund)))['status'], $status);
	}

	pg_assert_same('none', $ask(array('object' => 'list', 'has_more' => false, 'data' => array()))['status']);
	pg_assert_same(true, $ask(array('object' => 'list', 'has_more' => true, 'data' => array()))['unclear'], 'more refunds than one page');
	pg_assert_same(true, $ask(array('object' => 'list', 'has_more' => false, 'data' => array(array('status' => 'requires_action') + $refund)))['unclear'], 'it waits for the customer');
	pg_assert_same(true, $ask(array('error' => array('message' => 'No.')), 500)['unclear'], 'no answer');
	pg_assert_same(true, $ask(array('hello' => 'proxy'))['unclear'], 'not a list');

	// Yen are Stripe's whole units, hundredths in the store.
	$yen = pg_payment_answer('refund_result', pg_payment_stripe_refund_result_with($order, payment_refund_result_test_sent(array('amount' => 100000)), array('currency' => 'jpy') + $settings,
		payment_refund_result_test_http(array('/v1/refunds' => array(200, array('object' => 'list', 'has_more' => false, 'data' => array(array('amount' => 1000, 'currency' => 'jpy') + $refund)))))));
	pg_assert_same(array('refunded', 100000), array($yen['status'], $yen['amount']));
}

/* ---------------------------------------------------------------------------
   PayPal
   --------------------------------------------------------------------------- */

function test_payment_refund_result_paypal()
{
	$key = payment_refund_result_test_key();
	$order = array('id' => '5', 'transaction_id' => '3C679366HH908993F', 'refunded_amount' => '0', 'refund_key' => $key);
	$settings = array('client_id' => 'id', 'client_secret' => 'secret', 'mode' => 'sandbox', 'currency' => 'EUR', 'locale' => 'en');
	$token = array('/v1/oauth2/token' => array(200, array('access_token' => 'T', 'token_type' => 'Bearer')));

	pg_payment_paypal_refund_with($order, 2000, $settings, payment_refund_result_test_http($token + array('/refund' => array(201, array('id' => '1JU08902781691411', 'status' => 'COMPLETED')))));
	$calls = $GLOBALS['payment_refund_result_calls'];
	$last = json_encode(end($calls), JSON_UNESCAPED_SLASHES);
	pg_assert_contains('PayPal-Request-Id: pg-refund-' . $key, $last, 'the idempotency key');
	pg_assert_contains('custom_id', $last);
	pg_assert_same(2, substr_count($last, $key), 'and the name it is found by');

	$capture = array('/v2/payments/captures/3C679366HH908993F' => array(200, array('id' => '3C679366HH908993F', 'status' => 'PARTIALLY_REFUNDED', 'supplementary_data' => array('related_ids' => array('order_id' => '5O190127TN364715T')))));
	$refund = array('id' => '1JU08902781691411', 'status' => 'COMPLETED', 'amount' => array('currency_code' => 'EUR', 'value' => '20.00'), 'custom_id' => $key, 'create_time' => gmdate('Y-m-d\TH:i:s\Z', 1766700005));
	$ask = function ($refunds, $answers = array()) use ($order, $settings, $token, $capture) {
		$paypal_order = array('id' => '5O190127TN364715T', 'status' => 'COMPLETED', 'purchase_units' => array(array('payments' => array('captures' => array(array('id' => '3C679366HH908993F')), 'refunds' => $refunds))));

		return pg_payment_answer('refund_result', pg_payment_paypal_refund_result_with($order, payment_refund_result_test_sent(), $settings,
			payment_refund_result_test_http($answers + $token + $capture + array('/v2/checkout/orders/5O190127TN364715T' => array(200, $paypal_order)))));
	};

	$made = $ask(array($refund));
	pg_assert_same(array('refunded', '1JU08902781691411', 2000), array($made['status'], $made['refund_reference'], $made['amount']));
	pg_assert_same(array('POST', 'GET', 'GET'), payment_refund_result_test_methods(), 'the token, then it only asks');

	foreach (array('PENDING' => 'pending', 'FAILED' => 'failed', 'CANCELLED' => 'failed') as $status => $expected) {
		pg_assert_same($expected, $ask(array(array('status' => $status) + $refund))['status'], $status);
	}

	pg_assert_same('none', $ask(array())['status']);
	pg_assert_same(true, $ask(array(array_diff_key($refund, array('custom_id' => 1))))['unclear'], 'one of the same amount without a name');
	pg_assert_same(true, $ask(array(), array('/v2/checkout/orders/5O190127TN364715T' => array(404, array('name' => 'RESOURCE_NOT_FOUND'))))['unclear'], 'PayPal no longer has the order');
	pg_assert_same(true, $ask(array(), array('/v2/payments/captures/3C679366HH908993F' => array(200, array('id' => '3C679366HH908993F', 'status' => 'REFUNDED'))))['unclear'], 'the capture names no order');
	pg_assert_same(true, $ask(array(), array('/v1/oauth2/token' => array(500, null)))['unclear'], 'no token');
}

/* ---------------------------------------------------------------------------
   PayTR
   --------------------------------------------------------------------------- */

function test_payment_refund_result_paytr()
{
	$key = payment_refund_result_test_key();
	$order = array('id' => '42', 'transaction_id' => 'PG42T1761730000', 'refund_key' => $key);
	$settings = array('merchant_id' => '100', 'merchant_key' => 'KEY', 'merchant_salt' => 'SALT', 'currency' => 'TRY', 'time' => 1766700000);
	$name = 'PG42R' . $key;

	$answer = pg_payment_paytr_refund_with($order, 2000, $settings, payment_refund_result_test_http(array('refund' => array(200, array('status' => 'success', 'return_amount' => '20.00')))));
	pg_assert_same(array($name, $name), array($GLOBALS['payment_refund_result_calls'][0][0]['reference_no'], $answer['refund_reference']));
	pg_assert_true(strlen('PG' . str_repeat('9', 10) . 'R' . $key) <= 64, 'PayTR takes at most 64 characters');

	$ask = function ($body, $status = 200) use ($order, $settings) {
		return pg_payment_answer('refund_result', pg_payment_paytr_refund_result_with($order, payment_refund_result_test_sent(), $settings,
			payment_refund_result_test_http(array('status' => array($status, $body)))));
	};
	$known = array('status' => 'success', 'payment_total' => '123.50', 'currency' => 'TL');

	$made = $ask($known + array('returns' => array(array('return_amount' => '20.00', 'reference_no' => $name))));
	pg_assert_same(array('refunded', $name, 2000), array($made['status'], $made['refund_reference'], $made['amount']));
	pg_assert_same('status', $GLOBALS['payment_refund_result_calls'][0][1], 'it only asks');
	pg_assert_same(1, count($GLOBALS['payment_refund_result_calls']));

	pg_assert_same('none', $ask($known + array('returns' => array()))['status']);
	pg_assert_same('none', $ask($known)['status'], 'no refund was made of the payment');
	pg_assert_same(true, $ask($known + array('returns' => array(array('return_amount' => '20.00'))))['unclear'], 'one of the same amount without a name');
	pg_assert_same(true, $ask(array('status' => 'error', 'err_no' => '004'))['unclear'], 'PayTR does not know the payment');
	pg_assert_same(true, $ask(null, 502)['unclear'], 'no answer');
	pg_assert_same(true, $ask($known + array('returns' => 'none'))['unclear'], 'a list that cannot be read');
}

/* ---------------------------------------------------------------------------
   iyzico
   --------------------------------------------------------------------------- */

function test_payment_refund_result_iyzico()
{
	$key = payment_refund_result_test_key();
	$order = array('id' => '5', 'transaction_id' => '24680', 'refund_key' => $key);
	$settings = array('api_key' => 'k', 'secret_key' => 's', 'mode' => 'sandbox', 'currency' => 'TRY') + pg_payment_iyzico_settings();
	$http = new PaymentRefundResultHttp();
	\Iyzipay\ApiResource::setHttpClient($http);

	$http->body = json_encode(array('status' => 'success', 'paymentId' => '24680'));
	pg_payment_iyzico_refund_with($order, 2000, $settings);
	pg_assert_same($key, $http->calls[0]['content']['conversationId'] ?? null, 'the name it is found by; iyzico takes no idempotency key');

	$ask = function ($body) use ($order, $settings, $http) {
		$http->calls = array();
		$http->body = is_string($body) ? $body : json_encode($body);

		return pg_payment_answer('refund_result', pg_payment_iyzico_refund_result_with($order, payment_refund_result_test_sent(), $settings));
	};
	$payment = function ($refunds, $cancels = array()) {
		return array('status' => 'success', 'payments' => array(array('paymentId' => 24680, 'cancels' => $cancels, 'itemTransactions' => array(array('refunds' => $refunds), array('refunds' => array())))));
	};
	$refund = array('refundTxId' => 991, 'refundPrice' => 20.0, 'refundStatus' => 1, 'refundConversationId' => $key);

	$made = $ask($payment(array($refund)));
	pg_assert_same(array('refunded', '991', 2000), array($made['status'], $made['refund_reference'], $made['amount']));
	pg_assert_same(array('GET'), array_column($http->calls, 'method'), 'it only asks');
	pg_assert_contains('/v2/reporting/payment/details?paymentId=24680', $http->calls[0]['url']);

	pg_assert_same('refunded', $ask($payment(array(array('refundPrice' => 12.5) + $refund, array('refundPrice' => 7.5) + $refund)))['status'], 'one refund over two lines');
	pg_assert_same('refunded', $ask($payment(array(), array(array('refundId' => 5, 'refundPrice' => 20.0, 'refundStatus' => 1, 'cancelConversationId' => $key))))['status'], 'given back on the day of the payment');
	pg_assert_same('none', $ask($payment(array()))['status']);
	pg_assert_same(true, $ask($payment(array(array('refundStatus' => 0) + $refund)))['unclear'], 'a state iyzico does not explain');
	pg_assert_same(true, $ask($payment(array(array_diff_key($refund, array('refundConversationId' => 1)))))['unclear']);
	pg_assert_same(true, $ask(array('status' => 'success', 'payments' => array()))['unclear'], 'iyzico does not list the payment');
	pg_assert_same(true, $ask(array('status' => 'failure', 'errorMessage' => 'No.'))['unclear']);
	pg_assert_same(true, $ask('<html>502</html>')['unclear'], 'not iyzico\'s JSON');
}
