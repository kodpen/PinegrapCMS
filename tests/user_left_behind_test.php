<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what the delete of a panel account says is left behind.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_left_behind.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/user_form.php');

function test_user_left_behind_text_names_what_there_is()
{
	pg_assert_same('', pg_user_left_behind_text(array('flows' => 0, 'tasks' => 0)), 'nothing hangs on it');
	pg_assert_same('What is left behind: running flows that stop: 2; open tasks given to the account: 5.', pg_user_left_behind_text(array('tasks' => 5, 'flows' => 2, 'keys' => 0)));
}

function test_user_left_behind_sum()
{
	pg_assert_same(array('flows' => 3, 'keys' => 1), pg_user_left_behind_sum(array(array('flows' => 1, 'keys' => 1), array('flows' => 2, 'keys' => 0))));
	pg_assert_same(array(), pg_user_left_behind_sum(array()));
}

// Edit User asks before the delete, the user list tells after it.
function test_user_left_behind_is_said_on_both_screens()
{
	pg_assert_contains('permanently deleted. What is left &lt;b&gt;', pg_user_left_behind_button(pg_user_form_delete_button(true), 'What is left <b>'), 'in the question, escaped');
	pg_assert_same(pg_user_form_delete_button(true), pg_user_left_behind_button(pg_user_form_delete_button(true), ''), 'nothing left, nothing said');
	pg_assert_contains('pg_user_left_behind_button($output_delete_button', (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_user.php'));

	$list = (string) file_get_contents(PG_FUNCTIONS_DIR . '/delete_users.php');
	$count = strpos($list, 'pg_user_left_behind($user_id)');

	pg_assert_true(($count !== false) && ($count < strpos($list, 'pg_user_delete($user_id, (int) $user[')), 'counted before the account goes');
	pg_assert_contains('pg_user_left_behind_text(pg_user_left_behind_sum($left_behind))', $list);
}

function test_user_left_behind_names_bookings_ahead()
{
	pg_assert_same('What is left behind: bookings ahead that lose their staff member: 3; open tasks given to the account: 1.', pg_user_left_behind_text(array('tasks' => 1, 'bookings' => 3)));

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/user_left_behind.php');
	pg_assert_contains("bookings.status IN ('requested', 'confirmed') AND bookings.end_at >", $source, 'only what is still to come');
}

// Deleting ends the credit and the points; a subscription goes on.
function test_user_still_has_names_what_a_customer_keeps()
{
	$has = array('subscriptions' => array('12.00 EUR', '9.00 USD'), 'credit' => '€25.00', 'points' => 1340);

	pg_assert_same('', pg_user_still_has_text(array('subscriptions' => array(), 'credit' => '', 'points' => 0), 'delete'), 'nothing, nothing said');
	pg_assert_same(
		'What the person still has: running subscriptions, which go on being charged: 2 (12.00 EUR, 9.00 USD); store credit, which is voided: €25.00; reward points, which are lost: ' . pg_format_number(1340, 0) . '. A subscription is cancelled on the Subscriptions screen.',
		pg_user_still_has_text($has, 'delete')
	);
	pg_assert_same(
		'What the person still has: store credit, which is kept: €25.00; reward points, which are kept: 5.',
		pg_user_still_has_text(array('subscriptions' => array(), 'credit' => '€25.00', 'points' => 5), 'disable'),
		'a disabled account keeps them'
	);
}

function test_user_still_has_counts_several_people()
{
	pg_assert_same('', pg_user_still_have_text(array('subscriptions' => 0, 'credit' => 0, 'points' => 0)));
	pg_assert_same(
		'Selected people who still have a running subscription, which goes on being charged: 2; store credit, which is voided: 1. A subscription is cancelled on the Subscriptions screen.',
		pg_user_still_have_text(array('subscriptions' => 2, 'credit' => 1, 'points' => 0))
	);
}

// Only what really stops while the account is off is said to stop.
function test_user_disable_question()
{
	$none = array('subscriptions' => array(), 'credit' => '', 'points' => 0);

	pg_assert_same('', pg_user_disable_question(array('tasks' => 3, 'notes' => 1, 'tables' => 1, 'keys' => 0), $none), 'tasks, notes and tables stay: nothing to ask');
	pg_assert_same(
		'Disable this account? What stops while it is disabled: running flows: 1; scheduled messages and actions: 2; the person\'s applications (Site API): 4. They go on when it is enabled again.',
		pg_user_disable_question(array('flows' => 1, 'waiting' => 2, 'keys' => 4, 'tasks' => 3), $none)
	);
	pg_assert_same(
		'Disable this account? Bookings ahead with this person, which stay as they are: 3. What the person still has: reward points, which are kept: 7.',
		pg_user_disable_question(array('bookings' => 3), array('points' => 7) + $none)
	);
}

function test_user_questions_are_wired()
{
	$edit = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_user.php');
	pg_assert_contains("pg_user_still_has_text(\$still_has, 'delete')", $edit);
	pg_assert_contains('pg_user_disable_question($left_behind, $still_has)', $edit);

	$list = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_users.php');
	$answer = strpos($list, 'pg_user_delete_selected_question($user, $selected)');
	pg_assert_true(($answer !== false) && (strpos($list, 'validate_area_access(') < $answer) && (strpos($list, 'validate_token_field();') < $answer), 'answered to who may open the list, with a token');
	pg_assert_true(strpos($list, 'pg_user_delete(') === false, 'the question deletes nothing');
}
