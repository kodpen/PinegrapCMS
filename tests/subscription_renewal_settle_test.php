<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a held renewal settled on the Subscriptions screen: the payment
 * service is asked first, a person may say what became of the money only when
 * it gave no clear answer, the payment they name must fit, and one charge is
 * written once whoever comes first, the person or the service's message.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/payments/stripe.php');
require_once(PG_FUNCTIONS_DIR . '/includes/payments/iyzico.php');
pg_payment_iyzico_sdk();

function renewal_settle_test_row(array $over = array())
{
	return array_merge(array(
		'id' => '7', 'user_id' => '17', 'product_id' => '44', 'order_id' => '501', 'order_item_id' => '9001',
		'driver' => 'stripe', 'status' => 'active', 'period' => 'monthly', 'amount' => '17688', 'currency' => 'TRY',
		'next_charge_at' => '0', 'retry_count' => '0', 'card_last4' => '4242', 'card_ref' => 'cus_Q1a|pm_1Old',
		'created_at' => (string) mktime(10, 0, 0, 1, 31, 2027), 'cancelled_at' => '0', 'ended_at' => '0',
	), $over);
}

function renewal_settle_test_user(array $over = array())
{
	return $over + array('id' => 3, 'role' => 3, 'manage_ecommerce' => true, 'username' => 'ayse');
}

// One subscription held since the morning before, in memory.
class RenewalSettleTestStore
{
	public $row;
	public $events = array();
	public $orders = array();
	public $mails = array();
	public $audit = array();
	public $can = array('renewal_result' => true, 'renewal_payment' => true);
	public $held_numbers = array();
	public $ask = array('success' => false, 'unclear' => true);
	public $payment;
	public $asked = 0;
	public $locked = false;
	public $busy = false;
	public $in_lock;
	public $sent_at;
	public $now;

	public function __construct($kind = 'renewal_unclear', array $over = array())
	{
		$this->sent_at = mktime(4, 0, 0, 3, 31, 2027);
		$this->now = $this->sent_at + 86400;
		$this->row = renewal_settle_test_row($over);
		$this->payment = array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_1', 'amount' => 17688);
		$this->add('renewal_sent', 17688, 'renewal-7-' . $this->sent_at . '-0-aaaaaaaaaaaa', '', $this->sent_at);
		$this->add($kind, 0, '', '', $this->sent_at);
	}

	public function add($kind, $amount, $detail, $remote = '', $at = 0)
	{
		if (($remote !== '') && in_array($remote, array_column($this->events, 'remote'), true)) {
			return 0;
		}

		$id = $this->events ? max(array_column($this->events, 'id')) + 1 : 1;
		$this->events[] = array('id' => $id, 'kind' => $kind, 'amount' => $amount, 'detail' => $detail, 'remote' => $remote, 'created_at' => $at ?: $this->now);

		return $id;
	}

	public function kinds()
	{
		return array_column($this->events, 'kind');
	}

	public function drop($match)
	{
		$this->events = array_values(array_filter($this->events, function ($event) use ($match) {
			return !$match($event);
		}));
	}

	public function io()
	{
		return array(
			'lock' => function ($id, $wait = 0) {
				if ($this->busy) {
					return false;
				}

				$this->locked = true;

				if ($this->in_lock) {
					$run = $this->in_lock;
					$this->in_lock = null;
					$run($this);
				}

				return true;
			},
			'unlock' => function ($id) {
				$this->locked = false;
			},
			'read' => function ($id) {
				return ((int) $id === 7) ? $this->row : null;
			},
			'events' => function ($id) {
				return array_reverse($this->events);
			},
			'can' => function ($driver, $operation) {
				return $this->can[$operation];
			},
			'first_order' => function ($row) {
				return array(
					'order' => array('id' => '501', 'reference_code' => 'REF501', 'billing_email_address' => 'a@example.com'),
					'item'  => array('id' => '9001', 'ship_to_id' => '0', 'product_id' => '44', 'product_name' => 'Box', 'quantity' => '1', 'price' => '14990'),
				);
			},
			'ask' => function ($driver, $driver_row, $sent) {
				$this->asked++;

				return pg_payment_answer('renewal_result', $this->ask);
			},
			'payment' => function ($driver, $driver_row, $number) {
				return pg_payment_answer('renewal_payment', $this->payment);
			},
			'open' => function ($sealed) {
				return (string) $sealed;
			},
			'seal' => function ($token) {
				return (string) $token;
			},
			'sent_open' => function ($id) {
				foreach ($this->events as $event) {
					if ($event['kind'] === 'renewal_sent') {
						return $event;
					}
				}

				return null;
			},
			'sent_close' => function ($id) {
				$this->drop(function ($event) {
					return $event['kind'] === 'renewal_sent';
				});
			},
			'unsent_since' => function ($id, $since) {
				return 0;
			},
			'number_held' => function ($number) {
				pg_assert_true($this->locked, 'the number is looked for inside the lock');

				return in_array($number, $this->held_numbers, true) || in_array($number, array_column($this->events, 'remote'), true);
			},
			'save' => function ($row, $plan) {
				$this->row = array_merge($this->row, $plan['fields'], ($plan['status'] !== '') ? array('status' => $plan['status']) : array());

				return true;
			},
			'write_order' => function ($row, $first, $answer) {
				$this->orders[] = $answer['transaction_id'];

				return 880;
			},
			'recorded' => function ($id, $transaction_id) {
				return in_array($transaction_id, $this->orders, true);
			},
			'log' => function ($message) {
			},
			'audit' => function ($message) {
				$this->audit[] = $message;
			},
			'event' => function ($id, $kind, $order_id, $amount, $detail, $remote = '') {
				return $this->add($kind, $amount, $detail, $remote);
			},
			'event_delete' => function ($event_id) {
				$this->drop(function ($event) use ($event_id) {
					return $event['id'] === (int) $event_id;
				});
			},
			'mail' => function ($id, $event_id, $event, $before, $after) {
				$action = ($event_id > 0) ? pg_subscription_mail_action($event, $before, $after) : '';

				if ($action !== '') {
					$this->mails[] = $action;
				}
			},
		);
	}

	public function press($action, $number = '', array $user = array())
	{
		return pg_subscription_settle_action(renewal_settle_test_user($user), 7, $action, $number, $this->now, $this->io());
	}

	// The service's own message about a payment.
	public function message($number)
	{
		$answer = array('success' => true, 'status' => 'paid', 'transaction_id' => $number, 'amount' => 17688,
			'raw' => array('subscription_id' => '7', 'renewal' => 'renewal-7-' . $this->sent_at . '-0-aaaaaaaaaaaa', 'reference_code' => 'REF501'));

		return pg_subscription_renewal_confirmed('stripe', 7, $answer, $this->now, $this->io());
	}
}

// -- who, and when a move is there -----------------------------------------------

function test_renewal_settle_who_may()
{
	pg_assert_true(pg_subscription_settle_allowed(array('role' => 2)));
	pg_assert_true(pg_subscription_settle_allowed(array('role' => 3, 'manage_ecommerce' => true)));
	pg_assert_false(pg_subscription_settle_allowed(array('role' => 3, 'manage_ecommerce' => false)));
	pg_assert_false(pg_subscription_settle_allowed(array()));

	$store = new RenewalSettleTestStore();
	$before = array($store->row, $store->events);

	foreach (pg_subscription_settle_actions() as $action) {
		pg_assert_same('refused', $store->press($action, 'pi_1', array('manage_ecommerce' => false))['result'], $action);
	}

	pg_assert_same($before, array($store->row, $store->events), 'a refused post writes nothing');
	pg_assert_same(0, $store->asked);
}

function test_renewal_settle_by_hand_only_after_no_clear_answer()
{
	$store = new RenewalSettleTestStore();

	foreach (array('settle_paid', 'settle_unpaid') as $action) {
		pg_assert_same('refused', $store->press($action, 'pi_1')['result'], $action . ' before the service was asked');
	}

	pg_assert_same('unanswered', $store->press('settle_check')['result']);
	$state = pg_subscription_settle_state($store->row, array_reverse($store->events), true);
	pg_assert_true($state['by_hand']);
	pg_assert_same($store->now, $state['asked_at']);

	// The service answers the next question: it works on it, so no hand.
	$store->ask = array('success' => true, 'status' => 'pending');
	pg_assert_same('wait', $store->press('settle_check')['result']);
	pg_assert_false(pg_subscription_settle_state($store->row, array_reverse($store->events), true)['by_hand']);

	// A later charge held anew asks for a question of its own.
	$store->ask = array('success' => false, 'unclear' => true);
	$store->press('settle_check');
	$store->add('renewal_unclear', 0, '');
	pg_assert_false(pg_subscription_settle_state($store->row, array_reverse($store->events), true)['by_hand']);

	// A driver that cannot ask: at once.
	pg_assert_true(pg_subscription_settle_state($store->row, array_reverse($store->events), false)['by_hand']);

	// Not held: nothing to settle.
	foreach (array(array('next_charge_at' => '5'), array('status' => 'cancelled'), array('status' => 'paused'), array('status' => 'ended')) as $over) {
		pg_assert_same(null, pg_subscription_settle_state(renewal_settle_test_row($over), array_reverse($store->events), true));
	}

	pg_assert_same(null, pg_subscription_settle_state($store->row, array(), true), 'held by nothing the history knows');
}

// -- the first button --------------------------------------------------------------

function test_renewal_settle_a_clear_answer_is_written_as_the_message()
{
	$cases = array(
		'paid'    => array(array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_1', 'amount' => 17688), 'paid', array('pi_1'), array('subscription_renewed'), 'active', '2027-04-30'),
		'refused' => array(array('success' => false, 'charge' => 'refused', 'error' => 'Declined'), 'failed', array(), array('subscription_failed'), 'past_due', '2027-04-02'),
		'none'    => array(array('success' => true, 'status' => 'none'), 'none', array(), array(), 'active', '2027-03-31'),
	);

	foreach ($cases as $name => $case) {
		$store = new RenewalSettleTestStore();
		$store->ask = $case[0];

		pg_assert_same($case[1], $store->press('settle_check')['result'], $name);
		pg_assert_same($case[2], $store->orders, $name);
		pg_assert_same($case[3], $store->mails, $name);
		pg_assert_same($case[4], $store->row['status'], $name);
		pg_assert_same($case[5], date('Y-m-d', (int) $store->row['next_charge_at']), $name);
		pg_assert_true(in_array('staff_check', $store->kinds(), true), $name . ': in the history');
		pg_assert_contains('ayse (#3)', $store->audit[0], $name);

		// A second press finds nothing to settle.
		pg_assert_same('refused', $store->press('settle_check')['result'], $name);
		pg_assert_same($case[2], $store->orders, $name);
	}

	$store = new RenewalSettleTestStore();
	$store->busy = true;
	pg_assert_same('refused', $store->press('settle_check')['result'], 'the daily run or another press holds it');
	pg_assert_same(0, $store->asked);
}

function test_renewal_settle_too_early_is_no_answer_for_a_person()
{
	$store = new RenewalSettleTestStore();
	$store->ask = array('success' => true, 'status' => 'none');
	$store->now = $store->sent_at + 600;
	$result = $store->press('settle_check');

	pg_assert_same('early', $result['result']);
	pg_assert_contains('25', $result['text']);
	pg_assert_same('0', $store->row['next_charge_at']);
	pg_assert_same('refused', $store->press('settle_unpaid')['result']);
}

function test_renewal_settle_the_customer_is_not_told_twice_to_confirm()
{
	$store = new RenewalSettleTestStore('confirm_needed', array('status' => 'past_due'));
	$store->ask = array('success' => true, 'status' => 'redirect', 'redirect_url' => 'https://hooks.stripe.com/x');

	pg_assert_same('confirm', $store->press('settle_check')['result']);
	pg_assert_same(array(), $store->mails);
	pg_assert_same(1, count(array_keys($store->kinds(), 'confirm_needed', true)));

	// One that did not know of the confirmation yet is held for it, and mailed.
	$store = new RenewalSettleTestStore();
	$store->ask = array('success' => true, 'status' => 'redirect', 'redirect_url' => 'https://hooks.stripe.com/x');
	pg_assert_same('confirm', $store->press('settle_check')['result']);
	pg_assert_same(array('subscription_failed'), $store->mails);
}

// -- by hand -----------------------------------------------------------------------

function renewal_settle_test_asked(array $over = array())
{
	$store = new RenewalSettleTestStore('renewal_unclear', $over);
	$store->press('settle_check');

	return $store;
}

function test_renewal_settle_the_money_arrived_is_written_once()
{
	$store = renewal_settle_test_asked();
	pg_assert_same('paid', $store->press('settle_paid', ' pi_1 ')['result']);
	pg_assert_same(array('pi_1'), $store->orders);
	pg_assert_same('2027-04-30', date('Y-m-d', (int) $store->row['next_charge_at']));
	pg_assert_same(array('subscription_renewed'), $store->mails);
	pg_assert_same(array('renewal_unclear', 'staff_check_unclear', 'staff_paid', 'renewed'), $store->kinds());
	pg_assert_same('operator: ayse (#3); pi_1', $store->events[2]['detail']);
	pg_assert_contains('pi_1', $store->audit[1]);
	pg_assert_contains('The money arrived', $store->audit[1]);

	pg_assert_same('refused', $store->press('settle_paid', 'pi_1')['result'], 'a second press');
	pg_assert_same('nothing', $store->message('pi_1'), 'the message that comes later writes nothing, and is no alert');
	pg_assert_same(array('pi_1'), $store->orders);
	pg_assert_same(array('subscription_renewed'), $store->mails);
}

function test_renewal_settle_the_message_that_comes_first_wins()
{
	foreach (array('settle_paid', 'settle_unpaid') as $action) {
		$store = renewal_settle_test_asked();

		// Both at once: the message had the lock while the button waited for it.
		$store->in_lock = function ($store) {
			$store->message('pi_1');
			$store->locked = true;
		};
		pg_assert_same('refused', $store->press($action, 'pi_1')['result'], $action);
		pg_assert_same(array('pi_1'), $store->orders, $action);
		pg_assert_same(array('subscription_renewed'), $store->mails, $action);
		pg_assert_false(in_array('staff_paid', $store->kinds(), true) || in_array('staff_unpaid', $store->kinds(), true), $action);
	}
}

function test_renewal_settle_a_number_that_is_taken_or_does_not_fit()
{
	$store = renewal_settle_test_asked();
	$before = array($store->row, $store->events);
	$store->held_numbers = array('pi_1');
	pg_assert_same('number', $store->press('settle_paid', 'pi_1')['result'], 'another order holds it');
	$store->held_numbers = array();

	foreach (array('', '  ', 'pi 1', "pi_1'--", str_repeat('1', 91), array('pi_1'), null) as $number) {
		pg_assert_same('number', $store->press('settle_paid', $number)['result']);
	}

	$said = array('unknown' => 'has no payment', 'customer' => 'customer does not fit', 'currency' => 'currency does not fit', 'amount' => 'amount does not fit',
		'status' => 'does not say', 'refunded' => 'was given back', '' => 'did not answer');

	foreach ($said as $misfit => $text) {
		$store->payment = pg_payment_renewal_misfit($misfit, array(500, 'EUR'), array(17688, 'TRY'));
		$result = $store->press('settle_paid', 'pi_1');
		pg_assert_same('number', $result['result'], $misfit);
		pg_assert_contains($text, $result['text']);

		if (in_array($misfit, array('currency', 'amount'), true)) {
			pg_assert_contains('5.00 EUR', $result['text']);
			pg_assert_contains('176.88 TRY', $result['text']);
		}
	}

	pg_assert_same($before, array($store->row, $store->events), 'nothing was written');
	pg_assert_same(array(), $store->orders);

	// Two staff members name one payment for two renewals: the claim is unique.
	$store = renewal_settle_test_asked();
	$store->add('staff_paid', 0, '', 'staff:pi_1');
	pg_assert_same('number', $store->press('settle_paid', 'pi_1')['result']);
	pg_assert_same('0', $store->row['next_charge_at']);

	// A driver that cannot look a number up: the person's word.
	$store = renewal_settle_test_asked();
	$store->can['renewal_payment'] = false;
	$store->payment = pg_payment_renewal_misfit('unknown');
	pg_assert_same('paid', $store->press('settle_paid', 'T-99')['result']);
	pg_assert_same(array('T-99'), $store->orders);
}

function test_renewal_settle_a_claim_is_taken_back_when_nothing_was_written()
{
	$store = renewal_settle_test_asked();
	$store->payment['amount'] = 5;
	pg_assert_same('refused', $store->press('settle_paid', 'pi_1')['result']);
	pg_assert_false(in_array('staff_paid', $store->kinds(), true));
	pg_assert_same(array(), $store->orders);
}

function test_renewal_settle_no_money_was_taken_goes_on_the_retry_days()
{
	$store = renewal_settle_test_asked();
	pg_assert_same('failed', $store->press('settle_unpaid')['result']);
	pg_assert_same('past_due', $store->row['status']);
	pg_assert_same(1, $store->row['retry_count']);
	pg_assert_same(array('subscription_failed'), $store->mails);
	pg_assert_same('staff_unpaid', $store->events[count($store->events) - 1]['kind']);

	pg_assert_same('refused', $store->press('settle_unpaid')['result'], 'a second press');
	pg_assert_same(1, $store->row['retry_count']);
	pg_assert_same('unrecorded', $store->message('pi_1'), 'money that came after all: today\'s alert');
	pg_assert_same(array(), $store->orders);

	$store = renewal_settle_test_asked(array('status' => 'past_due', 'retry_count' => '3'));
	$store->press('settle_unpaid');
	pg_assert_same('ended', $store->row['status']);
	pg_assert_same(array('subscription_cancelled'), $store->mails);
}

// -- the words ---------------------------------------------------------------------

function test_renewal_settle_says_what_happens_next()
{
	$date = function ($time) {
		return date('Y-m-d', $time);
	};
	$now = mktime(12, 0, 0, 4, 1, 2027);
	$all = array('subscription_renewed', 'subscription_failed', 'subscription_cancelled');
	$says = pg_subscription_settle_consequences(renewal_settle_test_row(), array(), -1, $now, true, $all, $date);

	pg_assert_contains('2027-04-30', $says['paid']);
	pg_assert_contains('Order Receipt, Subscription Renewed', $says['paid']);
	pg_assert_contains('2027-04-02', $says['unpaid']);
	pg_assert_contains('Subscription Payment Failed', $says['unpaid']);

	$says = pg_subscription_settle_consequences(renewal_settle_test_row(array('status' => 'past_due', 'retry_count' => '3')), array(), 1, $now, false, array(), $date);
	pg_assert_contains('the subscription ends', $says['paid']);
	pg_assert_contains('the subscription ends', $says['unpaid']);
	pg_assert_contains('gets no e-mail', $says['paid']);
	pg_assert_contains('gets no e-mail', $says['unpaid']);
}

function test_renewal_settle_names_the_mail_of_a_flow()
{
	$date = function ($time) {
		return date('Y-m-d', $time);
	};
	$now = mktime(12, 0, 0, 4, 1, 2027);
	$last = array('status' => 'past_due', 'retry_count' => '3');
	$says = function (array $flows, array $profiles = array(), $receipt = false, array $over = array()) use ($date, $now) {
		return pg_subscription_settle_consequences(renewal_settle_test_row($over), array(), -1, $now, $receipt, $profiles, $date, $flows);
	};

	$sure = $says(array('subscription.renewed' => 'sure'));
	pg_assert_contains('by e-mail: Subscription Renewed.', $sure['paid']);
	pg_assert_contains('gets no e-mail', $sure['unpaid'], 'that flow is about a renewal alone');

	$sure = $says(array('subscription.failed' => 'sure'));
	pg_assert_contains('gets no e-mail', $sure['paid']);
	pg_assert_contains('by e-mail: Subscription Payment Failed.', $sure['unpaid']);

	$both = $says(array('subscription.renewed' => 'sure'), array('subscription_renewed'), true);
	pg_assert_contains('by e-mail: Order Receipt, Subscription Renewed.', $both['paid'], 'named once');

	$maybe = $says(array('subscription.renewed' => 'maybe', 'subscription.failed' => 'maybe'));
	pg_assert_same('The renewal order is written as paid, and the next charge is on 2027-04-30.', $maybe['paid'], 'neither promised nor denied');
	pg_assert_same('It counts as a failed payment: the card is charged again on 2027-04-02.', $maybe['unpaid']);

	$maybe = $says(array('subscription.renewed' => 'maybe'), array(), true);
	pg_assert_contains('by e-mail: Order Receipt.', $maybe['paid'], 'what is sure is said');

	$ends = $says(array('subscription.failed' => 'sure'), array(), false, $last);
	pg_assert_same('It counts as a failed payment. It was the last try, so the subscription ends.', $ends['unpaid'], 'the flow is not about the end');
	$ends = $says(array('subscription.failed' => 'sure'), array('subscription_failed', 'subscription_cancelled'), false, $last);
	pg_assert_contains('by e-mail: Subscription Cancelled.', $ends['unpaid']);
}

function test_renewal_settle_card()
{
	$date = function ($time) {
		return date('Y-m-d', $time);
	};
	$row = renewal_settle_test_row();
	$draw = function ($asked, $can_ask, $allowed, $refused = null, $kind = 'renewal_unclear') use ($row, $date) {
		$state = array('hold_id' => 2, 'kind' => $kind, 'held_at' => mktime(4, 0, 0, 3, 31, 2027), 'reference' => 'renewal-7-1-0-a', 'asked_at' => $asked ? 1 : 0, 'by_hand' => $asked || !$can_ask);

		return pg_subscription_settle_card($row, $state, $can_ask, $allowed, array('paid' => 'P', 'unpaid' => 'U'), $refused, 'TOKEN', $date);
	};
	$moves = function ($html) {
		preg_match_all('/name="action" value="([a-z_]+)"/', $html, $found);

		return $found[1];
	};

	pg_assert_same(array('settle_check'), $moves($draw(false, true, true)));
	pg_assert_same(array('settle_check', 'settle_unpaid', 'settle_paid'), $moves($draw(true, true, true)));
	pg_assert_same(array('settle_unpaid', 'settle_paid'), $moves($draw(false, false, true)));
	pg_assert_same(array(), $moves($draw(true, true, false)), 'others see the state alone');
	pg_assert_contains('has not said whether the money was taken', $draw(false, true, false));
	pg_assert_contains('2027-04-07', $draw(false, true, true), 'when it ends without an answer');
	pg_assert_contains('has not confirmed', $draw(false, true, true, null, 'confirm_needed'));
	pg_assert_same(3, substr_count($draw(true, true, true), 'TOKEN'));
	pg_assert_contains('data-reopen', $draw(true, true, true, 'a"b'));
	pg_assert_contains('a&quot;b', $draw(true, true, true, 'a"b'));
}

function test_renewal_settle_history_and_alert()
{
	foreach (array('staff_check', 'staff_check_unclear', 'staff_paid', 'staff_unpaid') as $kind) {
		pg_assert_true(pg_subscription_operator_event_label($kind) !== '', $kind);
		pg_assert_same('', pg_subscription_customer_event_label($kind), $kind . ' is not for the customer');
		pg_assert_true(pg_subscription_event_row(7, $kind, 0, 0, '', '', 1) !== null);
	}

	$detail = pg_subscription_settle_detail(array('id' => 4294967295, 'username' => str_repeat('ş', 300)), str_repeat('9', 90));
	pg_assert_true(mb_strlen($detail) <= 255);
	pg_assert_contains(str_repeat('9', 90), pg_subscription_operator_event_detail('staff_paid', $detail));
	pg_assert_same('Staff: ayse. Payment: pi_1', pg_subscription_operator_event_detail('staff_paid', 'operator: ayse (#3); pi_1'));
	pg_assert_same('Staff: ayse', pg_subscription_operator_event_detail('status_paused', 'operator: ayse (#3)'));

	pg_assert_same('view_subscriptions.php?id=7', pg_ops_alert_bell_url('renewals_waiting', 1, 7, false));
	pg_assert_same('view_subscriptions.php', pg_ops_alert_bell_url('renewals_waiting', 1, 0, false));
}

function test_renewal_settle_the_screen_asks_for_the_token_first()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/view_subscriptions.php');
	$token = strpos($source, 'validate_token_field();');

	pg_assert_true(($token !== false) && ($token < strpos($source, 'pg_subscription_settle_action(')));
	pg_assert_true(strpos($source, 'validate_ecommerce_access($user);') < $token);
	pg_assert_contains('$liveform->get_warnings()', $source, 'a check without a clear answer is said on the page');
}

// -- the drivers -------------------------------------------------------------------

function test_renewal_settle_stripe_looks_a_number_up()
{
	$settings = array('secret_key' => 'sk_test_1', 'publishable_key' => 'pk_test_1', 'currency' => 'try', 'link' => false, 'capture' => 'automatic', 'locale' => 'auto');
	$calls = array();
	$look = function ($answer, $number = 'pi_1', $row = array()) use ($settings, &$calls) {
		$http = function ($secret_key, $method, $path, $params, $key) use ($answer, &$calls) {
			$calls[] = $method . ' ' . $path;

			return is_int($answer) ? array('status' => $answer, 'body' => array('error' => array('message' => 'x')), 'error' => '') : array('status' => 200, 'body' => $answer, 'error' => '');
		};
		$answer = pg_payment_answer('renewal_payment', pg_payment_stripe_renewal_payment_with(renewal_settle_test_row($row), $number, $settings, $http));

		return $answer['success'] ? $answer['status'] . ' ' . $answer['transaction_id'] : ($answer['raw']['misfit'] ?? 'no answer');
	};
	$intent = array('id' => 'pi_1', 'object' => 'payment_intent', 'customer' => 'cus_Q1a', 'amount' => 17688, 'currency' => 'try', 'status' => 'succeeded',
		'metadata' => array('subscription_id' => '7'), 'latest_charge' => array('amount_refunded' => 0));

	pg_assert_same('paid pi_1', $look($intent));
	pg_assert_same(array('GET /v1/payment_intents/pi_1'), $calls, 'asked, never charged');
	pg_assert_same('paid pi_1', $look(array('metadata' => array()) + $intent), 'charged by hand on Stripe\'s screen');
	pg_assert_same('customer', $look(array('customer' => 'cus_Other') + $intent));
	pg_assert_same('customer', $look(array('customer' => null) + $intent));
	pg_assert_same('customer', $look(array('metadata' => array('subscription_id' => '8')) + $intent));
	pg_assert_same('customer', $look(array('metadata' => array('order_id' => '501')) + $intent), 'an order\'s own payment');
	pg_assert_same('currency', $look(array('currency' => 'eur') + $intent));
	pg_assert_same('amount', $look(array('amount' => 17687) + $intent));
	pg_assert_same('status', $look(array('status' => 'processing') + $intent));
	pg_assert_same('refunded', $look(array('latest_charge' => array('amount_refunded' => 1)) + $intent));
	pg_assert_same('unknown', $look(404));
	pg_assert_same('no answer', $look(500));
	pg_assert_same('no answer', $look(401));

	$calls = array();
	pg_assert_same('unknown', $look($intent, 'ch_1'));
	pg_assert_same('unknown', $look($intent, 'pi_1/../../customers'));
	pg_assert_same(array(), $calls);
}

class RenewalSettleTestHttp implements \Iyzipay\HttpClient
{
	public $answers = array();
	public $posts = array();

	private function answer($url, $content = null)
	{
		$path = (string) parse_url($url, PHP_URL_PATH);
		$this->posts[] = $path;
		$answer = $this->answers[$path] ?? '<html>502 Bad Gateway</html>';

		return is_array($answer) ? json_encode($answer) : $answer;
	}

	public function get($url)
	{
		return $this->answer($url);
	}

	public function getV2($url, $header)
	{
		return $this->answer($url);
	}

	public function post($url, $header, $content)
	{
		return $this->answer($url, $content);
	}

	public function put($url, $header, $content)
	{
		return $this->answer($url, $content);
	}

	public function patch($url, $header, $content)
	{
		return $this->answer($url, $content);
	}

	public function delete($url, $header, $content = null)
	{
		return $this->answer($url, $content);
	}
}

function test_renewal_settle_iyzico_looks_a_number_up()
{
	$settings = array('api_key' => 'k', 'secret_key' => 's', 'base_url' => 'https://sandbox-api.iyzipay.com', 'locale' => 'TR', 'currency' => 'TRY', 'protected_currency' => '', 'protected_rate' => 0.0);
	$payment = array('status' => 'success', 'paymentId' => '99', 'paymentStatus' => 'SUCCESS', 'fraudStatus' => 1, 'basketId' => 'subscription-7', 'paidPrice' => 176.88, 'price' => 176.88, 'currency' => 'TRY', 'cardToken' => 'ctok', 'cardUserKey' => 'ukey');
	$report = array('status' => 'success', 'payments' => array(array('paymentId' => '99', 'paymentStatus' => 1, 'paymentRefundStatus' => 'NOT_REFUNDED')));
	$http = new RenewalSettleTestHttp();
	\Iyzipay\ApiResource::setHttpClient($http);
	$look = function ($detail, $report, $number = '99') use ($settings, $http) {
		$http->posts = array();
		$http->answers = array('/payment/detail' => $detail, '/v2/reporting/payment/details' => $report);
		$answer = pg_payment_answer('renewal_payment', pg_payment_iyzico_renewal_payment_with(renewal_settle_test_row(array('driver' => 'iyzico', 'card_ref' => 'ukey|ctok')), $number, $settings));

		return $answer['success'] ? $answer['status'] . ' ' . $answer['transaction_id'] : ($answer['raw']['misfit'] ?? 'no answer');
	};

	pg_assert_same('paid 99', $look($payment, $report));
	pg_assert_same('customer', $look(array('basketId' => 'subscription-8') + $payment, $report));
	pg_assert_same('customer', $look(array('basketId' => '501') + $payment, $report));
	pg_assert_same('currency', $look(array('currency' => 'EUR') + $payment, $report));
	pg_assert_same('amount', $look(array('paidPrice' => 5) + $payment, $report));
	pg_assert_same('status', $look(array('paymentStatus' => 'FAILURE') + $payment, $report));
	pg_assert_same('status', $look(array('paymentStatus' => 'INIT_THREEDS') + $payment, $report));
	pg_assert_same('refunded', $look($payment, array('status' => 'success', 'payments' => array(array('paymentId' => '99', 'paymentStatus' => 1, 'paymentRefundStatus' => 'TOTALLY_REFUNDED')))));
	pg_assert_same('unknown', $look(array('status' => 'failure', 'errorCode' => '5086', 'errorMessage' => 'x'), $report));
	pg_assert_same('unknown', $look(array('paymentId' => '98') + $payment, $report));
	pg_assert_same('no answer', $look('<html>', $report));
	pg_assert_same('no answer', $look($payment, '<html>'));
	pg_assert_same('unknown', $look($payment, $report, 'pi_1'));
	pg_assert_same(array(), $http->posts);
}
