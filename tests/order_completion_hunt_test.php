<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in an order's completion
 * (includes/fn/order_completion.php): the receipt a payment service's
 * message mails in the language the visitor checked out in, a market
 * order's total written in its own currency in the log line, the new_order
 * notification and the visit, and the reward program's goal reached by one
 * order only when two orders of one account complete at the same moment.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// The body of a named function in the completion module, '' when absent.
function order_completion_hunt_test_function_text($name)
{
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/order_completion.php');
	$start = strpos($source, 'function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	$end = strpos($source, "\n}\n", $start);

	return substr($source, $start, ($end === false ? strlen($source) : $end + 3) - $start);
}

// The language a completion mails its customer in: the one the visitor
// accepted the checkout in, which a payment service's message carries.
function test_order_completion_hunt_customer_language()
{
	pg_assert_same('en', pg_order_complete_customer_language(array('legal_acceptance' => array('language' => 'en'))), 'the checkout\'s language');
	pg_assert_same('', pg_order_complete_customer_language(array('legal_acceptance' => array('language' => ''))), 'the site\'s own language');
	pg_assert_same('', pg_order_complete_customer_language(array()), 'the visitor\'s own request: its language stands');
	pg_assert_same('', pg_order_complete_customer_language(array('legal_acceptance' => 'en')), 'not an acceptance');
	pg_assert_same('', pg_order_complete_customer_language(array('legal_acceptance' => array('language' => array('en')))), 'not a text');

	$complete = order_completion_hunt_test_function_text('pg_order_complete');
	$held = strpos($complete, "pg_tr_in_language(\$customer_language, function () use (");
	$receipt = strpos($complete, 'pg_order_complete_receipt(');

	pg_assert_true($held !== false, 'the receipt is drawn in a held language');
	pg_assert_true(($held !== false) && ($receipt !== false) && ($held < $receipt), 'held around the receipt');

	// The fallback subject of a store without a checkout page reads in it too.
	$from_payment = order_completion_hunt_test_function_text('pg_order_complete_from_payment');
	pg_assert_true(strpos($from_payment, 'pg_tr_in_language($legal[\'language\'], function () use ($page_column, $order) {') !== false, 'the page settings are read in it');
}

// A market order's total in its own currency, as plain text.
function test_order_completion_hunt_money_text()
{
	pg_assert_same(pg_money_text(12.34, '&euro;', ''), pg_order_complete_money_text(1234, array('symbol' => '&euro;', 'suffix' => ''), '&#8378;'), 'the order\'s symbol');
	pg_assert_same(pg_money_text(12.34, '', ' GBP'), pg_order_complete_money_text(1234, array('symbol' => '', 'suffix' => ' GBP'), '&#8378;'), 'a suffix');
	pg_assert_same(pg_money_text(12.34, '&#8378;', ''), pg_order_complete_money_text(1234, null, '&#8378;'), 'no currency kept: the base symbol');
	pg_assert_true(strpos(pg_order_complete_money_text(1234, array('symbol' => '&euro;', 'suffix' => ''), '&#8378;'), '&') === false, 'no entity: the Site Log escapes it');

	$announce = order_completion_hunt_test_function_text('pg_order_complete_announce');
	pg_assert_true(strpos($announce, 'pg_order_log_money(') === false, 'the log line no longer takes the base symbol');
	pg_assert_true(strpos($announce, 'prepare_amount(') === false, 'nor the notification');

	$complete = order_completion_hunt_test_function_text('pg_order_complete');
	pg_assert_true(strpos($complete, 'pg_order_base_amount((int) round((float) $values[\'total\']), $charged, ') !== false, 'the visit counts the base amount');
}

// The order whose points first reach the goal, from the balance its own add
// left: of two orders of one account adding at once, one reaches it.
function test_order_completion_hunt_reward_goal()
{
	pg_assert_true(pg_order_reward_goal_crossed(110, 20, 100), '90 + 20 reaches 100');
	pg_assert_true(pg_order_reward_goal_crossed(100, 10, 100), 'exactly the goal');
	pg_assert_false(pg_order_reward_goal_crossed(130, 20, 100), 'the second order: 110 was already past');
	pg_assert_false(pg_order_reward_goal_crossed(95, 20, 100), 'not there yet');
	pg_assert_false(pg_order_reward_goal_crossed(120, 20, 100) && pg_order_reward_goal_crossed(140, 20, 100), 'never both');

	$rewards = order_completion_hunt_test_function_text('pg_order_complete_rewards');
	pg_assert_true(strpos($rewards, 'user_reward_points = LAST_INSERT_ID(user_reward_points + ?)') !== false, 'the add hands back its own balance');
	pg_assert_true(strpos($rewards, 'SELECT user_reward_points FROM user') === false, 'no balance read before the add');
	pg_assert_true(strpos($rewards, 'mysqli_affected_rows(db::$con) !== 1') !== false, 'an account that is gone reaches nothing');
}
