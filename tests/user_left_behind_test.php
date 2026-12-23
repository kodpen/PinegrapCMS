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
