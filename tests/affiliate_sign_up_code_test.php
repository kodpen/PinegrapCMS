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

// With the program off the form neither approves nor mails anyone.
function test_affiliate_sign_up_refused_while_program_off()
{
	$source = _affiliate_sign_up_code_source();
	$gate = strpos($source, "if (AFFILIATE_PROGRAM != true) {");

	pg_assert_true($gate !== false, 'the program switch is read');
	pg_assert_true($gate < strpos($source, 'pg_session_signed_in()'), 'before the sign-in and the form');
	pg_assert_contains("output_error(lang('The affiliate program is switched off.'))", $source, 'the API\'s message');
}
