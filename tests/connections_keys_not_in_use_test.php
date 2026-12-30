<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a payment service on Connections whose keys are saved while
 * nothing takes payments with them: its state, how the list counts it, that
 * no reader takes it for connected, and the next step it names.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/payments.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_registry.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/connections_screen.php');

function connections_keys_not_in_use_test_use($id, $keys, $chosen, $cards = true, $gateway = true, $card = 'pgset-payments')
{
	return array('id' => $id, 'label' => ($id === 'givex') ? 'Givex' : 'A & B', 'gateway' => $gateway, 'keys' => $keys, 'on' => $chosen && $cards, 'chosen' => $chosen, 'cards' => $cards, 'card' => $card);
}

function connections_keys_not_in_use_test_link($card, $place)
{
	return '<a href="#' . $card . '">' . h($place) . '</a>';
}

function test_connections_keys_not_in_use_state()
{
	$state = function ($keys, $chosen, $cards = true) {
		return pg_payment_uses_state(array(connections_keys_not_in_use_test_use('stripe', $keys, $chosen, $cards)));
	};

	pg_assert_same('connected', $state(true, true), 'chosen with keys');
	pg_assert_same('unused', $state(true, false), 'not chosen with keys');
	pg_assert_same('unused', $state(true, true, false), 'chosen with keys while cards are off');
	pg_assert_same('not_connected', $state(false, false), 'not chosen without keys');
	pg_assert_same('not_connected', $state(false, true), 'chosen without keys');
	pg_assert_same('not_connected', pg_payment_uses_state(array()), 'nothing to use');

	$checkout = connections_keys_not_in_use_test_use('paypal', true, false, true, false);
	$express = connections_keys_not_in_use_test_use('paypal_express', true, true, true, false);
	pg_assert_same('connected', pg_payment_uses_state(array($checkout, $express)), 'one of a page\'s two in use connects the page');
	pg_assert_same('unused', pg_payment_uses_state(array($checkout, connections_keys_not_in_use_test_use('paypal_express', false, true, true, false))), 'a switch without its keys does not');
}

function test_connections_keys_not_in_use_half_the_keys()
{
	$gateways = pg_payment_gateway_connections();

	foreach ($gateways as $id => $definition) {
		$stored = array_fill_keys(array_keys($definition['fields']), 'x');
		pg_assert_true(pg_payment_gateway_connected($definition, $stored), $id . ': every key');

		if (count($stored) < 2) {
			continue;
		}

		array_pop($stored);
		$use = connections_keys_not_in_use_test_use($id, pg_payment_gateway_connected($definition, $stored), false);
		pg_assert_same('not_connected', pg_payment_uses_state(array($use)), $id . ': half the keys are not a connection saved');
		pg_assert_same(array(), pg_payment_uses_next(array($use), 'connections_keys_not_in_use_test_link'), $id . ': and no next step is named');
	}

	$fields = pg_payment_fields('stripe');
	$half = array('values' => array(), 'secrets' => array('secret_key' => 'x'), 'secret_stored' => true, 'readable' => true, 'enabled' => false, 'exists' => true);
	pg_assert_false(pg_payment_driver_keys_complete($fields, $half), 'Stripe with its secret key alone');
}

function test_connections_keys_not_in_use_registry_rows()
{
	$payments = 0;

	foreach (pg_connections_registry() as $id => $row) {
		if ($row['group'] !== 'payments') {
			continue;
		}

		$payments++;
		pg_assert_same(array('pg_payment_connection_unused', $id), $row['state']['unused'] ?? null, $id . ' tells keys saved and not in use');

		$key = pg_connections_screen_reader_key($row['state']);
		$state = function ($ready, $unused) use ($row, $key) {
			return pg_connections_screen_state($row, array('readers' => array($key => $ready), 'unused' => array($key => $unused)));
		};
		pg_assert_same('connected', $state(true, false), $id . ' takes payments');
		pg_assert_same('unused', $state(false, true), $id . ' has its keys only');
		pg_assert_same('not_connected', $state(false, false), $id . ' has neither');
	}

	pg_assert_same(12, $payments, 'every payment service');
	pg_assert_same('not_connected', pg_connections_screen_state(array('state' => array('kind' => 'reader', 'function' => 'x')), array()), 'a row without the second reader is as it was');
}

function test_connections_keys_not_in_use_list()
{
	$rows = array(
		'a' => array('group' => 'payments', 'state' => 'not_connected'),
		'b' => array('group' => 'payments', 'state' => 'unused'),
		'c' => array('group' => 'payments', 'state' => 'connected'),
	);

	pg_assert_same(array('payments' => array('c', 'b', 'a')), pg_connections_screen_order($rows, array('payments')), 'after the connected, before the not connected');
	pg_assert_same('not_connected', pg_connections_screen_filter_of('unused'), 'the filter does not list it as connected');

	$counts = pg_connections_screen_counts($rows);
	pg_assert_same(array(1, 2), array($counts['connected'], $counts['not_connected']), 'nor does its count');
	pg_assert_same('manage', pg_connections_screen_action('unused'), 'its keys are there, so nothing is left to connect');
	pg_assert_same(3, pg_connections_screen_fold_at(array('connected', 'connected', 'unused', 'not_connected', 'not_connected')), 'it is not folded away');
	pg_assert_false(pg_connections_back_due(array('card' => 'x'), 'saved', 'unused'), 'a save stays on the page, where the next step is');
}

function test_connections_keys_not_in_use_next_step()
{
	$next = function ($uses, $only = '') {
		return pg_payment_uses_next($uses, 'connections_keys_not_in_use_test_link', $only);
	};
	$payments = '<a href="#pgset-payments">Site Settings › Ecommerce › Payment Methods</a>';

	pg_assert_same(array('Choose A &amp; B as the payment gateway in ' . $payments . ' to take card payments.'), $next(array(connections_keys_not_in_use_test_use('stripe', true, false))), 'a gateway is chosen');
	pg_assert_same(array('Switch on Cards in ' . $payments . ' to take card payments.'), $next(array(connections_keys_not_in_use_test_use('stripe', true, true, false))), 'a chosen one waits for the card method');
	pg_assert_same(array('Switch on Cards and choose A &amp; B as the payment gateway in ' . $payments . ' to take card payments.'), $next(array(connections_keys_not_in_use_test_use('stripe', true, false, false))), 'or for both');
	pg_assert_same(array(), $next(array(connections_keys_not_in_use_test_use('stripe', true, true))), 'in use: nothing');

	$method = connections_keys_not_in_use_test_use('paytr', true, false, true, false);
	pg_assert_same(array('Switch on A &amp; B in ' . $payments . ' to offer it at checkout.'), $next(array($method)), 'a way to pay of its own is switched on, not chosen as the gateway');
	pg_assert_same(array('Switch on Givex in <a href="#pgset-giftcards">Site Settings › Ecommerce › Gift cards</a> to offer it at checkout.'), $next(array(connections_keys_not_in_use_test_use('givex', true, false, true, false, 'pgset-giftcards'))), 'Givex on its own card');

	$iyzico = array(connections_keys_not_in_use_test_use('iyzico', true, false), connections_keys_not_in_use_test_use('pay_with_iyzico', true, false, true, false));
	pg_assert_same(1, count($next($iyzico)), 'one step for iyzico\'s one set of keys');
	$iyzico[1]['on'] = true;
	pg_assert_same(array(), $next($iyzico), 'Pay with iyzico uses them');

	$paypal = array(connections_keys_not_in_use_test_use('paypal', true, true, true, false), connections_keys_not_in_use_test_use('paypal_express', true, false, true, false));
	pg_assert_same(array(), $next($paypal), 'PayPal\'s page is in use');
	pg_assert_same(1, count($next($paypal, 'paypal_express')), 'yet the keys just saved name their own step');
	pg_assert_same(array(), $next($paypal, 'paypal'), 'and the ones in use none');
}
