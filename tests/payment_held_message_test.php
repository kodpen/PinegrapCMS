<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Stripe's message about a held payment (Transaction Type
 * "Authorize") at payment_callback.php: one order however often the message
 * comes and whoever is first, the message or the shopper, and no order for an
 * amount or a currency that is not the order's.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/payment_stripe_webhook_test.php');
require_once(__DIR__ . '/helpers/payment_message_scene.php');

use PaymentMessageScene\Scene;

function payment_held_message_test_start($changes = array())
{
	PaymentMessageScene\start(array_merge(array('id' => '438', 'order_number' => '', 'status' => 'incomplete', 'transaction_id' => 'pi_3Abc', 'total' => '4714', 'reference_code' => 'AB12CD34EF', 'payment_method' => 'Credit/Debit Card', 'paid_at' => '0'), $changes));
}

function payment_held_message_test_body($changes = array())
{
	return payment_stripe_webhook_test_event('payment_intent.amount_capturable_updated', payment_stripe_webhook_test_intent(array_merge(array(
		'amount_received'   => 0,
		'amount_capturable' => 4714,
		'status'            => 'requires_capture',
	), $changes)));
}

function test_payment_held_message_twice_places_one_order()
{
	payment_held_message_test_start();

	pg_assert_same(array('http' => 200, 'status' => 'completed'), PaymentMessageScene\send(payment_held_message_test_body()));
	pg_assert_same('complete', Scene::$order['status']);
	$log = Scene::$log;
	pg_assert_true($log !== array(), 'the Site Log tells it');

	pg_assert_same(array('http' => 200, 'status' => 'nothing'), PaymentMessageScene\send(payment_held_message_test_body()));
	pg_assert_same(1, Scene::$placed);
	pg_assert_same(1, Scene::$asked, 'the second one does not ask for the completion');
	pg_assert_same($log, Scene::$log, 'nor writes a line');
	pg_assert_same(array(), Scene::$alerts);
}

// The shopper comes back at the very moment of the message.
function test_payment_held_message_beside_the_return_places_one_order()
{
	foreach (array('while_waiting' => 0, 'before_completion' => 1) as $moment => $asked) {
		payment_held_message_test_start();
		Scene::${$moment} = function () {
			PaymentMessageScene\place('pi_3Abc');
		};

		pg_assert_same(array('http' => 200, 'status' => 'nothing'), PaymentMessageScene\send(payment_held_message_test_body()), $moment);
		pg_assert_same(1, Scene::$placed, $moment);
		pg_assert_same($asked, Scene::$asked, $moment);
		pg_assert_same(array(), Scene::$log, $moment);
		pg_assert_same(array(), Scene::$alerts, $moment);
	}

	// The return still holds the order: Stripe sends the message again.
	payment_held_message_test_start();
	Scene::$lock = false;
	pg_assert_same(array('http' => 503, 'status' => 'busy'), PaymentMessageScene\send(payment_held_message_test_body()));
	pg_assert_same(0, Scene::$placed);
}

// The order keeps the payment's id from before it is taken, so the id alone
// says nothing.
function test_payment_held_message_that_does_not_match_places_no_order()
{
	$cases = array(
		'another amount'     => array(array('amount' => 4700, 'amount_capturable' => 4700), 'alerted', 1),
		'a part held'        => array(array('amount_capturable' => 4700), 'alerted', 1),
		'another currency'   => array(array('currency' => 'usd'), 'alerted', 1),
		'not approved'       => array(array('status' => 'requires_action', 'amount_capturable' => 0), 'ignored', 0),
		'captured in part'   => array(array('amount_received' => 1000, 'amount_capturable' => 3714), 'ignored', 0),
	);

	foreach ($cases as $case => $expected) {
		payment_held_message_test_start();

		pg_assert_same(array('http' => 200, 'status' => $expected[1]), PaymentMessageScene\send(payment_held_message_test_body($expected[0])), $case);
		pg_assert_same('incomplete', Scene::$order['status'], $case);
		pg_assert_same(0, Scene::$asked, $case);
		pg_assert_same($expected[2], count(Scene::$alerts), $case);
	}
}
