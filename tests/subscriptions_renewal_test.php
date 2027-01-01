<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the renewals of store-run subscriptions
 * (includes/fn/subscription_renewal.php): which rows are due, what each
 * answer of charge_renewal() writes (next date, the 1/3/7 ladder and ended,
 * the held rows), that a row is charged once under the lock, that a paid
 * renewal writes its order after the row moved and marks it through the
 * event, and that the legacy PayPal Payments Pro branch of the job stays.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function subscriptions_renewal_test_row(array $over = array())
{
	return array_merge(array(
		'id' => '7', 'user_id' => '17', 'product_id' => '44', 'order_id' => '501', 'order_item_id' => '9001',
		'driver' => 'stripe', 'status' => 'active', 'period' => 'monthly', 'amount' => '17688', 'currency' => 'TRY',
		'next_charge_at' => (string) mktime(10, 0, 0, 3, 31, 2027), 'retry_count' => '0', 'card_last4' => '4242',
		'card_ref' => '', 'created_at' => (string) mktime(10, 0, 0, 1, 31, 2027), 'cancelled_at' => '0', 'ended_at' => '0',
	), $over);
}

// Stand-ins for the database and the payment service: one stored row, the
// calls in the order they were made.
function subscriptions_renewal_test_io(array &$store, array &$calls, $answer, $lock = true)
{
	return array(
		'lock' => function ($id, $wait = 0) use (&$calls, $lock) {
			$calls[] = 'lock';
			return $lock;
		},
		'unlock' => function ($id) use (&$calls) {
			$calls[] = 'unlock';
		},
		'read' => function ($id) use (&$store) {
			return $store;
		},
		'first_order' => function ($row) use (&$calls) {
			$calls[] = 'first_order';
			return array(
				'order' => array('id' => '501', 'billing_email_address' => 'a@example.com'),
				'item'  => array('id' => '9001', 'ship_to_id' => '0', 'product_id' => '44', 'product_name' => 'Box', 'quantity' => '1', 'price' => '14990'),
			);
		},
		'charge' => function ($driver, $driver_row) use (&$calls, $answer) {
			$calls[] = array('charge', $driver, $driver_row);
			return $answer;
		},
		'seal' => function ($token) {
			return 'sealed:' . $token;
		},
		'save' => function ($row, $plan) use (&$store, &$calls) {
			$calls[] = 'save';

			if (((string) $store['status'] !== (string) $row['status']) || ((int) $store['next_charge_at'] !== (int) $row['next_charge_at'])) {
				return false;
			}

			$store = array_merge($store, $plan['fields'], ($plan['status'] !== '') ? array('status' => $plan['status']) : array());

			return true;
		},
		'write_order' => function ($row, $first, $answer, $now) use (&$calls) {
			$calls[] = 'write_order';
			return 880;
		},
		'log' => function ($message) use (&$calls) {
			$calls[] = array('log', $message);
		},
		'event' => function ($id, $kind, $order_id, $amount, $detail, $remote_event_id = '') use (&$calls) {
			$calls[] = array('event', $kind, $order_id, $amount, $detail, $remote_event_id);
			// A webhook id already there is not written again (INSERT IGNORE).
			if ($remote_event_id === 'pi_dup') {
				return 0;
			}
			return 900 + count($calls);
		},
		// Kept apart from $calls, so the order of the other steps reads as before.
		'mail' => function ($id, $event_id, $event, $status_before, $status_after, $order_id = 0, $detail = '') {
			$GLOBALS['subscriptions_renewal_test_mails'][] = array(
				'event_id' => $event_id,
				'action'   => ($event_id > 0) ? pg_subscription_mail_action($event, $status_before, $status_after) : '',
				'event'    => $event,
				'order_id' => $order_id,
				'detail'   => $detail,
			);
		},
	);
}

function subscriptions_renewal_test_charges(array $calls)
{
	return count(array_filter($calls, function ($call) {
		return is_array($call) && ($call[0] === 'charge');
	}));
}

function test_subscription_renewal_due_rows()
{
	$sql = pg_subscription_renewal_due_sql();

	pg_assert_contains("status IN ('active', 'past_due')", $sql);
	pg_assert_contains('next_charge_at > 0 AND next_charge_at <= ?', $sql, 'a held row (0) is never due');
	pg_assert_contains('LIMIT ?', $sql, 'batched');
	pg_assert_contains('ORDER BY next_charge_at ASC', $sql);

	$now = mktime(10, 0, 0, 4, 1, 2027);

	pg_assert_true(pg_subscription_renewal_is_due(subscriptions_renewal_test_row(), $now));
	pg_assert_true(pg_subscription_renewal_is_due(subscriptions_renewal_test_row(array('status' => 'past_due')), $now));
	pg_assert_true(pg_subscription_renewal_is_due(subscriptions_renewal_test_row(array('next_charge_at' => (string) $now)), $now), 'due at the second');

	foreach (array('paused', 'cancelled', 'ended') as $status) {
		pg_assert_false(pg_subscription_renewal_is_due(subscriptions_renewal_test_row(array('status' => $status)), $now), $status);
	}

	pg_assert_false(pg_subscription_renewal_is_due(subscriptions_renewal_test_row(array('next_charge_at' => '0')), $now), 'held');
	pg_assert_true(pg_subscription_renewal_is_due(subscriptions_renewal_test_row(array('next_charge_at' => (string) mktime(23, 59, 59, 4, 1, 2027))), $now), 'due the whole day');
	pg_assert_false(pg_subscription_renewal_is_due(subscriptions_renewal_test_row(array('next_charge_at' => (string) mktime(0, 0, 0, 4, 2, 2027))), $now), 'not the day before');
	pg_assert_false(pg_subscription_renewal_is_due(null, $now));
}

function test_subscription_renewal_outcome()
{
	pg_assert_same('paid', pg_subscription_renewal_outcome(array('success' => true, 'status' => 'paid')));
	pg_assert_same('pending', pg_subscription_renewal_outcome(array('success' => true, 'status' => 'pending')));
	pg_assert_same('confirm', pg_subscription_renewal_outcome(array('success' => true, 'status' => 'redirect', 'redirect_url' => 'https://hooks.stripe.com/x')));
	pg_assert_same('unclear', pg_subscription_renewal_outcome(array('success' => true, 'status' => 'redirect', 'redirect_url' => '')));
	pg_assert_same('unclear', pg_subscription_renewal_outcome(array('success' => false, 'unclear' => true)));
	pg_assert_same('failed', pg_subscription_renewal_outcome(array('success' => false, 'charge' => 'refused', 'error' => 'Declined')));
	pg_assert_same('unclear', pg_subscription_renewal_outcome(null));
}

function test_subscription_renewal_paid_moves_one_period_and_resets_the_ladder()
{
	$now = mktime(10, 0, 0, 3, 31, 2027);
	$plan = pg_subscription_renewal_plan(subscriptions_renewal_test_row(), 'paid', array(), $now);

	pg_assert_same('2027-04-30', date('Y-m-d', $plan['fields']['next_charge_at']), 'the month end of the anchor day');
	pg_assert_same(0, $plan['fields']['retry_count']);
	pg_assert_same('', $plan['status'], 'active stays active');
	pg_assert_same('renewed', $plan['event']);

	// A retry paid three days late keeps the day of the first charge.
	$late = pg_subscription_renewal_plan(subscriptions_renewal_test_row(array('status' => 'past_due', 'retry_count' => '2', 'created_at' => (string) mktime(9, 0, 0, 1, 15, 2027))), 'paid', array(), mktime(9, 0, 0, 3, 18, 2027));

	pg_assert_same('2027-04-15', date('Y-m-d', $late['fields']['next_charge_at']));
	pg_assert_same('active', $late['status']);
	pg_assert_same(0, $late['fields']['retry_count']);
}

function test_subscription_renewal_series_of_a_later_line_starts_on_its_start_date()
{
	// Ordered on Jan 20, started on Mar 1: the first charge on the start date
	// sets the day of the series, not the order's day.
	$row = subscriptions_renewal_test_row(array('created_at' => (string) mktime(15, 0, 0, 1, 20, 2027), 'next_charge_at' => (string) mktime(0, 0, 0, 3, 1, 2027)));
	$item = array('recurring_start_date' => '2027-03-01');

	$first = pg_subscription_renewal_plan($row, 'paid', array(), mktime(4, 0, 0, 3, 1, 2027), $item);
	pg_assert_same('2027-04-01', date('Y-m-d', $first['fields']['next_charge_at']), 'one period after the first charge');

	$late = pg_subscription_renewal_plan(array_merge($row, array('status' => 'past_due', 'retry_count' => '1')), 'paid', array(), mktime(4, 0, 0, 4, 2, 2027), $item);
	pg_assert_same('2027-05-01', date('Y-m-d', $late['fields']['next_charge_at']), 'a paid retry keeps the series');

	pg_assert_same('2027-04-20', date('Y-m-d', pg_subscription_renewal_plan($row, 'paid', array(), mktime(16, 0, 0, 3, 20, 2027), array('recurring_start_date' => '2027-01-20'))['fields']['next_charge_at']), 'a line charged on the order day: the order day');
	pg_assert_same('2027-04-20', date('Y-m-d', pg_subscription_renewal_plan($row, 'paid', array(), mktime(16, 0, 0, 3, 20, 2027))['fields']['next_charge_at']), 'no line given: the order day');
}

function test_subscription_renewal_next_date_follows_the_series()
{
	$created = mktime(10, 0, 0, 1, 31, 2027);

	pg_assert_same('2027-04-30 10:00', date('Y-m-d H:i', pg_subscription_renewal_next_at($created, 'monthly', mktime(10, 0, 0, 3, 31, 2027))), 'paid on time');
	pg_assert_same('2027-04-30 10:00', date('Y-m-d H:i', pg_subscription_renewal_next_at($created, 'monthly', mktime(23, 0, 0, 4, 1, 2027))), 'a day late');
	pg_assert_same('2027-08-31 10:00', date('Y-m-d H:i', pg_subscription_renewal_next_at($created, 'monthly', mktime(9, 0, 0, 8, 2, 2027))), 'held for months: the missed periods are skipped');
	pg_assert_same('2027-02-14', date('Y-m-d', pg_subscription_renewal_next_at($created, 'weekly', mktime(10, 0, 0, 2, 9, 2027))));
	pg_assert_same('2027-05-02', date('Y-m-d', pg_subscription_renewal_next_at(0, 'monthly', mktime(10, 0, 0, 4, 2, 2027))), 'no first charge: from now');
	pg_assert_same(0, pg_subscription_renewal_next_at($created, 'nope', mktime(10, 0, 0, 4, 2, 2027)));
}

function test_subscription_renewal_failure_ladder_then_ended()
{
	$now = mktime(10, 0, 0, 4, 1, 2027);
	$steps = array(array('active', 0, 1, 'past_due'), array('past_due', 1, 3, ''), array('past_due', 2, 7, ''));

	foreach ($steps as $step) {
		$plan = pg_subscription_renewal_plan(subscriptions_renewal_test_row(array('status' => $step[0], 'retry_count' => (string) $step[1])), 'failed', array('error' => 'Declined'), $now);

		pg_assert_same($step[1] + 1, $plan['fields']['retry_count']);
		pg_assert_same(date('Y-m-d H:i', mktime(10, 0, 0, 4, 1 + $step[2], 2027)), date('Y-m-d H:i', $plan['fields']['next_charge_at']), 'retry after ' . $step[2] . ' days');
		pg_assert_same($step[3], $plan['status']);
		pg_assert_same('renewal_failed', $plan['event']);
		pg_assert_same('Declined', $plan['detail']);
	}

	$over = pg_subscription_renewal_plan(subscriptions_renewal_test_row(array('status' => 'past_due', 'retry_count' => '3')), 'failed', array('error' => 'Declined'), $now);

	pg_assert_same('ended', $over['status'], 'after the ladder');
	pg_assert_same(0, $over['fields']['next_charge_at']);
	pg_assert_same($now, $over['fields']['ended_at']);
}

function test_subscription_renewal_confirm_and_unclear_hold_the_row()
{
	$now = mktime(10, 0, 0, 4, 1, 2027);
	$confirm = pg_subscription_renewal_plan(subscriptions_renewal_test_row(), 'confirm', array('redirect_url' => 'https://hooks.stripe.com/redirect/authenticate/x'), $now);

	pg_assert_same('past_due', $confirm['status'], 'authentication_required: past_due');
	pg_assert_same(0, $confirm['fields']['next_charge_at'], 'no ladder charge while the customer may still confirm');
	pg_assert_same('https://hooks.stripe.com/redirect/authenticate/x', $confirm['detail']);
	pg_assert_same('confirm_needed', $confirm['event']);

	$link = 'https://x.test/' . str_repeat('a', 900);
	$long = pg_subscription_renewal_plan(subscriptions_renewal_test_row(), 'confirm', array('redirect_url' => $link), $now);
	pg_assert_same($link, $long['detail'], 'the e-mail carries a long link whole');
	pg_assert_same('past_due', $long['status'], 'its length changes nothing else');

	foreach (array('unclear' => 'renewal_unclear', 'pending' => 'renewal_pending') as $outcome => $event) {
		$plan = pg_subscription_renewal_plan(subscriptions_renewal_test_row(), $outcome, array('error' => 'x'), $now);

		pg_assert_same(0, $plan['fields']['next_charge_at'], $outcome . ': no second charge');
		pg_assert_same('', $plan['status'], $outcome . ': status stays');
		pg_assert_same($event, $plan['event']);
		pg_assert_false(isset($plan['fields']['retry_count']), $outcome . ': no ladder step');
	}
}

function test_subscription_renewal_figures()
{
	$figures = pg_subscription_renewal_figures(array('amount' => '17688'), array('price' => '14990', 'quantity' => '1'));

	pg_assert_same(array('price' => 14990, 'quantity' => 1, 'subtotal' => 14990, 'tax' => 2698, 'total' => 17688), $figures);
	pg_assert_same(2, pg_subscription_renewal_figures(array('amount' => '3000'), array('price' => '1250', 'quantity' => '2'))['quantity']);
	pg_assert_same(null, pg_subscription_renewal_figures(array('amount' => '100'), array('price' => '14990', 'quantity' => '1')), 'the line exceeds the amount');
	pg_assert_same(null, pg_subscription_renewal_figures(array('amount' => '100'), array('price' => '0', 'quantity' => '1')));
}

function test_subscription_renewal_card_fields_reseal_a_new_card()
{
	$seal = function ($token) {
		return 'sealed:' . $token;
	};

	pg_assert_same(array(), pg_subscription_renewal_card_fields(array('card_ref' => 'cus|pm_1'), 'cus|pm_1', $seal), 'same card');
	pg_assert_same(array(), pg_subscription_renewal_card_fields(array('card_ref' => ''), 'cus|pm_1', $seal));
	pg_assert_same(array('card_ref' => 'sealed:cus|pm_2', 'card_last4' => '1881'), pg_subscription_renewal_card_fields(array('card_ref' => 'cus|pm_2', 'card_last4' => '1881'), 'cus|pm_1', $seal));
	pg_assert_same(array(), pg_subscription_renewal_card_fields(array('card_ref' => 'cus|pm_2'), 'cus|pm_1', function () {
		return '';
	}), 'no key: the stored card stays');
}

function test_subscription_renewal_paid_writes_order_after_the_row_moved()
{
	$now = mktime(10, 0, 0, 4, 1, 2027);
	$store = subscriptions_renewal_test_row();
	$calls = array();
	$answer = array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_1', 'card_ref' => 'cus|pm_2', 'card_last4' => '1881');

	pg_assert_same('paid', pg_subscription_renewal_run_row(7, $now, subscriptions_renewal_test_io($store, $calls, $answer)));

	$names = array_map(function ($call) {
		return is_array($call) ? $call[0] : $call;
	}, $calls);

	pg_assert_same(array('lock', 'first_order', 'charge', 'save', 'write_order', 'event', 'unlock'), $names);
	pg_assert_same(array('event', 'renewed', 880, 17688, '', ''), $calls[5], 'the order is marked through the event');
	pg_assert_same('stripe', $calls[2][1]);
	pg_assert_same('501', $calls[2][2]['order']['id'], 'the first order goes to charge_renewal');
	pg_assert_same('2027-04-30', date('Y-m-d', (int) $store['next_charge_at']), 'a run a day late keeps the series');
	pg_assert_same('sealed:cus|pm_2', $store['card_ref'], 'a new card is sealed again');
	pg_assert_same('1881', $store['card_last4']);
}

function test_subscription_renewal_paid_without_an_order_is_logged()
{
	$store = subscriptions_renewal_test_row();
	$calls = array();
	$io = subscriptions_renewal_test_io($store, $calls, array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_9'));
	$io['write_order'] = function () {
		return 0;
	};

	pg_assert_same('paid', pg_subscription_renewal_run_row(7, mktime(10, 0, 0, 4, 1, 2027), $io));

	$logs = array_values(array_filter($calls, function ($call) {
		return is_array($call) && ($call[0] === 'log');
	}));

	pg_assert_same(1, count($logs), 'staff are told');
	pg_assert_contains('pi_9', $logs[0][1]);
	pg_assert_same('2027-04-30', date('Y-m-d', (int) $store['next_charge_at']), 'the row moved: never charged again');
}

function test_subscription_renewal_never_charges_twice()
{
	$now = mktime(10, 0, 0, 4, 1, 2027);
	$store = subscriptions_renewal_test_row();
	$calls = array();
	$answer = array('success' => true, 'status' => 'paid');

	pg_assert_same('skipped', pg_subscription_renewal_run_row(7, $now, subscriptions_renewal_test_io($store, $calls, $answer, false)), 'another run holds the lock');
	pg_assert_same(0, subscriptions_renewal_test_charges($calls));

	$io = subscriptions_renewal_test_io($store, $calls, $answer);

	pg_assert_same('paid', pg_subscription_renewal_run_row(7, $now, $io));
	pg_assert_same('skipped', pg_subscription_renewal_run_row(7, $now, $io), 'the second run reads the moved row');
	pg_assert_same(1, subscriptions_renewal_test_charges($calls));

	$held = subscriptions_renewal_test_row();
	$calls = array();
	$io = subscriptions_renewal_test_io($held, $calls, array('success' => false, 'unclear' => true, 'error' => 'timeout'));

	pg_assert_same('unclear', pg_subscription_renewal_run_row(7, $now, $io));
	pg_assert_same('skipped', pg_subscription_renewal_run_row(7, $now + 86400 * 30, $io), 'held until resolved');
	pg_assert_same(1, subscriptions_renewal_test_charges($calls));
	pg_assert_false(in_array('write_order', $calls, true), 'no order without a payment');
}

function test_subscription_renewal_missing_first_order_is_not_charged()
{
	$now = mktime(10, 0, 0, 4, 1, 2027);
	$store = subscriptions_renewal_test_row();
	$calls = array();
	$io = subscriptions_renewal_test_io($store, $calls, array('success' => true, 'status' => 'paid'));
	$io['first_order'] = function () {
		return null;
	};

	$before = $store;

	pg_assert_same('waiting', pg_subscription_renewal_run_row(7, $now, $io), 'the store\'s own lack is not the customer\'s failure');
	pg_assert_same(0, subscriptions_renewal_test_charges($calls));
	pg_assert_same($before, $store, 'no try, no move');
}

function test_subscription_renewal_confirmed_takes_only_a_held_row()
{
	$now = mktime(12, 0, 0, 4, 2, 2027);
	$paid = array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_3', 'amount' => 17688);

	// Held by a confirmation link: the customer's confirmation is the renewal.
	$store = subscriptions_renewal_test_row(array('status' => 'past_due', 'next_charge_at' => '0', 'retry_count' => '0'));
	$calls = array();
	$io = subscriptions_renewal_test_io($store, $calls, $paid);

	pg_assert_same('paid', pg_subscription_renewal_confirmed('stripe', 7, $paid, $now, $io));
	pg_assert_same('active', $store['status']);
	pg_assert_same('2027-04-30', date('Y-m-d', (int) $store['next_charge_at']));
	pg_assert_same(array('event', 'renewed', 880, 17688, '', 'pi_3'), $calls[count($calls) - 2], 'the payment id de-duplicates a second delivery');
	pg_assert_same(0, subscriptions_renewal_test_charges($calls), 'nothing is charged');

	// The second delivery finds the row moved on.
	pg_assert_same('nothing', pg_subscription_renewal_confirmed('stripe', 7, $paid, $now, $io));

	// The cron's own off-session renewal reports back too: the row is not held.
	$active = subscriptions_renewal_test_row();
	$calls = array();
	pg_assert_same('nothing', pg_subscription_renewal_confirmed('stripe', 7, $paid, $now, subscriptions_renewal_test_io($active, $calls, $paid)));
	pg_assert_false(in_array('write_order', $calls, true));

	$held = subscriptions_renewal_test_row(array('next_charge_at' => '0'));
	$calls = array();
	pg_assert_same('refused', pg_subscription_renewal_confirmed('stripe', 7, array('amount' => 100) + $paid, $now, subscriptions_renewal_test_io($held, $calls, $paid)), 'another amount');
	pg_assert_same('nothing', pg_subscription_renewal_confirmed('iyzico', 7, $paid, $now, subscriptions_renewal_test_io($held, $calls, $paid)), 'another driver');
	pg_assert_same('busy', pg_subscription_renewal_confirmed('stripe', 7, $paid, $now, subscriptions_renewal_test_io($held, $calls, $paid, false)), 'a run holds the row');
	pg_assert_false(in_array('write_order', $calls, true));

	$ended = subscriptions_renewal_test_row(array('status' => 'ended', 'next_charge_at' => '0'));
	pg_assert_same('nothing', pg_subscription_renewal_confirmed('stripe', 7, $paid, $now, subscriptions_renewal_test_io($ended, $calls, $paid)));
}

function test_subscription_renewal_job_keeps_the_legacy_branch()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/recurring_payment_job.php');
	$legacy = strpos($source, "if ((ECOMMERCE_CREDIT_DEBIT_CARD == true) && (ECOMMERCE_PAYMENT_GATEWAY == 'PayPal Payments Pro')) {");
	$renewals = strpos($source, 'pg_subscription_renewals_run(time());');

	pg_assert_true($legacy !== false, 'the PayPal Payments Pro branch is there');
	pg_assert_true(($renewals !== false) && ($renewals < $legacy), 'the driver branch runs first, outside the legacy one');
	pg_assert_same(1, substr_count($source, 'pg_subscription_renewals_run('));
	pg_assert_contains("'METHOD' => 'GetRecurringPaymentsProfileDetails'", $source);
	pg_assert_contains("pg_cron_ran('recurring_payment_job');", $source);
}

// Which profile action each event mails through.
function test_subscription_mail_action()
{
	pg_assert_same('subscription_renewed', pg_subscription_mail_action('renewed', 'past_due', 'active'));
	pg_assert_same('subscription_failed', pg_subscription_mail_action('renewal_failed', 'active', 'past_due'));
	pg_assert_same('subscription_failed', pg_subscription_mail_action('confirm_needed', 'active', 'past_due'), 'the confirmation link');
	pg_assert_same('subscription_cancelled', pg_subscription_mail_action('renewal_failed', 'past_due', 'ended'), 'the ladder ran out');
	pg_assert_same('subscription_cancelled', pg_subscription_mail_action('status_cancelled', 'active', 'cancelled'));
	pg_assert_same('subscription_cancelled', pg_subscription_mail_action('status_ended', 'active', 'ended'));
	pg_assert_same('', pg_subscription_mail_action('status_ended', 'cancelled', 'ended'), 'told once, at the cancel');

	foreach (array('renewal_pending', 'renewal_unclear', 'status_past_due', 'status_active', 'created') as $event) {
		pg_assert_same('', pg_subscription_mail_action($event, 'active', 'active'), $event);
	}
}

// The mails name the product as the receipt does; the webhook keeps the code.
function test_subscription_mail_reads_the_shown_product_name()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/subscription_renewal.php');
	$send = substr($source, strpos($source, 'function pg_subscription_mail_send('));
	$send = substr($send, 0, strpos($send, "\n}\n"));

	pg_assert_contains('db_value("SELECT " . pg_subscription_product_name_sql() . "', $send, 'the shared reading');
	pg_assert_contains('LEFT JOIN order_items AS oi ON oi.id = s.order_item_id', $send);
	pg_assert_contains('LEFT JOIN products AS p ON p.id = s.product_id', $send);
	pg_assert_false(strpos($send, "['item']['product_name']") !== false, 'not the line\'s code');
	pg_assert_contains("COALESCE(p.name, '') AS product_name", $source, 'the webhook\'s value stays the code');
}

// The tokens a profile's subject and body can hold, always all of them.
function test_subscription_mail_fields()
{
	// A day to come: a paid period that is over has no day it runs until.
	$next = mktime(10, 0, 0, (int) date('n'), (int) date('j') + 40);
	$day = date('Y-m-d', $next);
	$row = subscriptions_renewal_test_row(array('next_charge_at' => (string) $next));
	$fields = pg_subscription_mail_fields($row, array(
		'product_name' => 'Coffee box', 'quantity' => 3, 'order_number' => '1042',
		'confirm_url' => 'https://hooks.stripe.com/x', 'card_url' => 'https://example.com/c'));
	$by_name = array();

	foreach ($fields as $field) {
		$by_name[$field['name']] = $field;
	}

	pg_assert_same(array('subscription_product', 'subscription_quantity', 'subscription_amount', 'subscription_next_date', 'subscription_card_url', 'subscription_confirm_url', 'order_number'), array_keys($by_name));
	pg_assert_same('Coffee box', $by_name['subscription_product']['data']);
	pg_assert_same('3', $by_name['subscription_quantity']['data']);
	pg_assert_same(pg_format_number(176.88, 2) . ' TRY', $by_name['subscription_amount']['data']);
	pg_assert_same($day, $by_name['subscription_next_date']['data']);
	pg_assert_same('date', $by_name['subscription_next_date']['type'], 'a %%format%% applies');
	pg_assert_same('https://hooks.stripe.com/x', $by_name['subscription_confirm_url']['data']);
	pg_assert_same('1042', $by_name['order_number']['data']);

	$empty = pg_subscription_mail_fields(subscriptions_renewal_test_row(array('next_charge_at' => '0')), array());
	pg_assert_same(7, count($empty), 'passed empty, so [[...||...]] takes its else part');
	pg_assert_same('', $empty[3]['data'], 'held: no next date');
	pg_assert_same('', $empty[1]['data'], 'a quantity not known');
	pg_assert_same('', $empty[4]['data']);

	$due = pg_subscription_mail_fields(array_merge($row, array('status' => 'cancelled', 'retry_count' => '1')), array());
	pg_assert_same('', $due[3]['data'], 'cancelled with a payment due: never charged on the stored date');

	$paid = pg_subscription_mail_fields(array_merge($row, array('status' => 'cancelled', 'retry_count' => '0')), array());
	pg_assert_same($day, $paid[3]['data'], 'cancelled in a paid period: the day it runs until');

	$filled = replace_variables(array('content' => '^^subscription_product^^[[ ^^subscription_confirm_url^^||-]]', 'fields' => $empty, 'format' => 'plain_text'));
	pg_assert_same('-', $filled);
}

// The card update link: signed, for a running subscription, for 30 days.
function test_subscription_card_link_state()
{
	$key = 'k';
	$now = 1800000000;
	$row = subscriptions_renewal_test_row(array('status' => 'past_due'));
	$link = array('s' => '7', 't' => (string) $now, 'k' => pg_subscription_card_token(7, $now, $key));

	pg_assert_same(64, strlen($link['k']));
	pg_assert_same('', pg_subscription_card_token(7, $now, ''), 'no key, no link');
	pg_assert_same('open', pg_subscription_card_link_state($link, $key, $row, $now + 86400));
	pg_assert_same('expired', pg_subscription_card_link_state($link, $key, $row, $now + pg_subscription_card_link_ttl() + 1));
	pg_assert_same('closed', pg_subscription_card_link_state($link, $key, subscriptions_renewal_test_row(array('status' => 'ended')), $now));
	pg_assert_same('closed', pg_subscription_card_link_state($link, $key, null, $now), 'the row is gone');
	pg_assert_same('invalid', pg_subscription_card_link_state(array('s' => '8') + $link, $key, $row, $now), 'another subscription');
	pg_assert_same('invalid', pg_subscription_card_link_state($link, 'other', $row, $now), 'another key');
	pg_assert_same('invalid', pg_subscription_card_link_state(array('t' => (string) ($now + 600)) + $link, $key, $row, $now), 'signature of another time');
	pg_assert_same('invalid', pg_subscription_card_link_state(array('s' => '07') + $link, $key, $row, $now));
	pg_assert_same('invalid', pg_subscription_card_link_state(array('k' => array('x')) + $link, $key, $row, $now));
	pg_assert_same('invalid', pg_subscription_card_link_state(null, $key, $row, $now));
}

// Each outcome of a run mails once, through the action of its event.
function test_subscription_renewal_mails_once_per_event()
{
	$now = mktime(10, 0, 0, 4, 1, 2027);
	$cases = array(
		array(array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_1'), array(), 'subscription_renewed', 880),
		array(array('success' => false, 'charge' => 'refused', 'error' => 'Declined'), array(), 'subscription_failed', 0),
		array(array('success' => true, 'status' => 'redirect', 'redirect_url' => 'https://hooks.stripe.com/c'), array(), 'subscription_failed', 0),
		array(array('success' => false, 'charge' => 'refused', 'error' => 'Declined'), array('status' => 'past_due', 'retry_count' => '3'), 'subscription_cancelled', 0),
		array(array('success' => true, 'status' => 'pending'), array(), '', 0),
	);

	foreach ($cases as $i => $case) {
		$store = subscriptions_renewal_test_row($case[1]);
		$calls = array();
		$GLOBALS['subscriptions_renewal_test_mails'] = array();

		pg_subscription_renewal_run_row(7, $now, subscriptions_renewal_test_io($store, $calls, $case[0]));

		$mails = $GLOBALS['subscriptions_renewal_test_mails'];

		pg_assert_same(1, count($mails), 'case ' . $i . ': asked once');
		pg_assert_same($case[2], $mails[0]['action'], 'case ' . $i);
		pg_assert_same($case[3], $mails[0]['order_id'], 'case ' . $i . ': the renewal order');
		pg_assert_same('unlock', end($calls), 'case ' . $i . ': after the lock is let go');
	}

	pg_assert_same('https://hooks.stripe.com/c', subscription_renewal_test_confirm_detail($now), 'the confirmation link reaches the mail');

	// A second delivery of the service's paid report writes no event, so no mail.
	$paid = array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_dup', 'amount' => 17688);
	$store = subscriptions_renewal_test_row(array('status' => 'past_due', 'next_charge_at' => '0'));
	$calls = array();
	$GLOBALS['subscriptions_renewal_test_mails'] = array();
	pg_subscription_renewal_confirmed('stripe', 7, $paid, $now, subscriptions_renewal_test_io($store, $calls, $paid));
	pg_assert_same('', $GLOBALS['subscriptions_renewal_test_mails'][0]['action'], 'event not written: no mail');
	pg_assert_false(pg_subscription_mail_send(7, 0, 'renewed', 'active', 'active'), 'nothing is read for an event not written');
}

// While the affiliates' profiles still hold amounts of the shop's old base currency, nothing is charged, moved or written.
function test_subscription_renewal_waits_for_the_profiles()
{
	$now = 1789000000;
	$paid = array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_1', 'amount' => 17688);
	$wait = array('settled' => function () {
		return false;
	});

	$store = subscriptions_renewal_test_row(array('status' => 'past_due', 'next_charge_at' => '0'));
	$calls = array();
	pg_assert_same('busy', pg_subscription_renewal_confirmed('stripe', 7, $paid, $now, $wait + subscriptions_renewal_test_io($store, $calls, $paid)), 'the service sends the message again');
	pg_assert_same(array('lock', 'first_order', 'unlock'), $calls);

	$store = subscriptions_renewal_test_row();
	$calls = array();
	pg_assert_same('skipped', pg_subscription_renewal_run_row(7, $now, $wait + subscriptions_renewal_test_io($store, $calls, $paid)), 'the row stays due');
	pg_assert_same(array('lock', 'unlock'), $calls);
}

function subscription_renewal_test_confirm_detail($now)
{
	$store = subscriptions_renewal_test_row();
	$calls = array();
	$GLOBALS['subscriptions_renewal_test_mails'] = array();
	pg_subscription_renewal_run_row(7, $now, subscriptions_renewal_test_io($store, $calls, array('success' => true, 'status' => 'redirect', 'redirect_url' => 'https://hooks.stripe.com/c')));

	return $GLOBALS['subscriptions_renewal_test_mails'][0]['detail'];
}

// A price change: the line as the notice scan reads it (the first order's
// line, the product's price now, the latest notice's amount).
function subscriptions_renewal_test_price_row(array $over = array())
{
	return array_merge(subscriptions_renewal_test_row(), array(
		'price' => '14990', 'quantity' => '1', 'tax_total' => '2698', 'recurring_start_date' => '',
		'product_price' => '14990', 'notice_amount' => null,
	), $over);
}

function test_subscription_price_amount_keeps_the_quantity_and_the_tax_rate()
{
	$item = array('price' => '14990', 'quantity' => '1', 'tax_total' => '2698');

	pg_assert_same(17688, pg_subscription_price_amount($item, 14990), 'the same price: the amount charged today');
	pg_assert_same(16990 + 3058, pg_subscription_price_amount($item, 16990), 'the tax at the line\'s rate, rounded');
	pg_assert_same(2 * 1100 + 220, pg_subscription_price_amount(array('price' => '1250', 'quantity' => '2', 'tax_total' => '250'), '1100'), 'a decrease, two units');
	pg_assert_same(0, pg_subscription_price_amount($item, 0), 'no price, no notice');
	pg_assert_same(0, pg_subscription_price_amount(array('price' => '0', 'quantity' => '1'), 14990));
}

// What the store charges today beside the first order's line: the product's
// price, the rate the cart takes for the first order's address, the smallest
// unit of the money, and the last renewal order's line.
function subscriptions_renewal_test_today($price, $rate, $last = null, $step = 1)
{
	return array('price' => (string) $price, 'rate' => (float) $rate, 'step' => $step, 'last' => $last);
}

function test_subscription_price_amount_takes_the_tax_rate_of_today()
{
	$line = array('price' => '14990', 'quantity' => '1', 'tax_total' => '2698', 'tax_rate' => '18.000');
	$at = function ($rate, array $over = array(), $step = 1) use ($line) {
		return array_merge($line, $over, array('today' => subscriptions_renewal_test_today(0, $rate, null, $step)));
	};

	pg_assert_same(14990 + 2998, pg_subscription_price_amount($at(20), 14990), 'the rate alone rose');
	pg_assert_same(14990 + 1499, pg_subscription_price_amount($at(10), 14990), 'the rate alone fell');
	pg_assert_same(16990 + 3398, pg_subscription_price_amount($at(20), 16990), 'price and rate together: one amount');
	pg_assert_same(14990, pg_subscription_price_amount($at(0), 14990), 'no tax for this buyer today');
	pg_assert_same(10000 + 2000, pg_subscription_price_amount($at(20, array('price' => '10000', 'tax_total' => '0', 'tax_rate' => '0.000')), 10000), 'a line sold without tax');
	pg_assert_same(2 * 1333 + 533, pg_subscription_price_amount($at(20, array('price' => '1333', 'quantity' => '2', 'tax_total' => '480')), 1333), 'the tax on the whole line');
	pg_assert_same(14900 + 3000, pg_subscription_price_amount($at(20, array(), 100), 14900), 'a currency without decimals: whole units, as the cart');

	// The line's tax is its share of an order's: a minor unit off the rate's
	// own figure is no change of the rate.
	pg_assert_same(14990 + 2699, pg_subscription_price_amount($at(18, array('tax_total' => '2699')), 14990), 'the same rate: the amount charged');
	pg_assert_same(14990 + 2699, pg_subscription_price_amount($at(18, array('tax_total' => '2699', 'tax_rate' => null)), 14990), 'no stored rate: read from the amounts');
	pg_assert_same(14990 + 2998, pg_subscription_price_amount($at(20, array('tax_rate' => null)), 14990), 'no stored rate, another rate today');
}

// A changed rate alone goes through the price notice.
function test_subscription_tax_rate_change_is_told_as_a_price_change()
{
	$next = mktime(10, 0, 0, 3, 31, 2027);
	$row = subscriptions_renewal_test_price_row(array('tax_rate' => '18.000', 'today' => subscriptions_renewal_test_today(14990, 20)));

	pg_assert_same(array('amount' => 17988, 'detail' => '2027-03-31'), pg_subscription_price_notice_plan($row, $row, '14990', null, $next - 20 * 86400));
	pg_assert_same(null, pg_subscription_price_notice_plan($row, $row, '14990', '17988', $next - 19 * 86400), 'told once');
	pg_assert_same(array('amount' => 16990 + 3398, 'detail' => '2027-03-31'), pg_subscription_price_notice_plan($row, $row, '16990', null, $next - 20 * 86400), 'price and rate: one notice');
	pg_assert_same(null, pg_subscription_price_notice_plan($row, $row, '14740', null, $next - 20 * 86400), 'the price lowered so that the customer pays the same: no notice');

	// The run asks for today's rate, before the lock and again inside it.
	$store = subscriptions_renewal_test_price_row(array('tax_rate' => '18.000'));
	$calls = array();
	$GLOBALS['subscriptions_renewal_test_mails'] = array();
	$io = subscriptions_renewal_test_io($store, $calls, array());
	$io['notice_read'] = function ($id) use (&$store) {
		return $store;
	};
	$io['today'] = function ($row) {
		return subscriptions_renewal_test_today(14990, 20);
	};

	pg_assert_same('noticed', pg_subscription_price_notice_run_row($store, $next - 20 * 86400, $io));
	pg_assert_same(array('event', 'price_notice', 0, 17988, '2027-03-31', ''), $calls[1]);
	pg_assert_same('subscription_price_changed', $GLOBALS['subscriptions_renewal_test_mails'][0]['action']);
}

function test_subscription_renewal_line_takes_the_tax_rate_of_today()
{
	$first = array('price' => '14990', 'quantity' => '1', 'tax_total' => '2698', 'tax_rate' => '18.000');
	$line = function ($amount, $today) use ($first) {
		$item = $first + array('today' => $today);
		$figures = pg_subscription_renewal_figures(array('amount' => (string) $amount), $item);

		return array($figures['price'], $figures['tax'], $figures['total'], pg_subscription_renewal_line_rate($item, $figures));
	};

	pg_assert_same(array(14990, 2998, 17988, 20.0), $line(17988, subscriptions_renewal_test_today(14990, 20)), 'the rate alone, from its date on');
	pg_assert_same(array(16990, 3398, 20388, 20.0), $line(20388, subscriptions_renewal_test_today(16990, 20)), 'price and rate together');
	pg_assert_same(array(14990, 2698, 17688, 18.0), $line(17688, subscriptions_renewal_test_today(14990, 20)), 'before the date: the old amount at the old rate');
	pg_assert_same(array(14740, 2948, 17688, 20.0), $line(17688, subscriptions_renewal_test_today(14740, 20)), 'the customer pays the same: split at the new rate');
	pg_assert_same(array(14990, 0, 14990, 0.0), $line(14990, subscriptions_renewal_test_today(14990, 0)), 'no tax today');

	// 20 is charged already and 25 is told for later: the line of the last
	// renewal says what the amount holds, not the first order's.
	$last = array('price' => '14990', 'quantity' => '1', 'tax_total' => '2998', 'tax_rate' => '20.000');
	pg_assert_same(array(14990, 2998, 17988, 20.0), $line(17988, subscriptions_renewal_test_today(14990, 25, $last)), 'the rate charged last');
	pg_assert_same(array(14990, 2998, 17988, 20.0), $line(17988, subscriptions_renewal_test_today(14990, 25, array_merge($last, array('tax_rate' => null)))), 'its rate from its amounts');

	// The price moved again on the day a told amount is charged.
	pg_assert_same(array(15000, 3000, 18000, 20.0), $line(18000, subscriptions_renewal_test_today(16990, 20)), 'an amount of no known line: split at the rate of today');

	// The product is gone: nothing of today is known.
	pg_assert_same(array(16990, 3058, 20048, 18.0), $line(20048, null), 'as before');
}

// At least 14 days ahead: the next charge itself, or one period later.
function test_subscription_price_notice_written_at_14_days()
{
	$next = mktime(10, 0, 0, 3, 31, 2027);
	$row = subscriptions_renewal_test_price_row(array('product_price' => '16990'));

	$plan = pg_subscription_price_notice_plan($row, $row, $row['product_price'], $row['notice_amount'], $next - 14 * 86400);
	pg_assert_same(array('amount' => 20048, 'detail' => '2027-03-31'), $plan, '14 days ahead: the next charge');

	$late = pg_subscription_price_notice_plan($row, $row, $row['product_price'], $row['notice_amount'], $next - 14 * 86400 + 3600);
	pg_assert_same(array('amount' => 20048, 'detail' => '2027-04-30'), $late, 'inside the 14 days: one period later');

	pg_assert_same(null, pg_subscription_price_notice_plan($row, $row, '14990', null, $next - 20 * 86400), 'no change');
	pg_assert_same(null, pg_subscription_price_notice_plan($row, $row, '16990', '20048', $next - 20 * 86400), 'the same new amount: no second notice');
	pg_assert_same(array('amount' => 20048, 'detail' => '2027-03-31'), pg_subscription_price_notice_plan(subscriptions_renewal_test_row(array('amount' => '17000')), $row, '16990', '17000', $next - 20 * 86400), 'a notice applied, then another change');
	pg_assert_same(array('amount' => 17688, 'detail' => '2027-03-31'), pg_subscription_price_notice_plan($row, $row, '14990', '20048', $next - 20 * 86400), 'the price set back before it applied: told again');

	foreach (array('paused', 'cancelled', 'ended') as $status) {
		pg_assert_same(null, pg_subscription_price_notice_plan(subscriptions_renewal_test_row(array('status' => $status)), $row, '16990', null, $next - 20 * 86400), $status);
	}

	pg_assert_same(null, pg_subscription_price_notice_plan(subscriptions_renewal_test_row(array('next_charge_at' => '0')), $row, '16990', null, $next - 20 * 86400), 'held');
}

function test_subscription_price_decrease_is_noticed_the_same_way()
{
	$next = mktime(10, 0, 0, 3, 31, 2027);
	$row = subscriptions_renewal_test_price_row();

	pg_assert_same(array('amount' => 12990 + 2338, 'detail' => '2027-03-31'), pg_subscription_price_notice_plan($row, $row, '12990', null, $next - 15 * 86400));
}

// products.price is in the store's base currency. A subscription kept in
// another one (a market's order, or one made before the store's base currency
// was changed) cannot be compared with it: 20,00 EUR next to 1.000,00 TRY is
// no price change.
function test_subscription_price_in_another_currency_is_no_price_change()
{
	$next = mktime(10, 0, 0, 3, 31, 2027);
	$row = subscriptions_renewal_test_price_row(array('currency' => 'EUR', 'price' => '2000', 'tax_total' => '0', 'amount' => '2000', 'product_price' => '100000'));

	pg_assert_same(null, pg_subscription_price_notice_plan($row, $row, $row['product_price'], null, $next - 20 * 86400, 'TRY'), 'no notice of 1000,00 EUR');
	pg_assert_same(array('amount' => 100000, 'detail' => '2027-03-31'), pg_subscription_price_notice_plan($row, $row, $row['product_price'], null, $next - 20 * 86400, 'eur'), 'the base currency itself is compared');

	// A notice such a comparison has written is neither charged nor shown.
	$notice = array('amount' => '100000', 'detail' => '2027-03-31');
	pg_assert_same(0, pg_subscription_price_due($row, $notice, $next, 'TRY'), 'not charged');
	pg_assert_same(100000, pg_subscription_price_due($row, $notice, $next, 'EUR'));

	pg_assert_true(pg_subscription_price_comparable(array(), 'TRY'), 'a row read without its currency is taken as base');
	pg_assert_true(pg_subscription_price_comparable($row, ''), 'no base known');

	$pending = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/subscription_renewal.php');
	$pending = substr($pending, strpos($pending, 'function pg_subscription_rows_price_pending('), 900);
	pg_assert_contains('pg_subscription_own_notices($row, ', $pending, 'the lists do not promise it either');
}

// The notice run: one event and one mail, under the lock; a second run
// writes nothing for the same amount.
function test_subscription_price_notice_run_writes_once()
{
	$now = mktime(10, 0, 0, 3, 31, 2027) - 15 * 86400;
	$store = subscriptions_renewal_test_price_row(array('product_price' => '16990'));
	$calls = array();
	$GLOBALS['subscriptions_renewal_test_mails'] = array();
	$io = subscriptions_renewal_test_io($store, $calls, array());
	$io['notice_read'] = function ($id) use (&$store) {
		return $store;
	};

	pg_assert_same('noticed', pg_subscription_price_notice_run_row($store, $now, $io));
	pg_assert_same(array('lock', array('event', 'price_notice', 0, 20048, '2027-03-31', ''), 'unlock'), $calls);
	pg_assert_same('subscription_price_changed', $GLOBALS['subscriptions_renewal_test_mails'][0]['action']);
	pg_assert_same('2027-03-31', $GLOBALS['subscriptions_renewal_test_mails'][0]['detail']);

	$store['notice_amount'] = '20048';
	$calls = array();

	pg_assert_same('nothing', pg_subscription_price_notice_run_row($store, $now + 86400, $io));
	pg_assert_same(array(), $calls, 'no second notice');
	pg_assert_same(1, count($GLOBALS['subscriptions_renewal_test_mails']));

	$store['notice_amount'] = null;
	$calls = array();
	pg_assert_same('skipped', pg_subscription_price_notice_run_row($store, $now, subscriptions_renewal_test_io($store, $calls, array(), false) + array('notice_read' => $io['notice_read'])), 'another run holds the row');
}

function test_subscription_price_due_on_or_after_its_date()
{
	$row = subscriptions_renewal_test_row();
	$notice = array('amount' => '20048', 'detail' => '2027-03-31');

	pg_assert_same(20048, pg_subscription_price_due($row, $notice, mktime(10, 0, 0, 3, 31, 2027)));
	pg_assert_same(20048, pg_subscription_price_due($row, $notice, mktime(10, 0, 0, 4, 3, 2027)), 'a late run');
	pg_assert_same(0, pg_subscription_price_due($row, $notice, mktime(10, 0, 0, 3, 30, 2027)), 'a retry before the date');
	pg_assert_same(0, pg_subscription_price_due($row, array('amount' => '17688', 'detail' => '2027-03-31'), mktime(10, 0, 0, 4, 1, 2027)), 'already the amount');
	pg_assert_same(0, pg_subscription_price_due($row, null, mktime(10, 0, 0, 4, 1, 2027)));
	pg_assert_same(0, pg_subscription_price_due($row, array('amount' => '20048', 'detail' => 'x'), mktime(10, 0, 0, 4, 1, 2027)));
}

// The renewal on the date charges the new amount, writes it to the row and
// the order's line moves with it.
function test_subscription_renewal_charges_the_noticed_amount()
{
	foreach (array(20048 => array(16990, 3058), 15328 => array(12990, 2338)) as $amount => $line) {
		$store = subscriptions_renewal_test_row();
		$calls = array();
		$io = subscriptions_renewal_test_io($store, $calls, array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_1'));
		$io['price_notice'] = function ($id) use ($amount) {
			return array('amount' => (string) $amount, 'detail' => '2027-03-31');
		};

		pg_assert_same('paid', pg_subscription_renewal_run_row(7, mktime(10, 0, 0, 4, 1, 2027), $io));
		pg_assert_same($amount, (int) $calls[2][2]['amount'], $amount . ': charged');
		pg_assert_same($amount, (int) $store['amount'], $amount . ': the row holds it');
		pg_assert_same(array('event', 'renewed', 880, $amount, '', ''), $calls[5]);

		$figures = pg_subscription_renewal_figures(array('amount' => $amount), array('price' => '14990', 'quantity' => '1', 'tax_total' => '2698'));
		pg_assert_same(array($line[0], $line[1]), array($figures['price'], $figures['tax']), $amount . ': the line at the new price');
	}

	$store = subscriptions_renewal_test_row();
	$calls = array();
	$io = subscriptions_renewal_test_io($store, $calls, array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_1'));
	$io['price_notice'] = function ($id) {
		return array('amount' => '20048', 'detail' => '2027-04-30');
	};

	pg_subscription_renewal_run_row(7, mktime(10, 0, 0, 4, 1, 2027), $io);
	pg_assert_same(17688, (int) $calls[2][2]['amount'], 'before the date: the old amount');
	pg_assert_same('17688', $store['amount']);
}

function test_subscription_price_mail()
{
	pg_assert_same('subscription_price_changed', pg_subscription_mail_action('price_notice', 'active', 'active'));

	$fields = pg_subscription_price_mail_fields(array('currency' => 'TRY'), array('amount' => '20048', 'detail' => '2027-03-31'));
	pg_assert_same(array(
		array('name' => 'subscription_new_amount', 'data' => pg_format_number(200.48, 2) . ' TRY', 'type' => ''),
		array('name' => 'subscription_new_date', 'data' => '2027-03-31', 'type' => 'date'),
		array('name' => 'subscription_change_reason', 'data' => '', 'type' => ''),
	), $fields);
	pg_assert_same(3, count(pg_subscription_price_mail_fields(array(), null)), 'passed empty');
}

// The renewal io for a line sold for $payments payments whose row has
// $renewed paid renewals; $start is the line's recurring_start_date.
function subscriptions_renewal_test_payments_io(array &$store, array &$calls, $answer, $payments, $renewed, $start = '')
{
	$io = subscriptions_renewal_test_io($store, $calls, $answer);
	$io['first_order'] = function ($row) use (&$calls, $payments, $start) {
		$calls[] = 'first_order';
		return array(
			'order' => array('id' => '501', 'billing_email_address' => 'a@example.com'),
			'item'  => array('id' => '9001', 'ship_to_id' => '0', 'product_id' => '44', 'product_name' => 'Box', 'quantity' => '1', 'price' => '14990',
				'recurring_start_date' => $start, 'recurring_number_of_payments' => (string) $payments),
		);
	};
	$io['paid_count'] = function ($id) use (&$renewed) {
		return $renewed;
	};

	return $io;
}

function test_subscription_renewal_payments_left()
{
	$row = subscriptions_renewal_test_row();

	pg_assert_same(-1, pg_subscription_renewal_payments_left($row, array('recurring_number_of_payments' => '0'), 5), '0: until cancelled');
	pg_assert_same(-1, pg_subscription_renewal_payments_left($row, array(), 5), 'no column: until cancelled');
	pg_assert_same(0, pg_subscription_renewal_payments_left($row, array('recurring_number_of_payments' => '1'), 0), 'the order was the only payment');
	pg_assert_same(1, pg_subscription_renewal_payments_left($row, array('recurring_number_of_payments' => '2'), 0));
	pg_assert_same(0, pg_subscription_renewal_payments_left($row, array('recurring_number_of_payments' => '2'), 1));
	pg_assert_same(0, pg_subscription_renewal_payments_left($row, array('recurring_number_of_payments' => '2'), 4), 'a row already past N');

	// A later-start line was not charged in the order.
	$later = array('recurring_number_of_payments' => '2', 'recurring_start_date' => '2027-03-01');
	pg_assert_same(2, pg_subscription_renewal_payments_left($row, $later, 0));
	pg_assert_same(1, pg_subscription_renewal_payments_left($row, $later, 1));
	pg_assert_same(0, pg_subscription_renewal_payments_left($row, $later, 2));
}

function test_subscription_renewal_stops_at_the_number_of_payments()
{
	$now = mktime(10, 0, 0, 3, 31, 2027);
	$paid = array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_9');
	$GLOBALS['subscriptions_renewal_test_mails'] = array();

	// N = 1, started today, no renewal yet: the order was the only payment.
	$store = subscriptions_renewal_test_row();
	$calls = array();
	pg_assert_same('ended', pg_subscription_renewal_run_row(7, $now, subscriptions_renewal_test_payments_io($store, $calls, $paid, 1, 0)));
	pg_assert_same(0, subscriptions_renewal_test_charges($calls), 'N = 1: not charged');
	pg_assert_same('ended', $store['status']);
	pg_assert_same(0, (int) $store['next_charge_at']);
	pg_assert_same($now, (int) $store['ended_at']);
	pg_assert_false(in_array('write_order', $calls, true));
	pg_assert_same(array(), $GLOBALS['subscriptions_renewal_test_mails'], 'a contract run out is no cancellation mail');
	pg_assert_same('unlock', $calls[count($calls) - 1]);

	// N = 2, started today, one renewal paid: done.
	$store = subscriptions_renewal_test_row();
	$calls = array();
	pg_assert_same('ended', pg_subscription_renewal_run_row(7, $now, subscriptions_renewal_test_payments_io($store, $calls, $paid, 2, 1)));
	pg_assert_same(0, subscriptions_renewal_test_charges($calls), 'N = 2 after one renewal: not charged');
	pg_assert_same('ended', $store['status']);

	// N = 2, started later, one renewal paid: charged once more, then ended.
	$store = subscriptions_renewal_test_row();
	$calls = array();
	pg_assert_same('paid', pg_subscription_renewal_run_row(7, $now, subscriptions_renewal_test_payments_io($store, $calls, $paid, 2, 1, '2027-03-01')));
	pg_assert_same(1, subscriptions_renewal_test_charges($calls), 'the second payment of a later-start line');
	pg_assert_true(in_array('write_order', $calls, true), 'the last renewal order is written');
	pg_assert_same('ended', $store['status'], 'and the row closes in the same run');
	pg_assert_same(0, (int) $store['next_charge_at']);
	pg_assert_same('renewed', $GLOBALS['subscriptions_renewal_test_mails'][0]['event']);

	// N = 3, started today, one renewal paid: charged and still active.
	$store = subscriptions_renewal_test_row();
	$calls = array();
	pg_assert_same('paid', pg_subscription_renewal_run_row(7, $now, subscriptions_renewal_test_payments_io($store, $calls, $paid, 3, 0)));
	pg_assert_same('active', $store['status']);
	pg_assert_same('2027-04-30', date('Y-m-d', (int) $store['next_charge_at']));

	// N = 0: until cancelled, whatever was paid.
	$store = subscriptions_renewal_test_row();
	$calls = array();
	pg_assert_same('paid', pg_subscription_renewal_run_row(7, $now, subscriptions_renewal_test_payments_io($store, $calls, $paid, 0, 40)));
	pg_assert_same('active', $store['status']);
	pg_assert_same('2027-04-30', date('Y-m-d', (int) $store['next_charge_at']));
}

function test_subscription_renewal_confirmed_last_payment_ends_the_row()
{
	$now = mktime(12, 0, 0, 4, 2, 2027);
	$paid = array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_4', 'amount' => 17688);

	$store = subscriptions_renewal_test_row(array('status' => 'past_due', 'next_charge_at' => '0'));
	$calls = array();
	pg_assert_same('paid', pg_subscription_renewal_confirmed('stripe', 7, $paid, $now, subscriptions_renewal_test_payments_io($store, $calls, $paid, 2, 0)));
	pg_assert_same('ended', $store['status'], 'the confirmed charge was the last one');
	pg_assert_same(0, (int) $store['next_charge_at']);
	pg_assert_true(in_array('write_order', $calls, true));
}

function test_subscription_renewal_held_failure_goes_on_the_ladder()
{
	$now = mktime(12, 0, 0, 4, 2, 2027);
	$failed = array('success' => false, 'error' => 'Your card was declined.', 'transaction_id' => 'pi_9');

	// Held by a confirmation link the customer failed: the first ladder step.
	$store = subscriptions_renewal_test_row(array('status' => 'past_due', 'next_charge_at' => '0', 'retry_count' => '0'));
	$calls = array();
	$GLOBALS['subscriptions_renewal_test_mails'] = array();
	$io = subscriptions_renewal_test_io($store, $calls, $failed);

	pg_assert_same('failed', pg_subscription_renewal_held_failed('stripe', 7, $failed, $now, $io));
	pg_assert_same('past_due', $store['status']);
	pg_assert_same(1, (int) $store['retry_count']);
	pg_assert_same('2027-04-03', date('Y-m-d', (int) $store['next_charge_at']), 'retried a day later');
	pg_assert_same(array('event', 'renewal_failed', 0, 0, 'Your card was declined.', ''), $calls[count($calls) - 2]);
	pg_assert_same(0, subscriptions_renewal_test_charges($calls), 'nothing is charged');
	pg_assert_same('subscription_failed', $GLOBALS['subscriptions_renewal_test_mails'][0]['action']);

	// The second delivery finds the row on the ladder, no longer held.
	pg_assert_same('nothing', pg_subscription_renewal_held_failed('stripe', 7, $failed, $now, $io));

	// A pending charge that fails: active moves to past_due.
	$pending = subscriptions_renewal_test_row(array('next_charge_at' => '0'));
	$calls = array();
	pg_assert_same('failed', pg_subscription_renewal_held_failed('stripe', 7, $failed, $now, subscriptions_renewal_test_io($pending, $calls, $failed)));
	pg_assert_same('past_due', $pending['status']);

	// Held after the ladder's last retry: the failure ends it.
	$last = subscriptions_renewal_test_row(array('status' => 'past_due', 'next_charge_at' => '0', 'retry_count' => '3'));
	$calls = array();
	$GLOBALS['subscriptions_renewal_test_mails'] = array();
	pg_assert_same('failed', pg_subscription_renewal_held_failed('stripe', 7, $failed, $now, subscriptions_renewal_test_io($last, $calls, $failed)));
	pg_assert_same('ended', $last['status']);
	pg_assert_same('subscription_cancelled', $GLOBALS['subscriptions_renewal_test_mails'][0]['action']);

	// Only a held row of that driver, and a busy row is tried again.
	$active = subscriptions_renewal_test_row();
	$calls = array();
	pg_assert_same('nothing', pg_subscription_renewal_held_failed('stripe', 7, $failed, $now, subscriptions_renewal_test_io($active, $calls, $failed)), 'the cron\'s own failure');
	$held = subscriptions_renewal_test_row(array('next_charge_at' => '0'));
	pg_assert_same('nothing', pg_subscription_renewal_held_failed('iyzico', 7, $failed, $now, subscriptions_renewal_test_io($held, $calls, $failed)), 'another driver');
	pg_assert_same('busy', pg_subscription_renewal_held_failed('stripe', 7, $failed, $now, subscriptions_renewal_test_io($held, $calls, $failed, false)));
	pg_assert_same('0', $held['next_charge_at']);
}

function test_subscription_renewal_held_rows_end_after_seven_days()
{
	pg_assert_same(7, pg_subscription_renewal_hold_days());

	$sql = pg_subscription_renewal_held_sql();
	pg_assert_contains('next_charge_at = 0', $sql);
	foreach (array('confirm_needed', 'renewal_pending', 'renewal_unclear') as $kind) {
		pg_assert_contains("'" . $kind . "'", $sql, 'measured from the hold\'s event');
	}

	$now = mktime(12, 0, 0, 4, 9, 2027);
	$plan = pg_subscription_renewal_hold_end_plan(subscriptions_renewal_test_row(array('status' => 'past_due', 'next_charge_at' => '0')), $now);
	pg_assert_same('ended', $plan['status']);
	pg_assert_same(0, $plan['fields']['next_charge_at']);
	pg_assert_same($now, $plan['fields']['ended_at']);
	pg_assert_same('renewal_failed', $plan['event'], 'as the ladder\'s last step');
	pg_assert_same('subscription_cancelled', pg_subscription_mail_action($plan['event'], 'past_due', 'ended'));
	pg_assert_same('subscription.failed', pg_subscription_webhook_event($plan['event'], 'past_due', 'ended'));

	// A held row ends under the lock, with the cancelled mail.
	$store = subscriptions_renewal_test_row(array('next_charge_at' => '0'));
	$calls = array();
	$GLOBALS['subscriptions_renewal_test_mails'] = array();
	pg_assert_same('ended', pg_subscription_renewal_hold_end_row(7, $now, subscriptions_renewal_test_io($store, $calls, array())));
	pg_assert_same('ended', $store['status']);
	pg_assert_same(array('lock', 'save'), array_slice($calls, 0, 2));
	pg_assert_same(0, subscriptions_renewal_test_charges($calls));
	pg_assert_same('subscription_cancelled', $GLOBALS['subscriptions_renewal_test_mails'][0]['action']);

	// Settled meanwhile (no longer held), or held by another run: left alone.
	$moved = subscriptions_renewal_test_row();
	$calls = array();
	pg_assert_same('skipped', pg_subscription_renewal_hold_end_row(7, $now, subscriptions_renewal_test_io($moved, $calls, array())));
	pg_assert_same('active', $moved['status']);
	$held = subscriptions_renewal_test_row(array('next_charge_at' => '0'));
	pg_assert_same('skipped', pg_subscription_renewal_hold_end_row(7, $now, subscriptions_renewal_test_io($held, $calls, array(), false)));
	pg_assert_same('active', $held['status']);
}

function test_subscription_renewal_confirmed_flags_a_payment_no_order_holds()
{
	$now = mktime(12, 0, 0, 4, 2, 2027);
	$paid = array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_9', 'amount' => 17688);

	// Held by a confirmation link, then cancelled (and ended by the job);
	// the customer confirms the payment on Stripe's page afterwards. The
	// money is taken and no order holds it: staff must be told.
	$cancelled = subscriptions_renewal_test_row(array('status' => 'ended', 'next_charge_at' => '0', 'cancelled_at' => '1', 'ended_at' => '2'));
	$calls = array();
	$io = subscriptions_renewal_test_io($cancelled, $calls, $paid);
	$io['recorded'] = function ($id, $transaction_id) use (&$calls) {
		$calls[] = array('recorded', $id, $transaction_id);
		return false;
	};

	pg_assert_same('unrecorded', pg_subscription_renewal_confirmed('stripe', 7, $paid, $now, $io));
	pg_assert_same(array('recorded', 7, 'pi_9'), $calls[1], 'looked up under the lock');
	pg_assert_same('unlock', end($calls));
	pg_assert_false(in_array('write_order', $calls, true), 'nothing is written for a row that no longer runs');

	// The cron's own off-session renewal reports back: its order holds it.
	$active = subscriptions_renewal_test_row();
	$calls = array();
	$io = subscriptions_renewal_test_io($active, $calls, $paid);
	$io['recorded'] = function ($id, $transaction_id) {
		return true;
	};
	pg_assert_same('nothing', pg_subscription_renewal_confirmed('stripe', 7, $paid, $now, $io));

	// Another driver's row is not this payment's.
	$calls = array();
	$io = subscriptions_renewal_test_io($cancelled, $calls, $paid);
	$io['recorded'] = function ($id, $transaction_id) {
		return false;
	};
	pg_assert_same('nothing', pg_subscription_renewal_confirmed('iyzico', 7, $paid, $now, $io));

	// The callback alerts staff about it.
	$callback = file_get_contents(PG_FUNCTIONS_DIR . '/includes/payments/callback.php');
	$unrecorded = substr($callback, strpos($callback, "} elseif (\$result === 'unrecorded') {"), 600);
	pg_assert_contains("pg_ops_alert('payment_notice', \$line, \$subject);", $unrecorded);

	$io = pg_subscription_renewal_io();
	pg_assert_true(is_callable($io['recorded']), 'the real io looks the payment up');
}

function test_subscription_renewal_commission_values()
{
	$profile = array('id' => '31', 'affiliate_code' => 'AFF1', 'amount' => '1499', 'enabled' => '1');

	pg_assert_same(array('affiliate_code' => 'AFF1', 'order_id' => 880, 'amount' => 1499, 'recurring_commission_profile_id' => 31),
		pg_subscription_renewal_commission_values($profile, 880, 0));
	pg_assert_same(null, pg_subscription_renewal_commission_values(null, 880, 0), 'no profile');
	pg_assert_same(null, pg_subscription_renewal_commission_values(array('enabled' => '0') + $profile, 880, 0), 'switched off');
	pg_assert_same(null, pg_subscription_renewal_commission_values($profile, 0, 0), 'no order');
	pg_assert_same(null, pg_subscription_renewal_commission_values($profile, 880, 1), 'never twice for the same order');
	pg_assert_same(null, pg_subscription_renewal_commission_values(array('amount' => '0') + $profile, 880, 0), 'nothing to pay');
	pg_assert_same(1500, pg_subscription_renewal_commission_values(array('amount' => '1499.5') + $profile, 880, 0)['amount'], 'rounded, never cut');
}

// Runs the renewal job on one row until it stops being due, the row's paid
// renewals counted as the job's paid_count reads them; the commission writes
// of the renewal orders are returned.
function subscriptions_renewal_test_commission_series($payments, $start, $answer, array $over = array())
{
	$store = subscriptions_renewal_test_row($over);
	$calls = array();
	$renewed = 0;
	$commissions = array();
	$now = (int) $store['next_charge_at'];
	$io = subscriptions_renewal_test_payments_io($store, $calls, $answer, $payments, $renewed, $start);
	$io['paid_count'] = function ($id) use (&$renewed) {
		return $renewed;
	};
	$order_id = 880;
	$io['write_order'] = function () use (&$order_id) {
		return ++$order_id;
	};
	$io['commission'] = function ($row, $order) use (&$commissions) {
		$commissions[] = $order;
	};

	for ($run = 0; $run < 12; $run++) {
		$outcome = pg_subscription_renewal_run_row(7, $now, $io);

		if ($outcome === 'paid') {
			$renewed++;
		}

		if ((int) $store['next_charge_at'] <= 0) {
			break;
		}

		$now = max($now, (int) $store['next_charge_at']);
	}

	return array('commissions' => $commissions, 'store' => $store);
}

function test_subscription_renewal_commission_per_paid_renewal()
{
	$paid = array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_9');
	$GLOBALS['subscriptions_renewal_test_mails'] = array();

	// Today-start line, N = 3: the order's own commission covers payment 1,
	// the two renewal orders write one each: 3 in all.
	$series = subscriptions_renewal_test_commission_series(3, '', $paid);
	pg_assert_same(array(881, 882), $series['commissions'], 'one commission per renewal order, on that order');
	pg_assert_same('ended', $series['store']['status']);

	// N = 1: nothing renews, so no commission beyond the order's.
	pg_assert_same(array(), subscriptions_renewal_test_commission_series(1, '', $paid)['commissions']);

	// Later-start line, N = 2: the order charged nothing for the line and its
	// commission leaves the line out; both charges write their own.
	$charged = pg_order_lines_charged(array(array('recurring' => '1', 'recurring_start_date' => '2099-01-01', 'price' => '14990', 'quantity' => '1')), '2027-01-31', false);
	pg_assert_same(array(), $charged['nonrecurring'], 'a later-start line earns nothing in the order');
	pg_assert_same(array(881, 882), subscriptions_renewal_test_commission_series(2, '2027-03-01', $paid)['commissions']);
}

function test_subscription_renewal_commission_stops_with_the_subscription()
{
	$paid = array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_9');
	$failed = array('success' => false, 'charge' => 'refused', 'error' => 'Your card was declined.');
	$GLOBALS['subscriptions_renewal_test_mails'] = array();

	foreach (array('cancelled', 'ended') as $status) {
		pg_assert_same(array(), subscriptions_renewal_test_commission_series(0, '', $paid, array('status' => $status))['commissions'], $status);
	}

	// Refused every time: the ladder ends the row and no commission is written.
	$series = subscriptions_renewal_test_commission_series(0, '', $failed);
	pg_assert_same(array(), $series['commissions'], 'a refused card earns nothing');
	pg_assert_same('ended', $series['store']['status']);

	// A held row the customer confirms later: the paid report writes it.
	$store = subscriptions_renewal_test_row(array('status' => 'past_due', 'next_charge_at' => '0'));
	$calls = array();
	$commissions = array();
	$io = subscriptions_renewal_test_payments_io($store, $calls, $paid, 0, 0);
	$io['commission'] = function ($row, $order) use (&$commissions) {
		$commissions[] = $order;
	};
	pg_assert_same('paid', pg_subscription_renewal_confirmed('stripe', 7, $paid + array('amount' => 17688), mktime(12, 0, 0, 4, 2, 2027), $io));
	pg_assert_same(array(880), $commissions);
}

function test_subscription_renewal_commission_calendar_skips_store_run_lines()
{
	$sql = pg_recurring_commission_store_run_sql(true);
	pg_assert_contains('(recurring_commission_profiles.order_item_id > 0) AND EXISTS (SELECT 1 FROM subscriptions', $sql);
	pg_assert_contains('subscriptions.order_id = recurring_commission_profiles.order_id', $sql);
	pg_assert_contains('subscriptions.order_item_id = recurring_commission_profiles.order_item_id', $sql);
	pg_assert_false(strpos($sql, 'status') !== false, 'any status: a cancelled subscription keeps its line off the calendar');
	pg_assert_same(0, substr_count($sql, '?'));

	// Without the table every profile is a legacy one and keeps the calendar.
	pg_assert_same('(1 = 0)', pg_recurring_commission_store_run_sql(false));

	// The calendar job excludes the store-run lines with it.
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	pg_assert_contains("AND NOT \" . pg_recurring_commission_store_run_sql(pg_schema_has('subscriptions'));", $source);
}

function test_subscription_renewal_order_keeps_the_first_order_currency()
{
	// The renewal charges the subscription's amount, which is in the first
	// order's currency: its order is kept in that currency and market, at
	// the rate of the renewal's own day (pg_order_charged_for()), not the
	// rate sealed at the first checkout.
	$first = array('id' => '501', 'currency_code' => 'TRY', 'market_id' => '3', 'charged_currency' => 'EUR', 'charged_rate' => '36.50000000');
	pg_assert_same(
		array('market_id' => 3, 'charged_currency' => 'EUR', 'charged_rate' => '38.00000000'),
		pg_subscription_renewal_currency_columns($first, array('currency' => 'EUR', 'rate' => '38.00000000')),
		'a market order in euros renewed on a day of another rate'
	);
	// No rate known on the renewal's day: 0 is written, never the first
	// order's rate.
	pg_assert_same(
		array('market_id' => 3, 'charged_currency' => 'EUR', 'charged_rate' => '0.00000000'),
		pg_subscription_renewal_currency_columns($first, array('currency' => 'EUR', 'rate' => '0.00000000')),
		'no rate on the renewal day'
	);
	pg_assert_same(
		array('charged_currency' => '', 'charged_rate' => '0.00000000'),
		pg_subscription_renewal_currency_columns(array('id' => '501', 'charged_currency' => '', 'charged_rate' => '0.00000000'), array('currency' => '', 'rate' => '0.00000000')),
		'a base order without markets'
	);
	pg_assert_same(array(), pg_subscription_renewal_currency_columns(array('id' => '501', 'currency_code' => 'TRY'), null), 'a site without the columns');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/subscription_renewal.php');
	$first_read = substr($source, strpos($source, 'function pg_subscription_renewal_first_order('), 1200);
	pg_assert_contains("pg_order_charged_ready() ? ', charged_currency, charged_rate' : ''", $first_read);
	pg_assert_contains("pg_schema_has('orders', 'market_id') ? ', market_id' : ''", $first_read);
	$write = substr($source, strpos($source, 'function pg_subscription_renewal_order_write('), 1200);
	pg_assert_contains("+ pg_subscription_renewal_currency_columns(\$order, pg_order_charged_for(pg_subscription_renewal_charged_code(\$row, \$order), \$now));", $write);
}

// A shop that sold in lira makes the euro its base currency. The first order
// carries no currency of its own (it was in the base of its day), the
// subscription still charges its card 1.000,00 TRY: the renewal order is
// kept in TRY, not read as 1.000,00 EUR.
function test_subscription_renewal_order_after_the_base_currency_moved()
{
	$first = array('id' => '501', 'currency_code' => 'TRY', 'market_id' => '0', 'charged_currency' => '', 'charged_rate' => '0.00000000');

	pg_assert_same('TRY', pg_subscription_renewal_charged_code(array('currency' => 'TRY'), $first), 'the currency the card is charged in');
	pg_assert_same('', pg_subscription_renewal_charged_code(array(), $first), 'a row without a currency stays in base');
	pg_assert_same('EUR', pg_subscription_renewal_charged_code(array('currency' => 'TRY'), array('charged_currency' => 'EUR') + $first), 'a market order keeps its own');

	// The move of the base (base_move_orders.php) writes the old code and its
	// own rate on the first order: the renewal is in that currency, at the
	// rate of its day, not a copy of the first order's columns.
	$moved = array('charged_currency' => 'TRY', 'charged_rate' => '0.02500000') + $first;
	pg_assert_same('TRY', pg_subscription_renewal_charged_code(array('currency' => 'TRY'), $moved));
	pg_assert_same(
		array('market_id' => 0, 'charged_currency' => 'TRY', 'charged_rate' => '0.02300000'),
		pg_subscription_renewal_currency_columns($moved, pg_order_charged_pair('TRY', 'EUR', 0.023, 0)),
		'the renewal\'s day, not the move\'s rate'
	);

	pg_assert_same(
		array('market_id' => 0, 'charged_currency' => 'TRY', 'charged_rate' => '0.02000000'),
		pg_subscription_renewal_currency_columns($first, array('currency' => 'TRY', 'rate' => '0.02000000')),
		'written in the currency charged, at the rate of the day'
	);
}

// Bought at 15:00 on 10 January; the daily job runs at 03:00. The charge is
// made on the day the customer was told, not on the day after, and once.
function test_subscription_renewal_is_charged_on_the_day_it_names()
{
	$store = subscriptions_renewal_test_row(array('created_at' => (string) mktime(15, 0, 0, 1, 10, 2027), 'next_charge_at' => (string) mktime(15, 0, 0, 2, 10, 2027)));
	$calls = array();
	$io = subscriptions_renewal_test_io($store, $calls, array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_1'));

	pg_assert_same('skipped', pg_subscription_renewal_run_row(7, mktime(3, 0, 0, 2, 9, 2027), $io), 'the day before');
	pg_assert_same('paid', pg_subscription_renewal_run_row(7, mktime(3, 0, 0, 2, 10, 2027), $io), 'on the day');
	pg_assert_same('2027-03-10 15:00', date('Y-m-d H:i', (int) $store['next_charge_at']), 'the next month, not later the same day');
	pg_assert_same('skipped', pg_subscription_renewal_run_row(7, mktime(20, 0, 0, 2, 10, 2027), $io), 'a second run that day');
	pg_assert_same('skipped', pg_subscription_renewal_run_row(7, mktime(3, 0, 0, 2, 11, 2027), $io), 'the day after');
	pg_assert_same(1, subscriptions_renewal_test_charges($calls), 'one charge');

	// A retry is due on its day too when the job starts a second earlier than
	// on the day of the failure.
	$retry = pg_subscription_renewal_plan(subscriptions_renewal_test_row(), 'failed', array('error' => 'Expired card'), mktime(3, 0, 2, 3, 31, 2027));
	pg_assert_true(pg_subscription_renewal_is_due(subscriptions_renewal_test_row(array('status' => 'past_due', 'next_charge_at' => (string) $retry['fields']['next_charge_at'])), mktime(3, 0, 1, 4, 1, 2027)), 'the first retry a day later');

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/subscription_renewal.php');
	pg_assert_contains('pg_subscription_renewal_due_sql(), array(pg_subscription_renewal_day_end($now), ', $source, 'the query asks for the whole day');
}

// The renewal order's line carries the schedule of the first order's line:
// its receipt named no period for a recurring product.
function test_subscription_renewal_line_keeps_the_payment_schedule()
{
	$now = mktime(3, 0, 0, 2, 10, 2027);

	pg_assert_same(
		array('recurring_payment_period' => 'Monthly', 'recurring_number_of_payments' => 12, 'recurring_start_date' => '2027-01-10'),
		pg_subscription_renewal_schedule_columns(array('recurring_payment_period' => 'Monthly', 'recurring_number_of_payments' => '12', 'recurring_start_date' => '2027-01-10'), $now));

	foreach (array('0000-00-00', '', '2027-05-01') as $start_date) {
		$columns = pg_subscription_renewal_schedule_columns(array('recurring_payment_period' => 'Yearly', 'recurring_start_date' => $start_date), $now);
		pg_assert_same('2027-02-10', $columns['recurring_start_date'], 'a real date, no later than the renewal: "' . $start_date . '"');
		pg_assert_true(pg_order_line_charged_today(true, $columns['recurring_start_date'], 30, '2027-02-10', false), 'a line of its order that was charged');
	}

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/subscription_renewal.php');
	pg_assert_contains('+ pg_subscription_renewal_schedule_columns($item, $now)', $source);
	pg_assert_contains('recurring_payment_period, recurring_start_date, recurring_number_of_payments"', $source, 'read with the first line');
}

// The driver is told when the customer opened the service's card page since
// the last renewal, and on every renewal the cards of their other running
// subscriptions.
function test_subscription_renewal_tells_the_driver_of_a_changed_card()
{
	foreach (array(true, false) as $opened) {
		$store = subscriptions_renewal_test_row(array('status' => 'past_due', 'retry_count' => '1'));
		$calls = array();
		$io = subscriptions_renewal_test_io($store, $calls, array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_1'));
		$io['card_page_opened'] = function ($id) use ($opened) {
			return $opened;
		};
		$io['cards_elsewhere'] = function ($row) {
			return array(array('id' => 8, 'order_id' => 502, 'card_ref' => 'u|other'), array('id' => 9, 'order_id' => 503, 'card_ref' => ''));
		};
		pg_subscription_renewal_run_row(7, mktime(10, 0, 0, 4, 1, 2027), $io);
		$charge = array_values(array_filter($calls, function ($call) {
			return is_array($call) && ($call[0] === 'charge');
		}))[0][2];

		pg_assert_same($opened, !empty($charge['card_page_opened']));
		pg_assert_same(array('u|other', ''), $charge['cards_elsewhere'], 'an unreadable card is handed in too');
	}

	pg_assert_contains('pg_subscription_card_open(', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/subscription_card.php'), 'the page of the mail link opens the card page as My Account does, its event with it');
}

// Which of the others go to the new card with this one.
function test_subscription_renewal_card_followers()
{
	$others = array(
		array('id' => 8, 'order_id' => 501, 'card_ref' => 'u|old'),
		array('id' => 9, 'order_id' => 502, 'card_ref' => 'u|old'),
		array('id' => 10, 'order_id' => 503, 'card_ref' => 'u|else'),
		array('id' => 11, 'order_id' => 504, 'card_ref' => ''),
	);
	$opened = function ($id) {
		return in_array($id, array(9, 10, 11), true);
	};

	pg_assert_same(array(9), pg_subscription_renewal_card_followers($others, 'u|old', false, $opened), 'the old card is still there: only the one whose card page was opened');
	pg_assert_same(array(8, 9), pg_subscription_renewal_card_followers($others, 'u|old', true, $opened), 'the old card is gone: every one charged to it');
	pg_assert_same(array(), pg_subscription_renewal_card_followers($others, '', true, $opened), 'no card, no follower: an unreadable one is not the same card');
}

// Two subscriptions on one card: the first renewal paid with the new card
// takes the other one with it, and only a paid one does.
function test_subscription_renewal_moves_the_other_subscription_of_a_replaced_card()
{
	$run = function ($answer, $opened) {
		$store = subscriptions_renewal_test_row(array('driver' => 'iyzico', 'card_ref' => 'u|old'));
		$calls = array();
		$io = subscriptions_renewal_test_io($store, $calls, $answer);
		$io['open'] = function ($stored) {
			return $stored;
		};
		$io['card_page_opened'] = function ($id) use ($opened) {
			return in_array($id, $opened, true);
		};
		$io['cards_elsewhere'] = function ($row) {
			return array(array('id' => 8, 'order_id' => 501, 'card_ref' => 'u|old'), array('id' => 9, 'order_id' => 502, 'card_ref' => 'u|else'));
		};
		$io['card_follow'] = function ($id, $from, $fields) use (&$calls) {
			$calls[] = array('follow', $id, $from, $fields);
		};
		pg_subscription_renewal_run_row(7, mktime(10, 0, 0, 4, 1, 2027), $io);
		$pick = function ($name) use ($calls) {
			return array_values(array_filter($calls, function ($call) use ($name) {
				return is_array($call) && ($call[0] === $name);
			}));
		};

		return array($pick('follow'), $pick('charge')[0][2]['cards_elsewhere']);
	};
	$paid = array('success' => true, 'status' => 'paid', 'transaction_id' => '1', 'card_ref' => 'u|new', 'card_last4' => '4242');
	$moved = array(array('follow', 8, 'u|old', array('card_ref' => 'sealed:u|new', 'card_last4' => '4242')));

	pg_assert_same(array($moved, array('u|old', 'u|else')), $run($paid + array('raw' => array('stored_card' => 'gone')), array()), 'the old card is gone');
	pg_assert_same(array($moved, array('u|else')), $run($paid, array(7, 8)), 'both card pages were opened: the old card is held back by nobody');
	pg_assert_same(array(array(), array('u|old', 'u|else')), $run($paid, array(7)), 'the old card is there and only this one was changed');
	pg_assert_same(array(), $run(array('success' => false, 'charge' => 'refused', 'error' => 'Declined', 'raw' => array('stored_card' => 'gone')), array(7, 8))[0], 'not paid: nothing moves');
	pg_assert_same(array(), $run(array('success' => true, 'status' => 'paid', 'transaction_id' => '1'), array(8))[0], 'the same card was charged');
}
