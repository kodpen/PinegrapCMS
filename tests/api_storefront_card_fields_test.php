<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A storefront API order paid with a card in Stripe's own fields: what the
 * API says while no service is named and once one is, what the confirm asks
 * and answers, the payment itself with Stripe played here, and the signed
 * address a bank sends the shopper back to.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/storefront.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/storefront_pay.php');
require_once(__DIR__ . '/helpers/stripe_stand_in.php');
require_once(PG_FUNCTIONS_DIR . '/includes/payments/stripe.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/api_order_payment.php');
require_once(PG_FUNCTIONS_DIR . '/waf.php');

function test_storefront_card_calls_are_there_only_for_a_named_service()
{
	$routes = api_storefront_routes();
	pg_assert_same($routes, api_storefront_pay_routes($routes, array()), 'nothing is said while none is named');
	pg_assert_same($routes, api_storefront_pay_routes($routes, array('paytr')), 'nor for a service without fields');

	$with = array_column(api_storefront_pay_routes($routes, array('stripe')), null, 'id');
	$plain = array_column($routes, null, 'id');
	pg_assert_same($with, array_intersect_key(array_column(api_schema(), null, 'id'), $with), 'the API\'s own table names Stripe');
	pg_assert_same(false, strpos($plain['storefront.payment_methods']['description'], 'card_fields'));
	pg_assert_contains('card_fields, a card typed into Stripe\'s own fields', $with['storefront.payment_methods']['description']);
	pg_assert_contains('PayPal and any other payment service are not listed', $with['storefront.payment_methods']['description']);
	pg_assert_same(count($routes) + 1, count($with));
	$intent = $with['storefront.checkout.payment_intent'];
	$confirm = $with['storefront.checkout.confirm'];
	pg_assert_same(array('POST', 'storefront:checkout', true, false), array($intent['method'], $intent['scope'], $intent['cart_token'], $intent['mcp']));
	pg_assert_same(array('payment_token', 'return_url'), array_slice(array_column($confirm['params'], 'name'), -2));
	pg_assert_same(array(array(202), array(402)), array(array_keys($confirm['also_succeeds']), array_keys($confirm['also_answers'])));
	pg_assert_contains('payment_token is needed', $confirm['description'], 'the sentence about services is replaced');
	pg_assert_contains('paid offline, with a card', $confirm['description']);

	foreach (array('idempotency_key_required', 'payment_declined') as $code) {
		pg_assert_same(false, isset(api_storefront_pay_codes(array($code => 1), array())[$code]), $code);
		pg_assert_same(true, isset(api_storefront_pay_codes(array($code => 1), array('stripe'))[$code]), $code);
	}
}

function _storefront_card_confirm()
{
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/storefront_confirm_run.php') . ' 2>&1', $lines);
	$run = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($run), implode("\n", $lines));

	return (array) $run['card'];
}

function test_storefront_card_confirm_charges_after_every_check()
{
	$run = _storefront_card_confirm();
	$answers = array(
		'no service'    => '409 total_changed total total 100',
		'paid'          => '201 1001 paid Credit/Debit Card',
		'on a page'     => '201 1001 paid Credit/Debit Card',
		'to the bank'   => '202 {"id":1,"payment_status":"shopper_needed","next_action":{"type":"redirect","url":"https:\/\/bank.example\/"}}',
		'declined'      => '402 payment_declined total 100',
		'unclear'       => '409 payment_unclear total 100',
		'ordered'       => '410 cart_closed number 1001',
		'without a fee' => '409 total_changed total total 100',
		'no key'        => '400 idempotency_key_required',
		'no token'      => '422 payment_token',
		'odd token'     => '422 payment_token',
		'other host'    => '422 return_url',
		'website'       => '409 payment_method_unavailable method',
		'other gateway' => '409 payment_method_unavailable method',
		'nothing due'   => '201 1001 nothing_due -',
		'offline'       => '201 1001 awaiting_payment Offline Payment',
		'rehearsed'     => 'rehearsed placed',
	);

	foreach ($answers as $case => $answer) {
		pg_assert_same($answer, $run[$case][0], $case);
		pg_assert_same(in_array($case, array('paid', 'on a page', 'to the bank', 'declined', 'unclear', 'ordered'), true) ? 1 : 0, count(preg_grep('/^charged/', $run[$case][1])), $case . ': charged');
	}

	pg_assert_same(array('sealed', 'charged 103 with 3 ctoken_1 '), array_slice($run['paid'][1], -2));
	pg_assert_same('charged 103 with 3 ctoken_1 https://shop.example/thanks?a=1', $run['on a page'][1][count($run['on a page'][1]) - 1]);
	pg_assert_same(array('400 idempotency_key_required', '409 payment_method_unavailable'), array($run['intent no key'], $run['intent website']));
	$intent = json_decode(substr($run['intent'], 4), true);
	pg_assert_same(array('Credit/Debit Card', 'stripe', 103, 'EUR', 103, false), array($intent['method'], $intent['service'], $intent['total'], $intent['currency'], $intent['client']['amount'], isset($intent['client']['blik'])));
}

function test_storefront_card_return_address_is_signed()
{
	$says = array('order' => 5, 'app' => 7, 'currency' => 'EUR', 'address' => 'https://shop.example/thanks?a=ü/');
	$token = pg_api_payment_return_token($says, 'key');

	pg_assert_same(array('order' => 5, 'app' => 7, 'currency' => 'EUR', 'address' => $says['address']), pg_api_payment_return_read($token, 'key'));
	pg_assert_same($token, pg_api_payment_return_token($says, 'key'), 'a repeated charge is the same request');
	pg_assert_same('', pg_api_payment_return_token($says, ''), 'a site without a key signs nothing');

	$other = pg_api_payment_return_token(array('order' => 6) + $says, 'other');
	list($body) = explode('.', $other);

	foreach (array('', null, array($token), $token . 'a', $token . "\n", $other, $body . substr($token, strpos($token, '.')), strtoupper($token)) as $index => $bad) {
		pg_assert_same(null, pg_api_payment_return_read($bad, 'key'), 'case ' . $index);
	}

	pg_assert_same(null, pg_api_payment_return_read($token, ''));

	// The longest address an application may send stays in what a browser and
	// Stripe take.
	pg_assert_true(strlen(pg_api_payment_return_token(array('address' => 'https://shop.example/' . str_repeat('a', 979)) + $says, 'key')) < 1600);
}

// The site around a payment: one order, everything noted.
class StorefrontCardSite
{
	public $order;
	public $did = array();
	public $asked = array();
	public $completes = array('status' => 'completed', 'order_number' => 1005);

	public function __construct(array $order = array())
	{
		$this->order = $order + array('id' => '5', 'status' => 'incomplete', 'transaction_id' => '', 'payment_method' => '', 'payment_driver' => '', 'total' => '0', 'order_number' => '0', 'currency_code' => 'EUR', 'reference_code' => 'AAA');
	}

	// $answers: what Stripe says to one call after the other, array(HTTP status, body), or null for no answer.
	public function io(array $answers)
	{
		$http = function ($key, $method, $path, $params, $idempotency) use (&$answers) {
			$this->asked[] = $method . ' ' . $path;
			$opened = payment_stripe_test_opened($method, $path, $params, 'pi_1');

			// Created unconfirmed; the answers are the confirmation's.
			if (($opened !== null) && $answers) {
				return array('status' => 200, 'body' => $opened, 'error' => '');
			}

			if ($path === '/v1/payment_intents/pi_1/cancel') {
				return array('status' => 200, 'body' => array('id' => 'pi_1', 'status' => 'canceled'), 'error' => '');
			}

			$answer = array_shift($answers);

			return ($answer === null)
				? array('status' => 0, 'body' => null, 'error' => 'timeout')
				: array('status' => $answer[0], 'body' => $answer[1], 'error' => '');
		};
		$settings = array('publishable_key' => 'pk_test_x', 'secret_key' => 'sk_test_x', 'currency' => 'eur', 'link' => false, 'capture' => 'automatic', 'locale' => 'en');
		$note = function ($what) {
			return function () use ($what) { $this->did[] = $what; return true; };
		};

		return array(
			'now'      => 1000,
			'lock'     => $note('locked'),
			'unlock'   => $note('unlocked'),
			'order'    => function () { return $this->order; },
			'before'   => function ($order) { return array('answer' => null, 'driver' => '', 'method' => '', 'log' => array(), 'order' => $order); },
			'write'    => function ($id, $totals, $method, $driver, $acceptance, $address, $transaction_id) {
				$this->did[] = 'wrote ' . $totals['total'] . ' ' . $driver . ' ' . $transaction_id;
				$this->order = array('total' => (string) $totals['total'], 'payment_method' => $method, 'payment_driver' => $driver, 'transaction_id' => $transaction_id) + $this->order;
			},
			'charge'   => function ($driver, $order, $amount, $request) use ($settings, $http) {
				$this->did[] = 'back to ' . $request['return_url'];

				return pg_payment_answer('authorize', pg_payment_stripe_authorize_with($order, $amount, $request, $settings, $http));
			},
			'return'   => function ($driver, $order, $amount, $sent, $state) use ($settings, $http) {
				return pg_payment_answer('complete', pg_payment_stripe_complete_with($order, $amount, $sent, $state, $settings, $http));
			},
			'complete' => function ($order, $answer) {
				$this->did[] = 'completed ' . $answer['status'] . ' ' . $order['transaction_id'];

				if ($this->completes['status'] === 'completed') {
					$this->order = array('status' => 'complete', 'order_number' => '1005') + $this->order;
				}

				return $this->completes;
			},
			'recurring' => function () { return false; },
			'record'   => $note('recorded'),
			'fee'      => $note('fee'),
			'log'      => $note('log'),
			'alert'    => $note('alert'),
			'unhold'   => $note('hold freed'),
			'unsure'   => $note('kept'),
			'forget'   => $note('forgot'),
			'address'  => function ($token) { return 'https://site.example/payment_return.php?to=' . (pg_api_payment_return_read($token, 'key') ? 'signed' : 'bad'); },
			'key'      => function () { return 'key'; },
		);
	}

	public function pay(array $answers)
	{
		return pg_api_order_pay(5, array(
			'method' => 'Credit/Debit Card', 'driver' => 'stripe', 'totals' => array('total' => 1030, 'surcharge' => 30), 'acceptance' => 'a', 'address' => '',
			'token' => 'ctoken_1', 'return_to' => 'https://shop.example/', 'app_id' => 7, 'customer_id' => 0,
		), $this->io($answers));
	}

	public function back(array $sent, array $answers, array $says = array())
	{
		return pg_api_payment_return($says + array('order' => 5, 'app' => 7, 'currency' => 'EUR', 'address' => ''), $sent, $this->io($answers));
	}
}

function _storefront_card_intent($status, array $with = array())
{
	return array(200, $with + array('id' => 'pi_1', 'object' => 'payment_intent', 'status' => $status, 'amount' => 1030, 'amount_received' => ($status === 'succeeded') ? 1030 : 0, 'currency' => 'eur', 'metadata' => array('order_id' => '5'),
		'latest_charge' => array('id' => 'ch_1')));
}

function test_storefront_card_payment_at_once()
{
	$site = new StorefrontCardSite();
	pg_assert_same(array('status' => 'placed', 'order_number' => '1005', 'payment' => 'paid'), $site->pay(array(_storefront_card_intent('succeeded'))));
	pg_assert_same(array('wrote 1030 stripe ', 'back to https://site.example/payment_return.php?to=signed', 'wrote 1030 stripe pi_1', 'wrote 1030 stripe pi_1', 'completed paid pi_1', 'recorded', 'fee'), $site->did, 'the figures before Stripe is asked, its id before the card is confirmed');
	pg_assert_same(array('POST /v1/payment_intents', 'POST /v1/payment_intents/pi_1/confirm'), $site->asked);

	foreach (array('requires_capture' => 'held', 'processing' => 'settling') as $status => $payment) {
		$site = new StorefrontCardSite();
		pg_assert_same($payment, $site->pay(array(_storefront_card_intent($status)))['payment'], $status);
	}

	$site = new StorefrontCardSite(array('status' => 'complete'));
	pg_assert_same(array('declined', array(), array()), array($site->pay(array())['status'], $site->did, $site->asked), 'an ordered cart is not charged');
}

function test_storefront_card_payment_refused_unclear_and_not_completed()
{
	$site = new StorefrontCardSite();
	$declined = $site->pay(array(array(402, array('error' => array('code' => 'card_declined', 'decline_code' => 'insufficient_funds', 'message' => 'x')))));
	pg_assert_same(array('declined', 'incomplete', '', true), array($declined['status'], $site->order['status'], $site->order['transaction_id'], in_array('hold freed', $site->did, true)));

	$site = new StorefrontCardSite();
	$unclear = $site->pay(array(null, null, null));
	pg_assert_same(array('unclear', false, true, true), array($unclear['status'], in_array('hold freed', $site->did, true), in_array('alert', $site->did, true), $unclear['error'] !== ''), 'the stock stays with an order that may be paid');

	$site = new StorefrontCardSite();
	$site->completes = array('status' => 'refused', 'reason' => 'x');
	pg_assert_same(array('unclear', 'pi_1', false, false), array($site->pay(array(_storefront_card_intent('succeeded')))['status'], $site->order['transaction_id'], in_array('hold freed', $site->did, true), in_array('fee', $site->did, true)), 'taken, but not completed');
	pg_assert_true(in_array('alert', $site->did, true));

	// A site without a key of its own cannot sign the way back.
	$site = new StorefrontCardSite();
	$io = array('key' => function () { return ''; }) + $site->io(array());
	pg_assert_same('declined', pg_api_order_pay(5, array('method' => 'Credit/Debit Card', 'driver' => 'stripe', 'totals' => array('total' => 1), 'acceptance' => '', 'address' => '', 'token' => 'ctoken_1', 'return_to' => '', 'app_id' => 7, 'customer_id' => 0), $io)['status']);
	pg_assert_same(array(), $site->asked);
}

function _storefront_card_bank()
{
	return _storefront_card_intent('requires_action', array('next_action' => array('type' => 'redirect_to_url', 'redirect_to_url' => array('url' => 'https://bank.example/3ds'))));
}

function test_storefront_card_payment_over_the_bank()
{
	$site = new StorefrontCardSite();
	pg_assert_same(array('status' => 'redirect', 'url' => 'https://bank.example/3ds'), $site->pay(array(_storefront_card_bank())));
	pg_assert_same(array('pi_1', 'incomplete', 'stripe'), array($site->order['transaction_id'], $site->order['status'], pg_payment_earlier_driver($site->order)));
	pg_assert_same(array(), array_intersect(array('hold freed', 'fee'), $site->did), 'the stock stays held');

	// What does not come from this payment asks nothing.
	$site->did = $site->asked = array();

	foreach (array('another' => array('payment_intent' => 'pi_2'), 'none' => array(), 'a list' => array('payment_intent' => array('pi_1'))) as $case => $sent) {
		pg_assert_same(null, $site->back($sent, array()), $case);
	}

	pg_assert_same(array(array(), array('locked', 'unlocked', 'locked', 'unlocked', 'locked', 'unlocked')), array($site->asked, $site->did));

	$site->did = array();
	pg_assert_same(array('status' => 'placed', 'order_number' => '1005', 'payment' => 'paid'), $site->back(array('payment_intent' => 'pi_1'), array(_storefront_card_intent('succeeded'))));
	pg_assert_same(array('locked', 'completed paid pi_1', 'recorded', 'fee', 'unlocked'), $site->did);

	// The page opened a second time.
	$site->asked = array();
	pg_assert_same(array(null, array()), array($site->back(array('payment_intent' => 'pi_1'), array()), $site->asked));
}

function test_storefront_card_return_refused_or_unclear()
{
	$refused = _storefront_card_intent('requires_payment_method', array('last_payment_error' => array('code' => 'payment_intent_authentication_failure', 'message' => 'x')));

	foreach (array('declined' => array($refused, true), 'unclear' => array(null, false)) as $status => $case) {
		$site = new StorefrontCardSite();
		$site->pay(array(_storefront_card_bank()));
		$site->did = array();
		pg_assert_same($status, $site->back(array('payment_intent' => 'pi_1'), array($case[0]))['status']);
		pg_assert_same(array($case[1], $case[1], !$case[1]), array(in_array('hold freed', $site->did, true), in_array('forgot', $site->did, true), in_array('alert', $site->did, true)), $status);
		pg_assert_same('unlocked', end($site->did), $status);
	}
}

function test_storefront_card_return_page_says_little()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipment_lookup.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/withdrawal_page.php');
	$home = pg_shipment_lookup_home('Shop', 'site.example', '/', '');

	pg_assert_contains('1005', pg_api_payment_return_page(array('status' => 'complete', 'order_number' => '1005'), $home));
	pg_assert_same(false, strpos(pg_api_payment_return_page(array('status' => 'incomplete', 'order_number' => '1005'), $home), '1005'));
	pg_assert_contains('not valid', pg_api_payment_return_page(null, $home));

	$door = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/payment_return.php');
	pg_assert_contains("define('PG_NO_SESSION', true)", $door);
	pg_assert_same(true, in_array('payment_return.php', waf_sensitive_scripts(), true));
}

// The same token sent again with something else changed, after a charge whose
// answer was lost: Stripe does not say how the first one went.
function test_storefront_card_token_sent_again_with_other_values_is_unclear()
{
	$site = new StorefrontCardSite();
	$again = array(400, array('error' => array('type' => 'idempotency_error', 'message' => 'Keys for idempotent requests can only be used with the same parameters they were first used with.')));
	pg_assert_same(array('unclear', false), array($site->pay(array($again, $again))['status'], in_array('hold freed', $site->did, true)));
}

function test_storefront_card_return_goes_only_to_a_host_still_listed()
{
	$says = array('order' => 5, 'app' => 7, 'currency' => 'EUR', 'address' => 'https://shop.example/thanks');

	pg_assert_same('', pg_api_payment_return_address($says, function () { return null; }), 'the application is gone');
	pg_assert_same('', pg_api_payment_return_address(array('address' => '') + $says, function () { throw new RuntimeException('asked'); }));
	pg_assert_contains('api_return_address_check($says[\'address\'], api_return_hosts_of(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/api_order_payment.php'));
}
