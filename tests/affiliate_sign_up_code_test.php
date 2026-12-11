<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the affiliate code the sign-up form (affiliate_sign_up_form.php)
 * accepts: at most the key code's 50 characters, never the shape of a
 * referral code; and that the form is refused while the affiliate program
 * is switched off.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _affiliate_sign_up_code_source()
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/affiliate_sign_up_form.php');
}

// The group offer's key code holds 50 characters: a longer affiliate code
// would be cut there, and its link and typed code would find no offer.
function test_affiliate_sign_up_code_refuses_more_than_fifty_characters()
{
	pg_assert_same('', pg_aff_code_refusal(str_repeat('A', 50)), '50 characters are kept');
	pg_assert_same('', pg_aff_code_refusal(str_repeat('ş', 50)), '50 letters of any alphabet');
	pg_assert_same('too_long', pg_aff_code_refusal(str_repeat('A', 51)), '51 characters are refused');
	pg_assert_same('too_long', pg_aff_code_refusal(str_repeat('ş', 51)), 'counted in characters, not bytes');
}

// A code shaped like a referral code makes its commissions referral rows:
// left out of the status totals and closed to Edit Commission and the API.
function test_affiliate_sign_up_code_refuses_referral_shape()
{
	pg_assert_same('reserved', pg_aff_code_refusal('R1-ABCDEFGHIJ'), 'a referral code\'s shape');
	pg_assert_same('reserved', pg_aff_code_refusal('r2z-0123456789'), 'whatever the case');
	pg_assert_same('', pg_aff_code_refusal('SUMMER24'), 'an ordinary code');
	pg_assert_same('', pg_aff_code_refusal('R1-ABCDEFGHI'), 'one character short of the shape');
	pg_assert_same('', pg_aff_code_refusal(''), 'empty is the required check\'s');
}

// The handler asks the function and marks the code box with its message.
function test_affiliate_sign_up_code_refusal_checked_by_handler()
{
	$source = _affiliate_sign_up_code_source();

	pg_assert_contains('pg_aff_code_refusal($liveform->get_field_value(\'affiliate_code\'))', $source, 'the handler asks the refusal');
	pg_assert_contains('That affiliate code is reserved. Please enter a different affiliate code.', $source, 'the reserved message');
}

// With the program off the form neither approves nor mails anyone.
function test_affiliate_sign_up_refused_while_program_off()
{
	$source = _affiliate_sign_up_code_source();
	$gate = strpos($source, "if (AFFILIATE_PROGRAM != true) {");

	pg_assert_true($gate !== false, 'the program switch is read');
	pg_assert_true($gate < strpos($source, 'pg_session_signed_in()'), 'before the sign-in and the form');
	pg_assert_contains("output_error(lang('The affiliate program is switched off.'))", $source, 'the API\'s message');
}
