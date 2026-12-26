<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the PayTR driver (includes/payments/paytr.php): the get-token
 * hash, the amount in kuruş, the iframe page, the callback's hash check and
 * its "OK" answer, the refund request and how its answers are read, and what payment_callback.php does with a PayTR message
 * (includes/payments/callback.php). PayTR is never called: a stand-in
 * answers the get-token request.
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
require_once(PG_FUNCTIONS_DIR . '/includes/payments/callback.php');

function payment_paytr_test_settings($changes = array())
{
	return array_merge(array(
		'merchant_id'   => '123456',
		'merchant_key'  => 'KEYkey',
		'merchant_salt' => 'SALTsalt',
		'test_mode'     => '0',
		'currency'      => 'TRY',
		'lang'          => 'tr',
		'ok_url'        => 'https://shop.example.com/receipt',
		'fail_url'      => 'https://shop.example.com/checkout',
		'time'          => 1761730000,
	), $changes);
}

function payment_paytr_test_order()
{
	return array(
		'id'                    => '42',
		'billing_first_name'    => 'Ayşe',
		'billing_last_name'     => 'Yılmaz',
		'billing_address_1'     => 'Atatürk Cad. 1',
		'billing_address_2'     => '',
		'billing_city'          => 'Kadıköy',
		'billing_state'         => 'İstanbul',
		'billing_country'       => 'TR',
		'billing_phone_number'  => '05551234567',
		'billing_email_address' => 'ayse@example.com',
	);
}

function payment_paytr_test_payment()
{
	return array(
		'ip'    => '88.230.1.2',
		'lines' => array(
			array('short_description' => 'Mug', 'price' => '5000', 'quantity' => '2'),
			array('short_description' => 'Free sample', 'price' => '0', 'quantity' => '1'),
			array('short_description' => '', 'product_name' => 'SKU-9', 'price' => '2350', 'quantity' => '1'),
		),
	);
}

// Stands in for PayTR's get-token API and keeps what it was sent.
function payment_paytr_test_http($status, $body)
{
	$GLOBALS['payment_paytr_test_sent'] = null;

	return function ($fields) use ($status, $body) {
		$GLOBALS['payment_paytr_test_sent'] = $fields;

		return array('status' => $status, 'body' => $body, 'error' => ($status === 0) ? 'Connection timed out' : '');
	};
}

// Stands in for PayTR's refund API and keeps the fields and the endpoint.
function payment_paytr_test_refund_http($response)
{
	$GLOBALS['payment_paytr_test_sent'] = null;

	return function ($fields, $endpoint) use ($response) {
		$GLOBALS['payment_paytr_test_sent'] = array('fields' => $fields, 'endpoint' => $endpoint);

		return $response + array('status' => 200, 'body' => null, 'error' => '', 'errno' => 0);
	};
}

function payment_paytr_test_refund_order($changes = array())
{
	return array_merge(array('id' => '42', 'transaction_id' => 'PG42T1761730000', 'payment_method' => 'PayTR'), $changes);
}

function payment_paytr_test_callback($changes = array(), $key = 'KEYkey', $salt = 'SALTsalt')
{
	$post = array_merge(array(
		'merchant_oid'   => 'PG42T1761730000',
		'status'         => 'success',
		'total_amount'   => '12350',
		'payment_amount' => '12350',
		'currency'       => 'TL',
		'test_mode'      => '0',
		'payment_type'   => 'card',
	), $changes);

	if (!isset($changes['hash'])) {
		$post['hash'] = pg_payment_paytr_callback_hash($post, $key, $salt);
	}

	return http_build_query($post);
}

function test_payment_paytr_amount_in_kurus()
{
	pg_assert_same('12350', pg_payment_paytr_amount(12350));
	pg_assert_same('12350', pg_payment_paytr_amount(12349.6), 'rounded, not truncated');
	pg_assert_same('', pg_payment_paytr_amount(0));
	pg_assert_same('', pg_payment_paytr_amount(-100));
}

function test_payment_paytr_currencies()
{
	pg_assert_same('TL', pg_payment_paytr_currency('try'));
	pg_assert_same('EUR', pg_payment_paytr_currency('EUR'));
	pg_assert_same('', pg_payment_paytr_currency('JPY'));
	pg_assert_same('TRY', pg_payment_paytr_currency_iso('TL'));
	pg_assert_same('USD', pg_payment_paytr_currency_iso('usd'));
	pg_assert_same('', pg_payment_paytr_currency_iso('XYZ'));
}

function test_payment_paytr_merchant_oid()
{
	pg_assert_same('PG42T1761730000', pg_payment_paytr_merchant_oid(42, 1761730000));
	pg_assert_true(pg_payment_paytr_oid_valid('PG42T1761730000'));
	pg_assert_false(pg_payment_paytr_oid_valid('42'), 'an order id is not a merchant_oid');
	pg_assert_false(pg_payment_paytr_oid_valid('PG42T17-61'));
	pg_assert_false(pg_payment_paytr_oid_valid(array()));
}

// PayTR's formula, fixed values: merchant_id, user_ip, merchant_oid, email,
// payment_amount, user_basket, no_installment, max_installment, currency,
// test_mode, then the salt; HMAC-SHA256 with the key, base64.
function test_payment_paytr_token_hash()
{
	$fields = array(
		'merchant_id'     => '123456',
		'user_ip'         => '88.230.1.2',
		'merchant_oid'    => 'PG42T1761730000',
		'email'           => 'ayse@example.com',
		'payment_amount'  => '12350',
		'user_basket'     => 'BASKET',
		'no_installment'  => '1',
		'max_installment' => '0',
		'currency'        => 'TL',
		'test_mode'       => '0',
	);

	pg_assert_same('t0lmI2Kq84zDwiknGfMiixihjklqeFxRafq0SUMtl+0=', pg_payment_paytr_token_hash($fields, 'KEYkey', 'SALTsalt'));
}

// With instalments allowed: no_installment 0 and the most instalments go
// into the same hash.
function test_payment_paytr_token_hash_with_installments()
{
	$fields = array(
		'merchant_id'     => '123456',
		'user_ip'         => '88.230.1.2',
		'merchant_oid'    => 'PG42T1761730000',
		'email'           => 'ayse@example.com',
		'payment_amount'  => '12350',
		'user_basket'     => 'BASKET',
		'no_installment'  => '0',
		'max_installment' => '6',
		'currency'        => 'TL',
		'test_mode'       => '0',
	);

	pg_assert_same('ctJc5iaGVh7bqlicHij9ADagMdnaH71vAub4W5IU7QE=', pg_payment_paytr_token_hash($fields, 'KEYkey', 'SALTsalt'));
}

function test_payment_paytr_max_installment()
{
	foreach (array('' => 0, '0' => 0, '1' => 0, '2' => 2, '12' => 12, '13' => 0, ' 6 ' => 6, '6x' => 0, '-3' => 0) as $value => $count) {
		pg_assert_same($count, pg_payment_paytr_max_installment((string) $value), 'setting "' . $value . '"');
	}

	pg_assert_same(0, pg_payment_paytr_max_installment(null));
	pg_assert_same(range(1, 12), array_keys(pg_payment_paytr_installment_options()), 'a single payment, then 2 to 12');

	$field = null;

	foreach (pg_payment_paytr_fields() as $candidate) {
		if ($candidate['name'] === 'max_installment') {
			$field = $candidate;
		}
	}

	pg_assert_same('select', $field['type']);
	pg_assert_same('1', $field['default'], 'a single payment until the store chooses');
}

// The store allows up to 6 instalments: PayTR is told so and the token
// covers it; the amount sent stays the order's total.
function test_payment_paytr_authorize_offers_installments()
{
	foreach (array('6' => array('0', '6'), '1' => array('1', '0'), '0' => array('1', '0')) as $setting => $expected) {
		$http = payment_paytr_test_http(200, array('status' => 'success', 'token' => 'abc123TOKEN'));
		$answer = pg_payment_answer('authorize', pg_payment_paytr_authorize_with(payment_paytr_test_order(), 12350, payment_paytr_test_payment(), payment_paytr_test_settings(array('max_installment' => pg_payment_paytr_max_installment($setting))), $http));
		$sent = $GLOBALS['payment_paytr_test_sent'];

		pg_assert_true($answer['success']);
		pg_assert_same(12350, $answer['amount']);
		pg_assert_same($expected, array($sent['no_installment'], $sent['max_installment']), 'setting ' . $setting);
		pg_assert_same('12350', $sent['payment_amount']);
		pg_assert_same(pg_payment_paytr_token_hash($sent, 'KEYkey', 'SALTsalt'), $sent['paytr_token']);
	}
}

function test_payment_paytr_callback_hash()
{
	$post = array('merchant_oid' => 'PG42T1761730000', 'status' => 'success', 'total_amount' => '12350');

	pg_assert_same('tl8yyhHbrxadXXM5YoFRjWSEwnbM7BOJTEOjHvhp+rg=', pg_payment_paytr_callback_hash($post, 'KEYkey', 'SALTsalt'));
}

function test_payment_paytr_basket()
{
	$basket = json_decode(base64_decode(pg_payment_paytr_basket(payment_paytr_test_payment()['lines'])), true);

	pg_assert_same(array(array('Mug', '50.00', 2), array('SKU-9', '23.50', 1)), $basket, 'lines without a price are left out');
}

function test_payment_paytr_authorize_frames_the_payment_page()
{
	$http = payment_paytr_test_http(200, array('status' => 'success', 'token' => 'abc123TOKEN'));
	$answer = pg_payment_answer('authorize', pg_payment_paytr_authorize_with(payment_paytr_test_order(), 12350, payment_paytr_test_payment(), payment_paytr_test_settings(), $http));
	$sent = $GLOBALS['payment_paytr_test_sent'];

	pg_assert_true($answer['success']);
	pg_assert_same('redirect', $answer['status']);
	pg_assert_same('PG42T1761730000', $answer['transaction_id'], 'the order keeps the merchant_oid');
	pg_assert_same(12350, $answer['amount']);
	pg_assert_contains('src="https://www.paytr.com/odeme/guvenli/abc123TOKEN"', $answer['html']);
	pg_assert_same(array('PG42T1761730000', 12350), array(pg_payment_started_order_values($answer, 12350)['transaction_id'], pg_payment_started_order_values($answer, 12350)['total']));

	pg_assert_same('12350', $sent['payment_amount']);
	pg_assert_same('TL', $sent['currency']);
	pg_assert_same('1', $sent['no_installment']);
	pg_assert_same('0', $sent['max_installment']);
	pg_assert_same('Ayşe Yılmaz', $sent['user_name']);
	pg_assert_same('https://shop.example.com/receipt', $sent['merchant_ok_url']);
	pg_assert_same('https://shop.example.com/checkout', $sent['merchant_fail_url']);
	pg_assert_same(pg_payment_paytr_token_hash($sent, 'KEYkey', 'SALTsalt'), $sent['paytr_token']);
}

// PayTR takes at most 60 letters of the name: a longer one is cut there,
// between two letters, never inside a Turkish one.
function test_payment_paytr_authorize_cuts_the_name_between_letters()
{
	$order = array_merge(payment_paytr_test_order(), array(
		'billing_first_name' => str_repeat('a', 58),
		'billing_last_name'  => 'şb',
	));
	$http = payment_paytr_test_http(200, array('status' => 'success', 'token' => 'abc123TOKEN'));
	pg_payment_paytr_authorize_with($order, 12350, payment_paytr_test_payment(), payment_paytr_test_settings(), $http);
	$sent = $GLOBALS['payment_paytr_test_sent'];

	pg_assert_same(str_repeat('a', 58) . ' ş', $sent['user_name'], 'the name keeps its 60th letter whole');
	pg_assert_true(mb_check_encoding($sent['user_name'], 'UTF-8'), 'it stays UTF-8');
}

// PayTR takes at most 400 letters of the address. A longer one is not cut:
// the customer is told before anything is sent.
function test_payment_paytr_authorize_refuses_an_address_over_the_limit()
{
	$order = array_merge(payment_paytr_test_order(), array(
		'billing_address_1' => str_repeat('ğ', 255),
		'billing_address_2' => str_repeat('k', 400 - 255 - strlen('  Kadikoy Istanbul TR')),
	));
	$http = payment_paytr_test_http(200, array('status' => 'success', 'token' => 'abc123TOKEN'));
	$GLOBALS['payment_paytr_test_sent'] = null;
	pg_payment_paytr_authorize_with($order, 12350, payment_paytr_test_payment(), payment_paytr_test_settings(), $http);

	pg_assert_same($order['billing_address_1'] . ' ' . $order['billing_address_2'] . ' Kadıköy İstanbul TR', $GLOBALS['payment_paytr_test_sent']['user_address'], '400 letters go whole');

	$order['billing_address_2'] .= 'k';
	$GLOBALS['payment_paytr_test_sent'] = null;
	$answer = pg_payment_paytr_authorize_with($order, 12350, payment_paytr_test_payment(), payment_paytr_test_settings(), $http);

	pg_assert_false($answer['success']);
	pg_assert_contains('billing address', $answer['error']);
	pg_assert_contains('400', $answer['error']);
	pg_assert_same(null, $GLOBALS['payment_paytr_test_sent'], 'nothing reaches PayTR');
}

function test_payment_paytr_authorize_refusals()
{
	$http = payment_paytr_test_http(200, array('status' => 'success', 'token' => 'abc'));

	$answer = pg_payment_paytr_authorize_with(payment_paytr_test_order(), 12350, payment_paytr_test_payment(), payment_paytr_test_settings(array('merchant_salt' => '')), $http);
	pg_assert_false($answer['success']);
	pg_assert_same(null, $GLOBALS['payment_paytr_test_sent'], 'no call without the keys');

	$answer = pg_payment_paytr_authorize_with(payment_paytr_test_order(), 12350, payment_paytr_test_payment(), payment_paytr_test_settings(array('currency' => 'JPY')), $http);
	pg_assert_false($answer['success'], 'a currency PayTR does not take');

	$answer = pg_payment_answer('authorize', pg_payment_paytr_authorize_with(payment_paytr_test_order(), 12350, payment_paytr_test_payment(), payment_paytr_test_settings(), payment_paytr_test_http(200, array('status' => 'failed', 'reason' => 'paytr_token gonderilmedi veya gecersiz'))));
	pg_assert_false($answer['success']);
	pg_assert_contains('paytr_token gonderilmedi', $answer['log'][0]);

	$answer = pg_payment_answer('authorize', pg_payment_paytr_authorize_with(payment_paytr_test_order(), 12350, payment_paytr_test_payment(), payment_paytr_test_settings(), payment_paytr_test_http(0, null)));
	pg_assert_false($answer['success']);
	pg_assert_contains('could not be reached', $answer['log'][0]);
}

function test_payment_paytr_notify_success()
{
	$answer = pg_payment_answer('notify', pg_payment_paytr_notify_with(payment_paytr_test_callback(), payment_paytr_test_settings()));

	pg_assert_true($answer['success']);
	pg_assert_same('paid', $answer['status']);
	pg_assert_same('PG42T1761730000', $answer['transaction_id']);
	pg_assert_same(array('id' => 0, 'transaction_id' => 'PG42T1761730000'), pg_payment_notify_order_terms($answer));
	pg_assert_same(12350, $answer['amount']);
	pg_assert_same('TRY', $answer['raw']['currency']);
	pg_assert_same('OK', $answer['reply']);
}

// A payment PayTR confirms for the incomplete order that keeps its
// merchant_oid, for its total, in the store's currency, completes the order;
// the answer is the plain "OK" PayTR needs.
function test_payment_paytr_notify_completes_the_incomplete_order()
{
	$answer = pg_payment_answer('notify', pg_payment_paytr_notify_with(payment_paytr_test_callback(), payment_paytr_test_settings()));
	$order = array('id' => '42', 'status' => 'incomplete', 'transaction_id' => 'PG42T1761730000', 'payment_method' => 'PayTR', 'total' => '12350', 'paid_at' => 0);

	$outcome = pg_payment_notify_outcome('paytr', $answer, $order, 'TRY');
	pg_assert_same('complete', $outcome['status']);
	pg_assert_true($outcome['complete']);
	pg_assert_same('OK', pg_payment_callback_reply($answer, $outcome));

	$outcome = pg_payment_notify_outcome('paytr', $answer, array('total' => '12000') + $order, 'TRY');
	pg_assert_same('alerted', $outcome['status'], 'another amount');
	pg_assert_same('OK', pg_payment_callback_reply($answer, $outcome), 'taken: PayTR need not send it again');

	$answer['raw']['attempt_started'] = 'yes';
	$outcome = pg_payment_notify_outcome('paytr', $answer, array('transaction_id' => 'PG42T1761720000') + $order, 'TRY');
	pg_assert_same('complete', $outcome['status'], 'another attempt of the same order, for its total');

	$outcome = pg_payment_notify_outcome('paytr', $answer, array('status' => 'shipped') + $order, 'TRY');
	pg_assert_same('nothing', $outcome['status']);
}

// PayTR's notification of a payment in installments: total_amount carries
// the difference the customer paid; the order completes for it only with
// two or more installments.
function test_payment_paytr_notify_installments()
{
	$order = array('id' => '42', 'status' => 'incomplete', 'transaction_id' => 'PG42T1761730000', 'payment_method' => 'PayTR', 'total' => '12350', 'paid_at' => 0);

	$answer = pg_payment_answer('notify', pg_payment_paytr_notify_with(payment_paytr_test_callback(array('total_amount' => '13105', 'installment_count' => '6')), payment_paytr_test_settings()));
	pg_assert_same(array(13105, 6), array($answer['amount'], $answer['installments']));
	pg_assert_contains('of 131.05 TRY in 6 installments was taken', $answer['log'][0]);
	$outcome = pg_payment_notify_outcome('paytr', $answer, $order, 'TRY');
	pg_assert_same('complete', $outcome['status'], 'the customer paid the difference');

	$answer = pg_payment_answer('notify', pg_payment_paytr_notify_with(payment_paytr_test_callback(array('installment_count' => '6')), payment_paytr_test_settings()));
	pg_assert_same('complete', pg_payment_notify_outcome('paytr', $answer, $order, 'TRY')['status'], 'the store paid the difference');

	$answer = pg_payment_answer('notify', pg_payment_paytr_notify_with(payment_paytr_test_callback(array('total_amount' => '13105', 'installment_count' => '1')), payment_paytr_test_settings()));
	pg_assert_same('alerted', pg_payment_notify_outcome('paytr', $answer, $order, 'TRY')['status'], 'more in a single payment');

	$answer = pg_payment_answer('notify', pg_payment_paytr_notify_with(payment_paytr_test_callback(array('total_amount' => '13105')), payment_paytr_test_settings()));
	pg_assert_same(0, $answer['installments']);
	pg_assert_same('alerted', pg_payment_notify_outcome('paytr', $answer, $order, 'TRY')['status'], 'more, no installment count');

	$answer = pg_payment_answer('notify', pg_payment_paytr_notify_with(payment_paytr_test_callback(array('total_amount' => '12000', 'installment_count' => '6')), payment_paytr_test_settings()));
	pg_assert_same('alerted', pg_payment_notify_outcome('paytr', $answer, $order, 'TRY')['status'], 'less than the total');

	foreach (array('' => 0, '0' => 0, '1' => 1, '12' => 12, '06' => 0, 'x' => 0) as $value => $count) {
		pg_assert_same($count, pg_payment_paytr_installment_count(array('installment_count' => (string) $value)), 'installment_count "' . $value . '"');
	}

	$receive = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/payments/callback.php');
	pg_assert_contains("array('amount' => \$answer['amount'], 'installments' => \$answer['installments'], 'card_brand' => \$answer['card_brand'], 'card_last4' => \$answer['card_last4'], 'card_exp_month' => \$answer['card_exp_month'], 'card_exp_year' => \$answer['card_exp_year'], 'transaction_id' => \$answer['transaction_id'], 'saved' => (\$answer['status'] === 'saved'))", $receive, 'the completion gets what was paid');
}

function test_payment_paytr_notify_failed_payment_is_ignored()
{
	$answer = pg_payment_answer('notify', pg_payment_paytr_notify_with(payment_paytr_test_callback(array('status' => 'failed', 'total_amount' => '12350', 'failed_reason_msg' => 'Yetersiz bakiye')), payment_paytr_test_settings()));
	$outcome = pg_payment_notify_outcome('paytr', $answer, null, 'TRY');

	pg_assert_false($answer['success']);
	pg_assert_same('ignored', $outcome['status']);
	pg_assert_same(200, $outcome['http']);
	pg_assert_same('OK', pg_payment_callback_reply($answer, $outcome));
}

function test_payment_paytr_notify_refuses_what_is_not_signed()
{
	$settings = payment_paytr_test_settings();

	$answer = pg_payment_answer('notify', pg_payment_paytr_notify_with(payment_paytr_test_callback(array(), 'KEYkey', 'other'), $settings));
	$outcome = pg_payment_notify_outcome('paytr', $answer, null, 'TRY');
	pg_assert_false($answer['success']);
	pg_assert_same(400, $outcome['http']);
	pg_assert_same('', pg_payment_callback_reply($answer, $outcome), 'no OK for a wrong hash');

	$tampered = payment_paytr_test_callback();
	$tampered = str_replace('total_amount=12350', 'total_amount=100', $tampered);
	pg_assert_false(pg_payment_answer('notify', pg_payment_paytr_notify_with($tampered, $settings))['success'], 'amount changed after hashing');

	pg_assert_same(400, pg_payment_notify_outcome('paytr', pg_payment_answer('notify', pg_payment_paytr_notify_with('status=success', $settings)), null)['http'], 'fields missing');
	pg_assert_same('no_secret', pg_payment_answer('notify', pg_payment_paytr_notify_with(payment_paytr_test_callback(), payment_paytr_test_settings(array('merchant_key' => ''))))['raw']['signature']);
}

function test_payment_paytr_callback_reply_shape()
{
	pg_assert_same('', pg_payment_callback_reply(array('reply' => 'OK'), array('http' => 500)), 'a failure is sent again');
	pg_assert_same('', pg_payment_callback_reply(array('reply' => ''), array('http' => 200)), 'no reply: JSON');
	pg_assert_same('', pg_payment_callback_reply(array('reply' => "<b>OK</b>"), array('http' => 200)), 'only a plain word');
}

function test_payment_paytr_definition_and_csp()
{
	$definitions = pg_payment_builtin_drivers();

	pg_assert_same('redirect', $definitions['paytr']['kind']);
	pg_assert_same('PayTR', $definitions['paytr']['method']);
	pg_assert_same(array('https://www.paytr.com'), $definitions['paytr']['csp']['frame-src']);

	pg_assert_same(
		array('script-src' => array('https://js.stripe.com', 'https://www.paytr.com'), 'frame-src' => array('https://js.stripe.com', 'https://www.paytr.com')),
		pg_payment_csp_merge(array(
			array('script-src' => array('https://js.stripe.com'), 'frame-src' => array('https://js.stripe.com')),
			array('script-src' => array('https://www.paytr.com'), 'frame-src' => array('https://www.paytr.com', 'https://js.stripe.com')),
		)));
	pg_assert_same(array(), pg_payment_csp_merge(array()));
}

function test_payment_paytr_migration_appends_the_method()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');

	pg_assert_contains('upgrade_2026_11_0_paytr();                  // 11.0.122', $source);
	pg_assert_contains("\"ENUM(\" . \$enum_match[1] . \",'PayTR') \"", $source);
}

// PayTR's refund formula, fixed values: merchant_id, merchant_oid,
// return_amount, then the salt; HMAC-SHA256 with the key, base64.
function test_payment_paytr_refund_hash()
{
	$fields = array('merchant_id' => '123456', 'merchant_oid' => 'PG42T1761730000', 'return_amount' => '11.97', 'reference_no' => 'not hashed');

	pg_assert_same('Ho4tDOXk6CCFc3nAXfh91TAhEHMkBPuEA0hbnBPe/AA=', pg_payment_paytr_refund_hash($fields, 'KEYkey', 'SALTsalt'));
}

function test_payment_paytr_refund_capability()
{
	pg_assert_same(array('partial_refund', 'order_currency'), pg_payment_paytr_capabilities());
	pg_assert_true(function_exists('pg_payment_paytr_refund'));
}

function test_payment_paytr_refund_request_and_success()
{
	$http = payment_paytr_test_refund_http(array('body' => array('status' => 'success', 'is_test' => '0', 'merchant_oid' => 'PG42T1761730000', 'return_amount' => '11.97', 'reference_no' => 'PG42R1761730000')));
	$answer = pg_payment_answer('refund', pg_payment_paytr_refund_with(payment_paytr_test_refund_order(), 1196.6, payment_paytr_test_settings(), $http));
	$sent = $GLOBALS['payment_paytr_test_sent'];

	pg_assert_same('refund', $sent['endpoint']);
	pg_assert_same('123456', $sent['fields']['merchant_id']);
	pg_assert_same('PG42T1761730000', $sent['fields']['merchant_oid']);
	pg_assert_same('11.97', $sent['fields']['return_amount'], 'hundredths rounded, sent as decimal text');
	pg_assert_same('PG42R1761730000', $sent['fields']['reference_no']);
	pg_assert_same('Ho4tDOXk6CCFc3nAXfh91TAhEHMkBPuEA0hbnBPe/AA=', $sent['fields']['paytr_token']);

	pg_assert_true($answer['success']);
	pg_assert_same('refunded', $answer['status']);
	pg_assert_same(1197, $answer['amount']);
	pg_assert_same('PG42R1761730000', $answer['refund_reference']);
	pg_assert_contains('PayTR refunded 11.97 TRY of payment PG42T1761730000 for order #42.', $answer['log'][0]);
}

// The figure alone did not say whether 11.97 was lira or euro.
function test_payment_paytr_refund_log_names_the_order_currency()
{
	$http = payment_paytr_test_refund_http(array('body' => array('status' => 'success', 'merchant_oid' => 'PG42T1761730000', 'return_amount' => '11.97')));
	$answer = pg_payment_answer('refund', pg_payment_paytr_refund_with(payment_paytr_test_refund_order(array('charged_currency' => 'EUR')), 1197, payment_paytr_test_settings(), $http));

	pg_assert_contains('PayTR refunded 11.97 EUR of payment', $answer['log'][0]);
	pg_assert_same('11.97', $GLOBALS['payment_paytr_test_sent']['fields']['return_amount'], 'the amount sent carries no currency');
}

function test_payment_paytr_refund_full_amount()
{
	$http = payment_paytr_test_refund_http(array('body' => array('status' => 'success', 'merchant_oid' => 'PG42T1761730000', 'return_amount' => '123.50')));
	$answer = pg_payment_answer('refund', pg_payment_paytr_refund_with(payment_paytr_test_refund_order(), 12350, payment_paytr_test_settings(), $http));

	pg_assert_same('123.50', $GLOBALS['payment_paytr_test_sent']['fields']['return_amount']);
	pg_assert_same(12350, $answer['amount']);
}

function test_payment_paytr_refund_refusals_carry_paytrs_message()
{
	$http = payment_paytr_test_refund_http(array('body' => array('status' => 'error', 'err_no' => '006', 'err_msg' => 'Toplam iade tutarı odeme tutarindan fazla olamaz')));
	$answer = pg_payment_answer('refund', pg_payment_paytr_refund_with(payment_paytr_test_refund_order(), 99999, payment_paytr_test_settings(), $http));

	pg_assert_false($answer['success']);
	pg_assert_false($answer['unclear'], 'a refusal is not unclear');
	pg_assert_same('Toplam iade tutarı odeme tutarindan fazla olamaz', $answer['error']);
	pg_assert_same('Toplam iade tutarı odeme tutarindan fazla olamaz', $answer['raw']['message']);
	pg_assert_same('006', $answer['raw']['code']);

	$http = payment_paytr_test_refund_http(array('body' => array('status' => 'failed')));
	$answer = pg_payment_answer('refund', pg_payment_paytr_refund_with(payment_paytr_test_refund_order(), 100, payment_paytr_test_settings(), $http));

	pg_assert_false($answer['success']);
	pg_assert_false($answer['unclear']);
	pg_assert_same('PayTR has no payment PG42T1761730000.', $answer['error'], 'the refusal shown in the panel is translated text');
	pg_assert_same('no payment PG42T1761730000 at PayTR', $answer['raw']['message']);
}

function test_payment_paytr_refund_refused_before_asking()
{
	$http = payment_paytr_test_refund_http(array());

	foreach (array(
		array(payment_paytr_test_refund_order(array('transaction_id' => '')), 100, payment_paytr_test_settings()),
		array(payment_paytr_test_refund_order(array('transaction_id' => 'ch_123')), 100, payment_paytr_test_settings()),
		array(payment_paytr_test_refund_order(), 0, payment_paytr_test_settings()),
		array(payment_paytr_test_refund_order(), 100, payment_paytr_test_settings(array('merchant_salt' => ''))),
	) as $i => $case) {
		$answer = pg_payment_answer('refund', pg_payment_paytr_refund_with($case[0], $case[1], $case[2], $http));

		pg_assert_false($answer['success'], 'case ' . $i);
		pg_assert_false($answer['unclear'], 'case ' . $i);
	}

	pg_assert_same(null, $GLOBALS['payment_paytr_test_sent'], 'PayTR is not asked');
}

function test_payment_paytr_refund_unclear_answers()
{
	// No connection: nothing was sent, the refund may be asked again.
	$http = payment_paytr_test_refund_http(array('status' => 0, 'error' => 'Could not resolve host', 'errno' => 6));
	$answer = pg_payment_answer('refund', pg_payment_paytr_refund_with(payment_paytr_test_refund_order(), 100, payment_paytr_test_settings(), $http));

	pg_assert_false($answer['success']);
	pg_assert_false($answer['unclear']);
	pg_assert_same('Could not resolve host', $answer['error']);

	// A timeout: the request may have gone out.
	$http = payment_paytr_test_refund_http(array('status' => 0, 'error' => 'Operation timed out', 'errno' => 28));
	$answer = pg_payment_answer('refund', pg_payment_paytr_refund_with(payment_paytr_test_refund_order(), 100, payment_paytr_test_settings(), $http));

	pg_assert_true($answer['unclear']);
	pg_assert_contains('Operation timed out', $answer['error']);

	// A page that is not PayTR's JSON.
	$http = payment_paytr_test_refund_http(array('status' => 502, 'body' => null));
	$answer = pg_payment_answer('refund', pg_payment_paytr_refund_with(payment_paytr_test_refund_order(), 100, payment_paytr_test_settings(), $http));

	pg_assert_true($answer['unclear']);
	pg_assert_contains('HTTP 502', $answer['error']);
}
