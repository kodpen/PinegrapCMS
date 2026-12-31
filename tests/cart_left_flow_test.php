<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a left cart as a start of automation flows: which carts the
 * general job's pass tells the flows of, once each and one a customer a week,
 * with or without a campaign profile beside, what the event holds, and that
 * the week is asked in one query for the pass (includes/fn/cart_left_flow.php,
 * job.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/cart_left_flow_run.php');

// The pass over the carts of $world; null where the process cannot run.
function cart_left_flow_run(array $world)
{
	$run = pg_test_cart_left_flow_run($world);

	if (is_array($run) && isset($run['error'])) {
		pg_assert_same('', $run['error'], 'the pass ran');
	}

	return $run;
}

// The carts the flows were told of.
function cart_left_flow_told(array $run)
{
	return array_map(function ($row) {
		return $row['payload']['id'];
	}, $run['events']);
}

function test_cart_left_flow_tells_a_waiting_flow()
{
	$run = cart_left_flow_run(array('carts' => array(7 => array(4, 8), 8 => array(6, 8), 9 => array(6, 2))));

	if ($run === null) {
		return;
	}

	pg_assert_same(array(7, 8), cart_left_flow_told($run), 'without a profile, the carts left six hours ago');
	pg_assert_same(array(), $run['campaigns'], 'no campaign of a profile');
	pg_assert_same('order.abandoned', $run['events'][0]['event']);

	// Nothing of the cart's link: the event, the start and the run keep this.
	pg_assert_same(array('id', 'order_number', 'found_at', '_key'), array_keys($run['events'][0]['payload']));
	pg_assert_same('7', $run['events'][0]['payload']['_key'], 'the key is the order');

	$off = cart_left_flow_run(array('workspace' => false, 'carts' => array(7 => array(4, 8))));
	pg_assert_same(array(7), cart_left_flow_told($off), 'flows run with the Workspace off too');
}

function test_cart_left_flow_nobody_waits()
{
	$run = cart_left_flow_run(array('flow' => false, 'carts' => array(7 => array(4, 8))));

	if ($run === null) {
		return;
	}

	pg_assert_same(array(), $run['events']);
	pg_assert_same(2, count($run['asked']), 'the waiting rules and the profile, no cart');

	$profile = cart_left_flow_run(array('flow' => false, 'profile' => true, 'carts' => array(7 => array(4, 8))));
	pg_assert_same(array(array(), array(7)), array($profile['events'], $profile['campaigns']), 'a profile alone goes as it did');
	pg_assert_same(array(), preg_grep('/ws_flow_runs/', $profile['asked']), 'and asks nothing about flows\' runs');
}

function test_cart_left_flow_once_and_one_a_week()
{
	$run = cart_left_flow_run(array('passes' => 3, 'carts' => array(7 => array(4, 9), 8 => array(4, 8), 9 => array(5, 8))));

	if ($run === null) {
		return;
	}

	pg_assert_same(array(7), cart_left_flow_told($run), 'one of the contact\'s two carts and none of the address\'s other contact, in one pass and the next');

	// Told in an earlier pass: a run that began, and a start taken since.
	$began = array("INSERT INTO ws_flow_runs VALUES (1, 'key:order.abandoned:3', " . (time() - 86400) . ')');
	$taken = array("INSERT INTO ws_events_in VALUES (1, 'order.abandoned', '{\"id\":3,\"order_number\":null,\"found_at\":1,\"_key\":\"3\"}', " . (time() - 86400) . ', 5)');
	$old = array("INSERT INTO ws_flow_runs VALUES (1, 'key:order.abandoned:3', " . (time() - 8 * 86400) . ')');
	$carts = array(3 => array(4, 200), 7 => array(4, 8), 8 => array(6, 8));

	pg_assert_same(array(8), cart_left_flow_told(cart_left_flow_run(array('sql' => $began, 'carts' => $carts))), 'a run this week');
	pg_assert_same(array(8), cart_left_flow_told(cart_left_flow_run(array('sql' => $taken, 'carts' => $carts))), 'a start still on its way');
	pg_assert_same(array(7, 8), cart_left_flow_told(cart_left_flow_run(array('sql' => $old, 'carts' => $carts))), 'a run eight days ago');

	$other = array("INSERT INTO ws_flow_runs VALUES (1, 'key:order.review_due:3', " . time() . ')');
	pg_assert_same(array(7, 8), cart_left_flow_told(cart_left_flow_run(array('sql' => $other, 'carts' => $carts))), 'a run of another start');
}

function test_cart_left_flow_beside_a_profile()
{
	$run = cart_left_flow_run(array('profile' => true, 'passes' => 2, 'carts' => array(7 => array(4, 8), 8 => array(4, 8), 9 => array(6, 8))));

	if ($run === null) {
		return;
	}

	pg_assert_same(array(7, 9), $run['campaigns'], 'the profile\'s campaigns as before');
	pg_assert_same(array(7, 9), cart_left_flow_told($run), 'the flow of the same carts');

	// A profile's reminder this week counts, one called off does not.
	$sent = function ($status) {
		return array("INSERT INTO email_campaigns VALUES (1, 'order_abandoned', 3, '" . $status . "', " . (time() - 86400) . ')', "INSERT INTO email_recipients VALUES (1, 1, 4, 'ece@example.com')");
	};
	pg_assert_same(array(), cart_left_flow_told(cart_left_flow_run(array('sql' => $sent('complete'), 'carts' => array(7 => array(4, 8))))));
	pg_assert_same(array(7), cart_left_flow_told(cart_left_flow_run(array('sql' => $sent('cancelled'), 'carts' => array(7 => array(4, 8))))));

	// The flow's own week holds back no reminder of the profile.
	$began = array("INSERT INTO ws_flow_runs VALUES (1, 'key:order.abandoned:3', " . time() . ')');
	$held = cart_left_flow_run(array('profile' => true, 'sql' => $began, 'carts' => array(3 => array(4, 200), 7 => array(4, 8))));
	pg_assert_same(array(array(), array(7)), array($held['events'], $held['campaigns']));
}

function test_cart_left_flow_keeps_the_rules_of_the_pass()
{
	$run = cart_left_flow_run(array('lapsed' => array(8), 'carts' => array(7 => array(4, 8), 8 => array(6, 8)), 'sql' => array(
		"INSERT INTO orders VALUES (20, 5, 'complete', " . time() . ')',
	)));

	if ($run === null) {
		return;
	}

	pg_assert_same(array(), $run['events'], 'ordered since under the same address, places lapsed');
}

// Contact 4's number was given again ten hours ago.
function test_cart_left_flow_number_given_again()
{
	$run = cart_left_flow_run(array('since' => array(4 => 10), 'carts' => array(7 => array(4, 20))));

	if ($run === null) {
		return;
	}

	pg_assert_same(array(), $run['events'], 'an earlier holder\'s cart is told to no flow');

	$began = array("INSERT INTO ws_flow_runs VALUES (1, 'key:order.abandoned:7', " . (time() - 11 * 3600) . ')');
	$run = cart_left_flow_run(array('since' => array(4 => 10), 'sql' => $began, 'carts' => array(7 => array(4, 20), 8 => array(4, 8))));
	pg_assert_same(array(8), cart_left_flow_told($run), 'nor does it hold back today\'s holder\'s');
}

// However many carts, the week of the flows is one query, and a cart held
// back by it costs none.
function test_cart_left_flow_asks_once_a_pass()
{
	$carts = array();

	for ($id = 100; $id < 140; $id++) {
		$carts[$id] = array(4, 8);
	}

	$run = cart_left_flow_run(array('passes' => 2, 'carts' => $carts));

	if ($run === null) {
		return;
	}

	pg_assert_same(1, count(preg_grep('/ws_flow_runs/', $run['asked'])));
	pg_assert_same(3, count($run['asked']), 'the profile, the carts and the week; the waiting rules were read by the first pass');
}

// Contact 4 has the address of contact 5; the order under its number is of
// whoever had the number before.
function test_cart_left_flow_an_order_of_an_earlier_holder_holds_nothing_back()
{
	$world = array('carts' => array(8 => array(5, 9)), 'sql' => array("INSERT INTO orders VALUES (9, 4, 'complete', " . (time() - 5 * 3600) . ')'));
	$run = pg_test_cart_left_flow_run($world);

	if ($run === null) {
		return;
	}

	pg_assert_same(array(), $run['events'], 'the customer ordered since, by address');
	pg_assert_same(array(8), cart_left_flow_told(pg_test_cart_left_flow_run($world + array('since' => array(4 => 3)))), 'an earlier holder\'s order is not the customer\'s');
}
