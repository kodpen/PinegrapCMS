<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A customer of the storefront API whose cart is closed by a charge that got
 * no answer from a service nobody can ask: they start another cart, which
 * their calls open from then on, its answers name the payment that waits, and
 * the order itself stays as it is.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _storefront_cart_waiting_run()
{
	static $answers = null;

	if ($answers === null) {
		$answers = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/storefront_cart_waiting_run.php')), true);
	}

	pg_assert_true(is_array($answers), 'the helper answered');

	return $answers;
}

function test_storefront_cart_waiting_start_opens_a_new_cart()
{
	$got = _storefront_cart_waiting_run();

	pg_assert_same(array(201, 6), array_slice($got['post'], 0, 2), 'a new cart, not the older one the customer left');
	pg_assert_same(array(200, 6, 6), array($got['post again'][0][0], $got['post again'][0][1], $got['post again'][1]), 'one, however often it is asked for');

	foreach (array('read after', 'line after', 'read with a line', 'marked changed later') as $call) {
		pg_assert_same(array(200, 6), array_slice($got[$call], 0, 2), $call);
	}

	pg_assert_true($got['marked untouched'], 'the order, its lines and its lock');
	pg_assert_same(array(200, 2, 1), $got['another cart in use'], 'a cart used since the charge is the customer\'s, as on the website');
	pg_assert_same(array(201, 7, array(null, 12990)), $got['second'], 'two payments wait: the newest first, an amount nobody kept is not guessed');
}

function test_storefront_cart_waiting_only_the_start_opens_it()
{
	$got = _storefront_cart_waiting_run();

	pg_assert_same(array(array(409, 'cart_being_paid'), 5), $got['read before'], 'a read starts none');
	pg_assert_same(array(array(409, 'cart_being_paid'), 5), $got['line before'], 'nor does a line');

	foreach (array('may still run' => 'the charge was sent four minutes ago', 'can be asked' => 'the service can be asked') as $case => $why) {
		pg_assert_same(array(array(409, 'cart_being_paid'), array(409, 'cart_being_paid'), 5), $got[$case], $why);
	}
}

function test_storefront_cart_waiting_payment_is_told_to_its_customer_alone()
{
	$got = _storefront_cart_waiting_run();

	pg_assert_same(array(array(
		'message'      => 'No answer came from the payment service, so your payment may have been taken. Please do not pay again before the store has checked it.',
		'sent_at'      => gmdate('Y-m-d\TH:i:s\Z', $got['at']),
		'sent_at_unix' => $got['at'],
		'amount'       => 12990,
		'currency'     => 'EUR',
		'lines'        => array(array('name' => 'Chair', 'quantity' => 2), array('name' => 'GONE', 'quantity' => 1)),
	)), $got['post'][2], 'without the line saved for later');
	pg_assert_same($got['post'][2], $got['read with a line'][2]);

	pg_assert_same(array(array(409, 'cart_being_paid'), array(409, 'cart_being_paid')), $got['guest of the marked cart']);
	pg_assert_same(array(array(200, 4, array()), array(201, 6, array())), $got['other guest']);
	pg_assert_same(array(201, 7, array()), $got['other account']);
}

function test_storefront_cart_waiting_ends_when_the_store_has_checked()
{
	$got = _storefront_cart_waiting_run();

	pg_assert_same(array(200, 1, array()), $got['mark off, new one empty'], 'the website opens the newest cart with a product');
	pg_assert_same(array(200, 6, array()), $got['mark off, new one filled']);
}

function test_storefront_cart_waiting_with_both_tokens()
{
	$got = _storefront_cart_waiting_run();

	pg_assert_same(array(200, 4, 1), array($got['guest cart joins'][0], $got['guest cart joins'][1], count($got['guest cart joins'][2])), 'the guest\'s cart becomes the customer\'s new one');
	pg_assert_same(array(6, 0), $got['empty guest cart'], 'an empty one gives way, as it does to the customer\'s own');
}
