<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what a skipped delivery leaves without access
 * (includes/fn/subscription_skip_ends.php): the folder access and the
 * membership a subscription gives by days that end before the later charge,
 * what keeps them open another way, and the sentence in the question, beside
 * the new date and for the shop; and the same of a resume that leaves a date of
 * the series uncharged.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/subscription_skip_ends.php');

// null when PHP cannot be started again or has no SQLite.
function subscription_skip_ends_test_run()
{
	static $result = null;

	if (($result === null) && extension_loaded('pdo_sqlite')) {
		$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr ' . escapeshellarg(__DIR__ . '/helpers/subscription_skip_ends_run.php') . ' 2>&1');
		$result = json_decode($output, true);

		if (!is_array($result)) {
			throw new Exception('The helper failed: ' . $output);
		}
	}

	return $result;
}

function subscription_skip_ends_test_check(array $stories)
{
	$run = subscription_skip_ends_test_run();

	foreach (($run === null) ? array() : $stories as $story => $expected) {
		pg_assert_same($expected, $run['stories'][$story], $story);
	}

	pg_assert_true(true);
}

function subscription_skip_ends_test_row(array $over = array())
{
	return array_merge(array(
		'id' => '7', 'user_id' => '17', 'product_id' => '44', 'status' => 'active', 'period' => 'monthly', 'amount' => '1000', 'currency' => 'USD',
		'next_charge_at' => (string) mktime(10, 0, 0, 3, 10, 2097), 'retry_count' => '0', 'created_at' => (string) mktime(10, 0, 0, 1, 10, 2097),
		'skip_ship_to_id' => '5', 'recurring_start_date' => '', 'skip_last_kind' => 'renewed', 'skip_last_detail' => '', 'skip_charge_sent' => '0',
		'told' => array(), 'skip_ends' => array(),
	), $over);
}

function subscription_skip_ends_test_date($time)
{
	return date('j/n/Y', $time);
}

function test_subscription_skip_ends_names_what_ends_before_the_later_charge()
{
	subscription_skip_ends_test_check(array(
		'folder'                 => array('access' => '2097-03-12'),
		'membership'             => array('membership' => '2097-03-14'),
		'both'                   => array('access' => '2097-03-12', 'membership' => '2097-03-14'),
		'day_before_the_charge'  => array('access' => '2097-04-09'),
		'later_above_not_enough' => array('access' => '2097-03-20'),
		'other_renews_too_late'  => array('access' => '2097-03-12'),
		'other_paused'           => array('access' => '2097-03-12'),
		'other_gives_membership' => array('access' => '2097-03-12'),
	));
}

function test_subscription_skip_ends_says_nothing_without_a_gap()
{
	subscription_skip_ends_test_check(array_fill_keys(array('to_the_charge_day', 'gives_nothing', 'without_an_end', 'open_folder', 'no_right', 'closed_right', 'lifetime_member',
		'bought_longer', 'longer_above', 'edit_right', 'staff', 'other_renews_in_time', 'other_above_renews_in_time', 'other_member_in_time', 'gateway_profile', 'not_skippable'), array()));
}

// Changed and then skipped, before the new product is charged: what a product
// charged before gave ends as it does without a change.
function test_subscription_skip_ends_after_a_change_to_a_product_that_gives_the_same()
{
	subscription_skip_ends_test_check(array(
		'changed_same_folder' => array('access' => '2097-03-12'),
		'changed_to_no_end'   => array('access' => '2097-03-12'),
		'changed_from_no_end' => array('access' => '2097-03-10'),
		'changed_back'        => array('access' => '2097-03-12', 'membership' => '2097-03-14'),
		'changed_and_charged' => array('access' => '2097-03-12', 'membership' => '2097-03-14'),
	));
}

// A folder without days ends with the period paid for.
function test_subscription_skip_ends_names_the_day_left_out_for_a_folder_without_days()
{
	$day = array('access' => '2097-03-10');

	subscription_skip_ends_test_check(array(
		'no_end_sold'       => $day,
		'no_end_sold_again' => $day,
		'no_end_above'      => array(),
		'no_end_shortened'  => array('access' => '2097-03-01'),
		'no_end_skipped'    => $day,
		'no_end_skipped_by_hand' => array(),
	));
}

// An access or a membership of an earlier purchase did not come with the
// subscription, which never gave one yet.
function test_subscription_skip_ends_leaves_out_what_the_subscription_did_not_give()
{
	subscription_skip_ends_test_check(array(
		'changed_from_nothing'     => array(),
		'changed_membership_stays' => array('membership' => '2097-03-14'),
	));
}

// While the skip stands, until the charge that opens them again.
function test_subscription_skip_ends_stays_while_the_skip_stands()
{
	subscription_skip_ends_test_check(array(
		'skipped'           => array('access' => '2097-03-12', 'membership' => '2097-03-14'),
		'skipped_past_due'  => array('access' => '2097-03-12'),
		'skipped_held'      => array(),
		'skipped_cancelled' => array(),
	));
}

function test_subscription_skip_ends_of_two_skipped_together()
{
	$run = subscription_skip_ends_test_run();

	if ($run !== null) {
		$ends = array('access' => '2097-03-12');
		pg_assert_same(array(array(), array(1 => $ends, 2000 => $ends)), $run['pair'], 'one of them, both of them');
	}
}

function test_subscription_skip_ends_queries_do_not_grow()
{
	$run = subscription_skip_ends_test_run();

	if ($run !== null) {
		pg_assert_same(array('access' => '2097-03-12', 'membership' => '2097-03-14'), $run['alone']);
		pg_assert_same(0, $run['asked']['none'], 'nothing to ask for a row that is not skipped');
		pg_assert_same($run['asked']['one'], $run['asked']['all'], 'one row or all of them');
	}
}

function test_subscription_skip_ends_in_the_question()
{
	$asked = function (array $ends) {
		return pg_subscription_skip_question(subscription_skip_ends_test_row(array('skip_ends' => $ends)), 'subscription_skip_ends_test_date');
	};
	$access = lang(array('string' => 'The access that comes with this subscription ends on {var:1} and opens again with the next delivery.', 'vars' => array('12/3/2097')));
	$member = lang(array('string' => 'The membership that comes with this subscription ends on {var:1} and starts again with the next delivery.', 'vars' => array('14/3/2097')));
	$plain = $asked(array());

	pg_assert_same($plain . ' ' . $access, $asked(array('access' => '2097-03-12')));
	pg_assert_same($plain . ' ' . $member, $asked(array('membership' => '2097-03-14')));
	pg_assert_same($plain . ' ' . $access . ' ' . $member, $asked(array('access' => '2097-03-12', 'membership' => '2097-03-14')));
	pg_assert_contains(h($access), pg_subscription_customer_actions_html(subscription_skip_ends_test_row(array('skip_ends' => array('access' => '2097-03-12'))), '/s', '/account', 'tok'), 'My Account');
}

function test_subscription_skip_ends_tells_the_shop_to_tell_the_customer()
{
	$ask = function (array $ends) {
		return pg_subscription_skip_shop_question(subscription_skip_ends_test_row(array('skip_ends' => $ends)), 'subscription_skip_ends_test_date');
	};
	$tell = lang('No e-mail tells the customer: please tell them yourself.');

	pg_assert_contains(lang('The customer is not e-mailed.'), $ask(array()));
	pg_assert_same(false, strpos($ask(array()), $tell));
	pg_assert_contains($tell, $ask(array('membership' => '2097-03-14')));
	pg_assert_contains('14/3/2097', $ask(array('membership' => '2097-03-14')));
}

function test_subscription_skip_ends_beside_the_new_date()
{
	$beside = function (array $over) {
		return pg_subscription_skip_ends_beside(subscription_skip_ends_test_row(array_merge(array('skip_ends' => array('access' => '2097-03-12')), $over)), 'subscription_skip_ends_test_date');
	};
	$skipped = array('skip_last_kind' => 'skipped', 'skip_last_detail' => '2097-03-10 customer', 'next_charge_at' => (string) mktime(10, 0, 0, 4, 10, 2097));

	pg_assert_contains('12/3/2097', $beside($skipped));
	pg_assert_same('', $beside(array()), 'nothing is skipped: only the question says it');
	pg_assert_same('', $beside(array('skip_ends' => array()) + $skipped));
	pg_assert_same(lang(array('string' => 'The access that comes with this subscription ended on {var:1} and opens again with the next delivery.', 'vars' => array('1/2/2026'))),
		$beside(array('skip_ends' => array('access' => '2026-02-01')) + $skipped), 'once the day has gone by');
}

function test_subscription_resume_ends_names_what_ended_before_the_later_charge()
{
	$run = subscription_skip_ends_test_run();
	$access = array('access' => '2097-02-10');
	$stories = array(
		'resume'                => $access + array('membership' => '2097-02-10'),
		'resume_sends_nothing'  => $access,
		'resume_still_open'     => array('access' => '2097-02-24'),
		'resume_skipped'        => $access,
		'resume_later_start'    => array('access' => '2097-02-09'),
		'resumed'               => $access + array('membership' => '2097-02-10'),
		'resumed_past_due'      => $access,
	);

	foreach (($run === null) ? array() : $run['resume']['stories'] as $story => $ends) {
		pg_assert_same($stories[$story] ?? array(), $ends, $story);
	}

	if ($run !== null) {
		pg_assert_same(array(), array_diff_key($stories, $run['resume']['stories']));
		pg_assert_same($run['resume']['asked']['one'], $run['resume']['asked']['all'], 'one row or all of them');
	}

	pg_assert_true(true);
}

// Paused over its charge of ten days ago, so the next one is ahead.
function subscription_skip_ends_test_paused(array $over = array())
{
	return subscription_skip_ends_test_row(array_merge(array(
		'status' => 'paused', 'created_at' => (string) strtotime('-40 days'), 'next_charge_at' => (string) strtotime('-10 days'), 'skip_last_kind' => '',
		'resume_ends' => array('access' => '2026-02-01'),
	), $over));
}

function test_subscription_resume_question()
{
	$date = 'subscription_skip_ends_test_date';
	$row = subscription_skip_ends_test_paused();
	$at = pg_subscription_resume_date($row);
	$opens = lang(array('string' => 'The next charge is on {var:1}. Nothing is charged for the days until then.', 'vars' => array($date($at))));
	$tell = lang('No e-mail tells the customer: please tell them yourself.');
	$access = lang(array('string' => 'The access that comes with this subscription ended on {var:1} and opens again with the next delivery.', 'vars' => array('1/2/2026')));
	$dated = lang(array('string' => 'The access that comes with this subscription ended on {var:1} and opens again with the charge on {var:2}.', 'vars' => array('1/2/2026', $date($at))));
	$sends_nothing = subscription_skip_ends_test_paused(array('skip_ship_to_id' => '0'));

	pg_assert_true($at > time(), 'the next date of the series');
	pg_assert_same($opens . ' ' . $access, pg_subscription_resume_question($row, $date));
	pg_assert_same($opens . ' ' . $dated, pg_subscription_resume_question($sends_nothing, $date), 'nothing is delivered: the day of the charge');
	pg_assert_same($opens . ' ' . $dated . ' ' . $tell, pg_subscription_resume_shop_question($sends_nothing, $date));

	$none = subscription_skip_ends_test_paused(array('resume_ends' => array()));
	pg_assert_same('', pg_subscription_resume_question($none, $date));
	pg_assert_same(lang('The subscription is charged again from its next charge date.'), pg_subscription_resume_shop_question($none, $date));
}

function test_subscription_resume_is_asked_in_my_account_only_with_a_gap()
{
	$html = pg_subscription_customer_actions_html(subscription_skip_ends_test_paused(), '/s', '/account', 'tok');
	pg_assert_contains('pg-sw-subscription-resume', $html);
	pg_assert_contains(h(lang('Yes, resume it')), $html);
	pg_assert_contains('name="action" value="resume"', $html);

	$html = pg_subscription_customer_actions_html(subscription_skip_ends_test_paused(array('resume_ends' => array())), '/s', '/account', 'tok');
	pg_assert_same(false, strpos($html, 'pg-sw-subscription-resume'));
	pg_assert_contains('name="action" value="resume"', $html, 'one press');
}

function test_subscription_resume_ends_beside_the_next_charge()
{
	$date = 'subscription_skip_ends_test_date';
	$row = subscription_skip_ends_test_row(array('resume_ends' => array('membership' => '2097-02-10'), 'skip_ship_to_id' => '0', 'skip_ends' => array('membership' => '2097-02-11')));
	$text = lang(array('string' => 'The membership that comes with this subscription ends on {var:1} and starts again with the charge on {var:2}.', 'vars' => array('10/2/2097', '10/3/2097')));

	pg_assert_same($text, pg_subscription_skip_ends_beside($row, $date));
	pg_assert_same('', pg_subscription_skip_ends_beside(array('status' => 'paused') + $row, $date), 'the question says it');
	pg_assert_contains('11/2/2097', pg_subscription_skip_ends_beside(array('skip_last_kind' => 'skipped', 'skip_last_detail' => '2097-02-10 customer') + $row, $date), 'a skip that stands has its own words, once');
}

// The shop reads the reason too, also once the subscription is paused.
function test_subscription_skip_ends_tells_the_shop_the_reason()
{
	$row = function (array $over) {
		return subscription_skip_ends_test_row($over + array('skip_last_kind' => 'skipped', 'skip_last_detail' => '2097-03-10 customer'));
	};
	$told = lang(array('string' => 'The delivery of {var:1} is skipped.', 'vars' => array('10/3/2097'))) . ' '
		. lang(array('string' => 'The access that comes with this subscription ends on {var:1} and opens again with the next delivery.', 'vars' => array('10/3/2097')));
	$ends = array('access' => '2097-03-10');

	pg_assert_same($told, pg_subscription_skip_ends_shop_beside($row(array('skip_ends' => $ends)), 'subscription_skip_ends_test_date'));
	pg_assert_same($told, pg_subscription_skip_ends_shop_beside($row(array('status' => 'paused', 'skip_ends' => array(), 'resume_ends' => $ends)), 'subscription_skip_ends_test_date'), 'paused');
	pg_assert_same('', pg_subscription_skip_ends_shop_beside($row(array('skip_ends' => array())), 'subscription_skip_ends_test_date'), 'nothing ends');
}
