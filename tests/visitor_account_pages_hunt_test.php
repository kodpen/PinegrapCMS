<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the visitor account pages: the address book's remove link
 * answers in the visitor's language.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Each refusal of remove_recipient.php goes through lang(); the two English
// sentences it printed before reached Turkish visitors untranslated.
function test_remove_recipient_refusals_are_translated()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/remove_recipient.php');

	pg_assert_same(0, preg_match("/output_error\\('(?!Query failed)[A-Z]/", $source), 'no untranslated refusal');
	pg_assert_contains("lang('That address is not in your address book.')", $source);
}

// A refused address on E-mail Preferences (not an address, or another
// account's) comes back in the box with the error; it was emptied, so the
// visitor typed the whole address again to fix one letter.
function test_email_preferences_refusal_keeps_the_typed_address()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/email_preferences.php');

	pg_assert_same(0, substr_count($source, "assign_field_value('email_address', '')"), 'the typed address is not emptied');
}

// Without a set password page the links lead to the built-in screen, and a
// refused password and the confirmation come back to it, not to the home page.
function test_set_password_screen_path_falls_back_to_the_built_in_screen()
{
	pg_assert_same('/pinegrap/set_password.php', pg_set_password_screen_path(false, '/pinegrap'));
	pg_assert_same('/pinegrap/set_password.php', pg_set_password_screen_path('', '/pinegrap'));
	pg_assert_same('/set-password', pg_set_password_screen_path('/set-password', '/pinegrap'));
}

function test_set_password_handler_never_goes_home_for_want_of_a_page()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/set_password.php');

	pg_assert_same(3, substr_count($source, "pg_set_password_screen_path(pg_sign_in_screen_url('set password', 'set_password.php'), PATH . SOFTWARE_DIRECTORY)"));
	pg_assert_same(0, substr_count($source, ": PATH));"), 'no way back to the home page');
}
