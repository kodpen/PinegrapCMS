<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a Stripe payment in two calls: the intent is created, the order
 * keeps its id, and only then is it confirmed. No service is reached: the
 * stand-in of payment_unclear_second_try_test.php keeps the payments.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/stripe_stand_in.php');
require_once(PG_FUNCTIONS_DIR . '/includes/payments/stripe.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/payment_earlier.php');
require_once(__DIR__ . '/payment_unclear_second_try_test.php');
require_once(__DIR__ . '/payment_stripe_test.php');

const PAYMENT_TWO_CALLS_CONFIRM = '#^POST /v1/payment_intents/pi_\w+/confirm$#';

/**
 * A checkout against the stand-in: one order, every call noted with its key
 * and with the payment the order kept when it was made.
 */
class Payment_Two_Calls_Shop
{
	public $stripe;
	public $order;
	public $calls = array();
	public $settings;
	public $keep = true;
	/** @var string calls that do not reach Stripe, a pattern on "METHOD path" */
	public $cut = '';
	/** @var string calls Stripe refuses, a pattern on "METHOD path" */
	public $deny = '';

	public function __construct(array $settings = array())
	{
		$this->stripe = new Payment_Second_Try_Stripe();
		$this->settings = payment_stripe_test_settings($settings);
		$this->order = payment_stripe_test_order(array('status' => 'incomplete', 'transaction_id' => '', 'total' => '4714'));
	}

	public function http()
	{
		$stripe = $this->stripe->http();

		return function ($secret, $method, $path, $params, $key) use ($stripe) {
			$this->calls[] = array('name' => $method . ' ' . $path, 'key' => $key, 'kept' => $this->order['transaction_id'], 'params' => $params);

			if (($this->cut !== '') && (preg_match($this->cut, $method . ' ' . $path) === 1)) {
				return array('status' => 0, 'body' => null, 'error' => 'Operation timed out');
			}

			if (($this->deny !== '') && (preg_match($this->deny, $method . ' ' . $path) === 1)) {
				return array('status' => 400, 'body' => array('error' => array('type' => 'invalid_request_error', 'message' => 'not now')), 'error' => '');
			}

			if ($path === '/v1/customers') {
				return array('status' => 200, 'body' => array('id' => 'cus_1', 'object' => 'customer'), 'error' => '');
			}

			$answer = $stripe($secret, $method, $path, $params, $key);

			// The stand-in keeps an intent as it was asked for.
			if (($method === 'POST') && ($path === '/v1/payment_intents')) {
				$id = $this->stripe->by_key[$key];
				$this->stripe->intents[$id] = array_diff_key($params, array('confirm' => 1)) + $this->stripe->intents[$id];
				$answer['body'] = ($answer['body'] === null) ? null : $this->stripe->intents[$id];
			}

			return $answer;
		};
	}

	public function pay($token, $amount = 4714, array $with = array())
	{
		$this->calls = array();
		$this->order['total'] = (string) $amount;

		return pg_payment_answer('authorize', pg_payment_stripe_authorize_with($this->order, $amount, $with + payment_stripe_test_payment(array(
			'token'   => $token,
			'opened'  => function ($id) {
				if ($this->keep) {
					$this->order['transaction_id'] = $id;
				}

				return $this->keep;
			},
			'dropped' => function ($id) {
				$this->order['transaction_id'] = '';
			},
		)), $this->settings, $this->http()));
	}

	public function names()
	{
		return array_column($this->calls, 'name');
	}
}

function test_payment_two_calls_order_keeps_the_payment_before_it_is_confirmed()
{
	$shop = new Payment_Two_Calls_Shop();
	$answer = $shop->pay('ctoken_1');

	pg_assert_same('paid', $answer['status'], $answer['error']);
	pg_assert_same(array('POST /v1/payment_intents', 'POST /v1/payment_intents/pi_1Made/confirm'), $shop->names());
	pg_assert_same(array('', 'pi_1Made'), array_column($shop->calls, 'kept'), 'on the order when the money is asked for');
	pg_assert_false($shop->calls[0]['key'] === $shop->calls[1]['key'], 'each call has a key of its own');
}

function test_payment_two_calls_lost_create_took_nothing()
{
	$shop = new Payment_Two_Calls_Shop();
	$shop->stripe->lose = array('#^POST /v1/payment_intents$#');
	$answer = $shop->pay('ctoken_1');

	pg_assert_false($answer['success']);
	pg_assert_false($answer['unclear'], 'an intent nobody confirmed takes no money');
	pg_assert_same('', $shop->order['transaction_id']);
	pg_assert_same(array('POST /v1/payment_intents', 'POST /v1/payment_intents'), $shop->names());
	pg_assert_same($shop->calls[0]['key'], $shop->calls[1]['key'], 'asked once more under the same key');

	$shop->stripe->lose = array();
	pg_assert_same('paid', $shop->pay('ctoken_2')['status']);
	pg_assert_same(1, $shop->stripe->charged);
}

function test_payment_two_calls_refusal_leaves_nothing_open()
{
	$shop = new Payment_Two_Calls_Shop();
	$shop->stripe->refuse = true;
	$answer = $shop->pay('ctoken_1');

	pg_assert_false($answer['success']);
	pg_assert_false($answer['unclear']);
	pg_assert_same('canceled', $shop->stripe->intents['pi_1Made']['status'], 'no open intent stays at Stripe');
	pg_assert_same('', $shop->order['transaction_id'], 'and the order waits for none');

	// The refusal's answer lost: the intent says that the card was refused.
	$shop->stripe->lose = array(PAYMENT_TWO_CALLS_CONFIRM);
	$answer = $shop->pay('ctoken_2');
	pg_assert_same(array(false, false, ''), array($answer['success'], $answer['unclear'], $shop->order['transaction_id']));
}

function test_payment_two_calls_lost_confirmation_is_never_a_second_charge()
{
	$blik = array('token' => '', 'blik_code' => '123456');

	foreach (array(
		'card'         => array(array(), array(), 'paid'),
		'held'         => array(array('capture' => 'manual'), array(), 'paid'),
		'link'         => array(array('link' => true), array(), 'paid'),
		'subscription' => array(array(), array('recurring' => true, 'customer_id' => 31), 'paid'),
		'BLIK'         => array(array('currency' => 'pln', 'methods' => array('blik' => true)), $blik, 'paid'),
	) as $label => $case) {
		$shop = new Payment_Two_Calls_Shop($case[0]);
		// Taken, the answer lost, and Stripe silent when it is asked.
		$shop->stripe->lose = array(PAYMENT_TWO_CALLS_CONFIRM, '#^GET #');
		$first = $shop->pay('ctoken_1', 4714, $case[1]);

		pg_assert_true($first['unclear'], $label);
		pg_assert_same('pi_1Made', $shop->order['transaction_id'], $label . ': the order keeps it');
		pg_assert_contains('#438', $first['log'][0], $label);

		$again = $shop->pay('ctoken_2', 4714, $case[1]);
		pg_assert_false($again['success'], $label);
		pg_assert_true($again['unclear'], $label . ': still silent');
		pg_assert_same(array('GET /v1/payment_intents/pi_1Made'), $shop->names(), $label . ': only asked');

		$shop->stripe->lose = array();
		$third = $shop->pay('ctoken_3', 4714, $case[1]);
		pg_assert_same($case[2], $third['status'], $label);
		pg_assert_same('pi_1Made', $third['transaction_id'], $label);
		pg_assert_same(1, $shop->stripe->charged, $label);
	}
}

function test_payment_two_calls_lost_confirmation_is_read()
{
	$stripe = new Payment_Second_Try_Stripe();
	$stripe->lose = array(PAYMENT_TWO_CALLS_CONFIRM);
	$order = payment_second_try_test_order();
	$answer = payment_second_try_test_pay($stripe, $order, 'ctoken_1', $did);
	pg_assert_same(array('placed', 1), array($answer['status'], $stripe->charged), 'Stripe says it was taken');

	$shop = new Payment_Two_Calls_Shop();
	$shop->stripe->lose = array(PAYMENT_TWO_CALLS_CONFIRM);
	$shop->pay('ctoken_1');
	pg_assert_same(1, count(preg_grep(PAYMENT_TWO_CALLS_CONFIRM, $shop->names())), 'confirmed once');
	pg_assert_same('GET /v1/payment_intents/pi_1Made', $shop->names()[2], 'then only read');
}

function test_payment_two_calls_confirmation_that_never_arrived()
{
	$shop = new Payment_Two_Calls_Shop();
	$shop->cut = PAYMENT_TWO_CALLS_CONFIRM;
	pg_assert_true($shop->pay('ctoken_1')['unclear'], 'it may still be on its way');
	pg_assert_same('pi_1Made', $shop->order['transaction_id']);

	// The same amount, currency and kind: the same intent, so both
	// confirmations together can take the money only once.
	$shop->cut = '';
	pg_assert_same('pi_1Made', $shop->pay('ctoken_2')['transaction_id']);
	pg_assert_same(1, count($shop->stripe->intents));
	pg_assert_same(1, $shop->stripe->charged);
}

function test_payment_two_calls_open_payment_of_another_kind_is_ended_first()
{
	foreach (array(
		'another total'  => array(5000, array(), array()),
		'held now'       => array(4714, array('capture' => 'manual'), array()),
		'another method' => array(4714, array('link' => true), array()),
		'card is kept'   => array(4714, array(), array('recurring' => true)),
	) as $label => $case) {
		$shop = new Payment_Two_Calls_Shop();
		$shop->cut = PAYMENT_TWO_CALLS_CONFIRM;
		$shop->pay('ctoken_1');
		$shop->cut = '';
		$shop->settings = payment_stripe_test_settings($case[1]);

		// Not ended at Stripe: nothing new is opened beside it.
		$shop->deny = '#/cancel$#';
		$answer = $shop->pay('ctoken_2', $case[0], $case[2]);
		pg_assert_true($answer['unclear'], $label);
		pg_assert_same(array('pi_1Made', 1, 0), array($shop->order['transaction_id'], count($shop->stripe->intents), $shop->stripe->charged), $label);

		$shop->deny = '';
		$answer = $shop->pay('ctoken_3', $case[0], $case[2]);
		pg_assert_same('pi_2Made', $answer['transaction_id'], $label . ' ' . $answer['error']);
		pg_assert_same('canceled', $shop->stripe->intents['pi_1Made']['status'], $label);
		pg_assert_same(1, $shop->stripe->charged, $label);
	}
}

function test_payment_two_calls_order_that_keeps_nothing_is_not_charged()
{
	$shop = new Payment_Two_Calls_Shop();
	$shop->keep = false;
	$answer = $shop->pay('ctoken_1');

	pg_assert_same(pg_payment_wait_busy_sentence(), $answer['error']);
	pg_assert_same(array(0, 'canceled'), array($shop->stripe->charged, $shop->stripe->intents['pi_1Made']['status']));
}

function test_payment_two_calls_earlier_payment_that_does_not_say_its_state()
{
	foreach (array('', 'something_new') as $status) {
		$shop = new Payment_Two_Calls_Shop();
		$shop->pay('ctoken_1');
		$shop->stripe->intents['pi_1Made']['status'] = $status;

		pg_assert_true($shop->pay('ctoken_2')['unclear'], $status);
		pg_assert_same(1, $shop->stripe->charged, $status);
	}
}

// Another service, or no payment, comes next: the open intent is ended.
function test_payment_two_calls_another_service_ends_the_open_payment()
{
	$shop = new Payment_Two_Calls_Shop();
	$shop->cut = PAYMENT_TWO_CALLS_CONFIRM;
	$shop->pay('ctoken_1');
	$shop->cut = '';
	$earlier = pg_payment_stripe_earlier_with($shop->order, 4714, $shop->settings, $shop->http());

	pg_assert_same(null, $earlier['answer']);
	pg_assert_same('pi_1Made', $earlier['open']['id']);

	$shop->deny = '#/cancel$#';
	pg_assert_true(!empty(pg_payment_stripe_open_ended($shop->order, $earlier, $shop->settings, $shop->http())['answer']['unclear']));
	$shop->deny = '';
	$ended = pg_payment_stripe_open_ended($shop->order, $earlier, $shop->settings, $shop->http());
	pg_assert_same(array(null, null, 'canceled'), array($ended['answer'], $ended['open'], $shop->stripe->intents['pi_1Made']['status']));
}

// The website: an order that may have been paid keeps its stock, a refused one
// gives it back at once, and a second request does not free the first one's.
function test_payment_two_calls_website_keeps_the_stock_of_an_unclear_payment()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/submit_order.php');
	$failed = substr($source, strpos($source, "if (!\$payment_answer['success']) {"), 500);

	pg_assert_same(1, preg_match('/if \(!\$payment_answer\[\'unclear\'\]\) \{\s+pg_stock_hold_release\(\$stock_hold_order_id\);\s+\}/', $failed));
	pg_assert_same(1, substr_count($failed, 'pg_stock_hold_release('));

	$busy = substr($source, strpos($source, 'if (!pg_payment_order_lock($payment_order_id)) {'), 400);
	pg_assert_same(0, substr_count($busy, 'pg_stock_hold_release('));
}
