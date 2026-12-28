<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a subscription whose saved card belongs to another account of its
 * payment service (includes/fn/subscription_card_account.php): how Stripe and
 * iyzico say so, the renewal that waits without a try, the one mail with the
 * reason, the new card at the same service, and that one date is charged once
 * (stand-ins, no request leaves).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/subscription_renewal_ask_test.php');
require_once(__DIR__ . '/subscription_card_move_test.php');

// What Stripe answers about a Customer the account of the key does not have.
function subscription_card_account_test_missing($message = 'No such customer: \'cus_Q1a\'', $param = 'customer')
{
	return array('status' => 404, 'body' => array('error' => array('type' => 'invalid_request_error', 'code' => 'resource_missing', 'param' => $param, 'message' => $message)));
}

function subscription_card_account_test_unknown()
{
	return array('success' => false, 'charge' => 'unsent', 'error' => 'No such customer: \'cus_Q1a\'', 'raw' => array('code' => 'resource_missing', 'account' => 'other'));
}

// renewal_ask_test_io() with the note of a card the service does not have.
function subscription_card_account_test_io(array &$rows, array &$events, array &$service)
{
	$io = renewal_ask_test_io($rows, $events, $service);
	$io['card_unknown_noted'] = function ($id, $at) use (&$events) {
		$last = null;

		foreach (array_filter($events) as $event) {
			$last = (($event['subscription_id'] === (int) $id) && in_array($event['kind'], array('card_unknown', 'card_moved'), true)) ? $event : $last;
		}

		return $last && ($last['kind'] === 'card_unknown');
	};

	return $io;
}

function test_subscription_card_account_stripe_sends_no_charge()
{
	$row = renewal_ask_test_row(array('renewal_reference' => 'renewal-7-100-0-aaaaaaaaaaaa', 'order' => array('id' => '501', 'reference_code' => 'REF501')));
	$charge = function ($wallet, $intent = array('status' => 500)) use ($row, &$calls) {
		$http = renewal_ask_test_stripe(array('GET /v1/customers/cus_Q1a/payment_methods' => $wallet, 'POST /v1/payment_intents' => $intent), $calls);

		return pg_payment_answer('charge_renewal', pg_payment_stripe_charge_renewal_with($row, payment_stripe_test_settings(), $http));
	};

	foreach (array('No such customer: \'cus_Q1a\'', 'No such customer: \'cus_Q1a\'; a similar object exists in test mode, but a live mode key was used to make this request.') as $message) {
		$answer = $charge(subscription_card_account_test_missing($message));
		pg_assert_same(array('unsent', 'other'), array($answer['charge'], $answer['raw']['account']));
		pg_assert_true(pg_subscription_card_other_account($answer));
		pg_assert_same(1, count($calls), 'only the wallet was asked');
	}

	$answer = $charge(array('status' => 0), subscription_card_account_test_missing());
	pg_assert_true(pg_subscription_card_other_account($answer), 'the wallet gave no answer, the charge said it');

	$answer = $charge(array('status' => 0), subscription_card_account_test_missing('No such PaymentMethod: \'pm_1Old\'', 'payment_method'));
	pg_assert_same(array('refused', false), array($answer['charge'], pg_subscription_card_other_account($answer)), 'a card taken away');

	$answer = $charge(subscription_card_account_test_missing('No such customer: \'cus_Q1a\'; a similar object exists in live mode, but a test mode key was used to make this request.'),
		subscription_card_account_test_missing('No such customer: \'cus_Q1a\'; a similar object exists in live mode, but a test mode key was used to make this request.'));
	pg_assert_same(array('mode', false), array($answer['raw']['keys'], pg_subscription_card_other_account($answer)), 'the shop\'s key is the cause');
}

function test_subscription_card_account_iyzico_sends_no_charge()
{
	$row = renewal_ask_test_row(array('card_ref' => 'ukey|ctok', 'driver' => 'iyzico', 'renewal_reference' => 'renewal-7-100-0-aaaaaaaaaaaa', 'order' => array('id' => '501', 'billing_first_name' => 'A', 'billing_last_name' => 'B')));

	foreach (array('3005' => array('unsent', true), '3006' => array('refused', false)) as $code => $expected) {
		$http = renewal_ask_test_iyzico(array('/cardstorage/cards' => array('status' => 'failure', 'errorCode' => (string) $code, 'errorMessage' => 'x')));
		$answer = pg_payment_answer('charge_renewal', pg_payment_iyzico_charge_renewal_with($row, renewal_ask_test_iyzico_settings()));
		pg_assert_same($expected, array($answer['charge'], pg_subscription_card_other_account($answer)), (string) $code);
		pg_assert_same(1, count($http->posts));
	}
}

function test_subscription_card_account_an_unclear_answer_is_not_a_certain_one()
{
	pg_assert_same(false, pg_subscription_card_other_account(null));
	pg_assert_same(false, pg_subscription_card_other_account(array('success' => true, 'raw' => array('account' => 'other'))));
	pg_assert_same(false, pg_subscription_card_other_account(array('success' => false, 'unclear' => true, 'raw' => array('account' => 'other'))));
}

// Days pass: nothing is counted, one event and one mail; then the new card.
function test_subscription_card_account_the_renewal_waits_and_is_charged_once()
{
	foreach (array(array('active', '0'), array('past_due', '2')) as $case) {
		$rows = array(7 => renewal_ask_test_row(array('status' => $case[0], 'retry_count' => $case[1])));
		$events = array();
		$service = array('now' => (int) $rows[7]['next_charge_at'] + 60, 'charge' => subscription_card_account_test_unknown(), 'ask' => array('success' => true, 'status' => 'none'));
		$io = subscription_card_account_test_io($rows, $events, $service);
		$before = $rows[7];

		for ($day = 0; $day < 12; $day++) {
			$counts = pg_subscription_renewals_charge_due($service['now'], 200, $io);
			pg_assert_same(1, $counts['waits']['stripe']['account'] ?? 0, 'told to the staff from the first day');
			$service['now'] += 86400;
		}

		pg_assert_same($before, $rows[7], 'status, tries and date stay; it does not end');
		pg_assert_same(array('card_unknown'), array_values(array_filter(array_column(array_filter($events), 'kind'))));
		pg_assert_same(1, count($service['mails']));

		// The customer saves a card; the next run charges the one period.
		$rows[7]['card_ref'] = 'cus_New|pm_New';
		$io['event'](7, 'card_moved', 0, 0, 'stripe > stripe');
		$service['charge'] = renewal_ask_test_paid();
		$sent = count($service['charges']);
		pg_subscription_renewals_charge_due($service['now'], 200, $io);
		pg_subscription_renewals_charge_due($service['now'] + 60, 200, $io);
		pg_assert_same(1, count($service['charges']) - $sent);
		pg_assert_same(1, count($service['orders']));
		pg_assert_same('active', $rows[7]['status']);
	}
}

// A charge sent before the keys changed: the other account cannot say what
// became of it, so nothing more is sent.
function test_subscription_card_account_a_charge_without_an_answer_is_not_sent_again()
{
	$rows = array(7 => renewal_ask_test_row());
	$events = array();
	$http = renewal_ask_test_stripe(array('GET /v1/payment_intents' => array('body' => array('object' => 'list', 'data' => array())),
		'GET /v1/customers/cus_Q1a/payment_methods' => subscription_card_account_test_missing()), $calls);
	$service = array('now' => (int) $rows[7]['next_charge_at'] + 60, 'charge' => subscription_card_account_test_unknown(),
		'ask' => function ($driver_row) use ($http, &$rows) {
			return pg_payment_stripe_renewal_result_with($driver_row, array('reference' => 'renewal-7-100-0-aaaaaaaaaaaa', 'at' => 100, 'amount' => 17688), payment_stripe_test_settings(), $http);
		});
	$io = subscription_card_account_test_io($rows, $events, $service);
	$io['sent_write'](7, pg_subscription_renewal_reference($rows[7], array('id' => '501', 'reference_code' => 'REF501')), 17688);
	$service['now'] += 86400;

	pg_subscription_renewals_charge_due($service['now'], 200, $io);

	pg_assert_same(array(), $service['charges']);
	pg_assert_same(0, (int) $rows[7]['next_charge_at'], 'held until the staff settles it');
	pg_assert_true(in_array('renewal_unclear', array_column(array_filter($events), 'kind'), true));
}

function test_subscription_card_account_a_new_card_at_the_same_service()
{
	foreach (array('stripe', 'iyzico') as $driver) {
		$shop = subscription_card_move_test_shop(array('driver' => $driver, 'status' => 'past_due', 'retry_count' => '1'));
		$shop->to = $driver;
		$before = $shop->row;
		$page = $shop->page;
		$shop->io['call'] = function ($called, $operation, $row) use ($shop, $page) {
			$shop->calls[] = $called . ' ' . $operation . ' ' . $row['card_ref'];

			return ($operation === 'update_card') ? array('success' => false, 'unclear' => false, 'raw' => array('account' => 'other')) : $page;
		};

		$opened = pg_subscription_customer_action(17, 7, 'update_card', 'https://shop.example/account', $shop->io);
		pg_assert_same('redirect', $opened['result'], $driver);
		pg_assert_same($driver . ' new_card ', $shop->calls[1]);
		pg_assert_same($before, $shop->row);

		pg_assert_same('moved', pg_subscription_card_move_settle(7, $shop->io));
		$expected = array_merge($before, array('card_ref' => 'sealed:cus_New|pm_New', 'card_last4' => '4242'));
		$row = $shop->row;
		ksort($expected);
		ksort($row);
		pg_assert_same($expected, $row, 'date, status and tries stay');
		pg_assert_same($driver . ' > ' . $driver, $shop->events[1]['detail']);
		pg_assert_same(array(), array_values(array_filter($shop->calls, function ($call) { return strpos($call, 'subscription_cancel') !== false; })), 'the old card is not there to forget');
		pg_assert_same(null, pg_subscription_card_moved_from($shop->row, array_reverse($shop->events)), 'no other service');
	}
}

function test_subscription_card_account_no_new_card_while_a_charge_is_open()
{
	$shop = subscription_card_move_test_shop(array('driver' => 'stripe', 'next_charge_at' => '0'));
	$shop->to = 'stripe';
	$shop->page = array('success' => false, 'raw' => array('account' => 'other'));

	pg_assert_same('busy', pg_subscription_customer_action(17, 7, 'update_card', '', $shop->io)['result']);
	pg_assert_same(array(), $shop->events);
}

function test_subscription_card_account_both_services_say_it_for_the_card_page()
{
	$row = renewal_ask_test_row(array('return_url' => 'https://shop.example/', 'order' => array('id' => '501')));
	$http = renewal_ask_test_stripe(array('POST /v1/checkout/sessions' => subscription_card_account_test_missing()), $calls);
	pg_assert_true(pg_subscription_card_other_account(pg_payment_answer('update_card', pg_payment_stripe_update_card_with($row, payment_stripe_test_settings(), $http))));

	renewal_ask_test_iyzico(array('/v1/card-management/pages' => array('status' => 'failure', 'errorCode' => '3005', 'errorMessage' => 'x')));
	pg_assert_true(pg_subscription_card_other_account(pg_payment_answer('update_card', pg_payment_iyzico_update_card_with(array('card_ref' => 'ukey|ctok') + $row, renewal_ask_test_iyzico_settings()))));
}

function test_subscription_card_account_the_customer_and_the_staff_are_told()
{
	pg_assert_same('subscription_failed', pg_subscription_mail_action('card_unknown', 'active', 'active'));
	pg_assert_same('', pg_subscription_webhook_event('card_unknown', 'active', 'active'), 'no payment failed');
	pg_assert_true(pg_subscription_operator_event_label('card_unknown') !== '');
	pg_assert_true(pg_subscription_customer_event_label('card_unknown') !== '');
	pg_assert_same('New card saved', pg_subscription_operator_event_label('card_moved', 'stripe > stripe'));
	pg_assert_true(pg_subscription_operator_event_label('card_moved', 'iyzico > stripe') !== 'New card saved');
	pg_assert_contains('Stripe', pg_subscription_renewals_waiting_line(3, 'account', 'stripe'));
	pg_assert_true(mb_strlen(pg_subscription_renewals_waiting_line(100000, 'account', 'iyzico')) <= 250);
}
