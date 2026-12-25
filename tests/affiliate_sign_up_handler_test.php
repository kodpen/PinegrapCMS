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
	pg_assert_contains('$code_kept = pg_aff_code_is_kept($existing_affiliate_code, $existing_affiliate_approved, $existing_code_earned);', $source, 'the handler asks it');
	pg_assert_contains("if (!\$code_kept && (\$liveform->check_field_error('affiliate_code') == false)) {", $source, 'the shape check skips a kept code');
	pg_assert_contains("if (!\$code_kept && (\$liveform->check_field_error('affiliate_code') == FALSE)) {", $source, 'the taken check skips a kept code');
}

// An affiliate who was switched off and applies again keeps a code that has
// earned: a new one left the earlier commissions, the links given out and the
// recurring profiles with no affiliate.
function test_affiliate_sign_up_switched_off_affiliate_keeps_earned_code()
{
	pg_assert_true(pg_aff_code_is_kept('AYSE10', 0, true), 'switched off, the code has commissions');
	pg_assert_false(pg_aff_code_is_kept('', 0, true), 'no code, nothing to keep');
	pg_assert_same('AYSE10', pg_aff_kept_code('NEW27', 'AYSE10', 0, true), 'the posted one is left');
	pg_assert_same('NEW27', pg_aff_kept_code('NEW27', 'AYSE10', 0, false), 'a code that earned nothing may change');

	$back = pg_aff_prefill(array('affiliate_code' => 'AYSE10', 'affiliate_approved' => '0', 'affiliate_earned' => true));
	pg_assert_same('AYSE10', $back['affiliate_code'], 'the form opens with it');

	pg_assert_contains('$existing_code_earned = pg_aff_code_earned($existing_affiliate_code);', _affiliate_sign_up_handler_source(), 'the handler looks');
	pg_assert_contains("pg_aff_code_earned(\$row['affiliate_code'])", (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_affiliate_sign_up_form_screen_content.php'), 'so does the classic screen');
}

// Automatic approval is for a new applicant: a contact that has a code and is
// not approved waits for the staff.
function test_affiliate_sign_up_automatic_approval_is_for_a_new_applicant()
{
	pg_assert_true(pg_aff_approves_itself(true, null), 'a new applicant');
	pg_assert_true(pg_aff_approves_itself(true, ' '), 'no code yet');
	pg_assert_false(pg_aff_approves_itself(true, 'AYSE10'), 'a contact with a code waits');
	pg_assert_false(pg_aff_approves_itself(false, ''), 'the setting is off');

	$source = _affiliate_sign_up_handler_source();
	pg_assert_same(1, substr_count($source, 'AFFILIATE_AUTOMATIC_APPROVAL'), 'the handler asks one rule');
	pg_assert_contains('pg_aff_sign_up_mail($approves_itself,', $source, 'the mail follows it');
}
