<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Reset Password & Send Link on a disabled account: Edit User does
 * not offer it and says to enable the account first; reset_password.php
 * refuses it itself, as set_password.php refuses its link.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/user_form.php');

function test_user_form_reset_offer()
{
	pg_assert_same('offer', pg_user_form_reset_offer(8, 7, false), 'an enabled account is offered Reset');
	pg_assert_same('disabled', pg_user_form_reset_offer(8, 7, true), 'a disabled account is not');
	pg_assert_same('own', pg_user_form_reset_offer(7, 7, false), 'one\'s own account never');
	pg_assert_same('own', pg_user_form_reset_offer(7, 7, true), 'one\'s own account wins over disabled');
}

function test_edit_user_reset_line_for_disabled()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_user.php');

	pg_assert_contains('pg_user_form_reset_offer($id, USER_ID, pg_user_is_disabled($row))', $source);
	pg_assert_contains("lang('Enable the account first to send a set password link.')", $source, 'the line in Reset\'s place');
}

function test_reset_password_refuses_disabled()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/reset_password.php');

	pg_assert_contains('pg_user_id_is_disabled(', $source, 'reset_password.php asks itself');

	$refuse = strpos($source, 'pg_user_id_is_disabled(');
	$update = strpos($source, 'UPDATE user');

	pg_assert_true(($refuse !== false) && ($update !== false) && ($refuse < $update), 'refused before the password is replaced');
}
