<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for an order that completes while or after the shop moves to another
 * base currency (includes/fn/base_move_in_flight.php): a request that began
 * before the move, a payment asked before it and answered after it, and the
 * orders that keep what they have.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/base_move_in_flight.php');
require_once(PG_FUNCTIONS_DIR . '/includes/payments/callback.php');

// A shop that moved from USD to EUR at 0.8 on second 1000.
function base_move_in_flight_test_move(array $more = array())
{
	return $more + pg_base_move_record('USD', 'EUR', '0.80000000', 1000, array());
}

// A cart sent to pay 100.00.
function base_move_in_flight_test_cart(array $more = array())
{
	return $more + array('id' => '7', 'status' => 'incomplete', 'transaction_id' => 'pi_1', 'total' => '10000', 'charged_currency' => '');
}

function base_move_in_flight_test_message(array $more = array())
{
	return $more + array('success' => true, 'status' => 'paid', 'transaction_id' => 'pi_1', 'amount' => 10000, 'installments' => 0, 'raw' => array('currency' => 'USD'));
}

// A request that began before the move writes the old currency and the rate of the move.
function test_base_move_in_flight_request_before_the_move()
{
	$old = array('charged_currency' => 'USD', 'charged_rate' => '0.80000000');

	pg_assert_same($old, pg_base_move_request_values('', 'USD', base_move_in_flight_test_move(), 990));
	pg_assert_same($old, pg_base_move_request_values('', 'usd', base_move_in_flight_test_move(), 1001), 'between the move\'s opening and the save of the base');
	pg_assert_same($old, pg_base_move_request_values('', 'USD', base_move_in_flight_test_move(array('finished' => 1010)), 990), 'the job was faster than the payment service');
}

// A request of the new base, or of a shop that does not move, writes nothing.
function test_base_move_in_flight_request_of_the_new_base()
{
	pg_assert_same(array(), pg_base_move_request_values('', 'EUR', base_move_in_flight_test_move(), 1001));
	pg_assert_same(array(), pg_base_move_request_values('', 'USD', null, 1001), 'no move');
	pg_assert_same(array(), pg_base_move_request_values('', 'USD', base_move_in_flight_test_move(array('finished' => 1010)), 2000), 'an old move, and the base was set back by hand since');
	pg_assert_same(array(), pg_base_move_request_values('', '', base_move_in_flight_test_move(), 990), 'a shop without a base');
}

// An order that names its currency keeps it: a market's, or one the job wrote.
function test_base_move_in_flight_named_currency_stays()
{
	pg_assert_same(array(), pg_base_move_request_values('TRY', 'USD', base_move_in_flight_test_move(), 990));
	pg_assert_same(array(), pg_base_move_request_values('USD', 'USD', base_move_in_flight_test_move(), 990));
	pg_assert_same(array(), pg_base_move_asked_values('TRY', 'TRY', 'EUR', base_move_in_flight_test_move()));
	pg_assert_same(array(), pg_base_move_asked_values('TRY', 'USD', 'EUR', base_move_in_flight_test_move()), 'a payment of another currency is not its own');
}

// A payment asked before the move and answered after it says the order is in the old currency.
function test_base_move_in_flight_payment_asked_before()
{
	$old = array('charged_currency' => 'USD', 'charged_rate' => '0.80000000');

	pg_assert_same($old, pg_base_move_asked_values('', 'USD', 'EUR', base_move_in_flight_test_move()));
	pg_assert_same($old, pg_base_move_asked_values('', 'usd', 'EUR', base_move_in_flight_test_move(array('finished' => 1010))), 'a cart the job did not know of');
	pg_assert_same(array(), pg_base_move_asked_values('', 'EUR', 'EUR', base_move_in_flight_test_move()), 'asked after the move');
	pg_assert_same(array(), pg_base_move_asked_values('', 'GBP', 'EUR', base_move_in_flight_test_move()), 'neither currency');
	pg_assert_same(array(), pg_base_move_asked_values('', '', 'EUR', base_move_in_flight_test_move()), 'a payment that names none');
	pg_assert_same(array(), pg_base_move_asked_values('', 'USD', 'EUR', null), 'no move');
	pg_assert_same(array(), pg_base_move_asked_values('', 'USD', 'TRY', base_move_in_flight_test_move(array('finished' => 1010))), 'the base is neither: not this move');
}

// A cart the job took for one paying in the old currency, whose payment was asked in the new.
function test_base_move_in_flight_payment_asked_after()
{
	pg_assert_same(array('charged_currency' => 'EUR', 'charged_rate' => '1.00000000'), pg_base_move_asked_values('USD', 'EUR', 'EUR', base_move_in_flight_test_move()));
	pg_assert_same(array(), pg_base_move_asked_values('USD', 'USD', 'EUR', base_move_in_flight_test_move()), 'asked in the old one: as the job wrote it');
}

// The service's message completes a cart in the currency it was asked in.
function test_base_move_in_flight_message()
{
	$move = base_move_in_flight_test_move();
	$cart = base_move_in_flight_test_cart();
	$old = array('charged_currency' => 'USD', 'charged_rate' => '0.80000000');

	pg_assert_same(false, pg_payment_notify_matches_order(base_move_in_flight_test_message(), $cart, 'EUR'), 'read in the new base it is no payment of the order');
	pg_assert_same($old, pg_base_move_message_values(base_move_in_flight_test_message(), $cart, 'EUR', $move));

	foreach (array(
		'another amount' => array(array('amount' => 9999), array()),
		'another payment' => array(array('transaction_id' => 'pi_2'), array()),
		'not a payment taken' => array(array('status' => 'refunded'), array()),
		'not successful' => array(array('success' => false), array()),
		'a placed order' => array(array(), array('status' => 'complete')),
		'no currency' => array(array('raw' => array()), array()),
	) as $what => $case) {
		pg_assert_same(array(), pg_base_move_message_values(base_move_in_flight_test_message($case[0]), base_move_in_flight_test_cart($case[1]), 'EUR', $move), $what);
	}

	pg_assert_same(array(), pg_base_move_message_values(base_move_in_flight_test_message(), null, 'EUR', $move), 'no order');
}

// What a driver keeps for the visitor's return names the currency the payment was asked in.
function test_base_move_in_flight_state_currency()
{
	$state = array('payment_intent' => 'pi_1');

	pg_assert_same($state + array('currency' => 'USD'), pg_payment_state_currency($state, array('charged_currency' => ''), 'USD'));
	pg_assert_same($state + array('currency' => 'TRY'), pg_payment_state_currency($state, array('charged_currency' => 'TRY'), 'USD'), 'a market\'s order');
	pg_assert_same(array('currency' => 'USD'), pg_payment_state_currency(array('currency' => 'USD'), array('charged_currency' => ''), 'EUR'), 'a return that waits on keeps the first one');
	pg_assert_same(array(), pg_payment_state_currency(array(), array('charged_currency' => ''), 'USD'), 'nothing is waited for');
	pg_assert_same($state, pg_payment_state_currency($state, null, ''), 'no base');
	pg_assert_same(array(), pg_payment_return_currency(array('id' => 7, 'charged_currency' => ''), $state), 'a payment started before the state named one');
}
