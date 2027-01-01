<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the folder access of a subscription the store charges itself
 * (includes/fn/subscription_folder_access.php): it ends with the
 * subscription, on every road to the end, unless all was paid or something
 * else the buyer bought gives the folder.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/clock_turn.php');

function _subscription_folder_access_run()
{
	static $result = null;

	if ($result === null) {
		$output = pg_test_in_one(PG_TEST_ONE_DAY, function () {
			return (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/subscription_folder_access_run.php') . ' 2>&1');
		});
		$parts = explode('@@RESULT@@', $output);
		$result = (count($parts) === 2) ? json_decode($parts[1], true) : null;

		if (!is_array($result) || (trim($parts[0]) !== '')) {
			throw new Exception('The helper failed: ' . $output);
		}
	}

	return $result;
}

// Each story: its name => the folders after it ('' without an end, days left,
// false closed).
function _subscription_folder_access_check(array $stories)
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = _subscription_folder_access_run();

	foreach ($stories as $story => $expected) {
		pg_assert_same($expected[0], $run[$story]['status'], $story . ': the status');
		pg_assert_same($expected[1], $run[$story]['open'], $story . ': the folders');
	}
}

function test_subscription_folder_access_ends_on_every_road()
{
	$closed = array('ended', array(20 => false));
	_subscription_folder_access_check(array('cancelled' => $closed, 'ladder' => $closed, 'hold' => $closed, 'at_once' => $closed, 'payments_left' => $closed));

	if (extension_loaded('pdo_sqlite')) {
		$run = _subscription_folder_access_run();
		pg_assert_same(array(1, 0), array($run['cancelled']['ended'], $run['cancelled']['again']), 'the job ends it once');

		foreach (array('cancelled', 'ladder', 'hold', 'at_once') as $story) {
			pg_assert_same(array('Private folder access granted by order #105 taken back.'), $run[$story]['log'], $story . ': told once');
		}
	}
}

function test_subscription_folder_access_ends_with_the_paid_period_after_a_skip()
{
	$runs = array('cancelled', array(20 => ''));
	_subscription_folder_access_check(array(
		'skip_day_gone'  => array('ended', array(20 => -2)),
		'skip_day_ahead' => array('cancelled', array(20 => 2)),
		'skip_back'      => $runs,
		'skip_renewed'   => $runs,
	));
}

function test_subscription_folder_access_stays_while_it_has_not_ended()
{
	_subscription_folder_access_check(array(
		'paused'         => array('paused', array(20 => '')),
		'first_failure'  => array('past_due', array(20 => '')),
		'cancelled_runs' => array('cancelled', array(20 => '')),
		'stale'          => array('past_due', array(20 => '')),
	));
}

function test_subscription_folder_access_paid_in_full_closes_nothing()
{
	_subscription_folder_access_check(array('last_payment' => array('ended', array(20 => '')), 'paid_in_full' => array('ended', array(20 => '')),
		'beside_paid_in_full' => array('ended', array(20 => ''))));
}

function test_subscription_folder_access_paid_in_full_goes_on_counting()
{
	_subscription_folder_access_check(array(
		'refund_beside_paid_in_full' => array('ended', array(20 => '')),
		'refund_beside_ended'        => array('ended', array()), // a refund removes the row
		'end_beside_paid_before'     => array('ended', array(20 => '')),
	));
}

function test_subscription_folder_access_leaves_what_other_purchases_give()
{
	_subscription_folder_access_check(array(
		'other_order'             => array('ended', array(20 => '')),
		'other_days'              => array('ended', array(20 => 29)),
		'other_cancelled'         => array('ended', array(20 => false)),
		'same_order'              => array('ended', array(20 => '')),
		'same_order_other_folder' => array('ended', array(20 => false, 30 => '')),
	));

	if (extension_loaded('pdo_sqlite')) {
		pg_assert_same(array(array(20 => ''), array(20 => false)), _subscription_folder_access_run()['two'], 'two subscriptions: with the second');
	}
}

function test_subscription_folder_access_leaves_what_is_not_its_own()
{
	_subscription_folder_access_check(array(
		'edit_rights'      => array('ended', array(20 => '')),
		'store_folder'     => array('ended', array(90 => '')),
		'orders_cancelled' => array('ended', array(20 => '')),
	));

	if (extension_loaded('pdo_sqlite')) {
		$days = _subscription_folder_access_run()['with_days'];
		pg_assert_true($days['open'][20] > 0, 'days bought run out on their own');
		pg_assert_same(array(), $days['log']);
	}
}

function test_subscription_folder_access_closes_with_the_move_alone()
{
	_subscription_folder_access_check(array('ended_row' => array('ended', array(20 => ''))));
}

// The order's page says that the access has ended, not "Download now".
function test_subscription_folder_access_that_ended_is_told_on_the_order()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = _subscription_folder_access_run();

	pg_assert_same(array(), $run['over_running']);
	pg_assert_same(array(20), $run['over'], 'the folder of the subscription, not the other one of the order');
	pg_assert_same(array(), $run['over_beside_another'], 'another line of the order still sells it');
	pg_assert_same(array(20), $run['over_profile'], 'a recurring profile that ended');
}

function test_subscription_folder_access_is_given_again_by_a_purchase()
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = _subscription_folder_access_run();

	pg_assert_same(array(20 => ''), $run['again'], 'a new subscription');
	pg_assert_same(array(20 => false), $run['again_ended'], 'which ends in its turn');
	pg_assert_same(array(20 => ''), $run['paid_after'], 'a payment that came after the end');
	pg_assert_same(array(0, array(20 => false)), $run['restored'], 'an order given back opens nothing that ended');
	pg_assert_same(array(1, array(20 => '')), $run['restored_running']);
	pg_assert_same(array(0, array()), $run['restored_profile_ended'], 'nor what ended with its recurring profile');
	pg_assert_same(array(1, array(20 => '')), $run['restored_profile_running']);
}
