<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a card Stripe saves without a payment (an order that charges
 * nothing today and has a subscription to renew): the form in setup mode,
 * save_card(), the return from the bank's page, Stripe's message, and when
 * that message completes the order. Stripe is a stand-in (the fixtures of
 * payment_stripe_test.php and payment_stripe_webhook_test.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/payment_stripe_test.php');
require_once(__DIR__ . '/payment_stripe_webhook_test.php');

/* ---------------------------------------------------------------------------
   Fixtures
   --------------------------------------------------------------------------- */

function payment_stripe_save_test_intent($changes = array())
{
	return array_merge(array(
		'id'             => 'seti_1Abc',
		'object'         => 'setup_intent',
		'status'         => 'succeeded',
		'usage'          => 'off_session',
		'customer'       => 'cus_Q1',
		'metadata'       => array('order_id' => '438', 'reference_code' => 'AB12CD34EF', 'currency' => 'try'),
		'payment_method' => array('id' => 'pm_1', 'type' => 'card', 'card' => array('brand' => 'visa', 'last4' => '4242', 'exp_month' => 12, 'exp_year' => 2030)),
	), $changes);
}

function payment_stripe_save_test_bank($type = 'redirect_to_url')
{
	return payment_stripe_save_test_intent(array(
		'status'      => 'requires_action',
		'next_action' => array('type' => $type, 'redirect_to_url' => array('url' => 'https://hooks.stripe.com/3ds/1')),
	));
}

function payment_stripe_save_test_save($intent, $payment = array(), $order = array(), $answers = array())
{
	return pg_payment_answer('save_card', pg_payment_stripe_save_card_with(
		payment_stripe_test_order($order + array('transaction_id' => '')),
		payment_stripe_test_payment($payment + array('customer_id' => 12)),
		payment_stripe_test_settings(),
		payment_stripe_test_http($answers + array(
			'POST /v1/customers'                      => array(200, array('id' => 'cus_Q1')),
			'POST /v1/setup_intents'                  => $intent,
			'POST /v1/setup_intents/seti_1Abc/cancel' => array(200, array('id' => 'seti_1Abc', 'status' => 'canceled')),
		))));
}

function payment_stripe_save_test_back($intent, $state = array(), $order = array())
{
	return pg_payment_answer('complete', pg_payment_stripe_complete_with(
		payment_stripe_test_order($order), 0, array(),
		$state + array('setup_intent' => 'seti_1Abc', 'order_id' => '438'),
		payment_stripe_test_settings(),
		payment_stripe_test_http(array(
			'GET /v1/setup_intents/seti_1Abc'         => $intent,
			'POST /v1/setup_intents/seti_1Abc/cancel' => array(200, array('id' => 'seti_1Abc', 'status' => 'canceled')),
		))));
}

function payment_stripe_save_test_paths()
{
	return array_map(function ($call) {
		return $call['method'] . ' ' . $call['path'];
	}, payment_stripe_test_calls());
}

function payment_stripe_save_test_message($changes = array())
{
	// An event carries the payment method as an id.
	return payment_stripe_webhook_test_notify(payment_stripe_webhook_test_event('setup_intent.succeeded', payment_stripe_save_test_intent($changes + array('payment_method' => 'pm_1'))));
}

// The order as the redirect to the bank left it.
function payment_stripe_save_test_waiting($changes = array())
{
	return $changes + array(
		'id' => '438', 'status' => 'incomplete', 'transaction_id' => 'seti_1Abc', 'reference_code' => 'AB12CD34EF',
		'payment_method' => 'Credit/Debit Card', 'total' => '0', 'paid_at' => '0',
		'discount' => '0', 'discount_offer_id' => '0', 'shipping' => '0', 'shipping_now' => '0',
	);
}

/* ---------------------------------------------------------------------------
   The form
   --------------------------------------------------------------------------- */

function test_payment_stripe_save_card_form_is_the_setup_mode()
{
	pg_assert_true(pg_payment_can('stripe', 'save_card'));

	// Local methods and BLIK cannot be charged later: they are not offered.
	$settings = payment_stripe_test_settings(array('currency' => 'pln', 'methods' => array('blik' => true, 'p24' => true)));
	$answer = pg_payment_answer('prepare', pg_payment_stripe_prepare_with(payment_stripe_test_order(array('page_step' => true)), 0, $settings));

	pg_assert_true($answer['success']);
	pg_assert_same(array(
		'script'               => 'https://js.stripe.com/v3/',
		'publishable_key'      => 'pk_test_123',
		'mode'                 => 'setup',
		'currency'             => 'pln',
		'payment_method_types' => array('card'),
		'locale'               => 'tr',
		'blik'                 => false,
	), $answer['client']);

	foreach (array(-100, null, '') as $amount) {
		pg_assert_false(pg_payment_answer('prepare', pg_payment_stripe_prepare_with(payment_stripe_test_order(), $amount, $settings))['success'], json_encode($amount) . ' is not an amount of 0');
	}

	pg_assert_false(pg_payment_answer('prepare', pg_payment_stripe_prepare_with(payment_stripe_test_order(), 0, payment_stripe_test_settings(array('secret_key' => ''))))['success'], 'no key');
}

// What the page's script asks Stripe.js for. Skipped without Node.
function test_payment_stripe_save_card_form_script()
{
	$out = array();
	$code = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $out, $code);
	}

	if ($code !== 0) {
		return;
	}

	$script = <<<'JS'
var source = require('fs').readFileSync(process.argv[2], 'utf8');
var seen = {};

['setup', 'payment'].forEach(function (mode) {
    var client = { publishable_key: 'pk_test_123', currency: 'try', payment_method_types: ['card'] };
    if (mode === 'setup') { client.mode = 'setup'; } else { client.amount = 4714; client.capture_method = 'manual'; client.setup_future_usage = 'off_session'; }

    var form = {
        querySelector: function (selector) { return selector.indexOf('payment_token') > 0 ? { value: '' } : null; },
        querySelectorAll: function () { return []; },
        addEventListener: function () {}, contains: function () { return true; }
    };
    var box = {
        style: {}, parentNode: form,
        closest: function () { return form; },
        getAttribute: function () { return JSON.stringify({ driver: 'stripe', client: client }); },
        querySelector: function (selector) { return selector === '.pg-eo-hosted-card-element' ? {} : null; }
    };
    var win = { Stripe: function () { return { elements: function (options) { seen[mode] = options; return { create: function () { return { mount: function () {} }; } }; } }; } };
    var doc = {
        readyState: 'complete', addEventListener: function () {},
        querySelectorAll: function (selector) { return selector === '[data-pg-payment-hosted]' ? [box] : []; }
    };
    new Function('window', 'document', source)(win, doc);
});

console.log(JSON.stringify(seen));
JS;

	$file = tempnam(sys_get_temp_dir(), 'pgsetup');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR . '/assets/js/payment_hosted.js') . ' 2>&1', $out, $code);
	unlink($file);

	$seen = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($seen), 'node ran: ' . implode("\n", $out));
	pg_assert_same(array('mode' => 'setup', 'currency' => 'try', 'allowedPaymentMethodTypes' => array('card')), $seen['setup'], 'no amount and no capture: Stripe takes neither in setup mode');
	pg_assert_same(array('mode' => 'payment', 'amount' => 4714, 'currency' => 'try', 'captureMethod' => 'manual', 'allowedPaymentMethodTypes' => array('card'), 'setupFutureUsage' => 'off_session'), $seen['payment'], 'a payment as before');
}

/* ---------------------------------------------------------------------------
   save_card()
   --------------------------------------------------------------------------- */

function test_payment_stripe_save_card_keeps_the_card_and_charges_nothing()
{
	$answer = payment_stripe_save_test_save(array(200, payment_stripe_save_test_intent()));

	pg_assert_true($answer['success']);
	pg_assert_same(array('saved', 'cus_Q1|pm_1', '4242', 'Visa'), array($answer['status'], $answer['card_ref'], $answer['card_last4'], $answer['card_brand']));
	pg_assert_same('', $answer['transaction_id'], 'nothing was paid: the order keeps no payment id');
	pg_assert_same(null, $answer['amount']);
	pg_assert_same(array(), $answer['state']);
	pg_assert_same('seti_1Abc', $answer['raw']['setup_intent']);

	pg_assert_same(array('POST /v1/customers', 'POST /v1/setup_intents'), payment_stripe_save_test_paths());
	$calls = payment_stripe_test_calls();
	pg_assert_same(array('order_id' => '438', 'user_id' => '12'), $calls[0]['params']['metadata']);
	pg_assert_same(array(
		'confirm'              => true,
		'confirmation_token'   => 'ctoken_1Xyz',
		'customer'             => 'cus_Q1',
		'usage'                => 'off_session',
		'payment_method_types' => array('card'),
		'use_stripe_sdk'       => false,
		'metadata'             => array('order_id' => '438', 'reference_code' => 'AB12CD34EF', 'currency' => 'try'),
		'expand'               => array('payment_method'),
		'return_url'           => 'https://shop.example/pinegrap/express_order.php?mode=stripe_return&page_id=1023',
	), $calls[1]['params']);
	pg_assert_true($calls[1]['idempotency'] !== '');

	$key = $calls[1]['idempotency'];
	payment_stripe_save_test_save(array(200, payment_stripe_save_test_intent()));
	pg_assert_same($key, payment_stripe_test_calls()[1]['idempotency'], 'a second click is the same request');
}

function test_payment_stripe_save_card_sends_the_visitor_to_the_bank()
{
	$answer = payment_stripe_save_test_save(array(200, payment_stripe_save_test_bank()));

	pg_assert_same(array('redirect', 'https://hooks.stripe.com/3ds/1'), array($answer['status'], $answer['redirect_url']));
	pg_assert_same(array('setup_intent' => 'seti_1Abc', 'order_id' => '438'), $answer['state']);
	pg_assert_same(array('transaction_id' => 'seti_1Abc', 'total' => 0), pg_payment_started_order_values($answer, 0), 'the order keeps it, so the message finds it');

	$step = payment_stripe_save_test_save(array(200, payment_stripe_save_test_bank('use_stripe_sdk')));
	pg_assert_false($step['success'], 'a step the checkout cannot show');
	pg_assert_true(in_array('POST /v1/setup_intents/seti_1Abc/cancel', payment_stripe_save_test_paths(), true), 'is let go');
}

function test_payment_stripe_save_card_refusals()
{
	$declined = payment_stripe_save_test_save(array(402, array('error' => array('code' => 'card_declined', 'decline_code' => 'insufficient_funds', 'message' => 'Your card has insufficient funds.'))));
	pg_assert_same(array(false, false, 'Your card has insufficient funds.'), array($declined['success'], $declined['unclear'], $declined['error']));
	pg_assert_contains('Stripe did not save the card of order #438: Your card has insufficient funds (insufficient_funds)', str_replace('funds. (', 'funds (', $declined['log'][0]));

	// No answer: asked once more under the same key; nothing was charged, so
	// the visitor may try again.
	$lost = payment_stripe_save_test_save(array(500, array()));
	pg_assert_same(array(false, false), array($lost['success'], $lost['unclear']));
	pg_assert_same('Your card could not be saved. Please try again or use another card.', $lost['error']);
	$calls = payment_stripe_test_calls();
	pg_assert_same(3, count($calls));
	pg_assert_same($calls[1]['idempotency'], $calls[2]['idempotency']);

	pg_assert_same('Please enter your card details.', payment_stripe_save_test_save(array(200, array()), array('token' => 'pm_1'))['error']);
	pg_assert_same(array(), payment_stripe_test_calls(), 'no token: Stripe is not asked');

	foreach (array(
		'another order' => array('metadata' => array('order_id' => '439')),
		'no order'      => array('metadata' => array()),
		'not a setup'   => array('object' => 'payment_intent'),
		'on session'    => array('usage' => 'on_session'),
		'no customer'   => array('customer' => null),
		'processing'    => array('status' => 'processing'),
	) as $label => $changes) {
		$answer = payment_stripe_save_test_save(array(200, payment_stripe_save_test_intent($changes)));
		pg_assert_same(array(false, false, ''), array($answer['success'], $answer['unclear'], $answer['card_ref']), $label);
	}
}

// The order cost something at an earlier try and the visitor was sent to pay.
function test_payment_stripe_save_card_gives_an_earlier_payment_back()
{
	$order = array('status' => 'incomplete', 'transaction_id' => 'pi_3Abc', 'total' => '4714');
	$answer = payment_stripe_save_test_save(array(200, payment_stripe_save_test_intent()), array(), $order, array(
		'GET /v1/payment_intents/pi_3Abc' => array(200, payment_stripe_test_intent(array('latest_charge' => array('amount_refunded' => 0, 'refunded' => false)))),
		'POST /v1/refunds'                => array(200, array('id' => 're_1', 'status' => 'succeeded')),
	));

	pg_assert_same('saved', $answer['status']);
	pg_assert_true(in_array('POST /v1/refunds', payment_stripe_save_test_paths(), true));
	pg_assert_contains('refunded in full', $answer['log'][0]);

	// Stripe does not say what became of it: nothing new is started.
	$unknown = payment_stripe_save_test_save(array(200, payment_stripe_save_test_intent()), array(), $order);
	pg_assert_false($unknown['success']);
	pg_assert_same(array('GET /v1/payment_intents/pi_3Abc'), payment_stripe_save_test_paths());
}

/* ---------------------------------------------------------------------------
   The visitor's return
   --------------------------------------------------------------------------- */

function test_payment_stripe_save_card_return()
{
	$answer = payment_stripe_save_test_back(array(200, payment_stripe_save_test_intent()));
	pg_assert_same(array('saved', 'cus_Q1|pm_1', '4242', ''), array($answer['status'], $answer['card_ref'], $answer['card_last4'], $answer['transaction_id']));
	pg_assert_same(array('GET /v1/setup_intents/seti_1Abc'), payment_stripe_save_test_paths());

	// Not finished at the bank: let go, so it cannot succeed later.
	$left = payment_stripe_save_test_back(array(200, payment_stripe_save_test_bank()));
	pg_assert_same(array(false, 'Your card could not be verified. Please try again or use another card.', array()), array($left['success'], $left['error'], $left['state']));
	pg_assert_same(array('GET /v1/setup_intents/seti_1Abc', 'POST /v1/setup_intents/seti_1Abc/cancel'), payment_stripe_save_test_paths());

	$refused = payment_stripe_save_test_back(array(200, payment_stripe_save_test_intent(array('status' => 'requires_payment_method', 'last_setup_error' => array('code' => 'setup_intent_authentication_failure', 'message' => 'x')))));
	pg_assert_same('Your card could not be verified. Please try again or use another card.', $refused['error']);

	// Stripe not reached: the wait goes on.
	$lost = payment_stripe_save_test_back(array(500, array()));
	pg_assert_false($lost['success']);
	pg_assert_same(array('setup_intent' => 'seti_1Abc', 'order_id' => '438'), $lost['state']);
}

function test_payment_stripe_save_card_return_of_another_order()
{
	foreach (array(
		'the state is another order\'s' => array('order_id' => '439'),
		'not a SetupIntent\'s id'       => array('setup_intent' => 'pi_3Abc'),
		'a path'                        => array('setup_intent' => 'seti_1/../../customers'),
		'a list'                        => array('setup_intent' => array('seti_1Abc')),
	) as $label => $state) {
		pg_assert_false(payment_stripe_save_test_back(array(200, payment_stripe_save_test_intent()), $state)['success'], $label);
		pg_assert_same(array(), payment_stripe_test_calls(), $label . ': Stripe is not asked');
	}

	pg_assert_false(payment_stripe_save_test_back(array(200, payment_stripe_save_test_intent(array('metadata' => array('order_id' => '439')))))['success'], 'made for another order');
	pg_assert_false(payment_stripe_save_test_back(array(200, payment_stripe_save_test_intent(array('id' => 'seti_2Other'))))['success'], 'another SetupIntent answered');
}

/* ---------------------------------------------------------------------------
   Stripe's message
   --------------------------------------------------------------------------- */

function test_payment_stripe_save_card_message_names_the_order_and_the_card()
{
	pg_assert_true(in_array('setup_intent.succeeded', pg_payment_stripe_webhook_events(), true), 'the webhook help asks for it');

	$answer = payment_stripe_save_test_message();
	pg_assert_same(array('saved', '438', 'cus_Q1|pm_1', 'seti_1Abc', null), array($answer['status'], $answer['order_reference'], $answer['card_ref'], $answer['transaction_id'], $answer['amount']));
	pg_assert_same(array('TRY', 'AB12CD34EF'), array($answer['raw']['currency'], $answer['raw']['reference_code']));

	foreach (array(
		'the card update page\'s' => array('metadata' => array('subscription_id' => '7')),
		'no metadata'             => array('metadata' => array()),
		'on session only'         => array('usage' => 'on_session'),
		'no customer'             => array('customer' => null),
	) as $label => $changes) {
		$ignored = payment_stripe_save_test_message($changes);
		pg_assert_same(array(false, true), array($ignored['success'], !empty($ignored['raw']['ignored'])), $label);
		pg_assert_false(isset($ignored['raw']['subscription_id']), $label . ': never taken for a renewal');
	}
}

// The message with a stand-in for Stripe's API.
function payment_stripe_save_test_message_read($answers, $changes = array(), $settings = array())
{
	$body = payment_stripe_webhook_test_event('setup_intent.succeeded', payment_stripe_save_test_intent($changes + array('payment_method' => 'pm_1')));

	return pg_payment_answer('notify', pg_payment_stripe_notify_with(
		array('stripe-signature' => payment_stripe_webhook_test_header($body, 1760950000)), $body,
		payment_stripe_webhook_test_settings($settings), 1760950000, payment_stripe_test_http($answers)));
}

// The message names the payment method alone: it is read once for the digits.
function test_payment_stripe_save_card_message_reads_the_cards_digits()
{
	$card = payment_stripe_save_test_intent()['payment_method'];
	$answer = payment_stripe_save_test_message_read(array('GET /v1/payment_methods/pm_1' => array(200, $card)));

	pg_assert_same(array('saved', 'Visa', '4242', '12', '2030'), array($answer['status'], $answer['card_brand'], $answer['card_last4'], $answer['card_exp_month'], $answer['card_exp_year']));
	pg_assert_same(array('GET /v1/payment_methods/pm_1'), payment_stripe_save_test_paths());
	pg_assert_same(1, count($answer['log']), 'nothing to add');

	// A message that carries the method, and one the store does not use, ask nothing.
	$answer = payment_stripe_save_test_message_read(array(), array('payment_method' => $card));
	pg_assert_same(array('4242', 0), array($answer['card_last4'], count(payment_stripe_test_calls())));
	payment_stripe_save_test_message_read(array(), array('metadata' => array('subscription_id' => '7')));
	pg_assert_same(0, count(payment_stripe_test_calls()));

	// Link has no digits to give: no failure.
	$answer = payment_stripe_save_test_message_read(array('GET /v1/payment_methods/pm_1' => array(200, array('id' => 'pm_1', 'type' => 'link'))));
	pg_assert_same(array('Link', '', 1), array($answer['card_brand'], $answer['card_last4'], count($answer['log'])));
}

function test_payment_stripe_save_card_message_stands_when_the_digits_cannot_be_read()
{
	foreach (array(
		'not reached'    => array(array(), array()),
		'refused'        => array(array('GET /v1/payment_methods/pm_1' => array(404, array('error' => array('code' => 'resource_missing', 'message' => 'No such PaymentMethod')))), array()),
		'server error'   => array(array('GET /v1/payment_methods/pm_1' => array(500, null)), array()),
		'another method' => array(array('GET /v1/payment_methods/pm_1' => array(200, array('id' => 'pm_2', 'type' => 'card', 'card' => array('last4' => '9999')))), array()),
		'no key'         => array(array(), array('secret_key' => '')),
	) as $label => $case) {
		$answer = payment_stripe_save_test_message_read($case[0], array(), $case[1]);

		pg_assert_same(array(true, 'saved', 'cus_Q1|pm_1', '', ''), array($answer['success'], $answer['status'], $answer['card_ref'], $answer['card_last4'], $answer['card_brand']), $label);
		pg_assert_same(2, count($answer['log']), $label . ': said in the log');
		pg_assert_contains('pm_1', $answer['log'][1], $label);
		pg_assert_true(count(payment_stripe_test_calls()) <= 1, $label . ': asked once');
		pg_assert_same('complete', pg_payment_notify_outcome('stripe', $answer, payment_stripe_save_test_waiting(), 'TRY')['status'], $label);
	}
}

function test_payment_stripe_save_card_message_hands_the_digits_on()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/payments/callback.php');
	$receive = substr($source, strpos($source, 'function pg_payment_callback_receive('));

	foreach (array('card_last4', 'card_exp_month', 'card_exp_year') as $name) {
		pg_assert_contains("'" . $name . "' => \$answer['" . $name . "']", $receive);
	}

	pg_assert_contains("array_slice(\$answer['log'], 1)", $receive, 'the driver\'s further lines reach the log');
}

function test_payment_stripe_save_card_message_completes_its_own_free_order()
{
	$outcome = pg_payment_notify_outcome('stripe', payment_stripe_save_test_message(), payment_stripe_save_test_waiting(), 'TRY');
	pg_assert_same(array('complete', true, false, ''), array($outcome['status'], $outcome['complete'], $outcome['mark_paid'], $outcome['alert']));

	// Free by its coupon or gift card, both still there.
	$covered = payment_stripe_save_test_waiting(array('discount' => '5000', 'discount_offer_id' => '9', 'shipping' => '1000', 'shipping_now' => '1001'));
	pg_assert_same('complete', pg_payment_notify_outcome('stripe', payment_stripe_save_test_message(), $covered, 'TRY')['status']);
}

function test_payment_stripe_save_card_message_never_completes_another_order()
{
	foreach (array(
		'it totals something'    => array('total' => '4714'),
		'the coupon is gone'     => array('discount' => '5000', 'discount_offer_id' => '0'),
		'shipping was added'     => array('shipping_now' => '1000'),
		'no request was kept'    => array('transaction_id' => ''),
	) as $label => $changes) {
		$outcome = pg_payment_notify_outcome('stripe', payment_stripe_save_test_message(), payment_stripe_save_test_waiting($changes), 'TRY');
		pg_assert_same(array('alerted', false), array($outcome['status'], $outcome['complete']), $label);
		pg_assert_contains('Nothing was charged and the order was not completed.', $outcome['alert'], $label);
	}

	pg_assert_same('alerted', pg_payment_notify_outcome('stripe', payment_stripe_save_test_message(), payment_stripe_save_test_waiting(), 'EUR')['status'], 'the shop\'s currency changed meanwhile');

	// Another try's card, another shop's order of the same number.
	foreach (array(array('transaction_id' => 'seti_9New'), array('reference_code' => 'ZZ99ZZ99ZZ'), array('reference_code' => '')) as $changes) {
		$outcome = pg_payment_notify_outcome('stripe', payment_stripe_save_test_message(), payment_stripe_save_test_waiting($changes), 'TRY');
		pg_assert_same(array('unknown_order', '', array()), array($outcome['status'], $outcome['alert'], $outcome['log']), json_encode($changes));
	}
}

// The visitor's return and the message arrive together: whichever comes
// second finds the order placed and writes nothing.
function test_payment_stripe_save_card_message_after_the_return_does_nothing()
{
	foreach (array('complete', 'exported', 'cancelled') as $status) {
		foreach (array('', 'seti_1Abc') as $transaction_id) {
			$outcome = pg_payment_notify_outcome('stripe', payment_stripe_save_test_message(), payment_stripe_save_test_waiting(array('status' => $status, 'transaction_id' => $transaction_id)), 'TRY');
			pg_assert_same(array('nothing', false, '', array()), array($outcome['status'], $outcome['complete'], $outcome['alert'], $outcome['log']), $status);
		}
	}
}

// Saved without the bank's page: the message can come while the checkout
// still writes the order.
function test_payment_stripe_save_card_message_waits_for_the_checkout()
{
	$writing = payment_stripe_save_test_waiting(array('transaction_id' => ''));
	$placed = array('status' => 'complete') + $writing;
	$pauses = 0;
	$pause = function () use (&$pauses) {
		$pauses++;
	};

	pg_assert_same($placed, pg_payment_notify_wait_placed(payment_stripe_save_test_message(), $writing, function () use ($placed) {
		return $placed;
	}, $pause));
	pg_assert_same(1, $pauses);

	$other = array('reference_code' => 'ZZ99ZZ99ZZ') + $writing;
	pg_assert_same($other, pg_payment_notify_wait_placed(payment_stripe_save_test_message(), $other, $pause, $pause), 'another shop\'s order is not waited for');
	pg_assert_same(1, $pauses);
}

// The SetupIntent's id only matches the message to its order: the completed
// order keeps no transaction number and no payment date, as any order that
// totals nothing. A second delivery of the message then changes nothing.
function test_payment_stripe_save_card_completed_order_names_no_payment()
{
	$paid = array('amount' => 0, 'installments' => 0, 'card_brand' => '', 'transaction_id' => 'seti_1Abc', 'saved' => true);
	$order = pg_order_payment_completion_transaction(payment_stripe_save_test_waiting(), $paid);
	$values = pg_order_payment_completion_values($order, 'saved', 1760950000, 12, '', null, false);
	pg_assert_same(array('', 0, 0), array($values['transaction_id'], $values['paid_at'], $values['total']));

	$completed = array('status' => 'complete', 'transaction_id' => $values['transaction_id'], 'paid_at' => (string) $values['paid_at']) + payment_stripe_save_test_waiting();
	$never = function () {
		throw new \RuntimeException('waited');
	};
	pg_assert_same($completed, pg_payment_notify_wait_placed(payment_stripe_save_test_message(), $completed, $never, $never));
	$again = pg_payment_notify_outcome('stripe', payment_stripe_save_test_message(), $completed, 'TRY');
	pg_assert_same(array(200, 'nothing', false, false, '', array()), array($again['http'], $again['status'], $again['complete'], $again['mark_paid'], $again['alert'], $again['log']));

	// A paid order keeps its payment's number and date.
	foreach (array('paid', 'authorized') as $status) {
		$order = pg_order_payment_completion_transaction(payment_stripe_save_test_waiting(array('transaction_id' => 'pi_3Abc', 'total' => '4714')), array('amount' => 4714, 'transaction_id' => 'pi_3Abc', 'saved' => false));
		$values = pg_order_payment_completion_values($order, $status, 1760950000, 12, '', null, false);
		pg_assert_same(array('pi_3Abc', 1760950000, 4714), array($values['transaction_id'], $values['paid_at'], $values['total']), $status);
	}
}

function test_payment_stripe_save_card_message_completes_at_nothing_paid()
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/payments/callback.php');
	$receive = substr($source, strpos($source, 'function pg_payment_callback_receive('));
	$free = strpos($receive, "if (\$answer['status'] === 'saved') {\n            \$answer['amount'] = 0;");

	pg_assert_true(($free !== false) && ($free < strpos($receive, 'pg_order_complete_from_payment(')), 'the completion is told that nothing was paid');
	pg_assert_same(null, pg_payment_paid_totals(0, 0, '4714'), 'so an order that totals something by then is refused');
	pg_assert_same(0, pg_payment_paid_totals(0, 0, '0')['total']);
	pg_assert_contains("(\$answer['status'] === 'saved') ? 'saved_not_completed' : 'not_completed'", $receive);
}
