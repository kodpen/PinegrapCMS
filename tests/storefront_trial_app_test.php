<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the application that tries a card payment over the storefront API
 * (tools/storefront_trial_app.php): the addresses it takes, the host it
 * answers, how it reads an answer, and that the key is in nothing it says.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(dirname(__DIR__) . '/tools/storefront_trial_app.php');

function test_storefront_trial_origin_reads_an_address_one_way()
{
	pg_assert_same('https://front.example', storefront_trial_origin('HTTPS://Front.Example:443/cart?c=1'));
	pg_assert_same('http://127.0.0.1:8090', storefront_trial_origin('http://127.0.0.1:8090'));

	foreach (array('', null, array(), 'front.example', 'ftp://front.example', 'https://a@front.example', "https://front.example/\nx", 'https://front.example;x', 'javascript:alert(1)') as $address) {
		pg_assert_same('', storefront_trial_origin($address), json_encode($address));
	}
}

function test_storefront_trial_settings_want_https_and_never_answer_the_key()
{
	$env = array('STOREFRONT_API' => 'https://shop.example/pinegrap/integration.php/', 'STOREFRONT_KEY' => 'pg_live_key', 'STOREFRONT_SECRET' => 'the-secret', 'STOREFRONT_ADDRESS' => 'https://front.example/', 'STOREFRONT_PASSWORD' => 'a-password-of-24-letters');
	$settings = storefront_trial_settings($env);

	pg_assert_same(array('api' => 'https://shop.example/pinegrap/integration.php', 'address' => 'https://front.example', 'errors' => array()), $settings);
	pg_assert_same(array(), storefront_trial_settings(array('STOREFRONT_ADDRESS' => 'http://localhost:8099') + $env)['errors']);

	foreach (array(
		array('STOREFRONT_API' => 'http://shop.example/pinegrap/integration.php'),
		array('STOREFRONT_API' => 'https://shop.example/integration.php?x=1'),
		array('STOREFRONT_ADDRESS' => 'http://front.example'),
		array('STOREFRONT_ADDRESS' => ''),
		array('STOREFRONT_ADDRESS' => 'http://127.0.0.1:8090'),
		array('STOREFRONT_KEY' => ''),
		array('STOREFRONT_KEY' => "pg_live_key\n"),
		array('STOREFRONT_SECRET' => ''),
		array('STOREFRONT_PASSWORD' => ''),
		array('STOREFRONT_PASSWORD' => 'fifteen-letters'),
	) as $wrong) {
		$errors = storefront_trial_settings($wrong + $env)['errors'];

		pg_assert_same(1, count($errors), key($wrong));
		pg_assert_same(false, strpos($errors[0], 'the-secret') || strpos($errors[0], 'pg_live_key') || strpos($errors[0], 'fifteen-letters'));
	}
}

function test_storefront_trial_check_names_what_is_wrong_and_no_value()
{
	$right = array('STOREFRONT_API' => 'https://shop.example/pinegrap/integration.php', 'STOREFRONT_KEY' => 'pg_live_key', 'STOREFRONT_SECRET' => 'the-secret', 'STOREFRONT_ADDRESS' => 'https://front.example', 'STOREFRONT_PASSWORD' => 'a-password-of-24-letters');

	foreach (array(array(0, array()), array(1, array('STOREFRONT_KEY' => 'pg live key', 'STOREFRONT_PASSWORD' => 'short-one'))) as $case) {
		$command = '';

		foreach ($case[1] + $right as $name => $value) {
			$command .= $name . '=' . escapeshellarg($value) . ' ';
		}

		$said = array();
		exec($command . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(dirname(__DIR__) . '/tools/storefront_trial_app.php') . ' --check 2>&1', $said, $code);
		$said = implode("\n", $said);

		pg_assert_same($case[0], $code, $said);
		pg_assert_same(count($case[1]), substr_count($said, 'STOREFRONT_'), $said);

		foreach ($case[1] + $right as $value) {
			pg_assert_same(false, strpos($said, $value), $said);
		}
	}
}

function test_storefront_trial_answers_its_own_host_alone()
{
	pg_assert_same(true, storefront_trial_host_known('Front.example', 'https://front.example'));
	pg_assert_same(true, storefront_trial_host_known('127.0.0.1:8090', 'http://127.0.0.1:8090'));

	foreach (array('', null, 'other.example', '127.0.0.1:8090', 'front.example:8443', 'x@front.example', 'front.example/x', 'front.example.other.example') as $host) {
		pg_assert_same(false, storefront_trial_host_known($host, 'https://front.example'), json_encode($host));
	}
}

function test_storefront_trial_password_is_tried_five_times_a_minute()
{
	$kept = '';

	foreach (array(1000, 1000, 1010, 1030, 1059) as $now) {
		list($taken, $kept) = storefront_trial_try($kept, $now);
		pg_assert_same(true, $taken, $kept);
	}

	foreach (array(1059, 1059, 1059) as $now) {
		list($taken, $kept) = storefront_trial_try($kept, $now);
		pg_assert_same(array(false, '1000,6'), array($taken, $kept));
	}

	pg_assert_same(array(true, '1060,1'), storefront_trial_try($kept, 1060));
	pg_assert_same(array(true, '900,1'), storefront_trial_try($kept, 900), 'a clock put back locks nobody out');
}

function test_storefront_trial_another_password_ends_a_visit()
{
	pg_assert_same(storefront_trial_pass('mark', 'one'), storefront_trial_pass('mark', 'one'));
	pg_assert_same(false, storefront_trial_pass('mark', 'one') === storefront_trial_pass('mark', 'two'));
}

function test_storefront_trial_state_of_each_answer()
{
	$code = function ($name) {
		return array('error' => array('code' => $name));
	};

	foreach (array(
		array('placed', 201, array('order_number' => 1001)),
		array('placed', 410, array('error' => array('code' => 'cart_closed', 'order_number' => 8123))),
		array('closed', 410, $code('cart_closed')),
		array('bank', 202, array('next_action' => array())),
		array('waiting', 409, $code('cart_being_paid')),
		array('open', 200, array('id' => 1)),
		array('refused', 402, $code('payment_declined')),
		array('refused', 409, $code('payment_unclear')),
		array('refused', 410, $code('gone')),
		array('lost', 500, array()),
		array('lost', 0, array()),
	) as $case) {
		pg_assert_same($case[0], storefront_trial_state($case[1], $case[2]), $case[1] . ' ' . json_encode($case[2]));
	}
}

function test_storefront_trial_arrival_takes_what_needs_no_day_first()
{
	$custom = array('id' => 2, 'custom' => true);

	pg_assert_same(array(), storefront_trial_arrival(array(), '2026-01-08'));
	pg_assert_same(array('arrival_date_id' => 1), storefront_trial_arrival(array($custom, array('id' => 1, 'custom' => false)), '2026-01-08'));
	pg_assert_same(array('arrival_date_id' => 2, 'arrival_date' => '2026-01-08'), storefront_trial_arrival(array($custom), '2026-01-08'));
}

function test_storefront_trial_shows_a_refusal_escaped()
{
	$call = array('status' => 402, 'code' => 'payment_declined', 'field' => '', 'message' => '<b>no</b>');

	pg_assert_same('', storefront_trial_refusal(array()));
	pg_assert_same('', storefront_trial_refusal(array($call, array('status' => 200) + $call)));
	pg_assert_same(true, strpos(storefront_trial_refusal(array($call)), '&lt;b&gt;no&lt;/b&gt;') !== false);
}
