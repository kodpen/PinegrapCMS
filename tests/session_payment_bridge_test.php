<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the payment that was started before an install in a subfolder had a
 * session of its own (includes/fn/session_payment_bridge.php). The returns
 * run in processes of their own (helpers/session_payment_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

foreach (array('session_install', 'session_payment_bridge') as $_session_payment_file) {
	if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/' . $_session_payment_file . '.php')) {
		require_once PG_FUNCTIONS_DIR . '/includes/fn/' . $_session_payment_file . '.php';
	}
}

const _SESSION_PAYMENT_ID = 'oldoldoldoldoldoldoldoldol';

// A checkout left for Stripe's page, with what else a session of before holds.
function _session_payment_session()
{
	return array(
		'software' => array('token' => 'form-token', 'user' => 7),
		'sessionusername' => 'admin',
		'ecommerce' => array('order_id' => 12, 'offer_code' => 'TEN', 'payment_state' => array(
			'stripe' => array('payment_intent' => 'pi_1', 'order_id' => 12, 'amount' => 5000),
			'pay_with_iyzico' => array('token' => 'other', 'order_id' => 12, 'base_total_cents' => 5000),
		)),
	);
}

/**
 * One return.
 *
 * @param array $session the session of before
 * @param array $change  what differs from Stripe's return to express_order.php
 * @return array carried, session, same, name, cookies, open, untouched
 */
function _session_payment_return(array $session, array $change = array())
{
	$ask = $change + array(
		'script'  => 'express_order.php',
		'mode'    => 'stripe_return',
		'page_id' => '3',
		'post'    => array(),
		'cookies' => array('PHPSESSID' => _SESSION_PAYMENT_ID),
		'since'   => (string) (time() - 600),
		'orders'  => array('12' => array('id' => '12', 'status' => 'incomplete', 'total' => '5000', 'transaction_id' => 'pi_1', 'payment_method' => 'Credit/Debit Card')),
		'links'   => array(),
	);
	$ask['store'] = sys_get_temp_dir() . '/pg_session_payment_' . bin2hex(random_bytes(6));
	mkdir($ask['store'], 0700);

	$stored = '';

	foreach ($session as $key => $value) {
		$stored .= $key . '|' . serialize($value);
	}

	$file = $ask['store'] . '/sess_' . _SESSION_PAYMENT_ID;
	file_put_contents($file, $stored);
	touch($file, time() - 60);
	$time = filemtime($file);

	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/session_payment_run.php') . ' '
		. escapeshellarg(base64_encode(json_encode($ask))) . ' 2>&1', $lines);
	$answer = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($answer), 'the return answers: ' . implode(' ', $lines));
	$answer = is_array($answer) ? $answer : array('carried' => null, 'session' => null, 'same' => null, 'name' => '', 'cookies' => '', 'open' => null);

	clearstatcache();
	$answer['untouched'] = is_file($file) && (file_get_contents($file) === $stored) && (filemtime($file) === $time);

	foreach ((array) glob($ask['store'] . '/sess_*') as $left) {
		unlink($left);
	}

	rmdir($ask['store']);

	return $answer;
}

function _session_payment_refused(array $answer, $why)
{
	pg_assert_same(false, $answer['carried'], $why);
	pg_assert_same(array(), $answer['session'], $why . ': the session stays empty');
	pg_assert_true($answer['untouched'], $why . ': the session of before is as it was');
}

function test_session_payment_carries_the_payment_and_nothing_else()
{
	$answer = _session_payment_return(_session_payment_session());

	pg_assert_same(true, $answer['carried'], 'carried');
	pg_assert_same(array('ecommerce' => array('order_id' => 12, 'payment_state' => array(
		'stripe' => array('payment_intent' => 'pi_1', 'order_id' => 12, 'amount' => 5000)))), $answer['session'], 'the payment\'s keys alone');
	pg_assert_true($answer['untouched'], 'the session of before is as it was');
	pg_assert_same(array(true, '1', true), array($answer['same'], $answer['cookies'], $answer['open']), 'the install\'s own session is open again');
	pg_assert_same(pg_session_install_name('PHPSESSID', '/shop/'), $answer['name'], 'under its own name');
}

function test_session_payment_needs_a_drivers_return_without_the_own_cookie()
{
	$own = pg_session_install_name('PHPSESSID', '/shop/');
	$changes = array(
		'the own cookie came'           => array('cookies' => array('PHPSESSID' => _SESSION_PAYMENT_ID, $own => str_repeat('n', 26))),
		'no cookie of before'           => array('cookies' => array()),
		'an id no session has'          => array('cookies' => array('PHPSESSID' => '../' . _SESSION_PAYMENT_ID)),
		'no return'                     => array('mode' => 'something'),
		'PayPal Express, no driver'     => array('mode' => 'paypal_express_checkout_return'),
		'another script'                => array('script' => 'index.php'),
		'another driver\'s return'      => array('mode' => 'iyzipay_threedsecure_return'),
	);

	foreach ($changes as $why => $change) {
		_session_payment_refused(_session_payment_return(_session_payment_session(), $change), $why);
	}
}

function test_session_payment_refuses_another_installs_session()
{
	_session_payment_refused(_session_payment_return(_session_payment_session() + array('pg_install' => str_repeat('0', 16))), 'another mark');
}

function test_session_payment_refuses_an_order_that_does_not_agree()
{
	$order = array('id' => '12', 'status' => 'incomplete', 'total' => '5000', 'transaction_id' => 'pi_1', 'payment_method' => 'Credit/Debit Card');
	$changes = array(
		'no such order'      => array(),
		'a completed order'  => array('12' => array('status' => 'complete') + $order),
		'another total'      => array('12' => array('total' => '4900') + $order),
		'another payment id' => array('12' => array('transaction_id' => 'pi_2') + $order),
		'no payment started' => array('12' => array('transaction_id' => null) + $order),
		'another driver'     => array('12' => array('payment_method' => 'Pay With Iyzico') + $order),
	);

	foreach ($changes as $why => $orders) {
		_session_payment_refused(_session_payment_return(_session_payment_session(), array('orders' => $orders)), $why);
	}

	$session = _session_payment_session();
	$session['ecommerce']['payment_state']['stripe']['order_id'] = 11;
	_session_payment_refused(_session_payment_return($session), 'a payment started for another order');
}

function test_session_payment_ends_a_day_after_the_update()
{
	_session_payment_refused(_session_payment_return(_session_payment_session(), array('since' => '')), 'no time written');
	_session_payment_refused(_session_payment_return(_session_payment_session(), array('since' => (string) (time() - 86401))), 'a day later');

	pg_assert_true(pg_session_payment_open('1000', 1000), 'at once');
	pg_assert_true(pg_session_payment_open('1000', 1000 + 86399), 'the last second');
	pg_assert_same(false, pg_session_payment_open('1000', 1000 + 86400), 'a day');
	pg_assert_same(false, pg_session_payment_open('1000', 999), 'a time still to come');
}

function test_session_payment_carries_pay_with_iyzico_as_it_was_kept_before()
{
	$session = _session_payment_session();
	$kept = array('pay_with_iyzico_token' => 'tok', 'pay_with_iyzico_conversation_id' => '123', 'pay_with_iyzico_order_id' => 12, 'pay_with_iyzico_base_total_cents' => 5000);
	unset($session['ecommerce']['payment_state']);
	$session['ecommerce'] += $kept;
	$change = array('mode' => 'pay_with_iyzico_return',
		'orders' => array('12' => array('id' => '12', 'status' => 'incomplete', 'total' => '0', 'transaction_id' => null, 'payment_method' => '')));

	$answer = _session_payment_return($session, $change);
	pg_assert_same(array('ecommerce' => array('order_id' => 12) + $kept), $answer['session'], 'the four keys and the order');

	$session['ecommerce']['pay_with_iyzico_order_id'] = 11;
	_session_payment_refused(_session_payment_return($session, $change), 'started for another order');
}

function test_session_payment_iyzico_card_needs_its_own_row()
{
	$session = _session_payment_session();
	$session['ecommerce']['payment_state'] = array('iyzico' => array('installment' => 3));
	$change = array('mode' => 'iyzipay_threedsecure_return', 'post' => array('conversationId' => '555'),
		'orders' => array('12' => array('id' => '12', 'status' => 'incomplete', 'total' => '0', 'transaction_id' => null, 'payment_method' => '')));

	$answer = _session_payment_return($session, $change + array('links' => array('iyzipay_3ds_state' => array('555' => '12'))));
	pg_assert_same(array('ecommerce' => array('order_id' => 12, 'payment_state' => array('iyzico' => array('installment' => 3)))), $answer['session'], 'the row is this order\'s');

	_session_payment_refused(_session_payment_return($session, $change + array('links' => array('iyzipay_3ds_state' => array('555' => '11')))), 'the row of another order');
	_session_payment_refused(_session_payment_return($session, $change), 'no row');
}

function test_session_payment_carries_a_forms_fee_and_a_bookings_deposit()
{
	$state = array('payment_intent' => 'pi_1', 'order_id' => 12, 'amount' => 5000);
	$form = array('record_id' => 40, 'order_id' => 12, 'reference_code' => 'ABC', 'send_to' => '', 'driver' => 'stripe', 'state' => $state);
	$booking = array('booking_id' => 50, 'order_id' => 12, 'driver' => 'stripe', 'state' => $state, 'page' => '/book');
	$session = _session_payment_session();
	$session['software'] += array('form_payment' => array(3 => $form + array('error' => 'old'), 4 => $form), 'booking_pay' => $booking + array('error' => ''), 'booking_hold' => 9);

	$links = array('forms' => array('40' => '12'), 'bookings' => array('50' => '12'));
	$answer = _session_payment_return($session, array('script' => 'custom_form.php', 'links' => $links));
	pg_assert_same(array('software' => array('form_payment' => array(3 => $form))), $answer['session'], 'the form\'s payment');
	$answer = _session_payment_return($session, array('script' => 'booking_slots.php', 'links' => $links));
	pg_assert_same(array('software' => array('booking_pay' => $booking)), $answer['session'], 'the booking\'s payment');

	$links = array('forms' => array('40' => '11'), 'bookings' => array('50' => '11'));
	_session_payment_refused(_session_payment_return($session, array('script' => 'custom_form.php', 'links' => $links)), 'a form record of another order');
	_session_payment_refused(_session_payment_return($session, array('script' => 'booking_slots.php', 'links' => $links)), 'a booking of another order');
}

function test_session_payment_carries_the_three_legal_ticks_as_yes_or_nothing()
{
	$session = _session_payment_session();
	$session['software']['liveforms'] = array(
		'express_order' => array(array(
			'legal_preinfo'  => array('value' => 'on'),
			'legal_contract' => array('value' => '0'),
			'legal_kvkk'     => array('value' => array('1')),
			'payment_method' => array('value' => 'Credit/Debit Card'),
			'billing_email_address' => array('value' => 'a@example.com'),
		)),
		'order_preview' => array(array('legal_contract' => array('value' => '1'))),
	);

	$answer = _session_payment_return($session);
	pg_assert_same(array(array('legal_preinfo' => array('value' => '1'))), $answer['session']['software']['liveforms']['express_order'] ?? null, 'the ticked box, as a fixed value');
	pg_assert_same(array('express_order'), array_keys($answer['session']['software']['liveforms'] ?? array()), 'no other form');
	pg_assert_same(array('liveforms'), array_keys($answer['session']['software'] ?? array()), 'nothing else beside it');

	$answer = _session_payment_return($session, array('script' => 'order_preview.php'));
	pg_assert_same(array('order_preview' => array(array('legal_contract' => array('value' => '1')))), $answer['session']['software']['liveforms'] ?? null, 'the form of the script that is returned to');

	$session['software']['liveforms'] = 'text';
	$answer = _session_payment_return($session);
	pg_assert_same(array('ecommerce'), array_keys($answer['session']), 'no form kept, none written');
}

function test_session_payment_carries_the_order_discount_as_a_whole_number()
{
	$session = _session_payment_session();
	$payment = array('order_id' => 12, 'payment_state' => array('stripe' => $session['ecommerce']['payment_state']['stripe']));

	foreach (array(array(1290, 1290), array('1290', 1290), array(0, 0)) as $case) {
		$session['ecommerce']['order_discount'] = $case[0];
		$answer = _session_payment_return($session);
		pg_assert_same($payment + array('order_discount' => $case[1]), $answer['session']['ecommerce'] ?? null, 'a whole number: ' . var_export($case[0], true));
	}

	foreach (array(-1, '-5', 12.9, '12.9', '1e3', ' 5', '', null, true, array(1290), 'TEN', '99999999999999999999') as $value) {
		$session['ecommerce']['order_discount'] = $value;
		$answer = _session_payment_return($session);
		pg_assert_same(array('ecommerce' => $payment), $answer['session'], 'not carried: ' . json_encode($value));
	}
}

// The discount decides no price of its own: the total worked out with it is
// compared with the total the payment was started with.
function test_session_payment_a_wrong_discount_ends_in_another_total()
{
	require_once PG_FUNCTIONS_DIR . '/includes/payments/stripe.php';

	$session = _session_payment_session();

	// 60.00 less 10.00 is the 50.00 the payment was started with.
	foreach (array(1000 => true, 2000 => false) as $discount => $placed) {
		$session['ecommerce']['order_discount'] = $discount;
		$carry = pg_session_payment_find($session, 'express_order.php', 'stripe', 0)['carry']['ecommerce'];
		$asked = array();
		$http = function ($secret_key, $method, $path) use (&$asked) {
			$asked[] = $method . ' ' . $path;

			return array('status' => 200, 'error' => '', 'body' => ($method === 'GET')
				? array('id' => 'pi_1', 'object' => 'payment_intent', 'amount' => 5000, 'currency' => 'try', 'status' => 'succeeded', 'metadata' => array('order_id' => '12'),
					'payment_method' => array('id' => 'pm_1', 'card' => array('brand' => 'visa', 'last4' => '4242', 'exp_month' => 12, 'exp_year' => 2030)))
				: array('id' => 're_1', 'object' => 'refund', 'status' => 'succeeded', 'amount' => 5000));
		};
		$answer = pg_payment_stripe_complete_with(array('id' => '12', 'reference_code' => 'AB', 'transaction_id' => 'pi_1'), 6000 - $carry['order_discount'], array(),
			$carry['payment_state']['stripe'], array('publishable_key' => 'pk_test_1', 'secret_key' => 'sk_test_1', 'link' => false, 'currency' => 'try', 'capture' => 'automatic', 'locale' => 'tr'), $http);

		pg_assert_same($placed, $answer['success'], 'a discount of ' . $discount);
		pg_assert_same(!$placed, in_array('POST /v1/refunds', $asked, true), 'the payment is given back only for another total');
	}

	pg_assert_same(lang('The order total changed while the payment was being verified. The payment was cancelled. Please review your order and try again.'), $answer['error'] ?? '', 'another total');
}

// What is carried is enough for the checkout to take the return as one of a
// payment this visit started (pg_payment_return_started()).
function test_session_payment_what_is_carried_starts_the_return()
{
	$earlier = array('ecommerce' => array('order_id' => 12, 'pay_with_iyzico_token' => 'tok', 'pay_with_iyzico_conversation_id' => '123', 'pay_with_iyzico_order_id' => 12, 'pay_with_iyzico_base_total_cents' => 5000));
	$row = function ($id) {
		return ($id === '123') ? array('order_id' => 12) : null;
	};
	$card = array('ecommerce' => array('order_id' => 12, 'payment_state' => array('iyzico' => array('conversation_id' => '123'))));

	foreach (array(
		array(_session_payment_session(), 'stripe', array()),
		array(_session_payment_session(), 'pay_with_iyzico', array()),
		array($earlier, 'pay_with_iyzico', array()),
		array($card, 'iyzico', array('conversationId' => '123')),
	) as $case) {
		$modes = pg_payment_return_modes();
		$payment = pg_session_payment_find($case[0], 'express_order.php', $case[1], 0);

		pg_assert_true(is_array($payment), $case[1]);
		pg_assert_true(pg_payment_return_started($modes[$case[1]], $payment['carry']['ecommerce'], $case[2], $row), $case[1]);
	}
}

// The update writes when it gave the install a session of its own. A second
// run leaves the first time as it is, so the day is not begun again.
function test_session_payment_the_update_step_writes_the_time_once()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/2026.11.0.php');
	pg_assert_same(1, preg_match('/^\tupgrade_2026_11_0_session_install\(\);/m', $source), 'the step is called');

	$start = strpos($source, 'function upgrade_2026_11_0_session_install() {');
	pg_assert_true($start !== false, 'the step');
	$step = ($start === false) ? '' : substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_contains("INSERT IGNORE INTO config_text (name, value) VALUES ('" . PG_SESSION_PAYMENT_SINCE . "', ?)", $step, 'the row the payment asks for');
	pg_assert_contains('array((string) time())', $step, 'the time of the step');
	pg_assert_contains("install_table_exists('config_text')", $step, 'only where the table is');
}
