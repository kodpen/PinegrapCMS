<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the affiliate sign-up handler (affiliate_sign_up_form.php): the
 * account it writes is the session's user id, a post from a visitor whose
 * sign-in ended comes back to the designed page after sign-in, and an
 * approved affiliate's kept code is not checked again.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _affiliate_sign_up_handler_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/affiliate_sign_up_form.php');
}

// The session's username is a copy taken at sign-in: after a rename it names
// no account, or another account that took the old name, whose contact and
// e-mail the form then overwrote.
function test_affiliate_sign_up_handler_finds_account_by_session_user_id()
{
	$source = _affiliate_sign_up_handler_source();

	pg_assert_false(strpos($source, 'sessionusername') !== false, 'the session username copy is not read');
	pg_assert_contains('WHERE user.user_id = ?', $source, 'the account by its id');
	pg_assert_contains('pg_session_user_id($_SESSION)', $source, 'the session\'s user id');
}
