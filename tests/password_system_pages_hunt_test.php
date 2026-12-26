<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the change password and e-mail preferences handlers: a password
 * changed in a "log in as" session keeps that session's mark and mints no
 * token in the operator's browser, and the e-mail preferences save leads
 * back to the site's live page, never one in the Recycle Bin.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// pg_session_sign_in() clears logged_in_as_different_user, and the handler
// read the mark only after calling it: an administrator signed in as a member
// who changed that member's password lost the mark, had the member's token
// minted into their own software[auth] cookie (a 30-day one when they were
// remembered) and the sign-out then revoked it instead of keeping their own.
function test_change_password_keeps_the_log_in_as_mark()
{
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/change_password.php');

	$read = strpos($code, "\$pg_logged_in_as_other = !empty(\$_SESSION['software']['logged_in_as_different_user']);");
	$sign_in = strpos($code, 'pg_session_sign_in($change_user_id, $username, \'goes_on\');');
	pg_assert_true($read !== false && $sign_in !== false && $read < $sign_in, 'the mark is read before the sign-in clears it');

	$restore = strpos($code, "\$_SESSION['software']['logged_in_as_different_user'] = true;", (int) $sign_in);
	pg_assert_true($restore !== false, 'the mark is put back after the sign-in');

	pg_assert_contains('if (!$pg_logged_in_as_other) {', $code, 'no token is minted in a log in as session');
	pg_assert_false(strpos($code, "if ((\$_SESSION['software']['logged_in_as_different_user'] ?? false) == false) {") !== false, 'the mark is not read after the sign-in');
}

// The save looked the page up by its type alone and led back to a deleted
// e-mail preferences page in the Recycle Bin, which answers as not found.
function test_email_preferences_save_leads_to_the_live_page()
{
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/email_preferences.php');
	pg_assert_contains("pg_page_type_live_row('email preferences', 'page_name')", $code, 'the live lookup');
	pg_assert_false(strpos($code, "WHERE page_type = 'email preferences'\"") !== false, 'raw lookup gone');
}
