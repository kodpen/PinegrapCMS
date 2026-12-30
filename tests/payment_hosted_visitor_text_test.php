<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what assets/js/payment_hosted.js writes under the payment
 * service's fields when no token could be made: Stripe.js's own words only
 * for a card_error or a validation_error, the site's sentences otherwise.
 * Stripe.js is a stand-in.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Submits the form once per case and answers, by the case's name, the text
// shown, whether the form may be submitted again and the token posted; null
// without Node. A case names the step that fails (submit or token), how
// (result: the promise's error, reject, throw) and the error.
function payment_hosted_visitor_text_test_shown($cases)
{
	$out = array();
	$code = 1;

	if (function_exists('exec')) {
		@exec('node --version 2>&1', $out, $code);
	}

	if ($code !== 0) {
		return null;
	}

	$script = <<<'JS'
var source = require('fs').readFileSync(process.argv[2], 'utf8');
var cases = JSON.parse(process.argv[3]);
var seen = {};

function run(name) {
    var test = cases[name];
    var step = function (at, good) {
        if (test.at !== at) { return Promise.resolve(good); }
        if (test.how === 'result') { return Promise.resolve({ error: test.error }); }

        var error = Object.assign(new Error(''), test.error);
        if (test.how === 'throw') { throw error; }

        return Promise.reject(error);
    };
    var shown = { textContent: '' };
    var token = { value: '' };
    var listeners = {};
    var config = {
        driver: 'stripe',
        client: { publishable_key: 'pk_test_123', amount: 4714, currency: 'eur', payment_method_types: ['card'] },
        messages: { unavailable: 'UNAVAILABLE', invalid: 'INVALID', code: 'CODE' }
    };
    var form = {
        querySelector: function (selector) {
            if (selector.indexOf('payment_token') > 0) { return token; }
            return selector.indexOf(':checked') > 0 ? { value: 'Credit/Debit Card' } : null;
        },
        querySelectorAll: function () { return []; },
        addEventListener: function () {}, contains: function () { return true; },
        requestSubmit: function () {}
    };
    var box = {
        style: {}, parentNode: form,
        closest: function (selector) { return selector === 'form' ? form : null; },
        getAttribute: function () { return JSON.stringify(config); },
        querySelector: function (selector) {
            return { '.pg-eo-hosted-card-element': {}, '.pg-eo-hosted-card-error': shown }[selector] || null;
        }
    };

    global.window = {
        Stripe: function () {
            return {
                elements: function () {
                    return {
                        create: function () { return { mount: function () {} }; },
                        submit: function () { return step('submit', {}); }
                    };
                },
                createConfirmationToken: function () { return step('token', { confirmationToken: { id: 'ctoken_1' } }); }
            };
        }
    };
    global.document = {
        readyState: 'complete',
        addEventListener: function (type, fn) { listeners[type] = fn; },
        querySelectorAll: function (selector) { return selector === '[data-pg-payment-hosted]' ? [box] : []; }
    };
    (0, eval)(source);

    try {
        listeners.submit({ target: form, preventDefault: function () {}, stopImmediatePropagation: function () {} });
    } catch (error) {
        shown.textContent = 'THROWN';
    }

    return new Promise(function (resolve) { setTimeout(resolve, 0); }).then(function () {
        seen[name] = [shown.textContent, !form.pgHosted.busy, token.value];
    });
}

Object.keys(cases).reduce(function (before, name) {
    return before.then(function () { return run(name); });
}, Promise.resolve()).then(function () { console.log(JSON.stringify(seen)); });
JS;

	$file = tempnam(sys_get_temp_dir(), 'pghostedtext');
	file_put_contents($file, $script);
	$out = array();
	exec('node ' . escapeshellarg($file) . ' ' . escapeshellarg(PG_FUNCTIONS_DIR . '/assets/js/payment_hosted.js') . ' ' . escapeshellarg(json_encode($cases)) . ' 2>&1', $out, $code);
	unlink($file);

	$seen = json_decode(implode("\n", $out), true);
	pg_assert_true(is_array($seen), 'node ran: ' . implode("\n", $out));

	return $seen;
}

function test_payment_hosted_shows_stripes_words_only_for_the_visitors_errors()
{
	$words = 'Your card number is incomplete.';
	$secret = 'No such publishable key: pk_live_1';
	$cases = array();
	$expected = array();

	foreach (array('submit', 'token') as $at) {
		foreach (array('validation_error', 'card_error') as $type) {
			$cases[$at . ' ' . $type] = array('at' => $at, 'how' => 'result', 'error' => array('type' => $type, 'message' => $words));
			$expected[$at . ' ' . $type] = array($words, true, '');

			// About the card, but without words of its own.
			$cases[$at . ' ' . $type . ' empty'] = array('at' => $at, 'how' => 'result', 'error' => array('type' => $type, 'message' => ''));
			$expected[$at . ' ' . $type . ' empty'] = array('INVALID', true, '');
		}

		foreach (array('invalid_request_error', 'api_error', 'api_connection_error', 'authentication_error', 'rate_limit_error', 'idempotency_error', 'a_new_type') as $type) {
			$cases[$at . ' ' . $type] = array('at' => $at, 'how' => 'result', 'error' => array('type' => $type, 'message' => $secret));
			$expected[$at . ' ' . $type] = array('UNAVAILABLE', true, '');
		}

		$cases[$at . ' no type'] = array('at' => $at, 'how' => 'result', 'error' => array('message' => $secret));
		$expected[$at . ' no type'] = array('UNAVAILABLE', true, '');

		// The browser's own error and Stripe.js's IntegrationError.
		foreach (array('reject', 'throw') as $how) {
			$cases[$at . ' ' . $how] = array('at' => $at, 'how' => $how, 'error' => array('message' => 'Failed to fetch'));
			$expected[$at . ' ' . $how] = array('UNAVAILABLE', true, '');
		}
	}

	// An answer with neither an error nor a token.
	$cases['no token'] = array('at' => 'token', 'how' => 'result', 'error' => null);
	$expected['no token'] = array('UNAVAILABLE', true, '');

	// Nothing fails: the token is posted and no text is shown.
	$cases['good'] = array('at' => '', 'how' => '', 'error' => null);
	$expected['good'] = array('', true, 'ctoken_1');

	$seen = payment_hosted_visitor_text_test_shown($cases);

	if ($seen === null) {
		return;
	}

	foreach ($expected as $name => $answer) {
		pg_assert_same($answer, isset($seen[$name]) ? $seen[$name] : null, $name);
	}
}
