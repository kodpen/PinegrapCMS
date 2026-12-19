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

// A post whose sign-in ended goes to sign in and then back to the page the
// form was on, not to the classic screen of the handler.
function test_affiliate_sign_up_sign_in_send_to()
{
	pg_assert_same('/apply', pg_aff_sign_in_send_to('/', 'apply', '/pg/affiliate_sign_up_form.php'), 'the designed page');
	pg_assert_same('/site/my%20page', pg_aff_sign_in_send_to('/site/', 'my page', '/x'), 'under the site path, encoded');
	pg_assert_same('/pg/affiliate_sign_up_form.php', pg_aff_sign_in_send_to('/', '', '/pg/affiliate_sign_up_form.php'), 'no page: the request');
	pg_assert_same('/pg/affiliate_sign_up_form.php', pg_aff_sign_in_send_to('/', null, '/pg/affiliate_sign_up_form.php'), 'a page that is gone');

	$source = _affiliate_sign_up_handler_source();
	pg_assert_contains('pg_aff_sign_in_send_to(PATH,', $source, 'the handler asks it');
}

// An approved affiliate keeps its code whatever is posted; a kept code set
// before the 50-character and referral-shape rules, or by staff, is not
// refused, or the affiliate could never change the address again.
function test_affiliate_sign_up_kept_code_not_checked()
{
	pg_assert_true(pg_aff_code_is_kept('LONGCODE', 1), 'an approved affiliate keeps its code');
	pg_assert_true(pg_aff_code_is_kept(' A1 ', '1'), 'stored as a string');
	pg_assert_false(pg_aff_code_is_kept('A1', 0), 'a pending applicant chooses again');
	pg_assert_false(pg_aff_code_is_kept(' ', 1), 'an approved contact without a code chooses one');
	pg_assert_false(pg_aff_code_is_kept(null, null), 'a new applicant');

	$source = _affiliate_sign_up_handler_source();
	pg_assert_contains('$code_kept = pg_aff_code_is_kept($existing_affiliate_code, $existing_affiliate_approved);', $source, 'the handler asks it');
	pg_assert_contains("if (!\$code_kept && (\$liveform->check_field_error('affiliate_code') == false)) {", $source, 'the shape check skips a kept code');
	pg_assert_contains("if (!\$code_kept && (\$liveform->check_field_error('affiliate_code') == FALSE)) {", $source, 'the taken check skips a kept code');
}
