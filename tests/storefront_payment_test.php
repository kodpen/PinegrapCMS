<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an application's checkout paid on a payment service's own page
 * (includes/fn/storefront_payment.php): the signed address of the return,
 * what the start asks and keeps, what each answer of the service makes of the
 * order, and that the address decides nothing. PayPal's own driver is asked
 * with a stand-in for the HTTP caller and the saved answers in
 * tests/fixtures/paypal/.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/storefront_payment.php');
require_once(PG_FUNCTIONS_DIR . '/includes/payments/paypal.php');

const STOREFRONT_PAYMENT_PAYPAL = '5O190127TN364715T';

function storefront_payment_test_order($changes = array())
{
	return $changes + array('id' => '438', 'status' => 'incomplete', 'order_number' => '0', 'transaction_id' => STOREFRONT_PAYMENT_PAYPAL, 'payment_method' => 'PayPal Checkout', 'total' => '12345', 'currency_code' => '', 'reference_code' => 'AB12CD34EF');
}

// A return with everything around it played and noted. $answer is the
// service's, or a function (driver, order, total).
function storefront_payment_test_return($answer, $order = array(), $named = STOREFRONT_PAYMENT_PAYPAL, array $io = array())
{
	$steps = array();
	$note = function ($step, $value = true) use (&$steps) {
		return function () use (&$steps, $step, $value) {
			$steps[] = $step;

			return $value;
		};
	};

	$state = pg_storefront_payment_return(438, $named, $io + array(
		'lock'     => $note('lock'),
		'unlock'   => $note('unlock'),
		'order'    => function () use ($order) {
			return ($order === null) ? null : storefront_payment_test_order($order);
		},
		'ask'      => function ($driver, $order, $total) use (&$steps, $answer) {
			$steps[] = 'ask ' . $driver . ' ' . $total;

			return is_array($answer) ? pg_payment_answer('complete', $answer) : $answer($driver, $order, $total);
		},
		'complete' => function ($order, $answer) use (&$steps) {
			$steps[] = 'complete ' . $answer['status'] . ' ' . $answer['amount'] . ' ' . $answer['transaction_id'];

			return array('status' => 'completed');
		},
		'record'   => $note('record'),
		'log'      => $note('log'),
		'alert'    => $note('alert'),
		'let_go'   => $note('let go'),
		'release'  => $note('release'),
	));

	return array($state, $steps);
}

/* ---------------------------------------------------------------------------
   The address
   --------------------------------------------------------------------------- */

function test_storefront_payment_return_address_is_signed()
{
	$address = 'https://app.example.com/done?cart=1&x=%20a+b/c~';
	parse_str(pg_storefront_payment_return_query(438, $address, 'key'), $query);

	pg_assert_same(array('order_id' => 438, 'address' => $address), pg_storefront_payment_return_read($query, 'key'));
	pg_assert_same(array('order_id' => 438, 'address' => $address), pg_storefront_payment_return_read($query + array('token' => 'x', 'PayerID' => 'y'), 'key'), 'the service adds its own');
	pg_assert_false(strpos(http_build_query($query), '://') !== false, 'no whole address stands in the query');

	parse_str(pg_storefront_payment_return_query(438, '', 'key'), $none);
	pg_assert_same(array('order_id' => 438, 'address' => ''), pg_storefront_payment_return_read($none, 'key'));

	$other = rtrim(strtr(base64_encode('https://evil.example/'), '+/', '-_'), '=');

	foreach (array(
		'another order'   => array('order' => '439') + $query,
		'another address' => array('to' => $other) + $query,
		'no address'      => array('to' => '') + $query,
		'no signature'    => array('sign' => '') + $query,
		'a list'          => array('sign' => array($query['sign'])) + $query,
		'zeros before'    => array('order' => '0438') + $query,
		'nothing'         => array(),
	) as $name => $changed) {
		pg_assert_same(null, pg_storefront_payment_return_read($changed, 'key'), $name);
	}

	pg_assert_same(null, pg_storefront_payment_return_read($query, 'another key'));
	pg_assert_same('', pg_storefront_payment_return_query(438, $address, ''), 'a site without a key of its own signs nothing');
	pg_assert_same(null, pg_storefront_payment_return_read(array('sign' => pg_storefront_payment_signature(438, $address, '')) + $query, ''), 'and believes nothing');
}

/* ---------------------------------------------------------------------------
   The start
   --------------------------------------------------------------------------- */

function storefront_payment_test_start($answer, $driver = 'paypal', $key = 'key')
{
	$seen = array('args' => null, 'written' => null, 'log' => 0, 'alert' => 0);
	$started = pg_storefront_payment_start(438, array('subtotal' => 10000, 'discount' => 100, 'tax' => 1445, 'shipping' => 1000, 'gift_card_discount' => 0, 'total' => 12345),
		'PayPal Checkout', $driver, '{"preinfo":1}', array('user_id' => 7, 'ip' => '5.6.7.8', 'stated' => ''), 'https://app.example.com/done', array(
			'key'     => $key,
			'page'    => function ($page) { return 'https://shop.example/pinegrap/' . $page; },
			'order'   => function () { return storefront_payment_test_order(array('transaction_id' => '')); },
			'lines'   => function () { return array(array('price' => 10000, 'quantity' => 1)); },
			'ship_to' => function () { return array(); },
			'call'    => function ($driver, $args) use (&$seen, $answer) { $seen['args'] = $args; return pg_payment_answer('authorize', $answer); },
			'write'   => function ($query, $order_id, $stated) use (&$seen) { $seen['written'] = $query; },
			'log'     => function () use (&$seen) { $seen['log']++; },
			'alert'   => function () use (&$seen) { $seen['alert']++; },
		));

	return array($started, $seen);
}

function test_storefront_payment_start_keeps_the_payment_on_the_order()
{
	$redirect = array('success' => true, 'status' => 'redirect', 'transaction_id' => STOREFRONT_PAYMENT_PAYPAL, 'redirect_url' => 'https://www.paypal.com/checkoutnow?token=5O');
	list($started, $seen) = storefront_payment_test_start($redirect);

	pg_assert_same(array('url' => 'https://www.paypal.com/checkoutnow?token=5O', 'error' => ''), $started);
	pg_assert_same(12345, $seen['args'][1]);
	pg_assert_same('5.6.7.8', $seen['args'][2]['ip']);
	pg_assert_contains('/storefront_payment_return.php?', $seen['args'][2]['return_url']);

	parse_str((string) parse_url($seen['args'][2]['return_url'], PHP_URL_QUERY), $query);
	pg_assert_same(array('order_id' => 438, 'address' => 'https://app.example.com/done'), pg_storefront_payment_return_read($query, 'key'));

	pg_assert_same(array(STOREFRONT_PAYMENT_PAYPAL, '12345', 'PayPal Checkout', '10000', '100', '1445', '1000', '0', '0'), array_slice($seen['written']['params'], 0, 9));
	pg_assert_same('438', end($seen['written']['params']));
	pg_assert_contains("AND status = 'incomplete'", $seen['written']['sql']);
}

function test_storefront_payment_start_that_sends_nobody_away()
{
	$redirect = array('success' => true, 'status' => 'redirect', 'transaction_id' => STOREFRONT_PAYMENT_PAYPAL, 'redirect_url' => 'https://www.paypal.com/x');

	foreach (array(
		'refused'      => array(array('success' => false, 'error' => 'no'), 0),
		'unclear'      => array(array('success' => false, 'unclear' => true, 'error' => 'no'), 1),
		'no reference' => array(array('transaction_id' => '') + $redirect, 0),
	) as $name => $case) {
		list($started, $seen) = storefront_payment_test_start($case[0]);
		pg_assert_same('', $started['url'], $name);
		pg_assert_true($started['error'] !== '', $name);
		pg_assert_same(null, $seen['written'], $name);
		pg_assert_same(array($case[1], $case[1]), array($seen['log'], $seen['alert']), $name);
	}

	foreach (array('a site without its own key' => array('paypal', ''), 'another service' => array('stripe', 'key')) as $name => $case) {
		list($started, $seen) = storefront_payment_test_start($redirect, $case[0], $case[1]);
		pg_assert_same('', $started['url'], $name);
		pg_assert_same(null, $seen['args'], $name . ': nothing is asked');
	}
}

/* ---------------------------------------------------------------------------
   The return
   --------------------------------------------------------------------------- */

function test_storefront_payment_return_completes_a_paid_order_once()
{
	$paid = array('success' => true, 'status' => 'paid', 'transaction_id' => 'CAP1', 'amount' => 12345, 'log' => array('taken'));

	pg_assert_same(array('placed', array('lock', 'ask paypal 12345', 'log', 'complete paid 12345 CAP1', 'record', 'unlock')), storefront_payment_test_return($paid));
	pg_assert_same(array('placed', array('lock', 'ask pay_with_iyzico 12345', 'log', 'complete paid 12345 CAP1', 'record', 'unlock')),
		storefront_payment_test_return($paid, array('transaction_id' => 'iyzico-page-abc', 'payment_method' => 'Pay with iyzico'), ''));
	pg_assert_same(array('placed', array('lock', 'unlock')), storefront_payment_test_return($paid, array('status' => 'complete', 'order_number' => '1001')), 'a second return asks nothing');
	pg_assert_same('placed', storefront_payment_test_return(array('status' => 'pending') + $paid)[0], 'PayPal still reviews it');

	list($state, $steps) = storefront_payment_test_return($paid, array(), '', array('complete' => function () {
		return array('status' => 'refused', 'reason' => 'the items changed');
	}));
	pg_assert_same('open', $state, 'paid, but not to be completed');
	pg_assert_contains('alert', implode(',', $steps));
}

function test_storefront_payment_return_without_a_payment()
{
	$untaken = pg_payment_paypal_untaken(array('success' => false, 'error' => 'cancelled', 'log' => array('l')));

	pg_assert_same(array('unpaid', array('lock', 'ask paypal 12345', 'log', 'let go', 'release', 'unlock')), storefront_payment_test_return($untaken));
	pg_assert_same(array('open', array('lock', 'ask paypal 12345', 'log', 'unlock')), storefront_payment_test_return($untaken, array(), 'EARLIER1'), 'the return of an earlier payment ends no later one');
	pg_assert_same(array('open', array('lock', 'ask paypal 12345', 'unlock')), storefront_payment_test_return(array('success' => false, 'error' => 'does not match')), 'only what PayPal says was not taken is let go of');
	pg_assert_same(array('open', array('lock', 'ask paypal 12345', 'log', 'alert', 'unlock')), storefront_payment_test_return(array('success' => false, 'unclear' => true, 'error' => 'no answer')));
	pg_assert_same('open', storefront_payment_test_return($untaken, array(), STOREFRONT_PAYMENT_PAYPAL, array('let_go' => function () { return false; }))[0]);

	$none = function () { return pg_payment_answer('earlier', array('success' => true, 'status' => 'none')); };
	$page = array('transaction_id' => 'iyzico-page-abc', 'payment_method' => 'Pay with iyzico');
	pg_assert_same(array('unpaid', array('lock', 'ask pay_with_iyzico 12345', 'release', 'unlock')), storefront_payment_test_return($none, $page, ''));

	pg_assert_same(array('unpaid', array('lock', 'unlock')), storefront_payment_test_return($none, array('transaction_id' => '')), 'let go of since');
	pg_assert_same(array('open', array('lock', 'unlock')), storefront_payment_test_return($none, array('transaction_id' => 'pi_1')), 'now at another service');
	pg_assert_same(array('open', array('lock', 'unlock')), storefront_payment_test_return($none, null));
	pg_assert_same(array('open', array()), storefront_payment_test_return($none, array(), '', array('lock' => function () { return false; })), 'another request works on it');
}

// PayPal's own driver over the row alone: the return tells it nothing.
function test_storefront_payment_paypal_is_asked_by_the_order_alone()
{
	$fixture = function ($name, $changes = array()) {
		return array_replace_recursive((array) json_decode((string) file_get_contents(__DIR__ . '/fixtures/paypal/' . $name . '.json'), true), $changes);
	};
	$path = '/v2/checkout/orders/' . STOREFRONT_PAYMENT_PAYPAL;
	$asked = array();
	$ask = function ($answers, $order = array()) use (&$asked, $fixture) {
		$asked = array();

		return storefront_payment_test_return(function ($driver, $order, $total) use (&$asked, $answers, $fixture) {
			return pg_storefront_payment_ask_paypal($order, $total, function ($operation, $args) use (&$asked, $answers, $fixture) {
				$args[] = array('client_id' => 'a', 'client_secret' => 'b', 'mode' => 'sandbox', 'currency' => 'EUR', 'locale' => 'en');
				$args[] = function ($method, $url) use (&$asked, $answers, $fixture) {
					$name = $method . ' ' . preg_replace('#^https://[^/]+#', '', $url);
					$asked[] = $name;
					$answers += array('POST /v1/oauth2/token' => array(200, $fixture('token')));

					return isset($answers[$name]) ? array('status' => $answers[$name][0], 'body' => $answers[$name][1], 'error' => '') : array('status' => 0, 'body' => null, 'error' => 'gone');
				};

				return pg_payment_answer($operation, call_user_func_array('pg_payment_paypal_complete_with', $args));
			});
		}, $order);
	};
	$approved = array('GET ' . $path => array(200, $fixture('order_approved')));
	$captured = array('POST ' . $path . '/capture' => array(201, $fixture('order_captured')));

	list($state, $steps) = $ask($approved + $captured);
	pg_assert_same('placed', $state);
	pg_assert_contains('complete paid 12345 ', implode(',', $steps));

	pg_assert_same('open', $ask($approved + $captured, array('total' => '12344'))[0], 'another sum is not captured');
	pg_assert_false(in_array('POST ' . $path . '/capture', $asked, true));

	foreach (array('another currency' => array('amount' => array('currency_code' => 'USD')), 'another order' => array('custom_id' => '439')) as $name => $unit) {
		pg_assert_same('open', $ask(array('GET ' . $path => array(200, $fixture('order_approved', array('purchase_units' => array($unit))))) + $captured)[0], $name);
		pg_assert_false(in_array('POST ' . $path . '/capture', $asked, true), $name);
	}

	list($state, $steps) = $ask(array('GET ' . $path => array(200, $fixture('order_approved', array('status' => 'CREATED')))));
	pg_assert_same('unpaid', $state, 'the shopper cancelled');
	pg_assert_contains('let go', implode(',', $steps));

	pg_assert_same('unpaid', $ask($approved + array('POST ' . $path . '/capture' => array(422, $fixture('capture_instrument_declined'))))[0], 'declined');
	pg_assert_same('open', $ask($approved)[0], 'the capture got no answer');
	pg_assert_same('open', $ask(array())[0], 'PayPal cannot be reached');
}

/* ---------------------------------------------------------------------------
   Not offered
   --------------------------------------------------------------------------- */

function test_storefront_payment_services_are_not_offered()
{
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_checkout_pay.php');
	pg_assert_same(1, preg_match('/^function api_storefront_payment_services\(\) \{\s+return array\(\);\s+\}/m', $code), 'an application is given none of them');

	foreach (array_keys(pg_storefront_payment_drivers()) as $driver) {
		pg_assert_true(pg_payment_can($driver, 'authorize'), $driver);
	}

	pg_assert_contains("in_array(\$driver, api_storefront_payment_services(), true)", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/storefront_confirm_page.php'));
}

function test_storefront_payment_return_page_says_what_became_of_it()
{
	$home = array('name' => 'Shop <1>', 'url' => '/');

	foreach (array('placed' => 'Thank you for your order', 'unpaid' => 'Your order has not been placed', 'open' => 'Your payment is being checked', 'invalid' => 'This link is not valid.') as $state => $title) {
		$html = pg_storefront_payment_return_page($state, 'en', $home);
		pg_assert_contains('<h2>' . h(lang($title)) . '</h2>', $html, $state);
		pg_assert_contains('Shop &lt;1&gt;', $html, $state);
	}
}
