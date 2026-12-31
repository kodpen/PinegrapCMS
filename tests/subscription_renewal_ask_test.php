<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what became of a renewal's charge: one that was never sent waits
 * and is not the customer's failure, one sent without an answer is asked about
 * before anything else is charged, only the service's refusal of the card goes
 * on the retry ladder, and a renewal message is taken only for the
 * subscription it belongs to.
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

function renewal_ask_test_row(array $over = array())
{
	return array_merge(array(
		'id' => '7', 'user_id' => '17', 'product_id' => '44', 'order_id' => '501', 'order_item_id' => '9001',
		'driver' => 'stripe', 'status' => 'active', 'period' => 'monthly', 'amount' => '17688', 'currency' => 'TRY',
		'next_charge_at' => (string) mktime(10, 0, 0, 3, 31, 2027), 'retry_count' => '0', 'card_last4' => '4242',
		'card_ref' => 'cus_Q1a|pm_1Old', 'created_at' => (string) mktime(10, 0, 0, 1, 31, 2027), 'cancelled_at' => '0', 'ended_at' => '0',
	), $over);
}

// A store of one or more rows with its events, and a service that answers
// $service['charge'] and $service['ask'] (an answer, or a function).
function renewal_ask_test_io(array &$rows, array &$events, array &$service)
{
	$service += array('charges' => array(), 'asks' => array(), 'mails' => array());
	$add = function ($id, $kind, $amount, $detail) use (&$events, &$service) {
		$events[] = array('id' => count($events) + 1, 'subscription_id' => (int) $id, 'kind' => $kind, 'amount' => (int) $amount, 'detail' => $detail, 'created_at' => $service['now']);

		return count($events);
	};
	$of = function ($id, $kinds) use (&$events) {
		return array_values(array_filter($events, function ($event) use ($id, $kinds) {
			return $event && ($event['subscription_id'] === (int) $id) && in_array($event['kind'], $kinds, true);
		}));
	};
	$answer = function ($name, $operation, $driver_row) use (&$service) {
		$answer = $service[$name];

		return pg_payment_answer($operation, is_callable($answer) ? $answer($driver_row) : $answer);
	};

	return array(
		'lock' => function ($id, $wait = 0) {
			return true;
		},
		'unlock' => function ($id) {
		},
		'read' => function ($id) use (&$rows) {
			return $rows[$id] ?? null;
		},
		'due' => function ($now, $after_at, $after_id, $count) use (&$rows) {
			$due = array_filter($rows, function ($row) use ($now, $after_at, $after_id) {
				$at = (int) $row['next_charge_at'];

				return pg_subscription_renewal_is_due($row, $now) && (($at > $after_at) || (($at === $after_at) && ((int) $row['id'] > $after_id)));
			});
			usort($due, function ($a, $b) {
				return array((int) $a['next_charge_at'], (int) $a['id']) <=> array((int) $b['next_charge_at'], (int) $b['id']);
			});

			return array_slice($due, 0, $count);
		},
		'held' => function ($after_id, $count) use (&$rows, $of) {
			$found = array();

			foreach ($rows as $id => $row) {
				$holds = $of($id, array('confirm_needed', 'renewal_pending', 'renewal_unclear'));
				$hold = $holds ? end($holds) : null;

				if (($id > $after_id) && $hold && ((int) $row['next_charge_at'] === 0) && in_array($row['status'], array('active', 'past_due'), true)) {
					$found[] = array('id' => $id, 'driver' => $row['driver'], 'card_ref' => $row['card_ref'], 'kind' => $hold['kind'], 'held_at' => $hold['created_at']);
				}
			}

			return array_slice($found, 0, $count);
		},
		'first_order' => function ($row) {
			return array(
				'order' => array('id' => '501', 'reference_code' => 'REF501', 'billing_email_address' => 'a@example.com'),
				'item'  => array('id' => '9001', 'ship_to_id' => '0', 'product_id' => '44', 'product_name' => 'Box', 'quantity' => '1', 'price' => '14990'),
			);
		},
		'charge' => function ($driver, $driver_row) use (&$service, $answer) {
			$service['charges'][] = $driver_row['renewal_reference'];

			return $answer('charge', 'charge_renewal', $driver_row);
		},
		'ask' => function ($driver, $driver_row, $sent) use (&$service, $answer) {
			$service['asks'][] = $sent;

			return $answer('ask', 'renewal_result', $driver_row);
		},
		'sent_open' => function ($id) use ($of) {
			$open = $of($id, array('renewal_sent'));

			return $open ? end($open) : null;
		},
		'sent_write' => function ($id, $reference, $amount) use ($add) {
			return $add($id, 'renewal_sent', $amount, $reference) > 0;
		},
		'sent_close' => function ($id) use (&$events) {
			foreach ($events as $index => $event) {
				if ($event && ($event['subscription_id'] === (int) $id) && ($event['kind'] === 'renewal_sent')) {
					$events[$index] = null;
				}
			}
		},
		'unsent_since' => function ($id, $since) use ($of) {
			$at = array_filter(array_column($of($id, array('renewal_unsent')), 'created_at'), function ($at) use ($since) {
				return $at >= $since;
			});

			return $at ? min($at) : 0;
		},
		'seal' => function ($token) {
			return 'sealed:' . $token;
		},
		'save' => function ($row, $plan) use (&$rows) {
			$rows[(int) $row['id']] = array_merge($rows[(int) $row['id']], $plan['fields'], ($plan['status'] !== '') ? array('status' => $plan['status']) : array());

			return true;
		},
		'write_order' => function ($row, $first, $answer) use (&$service) {
			if (($service['cut'] ?? '') === 'order') {
				throw new RuntimeException('the run ends here');
			}

			$service['orders'][] = array((int) $row['id'], (int) $row['amount'], $answer['transaction_id']);

			return 880;
		},
		// The notes of an earlier half hour; the row's state is the code's to tell.
		'left' => function ($now, $after_id, $count) use (&$rows, $of) {
			$found = array();

			foreach ($rows as $id => $row) {
				$open = $of($id, array('renewal_sent'));

				if (($id > $after_id) && $open && (end($open)['created_at'] <= $now - pg_subscription_renewal_ask_wait())) {
					$found[] = array('id' => $id, 'driver' => $row['driver'], 'card_ref' => $row['card_ref']);
				}
			}

			return array_slice($found, 0, $count);
		},
		'left_kinds' => function ($id, $note_id) use (&$events) {
			return array_column(array_filter($events, function ($event) use ($id, $note_id) {
				return $event && ($event['subscription_id'] === (int) $id) && ($event['id'] > $note_id);
			}), 'kind');
		},
		'left_order' => function ($payment, $user_id) use (&$service) {
			return in_array($payment, array_column($service['orders'] ?? array(), 2), true) ? 880 : 0;
		},
		'left_told' => function ($id, $line, $once) use (&$service) {
			$service['told'][] = $line;
		},
		'recorded' => function ($id, $transaction_id) use (&$service) {
			return in_array($transaction_id, array_column($service['orders'] ?? array(), 2), true);
		},
		'log' => function ($message) {
		},
		'event' => function ($id, $kind, $order_id, $amount, $detail, $remote = '') use ($add, &$service) {
			if (($service['cut'] ?? '') === $kind) {
				throw new RuntimeException('the run ends here');
			}

			return $add($id, $kind, $amount, $detail);
		},
		'mail' => function ($id, $event_id, $event, $before, $after) use (&$service) {
			$action = pg_subscription_mail_action($event, $before, $after);

			if ($action !== '') {
				$service['mails'][] = $action;
			}
		},
	);
}

// One day's run of the renewal job.
function renewal_ask_test_day($now, array &$rows, array &$events, array &$service)
{
	$service['now'] = $now;

	return pg_subscription_renewals_charge_due($now, 200, renewal_ask_test_io($rows, $events, $service));
}

function renewal_ask_test_kinds(array $events)
{
	return array_column(array_filter($events), 'kind');
}

function renewal_ask_test_paid()
{
	return array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_1', 'amount' => 17688);
}

// -- the driver's answer -------------------------------------------------------

function test_renewal_ask_a_failure_says_what_became_of_the_charge()
{
	$charge = function ($answer) {
		$answer = pg_payment_answer('charge_renewal', $answer);

		return array($answer['charge'], $answer['unclear'], pg_subscription_renewal_outcome($answer));
	};

	pg_assert_same(array('refused', false, 'failed'), $charge(array('success' => false, 'charge' => 'refused')));
	pg_assert_same(array('unsent', false, 'unsent'), $charge(array('success' => false, 'charge' => 'unsent')));
	pg_assert_same(array('unclear', true, 'unclear'), $charge(array('success' => false, 'unclear' => true)));
	pg_assert_same(array('unclear', true, 'unclear'), $charge(array('success' => false, 'unclear' => true, 'charge' => 'refused')), 'unclear wins');
	pg_assert_same(array('unclear', true, 'unclear'), $charge(array('success' => false, 'error' => 'Declined')), 'a driver that does not say cannot tell');
	pg_assert_same(array('unclear', true, 'unclear'), $charge(array('success' => false, 'charge' => 'maybe')));
	pg_assert_same(array('unclear', true, 'unclear'), $charge(null));
	pg_assert_same(array('unclear', true, 'unclear'), $charge(array('success' => true, 'status' => 'refunded')), 'a success nobody can read');
	pg_assert_same('unsent', $charge(array('success' => false, 'charge' => 'refused', 'raw' => array('keys' => 'refused')))[0], 'the keys: no card was asked');
	pg_assert_same('', pg_payment_answer('authorize', array('success' => false, 'error' => 'x'))['charge'], 'other operations as before');
	pg_assert_false(pg_payment_answer('authorize', array('success' => false, 'error' => 'x'))['unclear']);
	pg_assert_same('unsent', pg_payment_call('no_such_driver', 'charge_renewal', array(array()))['charge'], 'nothing was asked');
	pg_assert_same('unclear', pg_payment_call('paytr', 'renewal_result', array(array(), array()))['charge'], 'cannot be asked: unknown');
}

function test_renewal_ask_an_error_of_this_site_is_told_from_a_charge()
{
	$before = pg_payment_answer('charge_renewal', pg_payment_renewal_guard(function (&$sent) {
		throw new \Error('undefined function');
	}));
	$after = pg_payment_answer('charge_renewal', pg_payment_renewal_guard(function (&$sent) {
		$sent = true;
		throw new \TypeError('not a JSON object');
	}));

	pg_assert_same('unsent', $before['charge']);
	pg_assert_same('unclear', $after['charge'], 'the charge may have gone out');
}

// -- the row -------------------------------------------------------------------

function test_renewal_ask_an_unsent_renewal_waits_and_is_told_the_second_day()
{
	$rows = array(7 => renewal_ask_test_row());
	$before = $rows;
	$events = array();
	$service = array('charge' => array('success' => false, 'charge' => 'unsent', 'error' => 'x', 'raw' => array('unreached' => true)));

	for ($day = 0; $day < 15; $day++) {
		$counts = renewal_ask_test_day(mktime(4, 0, 0, 3, 31 + $day, 2027), $rows, $events, $service);

		pg_assert_same(array('stripe' => array('unreached' => 1)), $counts['waits']);
		pg_assert_same($day > 0, $counts['again']['stripe']['unreached'], 'day ' . $day);
	}

	pg_assert_same($before, $rows, 'status, tries and date stay past the whole ladder');
	pg_assert_same(array(), $service['mails'], 'no customer mail');
	pg_assert_same(array('renewal_unsent'), renewal_ask_test_kinds($events), 'told once in the history, and no open note');
	pg_assert_same(1, count(array_unique($service['charges'])), 'one period, one reference');

	$service['charge'] = renewal_ask_test_paid();
	renewal_ask_test_day(mktime(4, 0, 0, 4, 15, 2027), $rows, $events, $service);
	pg_assert_same('2027-04-30', date('Y-m-d', (int) $rows[7]['next_charge_at']), 'the series stays');
	pg_assert_same(1, count($service['orders']));
}

function test_renewal_ask_a_service_not_reached_is_left_alone_after_three()
{
	$rows = $events = array();

	for ($id = 1; $id <= 6; $id++) {
		$rows[$id] = renewal_ask_test_row(array('id' => (string) $id));
	}

	$service = array('charge' => array('success' => false, 'charge' => 'unsent', 'raw' => array('unreached' => true)));
	$counts = renewal_ask_test_day(mktime(4, 0, 0, 3, 31, 2027), $rows, $events, $service);

	pg_assert_same(3, count($service['charges']));
	pg_assert_same(6, $counts['waits']['stripe']['unreached'], 'every one is counted');

	// A row the store itself cannot charge holds nobody else back.
	$events = array();
	$service = array('charge' => function ($row) {
		return ((int) $row['id'] < 5) ? array('success' => false, 'charge' => 'unsent') : renewal_ask_test_paid();
	});
	$counts = renewal_ask_test_day(mktime(4, 0, 0, 3, 31, 2027), $rows, $events, $service);
	pg_assert_same(2, $counts['paid']);
	pg_assert_same(4, $counts['waits']['stripe']['unsent']);
}

function test_renewal_ask_only_a_refusal_goes_on_the_ladder()
{
	$rows = array(7 => renewal_ask_test_row());
	$events = array();
	$service = array('charge' => array('success' => false, 'charge' => 'refused', 'error' => 'Declined'));
	renewal_ask_test_day(mktime(4, 0, 0, 3, 31, 2027), $rows, $events, $service);

	pg_assert_same('past_due', $rows[7]['status']);
	pg_assert_same(1, $rows[7]['retry_count']);
	pg_assert_same(array('subscription_failed'), $service['mails']);
	pg_assert_same(array('renewal_failed'), renewal_ask_test_kinds($events), 'the note is taken off');

	renewal_ask_test_day(mktime(4, 0, 0, 4, 1, 2027), $rows, $events, $service);
	pg_assert_same(2, count(array_unique($service['charges'])), 'the next try is a charge of its own');
}

function test_renewal_ask_a_driver_that_cannot_tell_holds_the_row()
{
	$rows = array(7 => renewal_ask_test_row());
	$events = array();
	$service = array('charge' => array('success' => false, 'error' => 'Something'), 'ask' => null);
	renewal_ask_test_day(mktime(4, 0, 0, 3, 31, 2027), $rows, $events, $service);

	pg_assert_same(0, $rows[7]['next_charge_at']);
	pg_assert_same('active', $rows[7]['status']);
	pg_assert_same(array(), $service['mails'], 'the customer is told nothing');
	pg_assert_same(array('renewal_sent', 'renewal_unclear'), renewal_ask_test_kinds($events));

	$counts = renewal_ask_test_day(mktime(4, 0, 0, 4, 1, 2027), $rows, $events, $service);
	pg_assert_same(array('stripe' => array(7)), $counts['unanswered'], 'day two: the staff');
	pg_assert_same(1, count($service['charges']), 'never a second charge');
}

function test_renewal_ask_an_unclear_charge_is_asked_about_first()
{
	$cases = array(
		'paid'    => array(renewal_ask_test_paid(), 1, array('subscription_renewed'), '2027-04-30', 'active', 1),
		'refused' => array(array('success' => false, 'charge' => 'refused', 'error' => 'Declined'), 1, array('subscription_failed'), '2027-04-02', 'past_due', 0),
		'pending' => array(array('success' => true, 'status' => 'pending'), 1, array(), '1970-01-01', 'active', 0),
	);

	foreach ($cases as $name => $case) {
		$rows = array(7 => renewal_ask_test_row());
		$events = array();
		$service = array('charge' => array('success' => false, 'unclear' => true), 'ask' => $case[0], 'orders' => array());
		renewal_ask_test_day(mktime(4, 0, 0, 3, 31, 2027), $rows, $events, $service);
		$counts = renewal_ask_test_day(mktime(4, 0, 0, 4, 1, 2027), $rows, $events, $service);

		pg_assert_same($service['charges'][0], $service['asks'][0]['reference'], $name . ': asked about that very charge');
		pg_assert_same($case[1], count($service['charges']), $name . ': charged once');
		pg_assert_same($case[2], $service['mails'], $name);
		pg_assert_same($case[3], gmdate('Y-m-d', (int) $rows[7]['next_charge_at']), $name);
		pg_assert_same($case[4], $rows[7]['status'], $name);
		pg_assert_same($case[5], count($service['orders']), $name);
		pg_assert_same(array(), $counts['unanswered'], $name);
	}
}

function test_renewal_ask_a_charge_that_never_arrived_is_charged_under_the_same_name()
{
	$rows = array(7 => renewal_ask_test_row());
	$events = array();
	$service = array('charge' => array('success' => false, 'unclear' => true), 'ask' => array('success' => true, 'status' => 'none'));
	renewal_ask_test_day(mktime(4, 0, 0, 3, 31, 2027), $rows, $events, $service);

	$service['charge'] = renewal_ask_test_paid();
	renewal_ask_test_day(mktime(4, 0, 0, 4, 1, 2027), $rows, $events, $service);

	pg_assert_same(2, count($service['charges']));
	pg_assert_same($service['charges'][0], $service['charges'][1], 'a repeat carries the same reference');
	pg_assert_same('2027-04-30', date('Y-m-d', (int) $rows[7]['next_charge_at']));
	pg_assert_same(0, $rows[7]['retry_count']);

	// Within the first half hour the request may still be under way.
	pg_assert_same('unanswered', pg_subscription_renewal_asked_outcome(array('success' => true, 'status' => 'none'), 1000, 1000 + 600));
	pg_assert_same('none', pg_subscription_renewal_asked_outcome(array('success' => true, 'status' => 'none'), 1000, 1000 + 2100));
}

function test_renewal_ask_a_run_cut_short_asks_before_it_charges()
{
	$row = renewal_ask_test_row();
	$sent_at = mktime(4, 0, 0, 3, 31, 2027);
	$note = array('id' => 1, 'subscription_id' => 7, 'kind' => 'renewal_sent', 'amount' => 15000, 'detail' => pg_subscription_renewal_reference($row, array('reference_code' => 'REF501')), 'created_at' => $sent_at);

	$rows = array(7 => $row);
	$events = array($note);
	$service = array('charge' => renewal_ask_test_paid(), 'ask' => renewal_ask_test_paid(), 'orders' => array());
	renewal_ask_test_day($sent_at + 86400, $rows, $events, $service);

	pg_assert_same(array(), $service['charges'], 'the money was taken by the run before');
	pg_assert_same(array(array(7, 15000, 'pi_1')), $service['orders'], 'the amount that charge asked for');
	pg_assert_same(array('renewed'), renewal_ask_test_kinds($events));

	// Nobody can say: held, not charged.
	$rows = array(7 => $row);
	$events = array($note);
	$service = array('charge' => renewal_ask_test_paid(), 'ask' => array('success' => false, 'unclear' => true));
	renewal_ask_test_day($sent_at + 86400, $rows, $events, $service);
	pg_assert_same(array(), $service['charges']);
	pg_assert_same(0, $rows[7]['next_charge_at']);

	// A note of the attempt before, whose outcome is written, is no question.
	$rows = array(7 => renewal_ask_test_row(array('retry_count' => '1')));
	$events = array($note, array('id' => 2, 'kind' => 'renewal_failed') + $note);
	$service = array('charge' => renewal_ask_test_paid(), 'ask' => null);
	renewal_ask_test_day($sent_at + 86400, $rows, $events, $service);
	pg_assert_same(array(), $service['asks']);
	pg_assert_same(1, count($service['charges']));
}

// A run that ends at $cut: before the order, or before an event of that kind.
function renewal_ask_test_cut($cut, $now, array &$rows, array &$events, array &$service)
{
	$service['cut'] = $cut;

	try {
		renewal_ask_test_day($now, $rows, $events, $service);
		pg_assert_true(false, 'the run was cut at ' . $cut);
	} catch (RuntimeException $exception) {
	}

	$service['cut'] = '';
}

function test_renewal_ask_a_run_cut_after_the_row_moved_is_made_whole()
{
	$now = mktime(4, 0, 0, 3, 31, 2027);

	// The money was taken and the row stands at the next month: the order and
	// its event are written the next day, once, and no second charge is sent.
	foreach (array('order' => 1, 'renewed' => 0) as $cut => $mailed) {
		$rows = array(7 => renewal_ask_test_row());
		$events = array();
		$service = array('charge' => renewal_ask_test_paid(), 'ask' => renewal_ask_test_paid(), 'orders' => array());
		renewal_ask_test_cut($cut, $now, $rows, $events, $service);
		$next = $rows[7]['next_charge_at'];
		pg_assert_same(array('renewal_sent'), renewal_ask_test_kinds($events), $cut);

		renewal_ask_test_day($now + 86400, $rows, $events, $service);
		pg_assert_same(array(array(7, 17688, 'pi_1')), $service['orders'], $cut . ': one order');
		pg_assert_same(array('renewed'), renewal_ask_test_kinds($events), $cut . ': counted as a payment');
		pg_assert_same($next, $rows[7]['next_charge_at'], $cut);
		pg_assert_same(array('subscription_renewed'), $service['mails'], $cut);
		renewal_ask_test_day($now + 2 * 86400, $rows, $events, $service);
		pg_assert_same(1, count($service['charges']), $cut);
		pg_assert_same(1, count($service['asks']), $cut);
	}

	// Refused: the customer is told, the row stays on its retry day.
	$rows = array(7 => renewal_ask_test_row());
	$events = array();
	$service = array('charge' => array('success' => false, 'charge' => 'refused', 'error' => 'No'), 'ask' => array('success' => false, 'charge' => 'refused', 'error' => 'No'));
	renewal_ask_test_cut('renewal_failed', $now, $rows, $events, $service);
	$rows[7]['next_charge_at'] = $now + 5 * 86400;
	renewal_ask_test_day($now + 86400, $rows, $events, $service);
	pg_assert_same(array('renewal_failed'), renewal_ask_test_kinds($events));
	pg_assert_same(array('subscription_failed'), $service['mails']);
	pg_assert_same(1, $rows[7]['retry_count']);

	// Held, and nothing says for what: asked about as any held row.
	$rows = array(7 => renewal_ask_test_row());
	$events = array();
	$service = array('charge' => array('success' => false, 'unclear' => true), 'ask' => renewal_ask_test_paid(), 'orders' => array());
	renewal_ask_test_cut('renewal_unclear', $now, $rows, $events, $service);
	pg_assert_same(0, $rows[7]['next_charge_at']);
	renewal_ask_test_day($now + 86400, $rows, $events, $service);
	pg_assert_same(1, count($service['orders']));
	pg_assert_true($rows[7]['next_charge_at'] > $now + 86400);

	// The service says nothing: the staff are told, nothing is written.
	$rows = array(7 => renewal_ask_test_row());
	$events = array();
	$service = array('charge' => renewal_ask_test_paid(), 'ask' => array('success' => false, 'unclear' => true), 'orders' => array());
	renewal_ask_test_cut('order', $now, $rows, $events, $service);
	renewal_ask_test_day($now + 86400, $rows, $events, $service);
	pg_assert_same(array('renewal_sent'), renewal_ask_test_kinds($events));
	pg_assert_same(1, count($service['told']));
}

function test_renewal_ask_a_charge_open_at_the_cancel_is_not_forgotten()
{
	$now = mktime(4, 0, 0, 3, 31, 2027);
	$answers = array('paid' => renewal_ask_test_paid(), 'refused' => array('success' => false, 'charge' => 'refused', 'error' => 'No'), 'none' => array('success' => true, 'status' => 'none'));

	foreach ($answers as $name => $answer) {
		$rows = array(7 => renewal_ask_test_row());
		$events = array();
		$service = array('charge' => array('success' => false, 'unclear' => true), 'ask' => $answer, 'orders' => array());
		renewal_ask_test_day($now, $rows, $events, $service);
		$rows[7]['status'] = 'cancelled';
		$events[] = array('id' => count($events) + 1, 'subscription_id' => 7, 'kind' => 'status_cancelled', 'amount' => 0, 'detail' => 'customer', 'created_at' => $now + 3600);

		renewal_ask_test_day($now + 86400, $rows, $events, $service);
		renewal_ask_test_day($now + 2 * 86400, $rows, $events, $service);
		pg_assert_same(1, count($service['asks']), $name . ': asked until it is known');
		pg_assert_same(($name === 'paid') ? 1 : 0, count($service['told'] ?? array()), $name . ': money taken for a cancelled subscription');
		pg_assert_same(array(), $service['orders'], $name);
		pg_assert_same(array(), $service['mails'], $name);
		pg_assert_same('cancelled', $rows[7]['status'], $name);
	}

	// Cancelled in a period the charge had paid: that delivery is owed.
	$rows = array(7 => renewal_ask_test_row());
	$events = array();
	$service = array('charge' => renewal_ask_test_paid(), 'ask' => renewal_ask_test_paid(), 'orders' => array());
	renewal_ask_test_cut('order', $now, $rows, $events, $service);
	$rows[7]['status'] = 'cancelled';
	$events[] = array('id' => count($events) + 1, 'subscription_id' => 7, 'kind' => 'status_cancelled', 'amount' => 0, 'detail' => 'customer', 'created_at' => $now + 3600);
	renewal_ask_test_day($now + 86400, $rows, $events, $service);
	pg_assert_same(1, count($service['orders']));

	// Ended without an answer after its days: told and closed by then.
	$note = array('detail' => pg_subscription_renewal_reference(renewal_ask_test_row(), array()));
	pg_assert_same('', pg_subscription_renewal_left_state(renewal_ask_test_row(array('status' => 'ended', 'next_charge_at' => '0')), $note, array('renewal_unclear', 'status_ended', 'renewal_failed')));
	pg_assert_same('elsewhere', pg_subscription_renewal_left_state(renewal_ask_test_row(array('retry_count' => '1')), $note, array('card_moved')));
}

function test_renewal_ask_a_message_of_a_run_cut_short_settles_the_due_row()
{
	$now = mktime(4, 0, 0, 3, 31, 2027);
	$row = renewal_ask_test_row();
	$note = array('id' => 1, 'subscription_id' => 7, 'kind' => 'renewal_sent', 'amount' => 17688, 'detail' => pg_subscription_renewal_reference($row, array('reference_code' => 'REF501')), 'created_at' => $now);
	$message = array('raw' => array('subscription_id' => '7', 'renewal' => $note['detail'], 'reference_code' => 'REF501')) + renewal_ask_test_paid();
	$rows = array(7 => $row);
	$events = array($note);
	$service = array('charge' => renewal_ask_test_paid(), 'ask' => renewal_ask_test_paid(), 'orders' => array(), 'now' => $now + 3600);
	pg_assert_same('paid', pg_subscription_renewal_confirmed('stripe', 7, $message, $now + 3600, renewal_ask_test_io($rows, $events, $service)), 'not a payment nobody waits for');
	renewal_ask_test_day($now + 86400, $rows, $events, $service);
	pg_assert_same(1, count($service['orders']));
	pg_assert_same(array(), $service['charges']);

	$rows = array(7 => $row);
	$events = array($note);
	pg_assert_same('failed', pg_subscription_renewal_held_failed('stripe', 7, array('success' => false, 'error' => 'No') + $message, $now + 3600, renewal_ask_test_io($rows, $events, $service)));
	pg_assert_same('1', (string) $rows[7]['retry_count']);

	// Another charge's message leaves a due row alone.
	$rows = array(7 => $row);
	$events = array($note);
	$message['raw']['renewal'] = 'renewal-7-1-0-aaaaaaaaaaaa';
	$message['transaction_id'] = 'pi_2';
	pg_assert_same('unrecorded', pg_subscription_renewal_confirmed('stripe', 7, $message, $now + 3600, renewal_ask_test_io($rows, $events, $service)));
	pg_assert_same($row, $rows[7]);
}

function test_renewal_ask_a_confirmed_payment_nobody_reported_is_found()
{
	// The customer confirmed on the service's page and its message never came.
	$now = mktime(4, 0, 0, 3, 31, 2027);
	$confirm = array('success' => true, 'status' => 'redirect', 'transaction_id' => 'pi_1', 'redirect_url' => 'https://hooks.stripe.com/x');
	$rows = array(7 => renewal_ask_test_row());
	$events = array();
	$service = array('charge' => $confirm, 'ask' => $confirm, 'orders' => array());
	renewal_ask_test_day($now, $rows, $events, $service);
	renewal_ask_test_day($now + 86400, $rows, $events, $service);
	pg_assert_same(1, count($service['asks']));
	pg_assert_same(array('renewal_sent', 'confirm_needed'), renewal_ask_test_kinds($events), 'still the customer\'s: nothing is written again, so its 7 days go on');
	pg_assert_same(array('subscription_failed'), $service['mails'], 'and nothing is mailed again');

	$service['ask'] = renewal_ask_test_paid();
	renewal_ask_test_day($now + 2 * 86400, $rows, $events, $service);
	pg_assert_same(array(array(7, 17688, 'pi_1')), $service['orders']);
	pg_assert_same('active', $rows[7]['status']);
	pg_assert_same(1, count($service['charges']));
	pg_assert_false(strpos(pg_subscription_renewal_asked_sql(), '(h.kind IN'), 'the query lists every held row');
}

function test_renewal_ask_a_service_that_answers_nothing_gets_no_more_charges()
{
	$now = mktime(4, 0, 0, 3, 31, 2027);

	foreach (array('unreached' => 3, 'curl_28' => 3, 'some_code' => 5) as $code => $sent) {
		$rows = array();
		$events = array();

		for ($id = 1; $id <= 5; $id++) {
			$rows[$id] = renewal_ask_test_row(array('id' => (string) $id));
		}

		$service = array('charge' => array('success' => false, 'unclear' => true, 'raw' => array('code' => $code)), 'ask' => null);
		$counts = renewal_ask_test_day($now, $rows, $events, $service);
		pg_assert_same($sent, count($service['charges']), $code);
		pg_assert_same($sent, $counts['unclear'], $code);
		pg_assert_same(5 - $sent, $counts['waiting'], $code . ': due as they were');
	}
}

function test_renewal_ask_a_settled_payment_without_an_order_is_said()
{
	$now = mktime(4, 0, 0, 3, 31, 2027);
	$rows = array(7 => renewal_ask_test_row());
	$events = array();
	$service = array('charge' => array('success' => false, 'unclear' => true), 'ask' => null, 'orders' => array());
	renewal_ask_test_day($now, $rows, $events, $service);
	$io = renewal_ask_test_io($rows, $events, $service);
	$said = array();
	$io['write_order'] = function () {
		return 0;
	};
	$io['log'] = function ($message) use (&$said) {
		$said[] = $message;
	};
	pg_assert_same('paid', pg_subscription_renewal_confirmed('stripe', 7, array('raw' => array('asked' => true)) + renewal_ask_test_paid(), $now + 60, $io));
	pg_assert_same(1, count($said), 'the Site Log names the payment no order holds');
	pg_assert_contains('pi_1', $said[0]);
	pg_assert_contains('pi_1', end($events)['detail'], 'and so does the history');
}

function test_renewal_ask_each_payment_without_a_renewal_is_told()
{
	// The alert is raised once a day for one subject: without one the second
	// subscription's payment that day was told to nobody.
	$callback = file_get_contents(PG_FUNCTIONS_DIR . '/includes/payments/callback.php');
	$renewal = substr($callback, strpos($callback, 'function pg_payment_callback_renewal('), 2600);
	pg_assert_same(2, substr_count($renewal, "pg_ops_alert('payment_notice', \$line, \$subject);"));
	pg_assert_contains('$subject = \'renewal_\' . (int) $answer[\'raw\'][\'subscription_id\'] . \'_\' . $answer[\'transaction_id\'];', $renewal);
}

function test_renewal_ask_a_charge_that_cannot_be_written_down_is_not_sent()
{
	$rows = array(7 => renewal_ask_test_row());
	$events = array();
	$service = array('charge' => renewal_ask_test_paid(), 'now' => 1);
	$io = renewal_ask_test_io($rows, $events, $service);
	$io['sent_write'] = function () {
		return false;
	};

	pg_assert_same('waiting', pg_subscription_renewal_run_row(7, mktime(4, 0, 0, 3, 31, 2027), $io));
	pg_assert_same(array(), $service['charges']);
}

function test_renewal_ask_a_message_is_taken_only_for_its_own_subscription()
{
	$now = mktime(4, 0, 0, 3, 31, 2027);
	$held = function (&$rows, &$events, &$service) use ($now) {
		$rows = array(7 => renewal_ask_test_row());
		$events = array();
		$service = array('charge' => array('success' => false, 'unclear' => true), 'ask' => null, 'orders' => array());
		renewal_ask_test_day($now, $rows, $events, $service);

		return renewal_ask_test_io($rows, $events, $service);
	};
	$message = function ($raw) {
		return array('raw' => $raw + array('subscription_id' => '7')) + renewal_ask_test_paid();
	};

	$io = $held($rows, $events, $service);
	$own = $service['charges'][0];

	foreach (array('another first order' => array('renewal' => 'renewal-7-1-0-aaaaaaaaaaaa', 'reference_code' => 'OTHER'), 'no reference' => array()) as $name => $raw) {
		pg_subscription_renewal_confirmed('stripe', 7, $message($raw), $now + 60, $io);
		pg_assert_same('nothing', pg_subscription_renewal_held_failed('stripe', 7, array('error' => 'x') + $message($raw), $now + 60, $io), $name);
		pg_assert_same(0, $rows[7]['next_charge_at'], $name . ': still held');
		pg_assert_same(array(), $service['orders'], $name);
	}

	pg_assert_same('nothing', pg_subscription_renewal_confirmed('stripe', 7, $message(array('reference_code' => 'OTHER')), $now + 60, $io));
	pg_assert_same('unrecorded', pg_subscription_renewal_confirmed('stripe', 7, $message(array('renewal' => 'renewal-7-1-0-aaaaaaaaaaaa', 'reference_code' => 'REF501')), $now + 60, $io), 'an earlier try of ours that paid after all: staff');
	pg_assert_same('paid', pg_subscription_renewal_confirmed('stripe', 7, $message(array('renewal' => $own, 'reference_code' => 'REF501')), $now + 60, $io));
	pg_assert_same(1, count($service['orders']));

	// Held before the update: no note, no reference in the message.
	$io = $held($rows, $events, $service);
	call_user_func($io['sent_close'], 7);
	pg_assert_same('paid', pg_subscription_renewal_confirmed('stripe', 7, $message(array()), $now + 60, $io), 'as it was then');
}

function test_renewal_ask_reference()
{
	$row = renewal_ask_test_row();
	$reference = pg_subscription_renewal_reference($row, array('reference_code' => 'REF501'));

	pg_assert_same(array('id' => 7, 'next_charge_at' => (int) $row['next_charge_at'], 'retry_count' => 0), pg_subscription_renewal_reference_parts($reference));
	pg_assert_false($reference === pg_subscription_renewal_reference($row, array('reference_code' => 'REF502')));
	pg_assert_true(strlen(pg_subscription_renewal_reference(renewal_ask_test_row(array('id' => '4294967295', 'next_charge_at' => '4294967295', 'retry_count' => '255')), array())) <= 60);
	pg_assert_same(null, pg_subscription_renewal_reference_parts('renewal-7'));
}

function test_renewal_ask_alerts_fit()
{
	$left = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/subscription_renewal_left.php');
	preg_match_all("/'string' => '([^']+)'/", $left, $strings);
	pg_assert_same(2, count($strings[1]));

	foreach ($strings[1] as $string) {
		foreach (array($string, pg_lang_map('tr')[$string] ?? str_repeat('?', 251)) as $text) {
			$text = str_replace(array('{var:1}', '{var:2}', '{var:3}'), array('#1234567', 'iyzico', 'renewal-1234567-1806487200-0-56766b7c975a'), $text);
			pg_assert_true(mb_strlen($text) <= 250, $text);
		}
	}

	$lines = array(pg_subscription_renewals_unanswered_line(array(100001, 100002, 100003, 100004, 100005), 'stripe'));
	pg_assert_contains('#100004 +1', $lines[0]);

	foreach (array('unreached', 'unsent', 'order') as $reason) {
		$lines[] = pg_subscription_renewals_waiting_line(1200, $reason, 'stripe');
	}

	foreach ($lines as $line) {
		pg_assert_contains('Stripe', $line, 'the service is named');
		pg_assert_true(mb_strlen($line) <= 250, $line);
	}

	// The alert's length holds in Turkish too.
	foreach (pg_lang_map('tr') as $english => $text) {
		if ((strpos($english, 'Subscriptions waiting for their renewal') === 0) || (strpos($english, 'gives no answer about the renewal') !== false)) {
			$said = str_replace(array('{var:1}', '{var:2}', '{var:3}'), array((strpos($english, 'gives') !== false) ? '#100001, #100002, #100003, #100004 +1' : '1200', 'Stripe', '7'), $text);
			pg_assert_true(mb_strlen($said) <= 250, $said . ' ' . mb_strlen($said));
		}
	}
}

// -- Stripe --------------------------------------------------------------------

function renewal_ask_test_stripe(array $answers, &$calls)
{
	$calls = array();

	return function ($secret_key, $method, $path, $params, $key) use ($answers, &$calls) {
		$calls[] = array('path' => $method . ' ' . $path, 'params' => $params, 'key' => $key);
		$answer = $answers[$method . ' ' . $path] ?? array('status' => 0, 'error' => 'timeout', 'unsent' => false);

		return $answer + array('status' => 200, 'body' => null, 'error' => '');
	};
}

function renewal_ask_test_intent(array $over = array())
{
	return array_merge(array(
		'id' => 'pi_1', 'object' => 'payment_intent', 'amount' => 17688, 'currency' => 'try', 'status' => 'succeeded',
		'metadata' => array('subscription_id' => '7', 'renewal' => 'renewal-7-100-0-aaaaaaaaaaaa'), 'payment_method' => array('id' => 'pm_1Old'),
	), $over);
}

function test_renewal_ask_stripe_says_what_became_of_the_charge()
{
	$settings = array('secret_key' => 'sk_test_1', 'publishable_key' => 'pk_test_1', 'currency' => 'try', 'link' => false, 'capture' => 'automatic', 'locale' => 'auto');
	$row = renewal_ask_test_row(array('renewal_reference' => 'renewal-7-100-0-aaaaaaaaaaaa', 'order' => array('id' => '501', 'reference_code' => 'REF501')));
	$wallet = array('body' => array('object' => 'list', 'data' => array(array('id' => 'pm_1Old'))));
	$error = function ($status, $error) {
		return array('status' => $status, 'body' => array('error' => $error + array('message' => 'x')));
	};
	$cases = array(
		'before it was sent'  => array(array('status' => 0, 'error' => 'dns', 'unsent' => true), 'unsent'),
		'no answer'           => array(array('status' => 0, 'error' => 'timeout', 'unsent' => false), 'unclear'),
		'500'                 => array($error(500, array('type' => 'api_error')), 'unclear'),
		'the key in use'      => array($error(409, array('type' => 'idempotency_error', 'code' => 'idempotency_key_in_use')), 'unclear'),
		'the key used before' => array($error(400, array('type' => 'idempotency_error')), 'unclear'),
		'401'                 => array($error(401, array('type' => 'invalid_request_error')), 'unsent'),
		'too many requests'   => array($error(429, array('type' => 'invalid_request_error', 'code' => 'rate_limit')), 'unsent'),
		'a wrong parameter'   => array($error(400, array('type' => 'invalid_request_error', 'param' => 'currency')), 'unsent'),
		'declined'            => array($error(402, array('type' => 'card_error', 'code' => 'card_declined')), 'refused'),
		'no such customer'    => array($error(400, array('type' => 'invalid_request_error', 'code' => 'resource_missing', 'param' => 'customer')), 'unsent'),
		'no such card'        => array($error(400, array('type' => 'invalid_request_error', 'code' => 'resource_missing', 'param' => 'payment_method')), 'refused'),
	);

	foreach ($cases as $name => $case) {
		$http = renewal_ask_test_stripe(array('GET /v1/customers/cus_Q1a/payment_methods' => $wallet, 'POST /v1/payment_intents' => $case[0]), $calls);
		$answer = pg_payment_answer('charge_renewal', pg_payment_stripe_charge_renewal_with($row, $settings, $http));
		pg_assert_same($case[1], $answer['charge'], $name);
	}

	pg_assert_same('REF501', $calls[1]['params']['metadata']['reference_code']);
	pg_assert_same($row['renewal_reference'], $calls[1]['params']['metadata']['renewal']);

	// The card or the amount changed: the same key, so never a second charge.
	$key = $calls[1]['key'];
	$http = renewal_ask_test_stripe(array('GET /v1/customers/cus_Q1a/payment_methods' => array('body' => array('data' => array(array('id' => 'pm_2New'))))), $calls);
	pg_payment_stripe_charge_renewal_with(array('amount' => '20000') + $row, $settings, $http);
	pg_assert_same(array($key, $key), array($calls[1]['key'], $calls[2]['key']), 'a lost answer is asked for once more under the same key');
}

function test_renewal_ask_stripe_answers_about_one_charge()
{
	$settings = array('secret_key' => 'sk_test_1', 'publishable_key' => 'pk_test_1', 'currency' => 'try', 'link' => false, 'capture' => 'automatic', 'locale' => 'auto');
	$row = renewal_ask_test_row(array('return_url' => 'https://shop.example/', 'order' => array('id' => '501')));
	$sent = array('reference' => 'renewal-7-100-0-aaaaaaaaaaaa', 'at' => 1793000000, 'amount' => 17688);
	$ask = function ($list, $with = null, $more = array()) use ($settings, $row, $sent, &$calls, &$wallet) {
		$http = renewal_ask_test_stripe(array('GET /v1/payment_intents' => is_array($list) ? array('body' => array('object' => 'list', 'data' => $list) + $more) : array('status' => $list),
			'GET /v1/customers/cus_Q1a/payment_methods' => $wallet), $calls);
		$answer = pg_payment_answer('renewal_result', pg_payment_stripe_renewal_result_with($row, ($with === null) ? $sent : $with, $settings, $http));

		return $answer['success'] ? $answer['status'] : $answer['charge'];
	};
	$wallet = array('body' => array('object' => 'list', 'data' => array()));
	$other = renewal_ask_test_intent(array('id' => 'pi_9', 'metadata' => array('subscription_id' => '7', 'renewal' => 'renewal-7-50-0-aaaaaaaaaaaa')));

	pg_assert_same('paid', $ask(array($other, renewal_ask_test_intent())));
	pg_assert_same('cus_Q1a', $calls[0]['params']['customer']);
	pg_assert_same('GET /v1/payment_intents', $calls[0]['path'], 'asked, never charged');
	pg_assert_same(1, count($calls));
	pg_assert_same('none', $ask(array($other)), 'another try of the same subscription is not this charge');
	$wallet = array('status' => 404, 'body' => array('error' => array('type' => 'invalid_request_error', 'code' => 'resource_missing', 'param' => 'customer', 'message' => 'No such customer: \'cus_Q1a\'')));
	pg_assert_same('unclear', $ask(array()), 'another account says nothing of a charge made at the earlier one');
	$wallet = array('status' => 0);
	pg_assert_same('unclear', $ask(array()), 'whether the customer is there was not answered');
	$wallet = array('body' => array('object' => 'list', 'data' => array()));
	pg_assert_same('unclear', $ask(array($other), null, array('has_more' => true)));
	pg_assert_same('pending', $ask(array(renewal_ask_test_intent(array('status' => 'processing')))));
	pg_assert_same('refused', $ask(array(renewal_ask_test_intent(array('status' => 'requires_payment_method', 'last_payment_error' => array('code' => 'card_declined', 'message' => 'No'))))));
	pg_assert_same('none', $ask(array(renewal_ask_test_intent(array('status' => 'canceled')))));
	pg_assert_same('unclear', $ask(array(renewal_ask_test_intent(array('latest_charge' => array('amount_refunded' => 17688))))), 'given back on Stripe\'s screen');
	pg_assert_same('unclear', $ask(array(renewal_ask_test_intent(array('amount' => 5)))), 'another amount');
	pg_assert_same('redirect', $ask(array(renewal_ask_test_intent(array('status' => 'requires_action', 'next_action' => array('type' => 'redirect_to_url', 'redirect_to_url' => array('url' => 'https://hooks.stripe.com/x')))))));
	pg_assert_same('unclear', $ask(500));
	pg_assert_same('unclear', $ask(0));

	$old = renewal_ask_test_intent(array('metadata' => array('subscription_id' => '7')));
	pg_assert_same('paid', $ask(array($other, $old), array('reference' => '', 'at' => 1793000000, 'amount' => 17688)), 'sent before the update: by its number and time');
}

// -- iyzico --------------------------------------------------------------------

function test_renewal_ask_iyzico_codes()
{
	foreach (array('10051' => 'refused', '10057' => 'refused', '12' => 'refused', '3006' => 'refused', '6001' => 'refused', '5062' => 'unsent', '11' => 'unsent',
		'3007' => 'unsent', '1001' => 'unsent', '1' => 'unclear', '2' => 'unclear', '100001' => 'unclear', '' => 'unclear', '777777' => 'unclear') as $code => $charge) {
		pg_assert_same($charge, pg_payment_iyzico_renewal_charge((string) $code), 'code ' . $code);
	}
}

class RenewalAskTestHttp implements \Iyzipay\HttpClient
{
	public $answers = array();
	public $posts = array();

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

	private function answer($url, $content = null)
	{
		$path = (string) parse_url($url, PHP_URL_PATH);
		$this->posts[] = array($path, json_decode((string) $content, true));
		$answer = $this->answers[$path] ?? '<html>502 Bad Gateway</html>';

		return is_array($answer) ? json_encode($answer) : $answer;
	}
}

function renewal_ask_test_iyzico(array $answers)
{
	$http = new RenewalAskTestHttp();
	$http->answers = $answers;
	\Iyzipay\ApiResource::setHttpClient($http);

	return $http;
}

function renewal_ask_test_iyzico_settings()
{
	return array('api_key' => 'k', 'secret_key' => 's', 'base_url' => 'https://sandbox-api.iyzipay.com', 'locale' => 'TR', 'currency' => 'TRY', 'protected_currency' => '', 'protected_rate' => 0.0);
}

function test_renewal_ask_iyzico_says_what_became_of_the_charge()
{
	$row = renewal_ask_test_row(array('card_ref' => 'ukey|ctok', 'driver' => 'iyzico', 'renewal_reference' => 'renewal-7-100-0-aaaaaaaaaaaa', 'order' => array('id' => '501', 'billing_first_name' => 'A', 'billing_last_name' => 'B')));
	$wallet = array('status' => 'success', 'cardDetails' => array(array('cardToken' => 'ctok', 'lastFourDigits' => '4242')));
	$failure = function ($code) {
		return array('status' => 'failure', 'errorCode' => $code, 'errorMessage' => 'x');
	};
	$cases = array(
		'the lookup gets no answer' => array(array('/cardstorage/cards' => $failure('curl_28')), 'unsent', 1),
		'the lookup gets a page'    => array(array(), 'unsent', 1),
		'the lookup: 500'           => array(array('/cardstorage/cards' => $failure('1')), 'unsent', 1),
		'the lookup: keys'          => array(array('/cardstorage/cards' => $failure('1001')), 'unsent', 1),
		'the wallet is gone'        => array(array('/cardstorage/cards' => $failure('3005')), 'unsent', 1),
		'the card is gone'          => array(array('/cardstorage/cards' => array('status' => 'success', 'cardDetails' => array())), 'refused', 1),
		'before it was sent'        => array(array('/cardstorage/cards' => $wallet, '/payment/auth' => $failure('curl_7')), 'unsent', 2),
		'paid without a number'     => array(array('/cardstorage/cards' => $wallet, '/payment/auth' => array('status' => 'success')), 'unclear', 2),
		'after it was sent'         => array(array('/cardstorage/cards' => $wallet, '/payment/auth' => $failure('curl_28')), 'unclear', 2),
		'a page after the charge'   => array(array('/cardstorage/cards' => $wallet), 'unclear', 2),
		'its own error'             => array(array('/cardstorage/cards' => $wallet, '/payment/auth' => $failure('100001')), 'unclear', 2),
		'the store asked wrongly'   => array(array('/cardstorage/cards' => $wallet, '/payment/auth' => $failure('5062')), 'unsent', 2),
		'declined'                  => array(array('/cardstorage/cards' => $wallet, '/payment/auth' => $failure('10051')), 'refused', 2),
	);

	foreach ($cases as $name => $case) {
		$http = renewal_ask_test_iyzico($case[0]);
		$answer = pg_payment_answer('charge_renewal', pg_payment_iyzico_charge_renewal_with($row, renewal_ask_test_iyzico_settings()));
		pg_assert_same($case[1], $answer['charge'], $name);
		pg_assert_same($case[2], count($http->posts), $name);
	}

	pg_assert_same('renewal-7-100-0-aaaaaaaaaaaa', $http->posts[1][1]['conversationId'], 'the name it is asked by later');
	pg_assert_same('unsent', pg_payment_answer('charge_renewal', pg_payment_iyzico_charge_renewal_with(array('card_ref' => '') + $row, renewal_ask_test_iyzico_settings()))['charge']);
}

function test_renewal_ask_iyzico_answers_about_one_charge()
{
	$row = renewal_ask_test_row(array('card_ref' => 'ukey|ctok', 'driver' => 'iyzico'));
	$payment = array('status' => 'success', 'paymentId' => '99', 'paymentStatus' => 'SUCCESS', 'fraudStatus' => 1, 'basketId' => 'subscription-7', 'paidPrice' => 176.88, 'price' => 176.88, 'currency' => 'TRY', 'cardToken' => 'ctok', 'cardUserKey' => 'ukey');
	$report = array('status' => 'success', 'payments' => array(array('paymentId' => '99', 'paymentStatus' => 1, 'paymentRefundStatus' => 'NOT_REFUNDED')));
	$none = array('status' => 'failure', 'errorCode' => '5086', 'errorMessage' => 'x');
	$ask = function ($detail, $report, $reference = 'renewal-7-100-0-aaaaaaaaaaaa') use ($row, &$http, &$wallet) {
		$http = renewal_ask_test_iyzico(array('/cardstorage/cards' => $wallet, '/payment/detail' => $detail, '/v2/reporting/payment/details' => $report));
		$answer = pg_payment_answer('renewal_result', pg_payment_iyzico_renewal_result_with($row, array('reference' => $reference, 'at' => 100, 'amount' => 17688), renewal_ask_test_iyzico_settings()));

		return $answer['success'] ? $answer['status'] : $answer['charge'];
	};

	pg_assert_same('paid', $ask($payment, $report));
	pg_assert_same('renewal-7-100-0-aaaaaaaaaaaa', $http->posts[0][1]['paymentConversationId']);
	pg_assert_same('refused', $ask(array('paymentStatus' => 'FAILURE') + $payment, $report));
	$wallet = array('status' => 'success', 'cardDetails' => array());
	pg_assert_same('none', $ask($none, array('status' => 'success', 'payments' => array())));
	$wallet = array('status' => 'failure', 'errorCode' => '3005', 'errorMessage' => 'x');
	pg_assert_same('unclear', $ask($none, array('status' => 'success', 'payments' => array())), 'another merchant account does not know the charge');
	pg_assert_same('unclear', $ask('<html>', $report));
	pg_assert_same('unclear', $ask(array('status' => 'failure', 'errorCode' => '1001'), $report));
	pg_assert_same('unclear', $ask(array('basketId' => 'subscription-8') + $payment, $report), 'another subscription\'s');
	pg_assert_same('unclear', $ask(array('paidPrice' => 5) + $payment, $report));
	pg_assert_same('unclear', $ask($payment, array('status' => 'success', 'payments' => array(array('paymentId' => '99', 'paymentStatus' => 1, 'paymentRefundStatus' => 'TOTALLY_REFUNDED')))), 'given back');
	pg_assert_same('unclear', $ask($payment, $report, ''), 'sent before the store named its charges');
	pg_assert_same(array(), $http->posts);
}
