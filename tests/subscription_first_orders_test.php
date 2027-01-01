<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The first order of a running subscription is what each renewal copies its
 * buyer and its address from: no retention rule anonymises it, and its
 * recipient is not replaced by another person's erasure. The queries run over
 * SQLite (helpers/privacy_gift_recipients_run.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_retention.php');

/**
 * A grandparent's delivered order with one line to the person, and a
 * subscription that began with it.
 *
 * @param array $subscription laid over the running one
 * @param array $book         address_book rows
 * @param array $line         laid over the order's line
 * @return array the run's answer
 */
function _subscription_first_orders_run(array $subscription = array(), array $book = array(), array $line = array())
{
	$to = array('first_name' => 'Mia', 'last_name' => 'Parent', 'address_1' => '9 School Rd', 'city' => 'Austin', 'state' => 'TX', 'zip_code' => '78702', 'country' => 'US');
	$in = json_encode(array(
		'scope'        => array('names' => array('Mia Parent')),
		'contacts'     => array(array('id' => 7, 'first_name' => 'Mia', 'last_name' => 'Parent', 'home_address_1' => '9 School Rd', 'home_city' => 'Austin', 'home_state' => 'TX', 'home_zip_code' => '78702', 'home_country' => 'US')),
		'ticked'       => array(511),
		'first_orders' => array(51, 52),
		'tables'       => array(
			'orders'                    => array(array('id' => 51, 'order_number' => '1051', 'status' => 'complete')),
			'ship_tos'                  => array(array('id' => 511, 'order_id' => 51) + $to),
			'order_items'               => array($line + array('id' => 5, 'order_id' => 51, 'ship_to_id' => 511, 'quantity' => 1, 'show_shipped_quantity' => 1, 'shipped_quantity' => 1)),
			'shipping_tracking_numbers' => array(array('id' => 1, 'order_id' => 51, 'ship_to_id' => 511, 'number' => 'T1', 'status' => 'delivered')),
			'address_book'              => $book,
			'subscriptions'             => array($subscription + array('id' => 1, 'user_id' => 3, 'order_id' => 51, 'order_item_id' => 5, 'status' => 'active')),
		),
	));
	$file = tempnam(sys_get_temp_dir(), 'pg_first_');
	file_put_contents($file, $in);
	exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/privacy_gift_recipients_run.php') . ' < ' . escapeshellarg($file) . ' 2>&1', $lines);
	unlink($file);
	$out = json_decode(implode("\n", $lines), true);
	pg_assert_true(is_array($out), 'the run answers: ' . substr(implode("\n", $lines), 0, 600));

	return (array) $out;
}

function test_subscription_recipient_of_the_next_order_is_not_replaced()
{
	foreach (array('active', 'past_due', 'paused') as $status) {
		$out = _subscription_first_orders_run(array('status' => $status));
		pg_assert_same(array(511 => 'renews'), $out['states'] ?? null, $status);
		pg_assert_same('9 School Rd', $out['now']['ship_tos'][511]['address_1'] ?? null, $status . ': the next order still has where to go');
	}
}

function test_subscription_that_sends_nothing_there_keeps_no_recipient()
{
	foreach (array('cancelled', 'ended') as $status) {
		$out = _subscription_first_orders_run(array('status' => $status));
		pg_assert_same(array(511 => 'arrived'), $out['states'] ?? null, $status);
		pg_assert_same('', $out['now']['ship_tos'][511]['address_1'] ?? null, $status . ': replaced as ticked');
	}

	$elsewhere = array('id' => 9, 'user' => 3, 'first_name' => 'Gran', 'address_1' => '1 Home St');
	$out = _subscription_first_orders_run(array('address_book_id' => 9), array($elsewhere));
	pg_assert_same(array(511 => 'arrived'), $out['states'] ?? null, 'another address is chosen for it');

	$out = _subscription_first_orders_run(array('address_book_id' => 9), array(array('user' => 4) + $elsewhere));
	pg_assert_same(array(511 => 'renews'), $out['states'] ?? null, 'an entry of somebody else counts for nothing');
}

function test_subscription_first_order_is_left_by_the_orders_rule()
{
	pg_assert_same(array(1, 0), _subscription_first_orders_run()['first_orders'] ?? null, 'the first order alone is held');
	pg_assert_same(array(1, 0), _subscription_first_orders_run(array('status' => 'paused'))['first_orders'] ?? null, 'a resume charges it again');
	pg_assert_same(array(0, 0), _subscription_first_orders_run(array('status' => 'ended'))['first_orders'] ?? null, 'an ended one reads it no more');

	pg_assert_same('subscription', pg_privacy_rule_skip_reason(array('subscription' => 1)), 'it holds the rule back');
	pg_assert_same(lang('Running subscription'), pg_privacy_rules_labels()['skips']['subscription'] ?? null, 'under its own words');

	require_once(PG_FUNCTIONS_DIR . '/includes/fn/privacy_still_running.php');
	$one = pg_test_function_source('pg_privacy_rule_one');
	$asks = strpos($one, "\$facts['subscription'] = pg_subscription_first_orders_running(\$asked['order_ids'])");
	pg_assert_true(($asks !== false) && ($asks < strpos($one, 'pg_privacy_rule_skip_reason($facts);', $asks)), 'asked of all orders of a passive contact before the rule decides');
	pg_assert_contains('pg_subscription_first_orders_running($order_ids)', pg_test_function_source('pg_privacy_order_facts'), 'and of the order alone by the orders rule');
}

function test_subscription_charged_by_paypal_holds_its_order()
{
	$ended = array('status' => 'ended');
	$profile = array('recurring_profile_id' => 'I-1', 'recurring_profile_enabled' => 1);
	pg_assert_same(array(1, 0), _subscription_first_orders_run($ended, array(), $profile)['first_orders'] ?? null, 'PayPal goes on charging the buyer');
	pg_assert_same(array(0, 0), _subscription_first_orders_run($ended, array(), array('recurring_profile_enabled' => 0) + $profile)['first_orders'] ?? null, 'a profile that ended holds nothing');
}
