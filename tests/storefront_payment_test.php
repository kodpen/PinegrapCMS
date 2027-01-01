<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a storefront API order paid on PayPal's or iyzico's own page
 * (includes/fn/storefront_payment.php): what the start keeps, what each
 * answer of the service makes of the order when the shopper is back, and that
 * the address decides nothing. PayPal's own driver is asked with a stand-in
 * for the HTTP caller and the saved answers in tests/fixtures/paypal/.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/api/storefront.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/storefront_pay.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/api_order_payment.php');
require_once(PG_FUNCTIONS_DIR . '/includes/payments/paypal.php');

const STOREFRONT_PAYMENT_PAYPAL = '5O190127TN364715T';

function storefront_payment_test_order($changes = array())
{
	return $changes + array('id' => '438', 'status' => 'incomplete', 'order_number' => '0', 'transaction_id' => STOREFRONT_PAYMENT_PAYPAL, 'payment_method' => 'PayPal Checkout', 'total' => '12345', 'currency_code' => '', 'reference_code' => 'AB12CD34EF');
}

// A return with everything around it played and noted. $answer is the
// service's, or a function (driver, order, total). Gives what became of the
// payment, '' when nothing was asked, and the steps.
function storefront_payment_test_return($answer, $order = array(), $named = STOREFRONT_PAYMENT_PAYPAL, array $io = array())
{
	$steps = array();
	$note = function ($step) use (&$steps) {
		return function () use (&$steps, $step) {
			$steps[] = $step;

			return true;
		};
	};

	$paid = pg_api_payment_return(array('order' => 438, 'app' => 7, 'currency' => 'EUR', 'address' => ''), array('token' => $named), $io + array(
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
		'fee'      => $note('fee'),
		'log'      => $note('log'),
		'alert'    => $note('alert'),
		'let_go'   => $note('let go'),
		'unhold'   => $note('release'),
		'unsure'   => $note('kept'),
		'forget'   => $note('forget'),
	));

	return array(($paid === null) ? '' : $paid['status'], $steps);
}

/* ---------------------------------------------------------------------------
   The start
   --------------------------------------------------------------------------- */

function storefront_payment_test_start($answer)
{
	$seen = array('asked' => null, 'written' => array(), 'did' => array());
	$note = function ($what) use (&$seen) {
		return function () use (&$seen, $what) { $seen['did'][] = $what; return true; };
	};
	$started = pg_api_order_pay(438, array(
		'method' => 'PayPal Checkout', 'driver' => 'paypal', 'totals' => array('total' => 12345), 'acceptance' => 'a', 'address' => '', 'token' => '',
		'return_to' => 'https://app.example.com/done', 'app_id' => 7, 'customer_id' => 0, 'request' => array('basket_id' => '438', 'ip' => '5.6.7.8'),
	), array(
		'order'     => function () { return storefront_payment_test_order(array('transaction_id' => '')); },
		'before'    => function ($order) { return array('answer' => null, 'driver' => '', 'method' => '', 'log' => array(), 'order' => $order); },
		'write'     => function ($id, $totals, $method, $driver, $acceptance, $address, $transaction_id) use (&$seen) { $seen['written'][] = $totals['total'] . ' ' . $driver . ' ' . $transaction_id; },
		'charge'    => function ($driver, $order, $amount, $request) use (&$seen, $answer) { $seen['asked'] = $request; return pg_payment_answer('authorize', $answer); },
		'recurring' => function () { return false; },
		'address'   => function ($token) { return 'https://shop.example/payment_return.php?to=' . $token; },
		'key'       => function () { return 'key'; },
		'log'       => $note('log'),
		'alert'     => $note('alert'),
		'unhold'    => $note('release'),
		'unsure'    => $note('kept'),
	));

	return array($started, $seen);
}

function test_storefront_payment_start_keeps_the_payment_on_the_order()
{
	list($started, $seen) = storefront_payment_test_start(array('success' => true, 'status' => 'redirect', 'transaction_id' => STOREFRONT_PAYMENT_PAYPAL, 'redirect_url' => 'https://www.paypal.com/x'));

	pg_assert_same(array('status' => 'redirect', 'url' => 'https://www.paypal.com/x'), $started);
	pg_assert_same(array('12345 paypal ', '12345 paypal ' . STOREFRONT_PAYMENT_PAYPAL), $seen['written']);
	pg_assert_same(array('438', '5.6.7.8'), array($seen['asked']['basket_id'], $seen['asked']['ip']), 'what the page needs, and the connection\'s address over none');
	parse_str((string) parse_url($seen['asked']['return_url'], PHP_URL_QUERY), $query);
	pg_assert_same('https://app.example.com/done', pg_api_payment_return_read($query['to'], 'key')['address']);
	pg_assert_same(array(), $seen['did'], 'the stock stays held');
}

function test_storefront_payment_start_that_sends_nobody_away()
{
	foreach (array(
		'refused'      => array(array('success' => false, 'error' => 'no'), 'declined'),
		'unclear'      => array(array('success' => false, 'unclear' => true, 'error' => 'no'), 'unclear'),
		'no reference' => array(array('success' => true, 'status' => 'redirect', 'transaction_id' => '', 'redirect_url' => 'https://www.paypal.com/x'), 'declined'),
	) as $name => $case) {
		list($started, $seen) = storefront_payment_test_start($case[0]);
		pg_assert_same($case[1], $started['status'], $name);
		pg_assert_true($started['error'] !== '', $name);
		pg_assert_same(array('12345 paypal '), $seen['written'], $name);
		pg_assert_same($case[1] === 'declined', in_array('release', $seen['did'], true), $name);
		pg_assert_same($case[1] === 'unclear', in_array('alert', $seen['did'], true), $name);
	}
}

// Without a signed return address no payment is started, and the stock held
// for it is free for the next shopper.
function test_storefront_payment_without_a_return_address_lets_the_stock_go()
{
	$did = array();
	$started = pg_api_order_pay(438, array(
		'method' => 'PayPal Checkout', 'driver' => 'paypal', 'totals' => array('total' => 12345), 'acceptance' => '', 'address' => '', 'token' => '',
		'return_to' => 'https://app.example.com/done', 'app_id' => 7, 'customer_id' => 0,
	), array(
		'order'  => function () { return storefront_payment_test_order(array('transaction_id' => '')); },
		'before' => function ($order) { return array('answer' => null, 'driver' => '', 'method' => '', 'log' => array(), 'order' => $order); },
		'write'  => function () {},
		'charge' => function () use (&$did) { $did[] = 'charge'; return pg_payment_answer('authorize', array('success' => false)); },
		'key'    => function () { return ''; },
		'unhold' => function ($order_id) use (&$did) { $did[] = 'release ' . $order_id; },
	));

	pg_assert_same(array('declined', array('release 438')), array($started['status'], $did));
}

/* ---------------------------------------------------------------------------
   The return
   --------------------------------------------------------------------------- */

function test_storefront_payment_return_completes_a_paid_order_once()
{
	$paid = array('success' => true, 'status' => 'paid', 'transaction_id' => 'CAP1', 'amount' => 12345, 'log' => array('taken'));

	pg_assert_same(array('placed', array('lock', 'ask paypal 12345', 'log', 'complete paid 12345 CAP1', 'record', 'fee', 'unlock')), storefront_payment_test_return($paid));
	pg_assert_same(array('placed', array('lock', 'ask pay_with_iyzico 12345', 'log', 'complete paid 12345 CAP1', 'record', 'fee', 'unlock')),
		storefront_payment_test_return($paid, array('transaction_id' => 'iyzico-page-abc', 'payment_method' => 'Pay with iyzico'), ''));
	pg_assert_same(array('', array('lock', 'unlock')), storefront_payment_test_return($paid, array('status' => 'complete', 'order_number' => '1001')), 'a second return asks nothing');
	pg_assert_same('placed', storefront_payment_test_return(array('status' => 'pending') + $paid)[0], 'PayPal still reviews it');

	list($state, $steps) = storefront_payment_test_return($paid, array(), '', array('complete' => function () {
		return array('status' => 'refused', 'reason' => 'the items changed');
	}));
	pg_assert_same('unclear', $state, 'paid, but not to be completed');
	pg_assert_true(in_array('alert', $steps, true));
	pg_assert_false(in_array('release', $steps, true));
}

function test_storefront_payment_return_without_a_payment()
{
	$untaken = pg_payment_paypal_untaken(array('success' => false, 'error' => 'cancelled', 'log' => array('l')));

	pg_assert_same(array('declined', array('lock', 'ask paypal 12345', 'let go', 'log', 'release', 'forget', 'unlock')), storefront_payment_test_return($untaken));
	pg_assert_same(array('unclear', array('lock', 'ask paypal 12345', 'log', 'unlock')), storefront_payment_test_return($untaken, array(), 'EARLIER1'), 'the return of an earlier payment ends no later one');
	pg_assert_same('unclear', storefront_payment_test_return($untaken, array(), array(STOREFRONT_PAYMENT_PAYPAL))[0], 'a list names nothing');
	pg_assert_same(array('unclear', array('lock', 'ask paypal 12345', 'unlock')), storefront_payment_test_return(array('success' => false, 'error' => 'does not match')), 'only what PayPal says was not taken is let go of');
	pg_assert_same(array('unclear', array('lock', 'ask paypal 12345', 'log', 'alert', 'kept', 'unlock')), storefront_payment_test_return(array('success' => false, 'unclear' => true, 'error' => 'no answer')));
	pg_assert_same('unclear', storefront_payment_test_return($untaken, array(), STOREFRONT_PAYMENT_PAYPAL, array('let_go' => function () { return false; }))[0]);

	$none = function () { return pg_payment_answer('earlier', array('success' => true, 'status' => 'none')); };
	$page = array('transaction_id' => 'iyzico-page-abc', 'payment_method' => 'Pay with iyzico');
	pg_assert_same(array('declined', array('lock', 'ask pay_with_iyzico 12345', 'release', 'forget', 'unlock')), storefront_payment_test_return($none, $page, ''));

	pg_assert_same(array('', array('lock', 'unlock')), storefront_payment_test_return($none, array('transaction_id' => '')), 'let go of since');
	pg_assert_same(array('', array('lock', 'unlock')), storefront_payment_test_return($none, array('transaction_id' => 'pi_1')), 'now at another service');
	pg_assert_same(array('', array('lock', 'unlock')), storefront_payment_test_return($none, null));
	pg_assert_same(array('', array()), storefront_payment_test_return($none, array(), '', array('lock' => function () { return false; })), 'another request works on it');
}

// PayPal's own driver over the row alone: the return tells it nothing.
function test_storefront_payment_paypal_is_asked_by_the_order_alone()
{
	$fixture = function ($name, $changes = array()) {
		return array_replace_recursive((array) json_decode((string) file_get_contents(__DIR__ . '/fixtures/paypal/' . $name . '.json'), true), $changes);
	};
	$path = '/v2/checkout/orders/' . STOREFRONT_PAYMENT_PAYPAL;
	$asked = array();
	$ask = function ($answers, $order = array(), $base = 'EUR') use (&$asked, $fixture) {
		$asked = array();

		return storefront_payment_test_return(function ($driver, $order, $total) use (&$asked, $answers, $fixture, $base) {
			return pg_storefront_payment_ask_paypal($order, $total, function ($driver, $operation, $args) use (&$asked, $answers, $fixture, $base) {
				$args[] = array('client_id' => 'a', 'client_secret' => 'b', 'mode' => 'sandbox', 'currency' => $base, 'locale' => 'en');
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

	pg_assert_same('unclear', $ask($approved + $captured, array('total' => '12344'))[0], 'another sum is not captured');
	pg_assert_false(in_array('POST ' . $path . '/capture', $asked, true));

	foreach (array('another currency' => array('amount' => array('currency_code' => 'USD')), 'another order' => array('custom_id' => '439')) as $name => $unit) {
		pg_assert_same('unclear', $ask(array('GET ' . $path => array(200, $fixture('order_approved', array('purchase_units' => array($unit))))) + $captured)[0], $name);
		pg_assert_false(in_array('POST ' . $path . '/capture', $asked, true), $name);
	}

	// The store moved to another base currency while the shopper was at PayPal:
	// the move leaves such a cart in the old one (pg_base_move_order_values()).
	pg_assert_same('placed', $ask($approved + $captured, array('charged_currency' => 'EUR', 'charged_rate' => '1.10000000'), 'USD')[0], 'a cart the move has reached');
	pg_assert_same('unclear', $ask($approved + $captured, array(), 'USD')[0], 'one it has not reached yet waits');
	pg_assert_false(in_array('POST ' . $path . '/capture', $asked, true));

	list($state, $steps) = $ask(array('GET ' . $path => array(200, $fixture('order_approved', array('status' => 'CREATED')))));
	pg_assert_same('declined', $state, 'the shopper cancelled');
	pg_assert_contains('let go', implode(',', $steps));

	pg_assert_same('declined', $ask($approved + array('POST ' . $path . '/capture' => array(422, $fixture('capture_instrument_declined'))))[0], 'declined');
	pg_assert_same('unclear', $ask($approved)[0], 'the capture got no answer');
	pg_assert_same('unclear', $ask(array())[0], 'PayPal cannot be reached');
}

/* ---------------------------------------------------------------------------
   Not offered
   --------------------------------------------------------------------------- */

function test_storefront_payment_pages_are_there_only_for_a_named_service()
{
	pg_assert_same(array(), api_storefront_pay_pages(api_storefront_payment_services()), 'an application is given none of them');
	pg_assert_same(array_keys(pg_storefront_payment_drivers()), api_storefront_pay_pages(array('stripe', 'pay_with_iyzico', 'paypal')));

	foreach (array_keys(pg_storefront_payment_drivers()) as $driver) {
		pg_assert_true(pg_payment_can($driver, 'authorize'), $driver);
	}

	$routes = api_storefront_routes();
	$plain = array_column($routes, null, 'id');
	$page = array_column(api_storefront_pay_routes($routes, array('paypal')), null, 'id');
	pg_assert_same(array_keys($plain), array_keys($page), 'no call of a card\'s fields');
	$confirm = $page['storefront.checkout.confirm'];
	pg_assert_same(array_merge(array_column($plain['storefront.checkout.confirm']['params'], 'name'), array('return_url')), array_column($confirm['params'], 'name'));
	pg_assert_same(array(array(202), array(402)), array(array_keys($confirm['also_succeeds']), array_keys($confirm['also_answers'])));
	pg_assert_false(strpos($confirm['description'], 'does not start yet') !== false);
	pg_assert_contains('kind is redirect', $confirm['details']);

	$both = array_column(api_storefront_pay_routes($routes, array('stripe', 'paypal')), null, 'id');
	$names = array_column($both['storefront.checkout.confirm']['params'], 'name');
	pg_assert_same(array('payment_token', 'return_url'), array_slice($names, -2), 'each parameter once');
	pg_assert_same(true, isset($both['storefront.checkout.payment_intent']));

	$codes = array('idempotency_key_required' => 1, 'payment_declined' => 1);
	pg_assert_same(array('payment_declined' => 1), api_storefront_pay_codes($codes, array('paypal')));
}
