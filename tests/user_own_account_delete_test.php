<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the own-account rule of a delete: Edit User's Delete and the
 * users list's Delete Selected refuse the signed-in account itself, with the
 * same function the /users API asks, whether or not another enabled
 * administrator exists.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/user_write.php');
require_once(PG_FUNCTIONS_DIR . '/includes/forms/user_form.php');

function test_user_is_own_account()
{
	pg_assert_true(pg_user_is_own_account(7, 7), 'the editor\'s own id');
	pg_assert_true(pg_user_is_own_account('7', 7), 'an id posted as text');
	pg_assert_false(pg_user_is_own_account(8, 7), 'another account');
	pg_assert_false(pg_user_is_own_account(0, 0), 'no account is nobody\'s own');
}

function test_user_own_account_delete_messages()
{
	pg_assert_true(pg_user_own_account_delete_message() !== '', 'a sentence for Edit User');
	pg_assert_contains('admin&lt;b&gt;', pg_user_own_account_skipped_message('admin<b>'), 'Delete Selected names the row, escaped');
}

function test_user_own_account_single_delete_refused()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_user.php');

	pg_assert_contains('pg_user_is_own_account($id, USER_ID)', $source, 'the drawn Delete is locked on one\'s own account');
	pg_assert_contains('pg_user_form_delete_button($allow_delete, $delete_note)', $source, 'the locked Delete carries the sentence');
	pg_assert_contains('pg_user_is_own_account($audit_user_id, $user[\'id\'])', $source, 'the posted delete asks again');
}

function test_user_own_account_bulk_delete_refused()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/delete_users.php');

	pg_assert_contains('pg_user_is_own_account($user_id, $user[\'id\'])', $source, 'Delete Selected skips one\'s own row');
	pg_assert_contains('pg_user_own_account_skipped_message(', $source, 'and names it');
}

function test_user_own_account_api_shares_the_rule()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/api/resources/users.php');

	pg_assert_contains('pg_user_is_own_account($row[\'user_id\'], $owner[\'id\'])', $source, 'the API asks the same function');
}

function test_user_form_delete_button_note()
{
	$note = pg_user_form_delete_button(false, 'You <b>cannot</b>.');

	pg_assert_contains(' disabled', $note, 'still locked');
	pg_assert_contains('You &lt;b&gt;cannot&lt;/b&gt;.', $note, 'the sentence is drawn, escaped');
	pg_assert_false(strpos(pg_user_form_delete_button(false), 'form-text') !== false, 'no sentence, no line');
}
