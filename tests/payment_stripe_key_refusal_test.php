<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a Stripe call refused over the shop's key (401, 403, a key of the
 * other mode): the visitor at the checkout reads the site's own sentence,
 * the log and raw keep Stripe's words for the shop, and of an ordinary
 * refusal only a card error is read in Stripe's words; a card saved without
 * a payment is told as not saved, never as a payment. Stripe is a stand-in (the fixtures of
 * payment_stripe_test.php); every key string is made up.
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

// Stripe's answers about the key: status, error.
function payment_stripe_key_test_refusals()
{
	return array(
		'401'  => array(401, array('type' => 'invalid_request_error', 'message' => 'Invalid API Key provided: sk_test_***456')),
		'401 expired' => array(401, array('type' => 'invalid_request_error', 'code' => 'api_key_expired', 'message' => 'Expired API Key provided: sk_test_***456')),
		'403'  => array(403, array('type' => 'invalid_request_error', 'message' => 'The provided key \'rk_test_***456\' does not have the required permissions for this endpoint.')),
		'test key' => array(400, array('type' => 'invalid_request_error', 'code' => 'resource_missing', 'message' => 'No such confirmationtoken: \'ctoken_1Xyz\'; a similar object exists in live mode, but a test mode key was used to make this request.')),
		'live key' => array(400, array('type' => 'invalid_request_error', 'code' => 'resource_missing', 'message' => 'No such confirmationtoken: \'ctoken_1Xyz\'; a similar object exists in test mode, but a live mode key was used to make this request.')),
	);
}

// Every checkout call a visitor waits for: name => function (Stripe's answer) that gives the driver's.
function payment_stripe_key_test_callers()
{
	$customer = array(200, array('id' => 'cus_Q1'));
	$save = function ($answers) {
		return pg_payment_answer('save_card', pg_payment_stripe_save_card_with(
			payment_stripe_test_order(array('transaction_id' => '')),
			payment_stripe_test_payment(array('customer_id' => 12)),
			payment_stripe_test_settings(),
			payment_stripe_test_http($answers)));
	};

	return array(
		'payment' => function ($answer) {
			return payment_stripe_test_authorize(array('POST /v1/payment_intents' => $answer));
		},
		'subscription start' => function ($answer) {
			return payment_stripe_test_authorize(array('POST /v1/customers' => $answer), array(), array('recurring' => true));
		},
		'subscription payment' => function ($answer) use ($customer) {
			return payment_stripe_test_authorize(array('POST /v1/customers' => $customer, 'POST /v1/payment_intents' => $answer), array(), array('recurring' => true));
		},
		'BLIK' => function ($answer) {
			return payment_stripe_test_authorize(array('POST /v1/payment_intents' => $answer), array('currency' => 'pln', 'locale' => 'pl', 'methods' => array('blik' => true)), array('blik_code' => '123456'));
		},
		'card saved, customer' => function ($answer) use ($save) {
			return $save(array('POST /v1/customers' => $answer));
		},
		'card saved' => function ($answer) use ($save, $customer) {
			return $save(array('POST /v1/customers' => $customer, 'POST /v1/setup_intents' => $answer));
		},
	);
}

function test_payment_stripe_key_refusal_is_not_read_by_the_visitor()
{
	foreach (payment_stripe_key_test_callers() as $caller => $call) {
		foreach (payment_stripe_key_test_refusals() as $name => $refusal) {
			$answer = $call(array($refusal[0], array('error' => $refusal[1])));
			$where = $caller . ', ' . $name;

			pg_assert_false($answer['success'], $where);
			pg_assert_same(lang('This payment method is not available.'), $answer['error'], $where . ': the site\'s sentence');
			pg_assert_same($refusal[1]['message'], $answer['raw']['message'], $where . ': raw keeps Stripe\'s words');
			pg_assert_same($refusal[1]['code'] ?? '', $answer['raw']['code'], $where . ': and its code');
			pg_assert_same(1, count($answer['log']), $where . ': one line');
			pg_assert_contains(rtrim($refusal[1]['message'], '.'), $answer['log'][0], $where . ': the log too');
		}
	}
}

function test_payment_stripe_other_refusals_name_the_card_only()
{
	$refusals = array(
		array(402, array('type' => 'card_error', 'code' => 'card_declined', 'decline_code' => 'insufficient_funds', 'message' => 'Your card has insufficient funds.'), lang('Your card has insufficient funds.')),
		array(402, array('type' => 'card_error', 'code' => 'card_declined', 'decline_code' => 'pickup_card', 'message' => 'Your card cannot be used.'), 'Your card cannot be used.'),
		array(400, array('type' => 'invalid_request_error', 'code' => 'resource_missing', 'message' => 'No such confirmationtoken: \'ctoken_1Xyz\''), lang('The payment was not accepted.')),
		array(400, array('type' => 'invalid_request_error', 'message' => 'Your account cannot currently make live charges.'), lang('The payment was not accepted.')),
	);

	foreach (payment_stripe_key_test_callers() as $caller => $call) {
		foreach ($refusals as $refusal) {
			if (($caller === 'BLIK') && ($refusal[0] === 402)) {
				// BLIK has sentences of its own for a declined payment.
				continue;
			}

			// Where only the card is kept there is no payment to speak of.
			$sentence = ((strpos($caller, 'card saved') === 0) && ($refusal[2] === lang('The payment was not accepted.')))
				? lang('Your card could not be saved. Please try again or use another card.')
				: $refusal[2];

			$answer = $call(array($refusal[0], array('error' => $refusal[1])));
			pg_assert_same($sentence, $answer['error'], $caller . ': ' . $refusal[1]['message']);
			pg_assert_same($refusal[1]['message'], $answer['raw']['message'], $caller . ': raw keeps Stripe\'s words');
			pg_assert_contains(rtrim($refusal[1]['message'], '.'), $answer['log'][0], $caller . ': the log too');
		}
	}

	// Not Stripe's own refusal: a proxy on the way.
	$proxy = payment_stripe_test_authorize(array('POST /v1/payment_intents' => array(403, null)));
	pg_assert_same(lang('The payment was not accepted.'), $proxy['error']);
}

// Read by the staff, in the subscription's history: the cause stays.
function test_payment_stripe_renewal_keeps_the_cause_for_the_staff()
{
	$message = 'Invalid API Key provided: sk_test_***456';
	$answer = payment_stripe_test_renew(array(
		'GET /v1/customers/cus_Q1a/payment_methods' => payment_stripe_test_wallet(array('pm_1Old')),
		'POST /v1/payment_intents'                   => array(401, array('error' => array('type' => 'invalid_request_error', 'message' => $message))),
	));

	pg_assert_same($message, $answer['error']);
	pg_assert_same('refused', $answer['raw']['keys']);
}

function test_payment_stripe_renewal_keeps_stripes_words_of_any_type()
{
	$message = 'Your account cannot currently make live charges.';
	$answer = payment_stripe_test_renew(array(
		'GET /v1/customers/cus_Q1a/payment_methods' => payment_stripe_test_wallet(array('pm_1Old')),
		'POST /v1/payment_intents'                   => array(400, array('error' => array('type' => 'invalid_request_error', 'message' => $message))),
	));

	pg_assert_same($message, $answer['error']);
	pg_assert_same('unsent', $answer['charge']);
	pg_assert_same('', $answer['raw']['code']);
	pg_assert_contains(' (invalid_request_error)', $answer['log'][0]);
}

// A server error at Stripe while the card is saved: nothing was charged.
function test_payment_stripe_setup_server_error_speaks_of_the_card()
{
	$callers = payment_stripe_key_test_callers();

	foreach (array('card saved, customer', 'card saved') as $caller) {
		$answer = $callers[$caller](array(500, array('error' => array('type' => 'api_error', 'message' => 'An unknown error occurred'))));
		pg_assert_same(lang('Your card could not be saved. Please try again or use another card.'), $answer['error'], $caller);
		pg_assert_false($answer['unclear'], $caller);
		pg_assert_contains('An unknown error occurred (api_error)', $answer['log'][0], $caller);
	}
}

// The visitor is back from the bank's page: Stripe's answer about the SetupIntent.
function payment_stripe_key_test_setup_return($answer)
{
	return pg_payment_answer('complete', pg_payment_stripe_setup_complete_with(
		payment_stripe_test_order(array('transaction_id' => '')),
		array('setup_intent' => 'seti_1Abc', 'order_id' => '438'),
		payment_stripe_test_settings(),
		payment_stripe_test_http(array('GET /v1/setup_intents/seti_1Abc' => $answer))));
}

// A card saved without a payment, refused after the visitor came back from the bank.
function test_payment_stripe_setup_error_names_the_card_only()
{
	$setup = function ($error) {
		return payment_stripe_key_test_setup_return(array(200, array('id' => 'seti_1Abc', 'object' => 'setup_intent', 'status' => 'requires_payment_method', 'metadata' => array('order_id' => '438'), 'last_setup_error' => $error)));
	};

	$card = $setup(array('type' => 'card_error', 'code' => 'pickup_card', 'message' => 'Your card cannot be used.'));
	pg_assert_same('Your card cannot be used.', $card['error']);

	$request = $setup(array('type' => 'invalid_request_error', 'message' => 'No such thing'));
	pg_assert_same(lang('Your card could not be saved. Please try again or use another card.'), $request['error']);
	pg_assert_same(array('message' => 'No such thing', 'code' => ''), $request['raw']);
	pg_assert_contains('No such thing (invalid_request_error)', $request['log'][0]);
}

// The SetupIntent cannot be read on the way back: the sentences are those of
// the way there, and the wait goes on.
function test_payment_stripe_setup_return_tells_the_refusal_as_before_the_bank()
{
	$state = array('setup_intent' => 'seti_1Abc', 'order_id' => '438');

	foreach (payment_stripe_key_test_refusals() as $name => $refusal) {
		$answer = payment_stripe_key_test_setup_return(array($refusal[0], array('error' => $refusal[1])));
		pg_assert_same(lang('This payment method is not available.'), $answer['error'], $name);
		pg_assert_same($state, $answer['state'], $name);
		pg_assert_same($refusal[1]['message'], $answer['raw']['message'], $name);
		pg_assert_contains(rtrim($refusal[1]['message'], '.'), $answer['log'][0], $name);
	}

	foreach (array(
		array(400, array('error' => array('type' => 'invalid_request_error', 'message' => 'No such setupintent'))),
		array(500, array('error' => array('type' => 'api_error', 'message' => 'An unknown error occurred'))),
		array(500, array()),
	) as $answer) {
		$refused = payment_stripe_key_test_setup_return($answer);
		pg_assert_same(lang('Your card could not be saved. Please try again or use another card.'), $refused['error']);
		pg_assert_same($state, $refused['state']);
	}
}

// Stripe (classic): the bundled library throws, submit_order.php asks for the sentence.
function test_payment_stripe_classic_error_follows_the_same_rule()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/stripe/lib/Stripe.php');

	$thrown = function ($status, $error) {
		$requestor = new Stripe_ApiRequestor('sk_test_x');

		try {
			$requestor->handleApiError(json_encode(array('error' => $error)), $status, array('error' => $error));
		} catch (Exception $e) {
			return $e;
		}
	};
	$general = lang('The payment was not accepted.');

	$cases = array(
		'unknown card code' => array($thrown(402, array('type' => 'card_error', 'code' => 'pickup_card', 'message' => 'Your card cannot be used.')), 'Your card cannot be used.'),
		'decline code'      => array($thrown(402, array('type' => 'card_error', 'code' => 'card_declined', 'decline_code' => 'insufficient_funds', 'message' => 'x')), lang('Your card has insufficient funds.')),
		'request'           => array($thrown(400, array('type' => 'invalid_request_error', 'message' => 'Missing required param: amount.')), $general),
		'refused key'       => array($thrown(401, array('type' => 'invalid_request_error', 'message' => 'Invalid API Key provided: sk_test_***456')), lang('This payment method is not available.')),
		'no body'           => array(new Stripe_ApiError('Invalid response object from API: <html> (HTTP response code was 502)', 502, '<html>', null), $general),
		'no key'            => array(new Stripe_AuthenticationError('No API key provided.'), $general),
		'not reached'       => array(new Stripe_ApiConnectionError('Could not connect to Stripe.'), lang('The payment service could not be reached.')),
		'not Stripe\'s'     => array(new Exception('Something else'), $general),
	);

	foreach ($cases as $name => $case) {
		pg_assert_same($case[1], pg_payment_stripe_classic_error($case[0]), $name);
	}

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php');
	pg_assert_contains('pg_payment_stripe_classic_error($e)', $source, 'the checkout asks for the sentence');
}

// Stripe (classic) has no idempotency key: a charge whose answer was lost may
// have been taken, and pressing the button again would take it twice.
function test_payment_stripe_classic_lost_answer_is_unclear()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/stripe/lib/Stripe.php');

	$curl = function ($errno) {
		try {
			(new Stripe_ApiRequestor('sk_test_x'))->handleCurlError($errno, 'words of cURL');
		} catch (Exception $e) {
			return $e;
		}
	};

	$cases = array(
		'timeout'          => array($curl(28), true),
		'empty reply'      => array($curl(52), true),
		'receive error'    => array($curl(56), true),
		'server error'     => array(new Stripe_ApiError('Internal', 500, '{}', array('error' => array('type' => 'api_error', 'message' => 'Internal'))), true),
		'a proxy\'s page'  => array(new Stripe_ApiError('Invalid response body from API: <html> (HTTP response code was 200)', 200, '<html>', null), true),
		'no host'          => array($curl(6), false),
		'no connection'    => array($curl(7), false),
		'certificate'      => array($curl(60), false),
		'before the send'  => array(new Stripe_ApiConnectionError('Could not connect to Stripe. Reason was: x'), false),
		'declined'         => array(new Stripe_CardError('Your card was declined.', null, 'card_declined', 402, '{}', array('error' => array('type' => 'card_error', 'code' => 'card_declined'))), false),
		'refused key'      => array(new Stripe_AuthenticationError('Invalid API Key provided', 401, '{}', array()), false),
		'not Stripe\'s'    => array(new Exception('[errno 28]'), false),
	);

	foreach ($cases as $name => $case) {
		pg_assert_same($case[1], pg_payment_stripe_classic_unclear($case[0]), $name);
	}

	// The checkout says not to pay again and tells the staff.
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php');
	$catch = substr($source, strpos($source, 'Stripe_Charge::create('), 3500);
	pg_assert_contains('pg_payment_stripe_classic_unclear($e)', $catch);
	pg_assert_contains('pg_payment_unanswered_no_answer(0, ', $catch);
	pg_assert_same(false, strpos($catch, 'pg_payment_unclear_alert('), 'one alert, the shared one');
}
