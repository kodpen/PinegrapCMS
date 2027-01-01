<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the folder access of a subscription changed to another product
 * (includes/fn/subscription_folder_access_change.php): the old product's
 * folder closes at the first renewal charged with the new one, unless the new
 * product or something else the buyer bought gives it. And of one that skips a
 * delivery (includes/fn/subscription_folder_access_skip.php): the folder ends
 * with the day left out and opens again with the next paid renewal.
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

function _subscription_changed_access_run()
{
	static $result = null;

	if ($result === null) {
		$output = pg_test_in_one(PG_TEST_ONE_DAY, function () {
			return (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/subscription_changed_access_run.php') . ' 2>&1');
		});
		$parts = explode('@@RESULT@@', $output);
		$result = (count($parts) === 2) ? json_decode($parts[1], true) : null;

		if (!is_array($result) || (trim($parts[0]) !== '')) {
			throw new Exception('The helper failed: ' . $output);
		}
	}

	return $result;
}

// Each story: its name => what it left ('' a folder without an end, a number
// the days left, false closed).
function _subscription_changed_access_check(array $stories)
{
	if (!extension_loaded('pdo_sqlite')) {
		return;
	}

	$run = _subscription_changed_access_run();

	foreach ($stories as $story => $expected) {
		if ($story === 'skips') {
			foreach ($expected as $skip => $left) {
				pg_assert_same($left, $run['skips'][$skip], 'skip: ' . $skip);
			}

			continue;
		}

		pg_assert_same($expected, $run[$story], $story);
	}
}

function test_subscription_changed_access_closes_at_the_first_charge()
{
	_subscription_changed_access_check(array(
		'higher'  => array('changed' => array(20 => ''), 'charged' => array(20 => false, 30 => ''), 'events' => array('Basic'),
			'log' => array('Private folder access granted by order #105 taken back.')),
		'lower'   => array('changed' => array(30 => ''), 'charged' => array(20 => '', 30 => false), 'events' => array('Full'),
			'log' => array('Private folder access granted by order #105 taken back.')),
		'nothing' => array('changed' => array(20 => ''), 'charged' => array(20 => false), 'events' => array('Basic'),
			'log' => array('Private folder access granted by order #105 taken back.')),
	));
}

function test_subscription_changed_access_stays_when_the_new_product_gives_it()
{
	_subscription_changed_access_check(array(
		'same_folder'      => array(array(20 => ''), array()),
		// The access without an end is over; the days of the new product are not.
		'same_folder_days' => array(array(20 => 30), array('Basic')),
	));
}

function test_subscription_changed_access_leaves_what_other_purchases_give()
{
	_subscription_changed_access_check(array(
		'bought_too'           => array(20 => '', 30 => ''),
		'bought_too_cancelled' => array(30 => ''),
		'bought_days'          => array(20 => 30, 30 => ''),
		'two'                  => array(array(20 => '', 30 => ''), array(20 => false, 30 => '')),
	));
}

function test_subscription_changed_access_leaves_what_is_not_its_own()
{
	_subscription_changed_access_check(array(
		'days'        => array(20 => 30, 30 => ''),
		'everybody'   => array(30 => '', 90 => ''),
		'edit_rights' => array(20 => '', 30 => ''),
		'quantity'    => array(array(20 => ''), array()),
	));
}

function test_subscription_changed_access_waits_for_a_paid_charge()
{
	_subscription_changed_access_check(array(
		'failed'        => array(20 => ''),
		'failed_paid'   => array(20 => false, 30 => ''),
		'no_order'      => array(20 => ''),
		'no_order_next' => array(20 => false, 30 => ''),
	));
}

function test_subscription_changed_access_follows_every_change()
{
	_subscription_changed_access_check(array(
		'twice'         => array(20 => false, 40 => ''),
		'back_before'   => array(array(20 => ''), array()),
		'back_after'    => array(20 => '', 30 => false),
		'back_after_on' => array(array(20 => false, 30 => false, 40 => ''), array('Basic', 'Full', 'Basic')),
	));
}

function test_subscription_changed_access_closes_once()
{
	_subscription_changed_access_check(array(
		'by_hand'      => array(array(20 => '', 30 => ''), array('Basic')),
		'kept_by_hand' => array(array(20 => '', 30 => ''), array(20 => false, 30 => ''), array(20 => '', 30 => '')),
	));
}

function test_subscription_changed_access_at_the_end()
{
	_subscription_changed_access_check(array(
		'ended'           => array(20 => false, 30 => false),
		'ended_uncharged' => array(20 => false),
	));
}

function test_subscription_changed_access_of_a_cancelled_or_restored_order()
{
	_subscription_changed_access_check(array(
		'cancelled'       => array(20 => false, 30 => ''),
		'restored'        => array(0, array(20 => false, 30 => '')),
		'restored_before' => array(1, array(20 => '')),
		'new_cancelled'   => array(20 => false),
	));
}

// The question before the change names exactly what the next charge closes.
function test_subscription_changed_access_is_asked_about_before()
{
	_subscription_changed_access_check(array('asked' => array(
		'higher'           => array('Product 1'),
		'lower'            => array('Product 2'),
		'nothing'          => array('Product 1'),
		'same_folder'      => array(),
		'same_days'        => array(),
		'same'             => array(),
		'days'             => array(),
		'everybody'        => array(),
		'no_folder'        => array(),
		'bought_too'       => array(),
		'bought_days'      => array(),
		'bought_days_over' => array('Product 1'),
		'edit_rights'      => array(),
		'closed'           => array(),
		'above'            => array(),
		'public'           => array(),
		'staff'            => array(),
		'cancelled'        => array(),
		'renewed'          => array('Product 1'),
		'twice'            => array('Product 1'),
		'back'             => array(),
		'after_charge'     => array('Product 2'),
		'kept_then'        => array('Product 2'),
		'paused_past'      => array('Product 1'),
	)));
}

function test_subscription_changed_access_has_one_sentence()
{
	$all = function ($product) {
		return 'The access that comes with ' . $product . ' ends with each one\'s next payment, unless something else the customer bought gives it.';
	};

	_subscription_changed_access_check(array(
		'sentence'     => array('The access that comes with Product 1 ends with the next payment.', '', ''),
		'sentence_all' => array($all('Product 1'), $all('Product 2'), '', '', '', '', '', ''),
	));
}

function test_subscription_skipped_access_ends_with_the_paid_period()
{
	_subscription_changed_access_check(array('skips' => array(
		// What the question says; skipped; the day after; paid; skipped again.
		'plain'           => array(array(1 => 10), array(20 => 10), array(20 => -1), array(20 => ''), array(20 => 10)),
		'plain_events'    => array(),
		'back'            => array(20 => ''),
		'back_shortened'  => array(20 => 3),
		'back_closed'     => array(20 => false),
		'bought_too'      => array(array(), array(20 => ''), array(20 => 10)),
		'bought_too_late' => array(array(20 => ''), array(20 => -1)),
		'bought_days'     => array(array(1 => 30), array(20 => 30)),
		'bought_days_less' => array(array(1 => 40), array(20 => 40)),
		'bought_then'     => array(array(20 => ''), array(20 => -1)),
		'two'             => array(array(), array(1 => 10, 2 => 10), array(20 => ''), array(20 => 12), array(20 => '')),
		'edit_rights'     => array(20 => ''),
		'days'            => array(array(), array(20 => 30)),
		'everybody'       => array(90 => ''),
		'ended_before'    => array(20 => false),
		'ended_on_the_day' => array(20 => false),
		'ended_after'     => array(20 => -1),
		'hand_ended'      => array(20 => ''),
		'hand_told'       => array(),
		'hand_changed'    => array(20 => '', 30 => ''),
		'changed_sentence' => 'The access that comes with Product 1 ends on DAY, the day of the skipped delivery, and does not open again.',
		'changed_same_sentence' => '',
		'changed'         => array(array(20 => 10), array(20 => -1, 30 => ''), array()),
		'left_before'     => array(20 => '', 30 => 10),
		'restored_before' => array(array(), 1, array(20 => 10)),
		'restored_after'  => array(array(), 0, array()),
		'failed'          => array(array(20 => -1), array(20 => '')),
		'no_order'        => array(20 => ''),
		'no_order_changed' => array(20 => -1),
		// Before the day; after it; another customer; another folder; paused;
		// changed to a product that will not open it.
		'told'            => array(
			'',
			'Your access to this page ended on YESTERDAY, as a delivery of your subscription was skipped. It opens again with the next payment, on NEXT.',
			'',
			'',
			'Your access to this page ended on YESTERDAY, as a delivery of your subscription was skipped. It opens again with the next payment.',
			'',
		),
	)));
}

// My Account, the Subscriptions screen, "Skip or change for a product" and the
// assistant's card read the same function.
function test_subscription_changed_access_sentence_stands_in_every_question()
{
	foreach (array('includes/fn/subscription_change_account.php', 'includes/fn/subscription_bulk.php', 'includes/workspace/change_subscription.php') as $file) {
		pg_assert_contains('pg_subscription_change_ends_text(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}

	pg_assert_contains("h(\$form['ends'])", (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_subscription.php'));
	pg_assert_contains('pg_subscription_change_ends_all_text(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_subscriptions.php'));
}
