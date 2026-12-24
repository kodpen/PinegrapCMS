<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the second step of a sign-in: a sign-in posted from a designed
 * login page goes back to that page on Cancel and when the step runs out,
 * and the account page's code field fits the code it asks for.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_mfa_hunt_return_to_keeps_only_a_path_of_this_site()
{
	pg_assert_same('/sign-in', pg_mfa_return_to('/sign-in'));
	pg_assert_same('/sign-in?send_to=%2Fshop', pg_mfa_return_to('/sign-in?send_to=%2Fshop'));
	pg_assert_same('', pg_mfa_return_to(''));
	pg_assert_same('', pg_mfa_return_to('   '));
	pg_assert_same('', pg_mfa_return_to(null));
	pg_assert_same('', pg_mfa_return_to(array('/sign-in')));
	pg_assert_same('', pg_mfa_return_to('https://example.com/sign-in'));
	pg_assert_same('', pg_mfa_return_to('//example.com/sign-in'));
	pg_assert_same('', pg_mfa_return_to('/\\example.com'));
	pg_assert_same('', pg_mfa_return_to("/sign-in\r\nX: 1"));
}

function test_mfa_hunt_back_path_prefers_the_designed_page()
{
	pg_assert_same('/sign-in?send_to=%2Fshop', pg_mfa_back_path('index.php', '/shop', '/sign-in?send_to=%2Fshop', '/pinegrap/'));
}

function test_mfa_hunt_back_path_falls_back_to_the_origin_screen()
{
	pg_assert_same('/pinegrap/', pg_mfa_back_path('index.php', '', '', '/pinegrap/'));
	pg_assert_same('/pinegrap/?send_to=%2Fshop', pg_mfa_back_path('index.php', '/shop', null, '/pinegrap/'));
	pg_assert_same('/pinegrap/membership_entrance.php?send_to=%2Fshop', pg_mfa_back_path('membership_entrance.php', '/shop', '', '/pinegrap/'));
	pg_assert_same('/pinegrap/?send_to=%2Fshop', pg_mfa_back_path('index.php', '/shop', 'https://example.com/', '/pinegrap/'));
}

// The login form posts its page as return_to; index.php hands it to the gate
// and mfa.php sends Cancel, a run-out step and a refused account there.
function test_mfa_hunt_screens_use_the_designed_page()
{
	$index = (string) file_get_contents(PG_FUNCTIONS_DIR . '/index.php');
	$gate_at = strpos($index, "pg_mfa_gate(\$login_user_id, \$username, (\$_REQUEST['send_to'] ?? ''), \$pg_remember, 'index.php',");
	pg_assert_true($gate_at !== false, 'index.php names the page the form was posted from');
	pg_assert_true(strpos($index, "\$_POST['return_to']", (int) $gate_at) !== false, 'from return_to');

	$mfa = (string) file_get_contents(PG_FUNCTIONS_DIR . '/mfa.php');
	pg_assert_same(2, substr_count($mfa, 'pg_mfa_back_path('), 'Cancel and a run-out step use pg_mfa_back_path()');
	pg_assert_true(strpos($mfa, "\$expired['return_to'] ?? ''") !== false, 'a run-out step reads the page from its record');
	pg_assert_true(strpos($mfa, "\$pending['return_to'] ?? ''") !== false, 'Cancel reads the page from its record');
}

function test_mfa_hunt_account_code_field_fits_a_recovery_code()
{
	$app = pg_mfa_account_code_field('pg_mfa_disable_code');
	pg_assert_contains('inputmode="numeric"', $app);
	pg_assert_contains('autocomplete="one-time-code"', $app);

	$recovery = pg_mfa_account_code_field('pg_mfa_disable_code', 'Code from your authenticator app or a recovery code', true);
	pg_assert_false(strpos($recovery, 'inputmode="numeric"') !== false, 'a recovery code is not a number');
	pg_assert_contains('autocapitalize="characters"', $recovery);
	pg_assert_contains('name="code"', $recovery);
	pg_assert_contains('Code from your authenticator app or a recovery code', $recovery);
}

// The recovery code box without scripts: a link draws the page with it, and
// the other way back; the one box drawn in use is the one posted.
function test_mfa_screen_opens_on_the_box_asked_for()
{
	pg_assert_false(pg_mfa_screen_recovery_mode(true, false, '', ''), 'the app\'s code by default');
	pg_assert_true(pg_mfa_screen_recovery_mode(true, false, '', 'recovery'), 'the link');
	pg_assert_false(pg_mfa_screen_recovery_mode(true, false, '', 'totp'), 'and back');
	pg_assert_false(pg_mfa_screen_recovery_mode(true, false, '', array('recovery')), 'no word');
	pg_assert_true(pg_mfa_screen_recovery_mode(true, true, 'ABCD-EFGH', ''), 'a refused recovery code');
	pg_assert_false(pg_mfa_screen_recovery_mode(true, true, '123456', 'recovery'), 'a refused app code');
	pg_assert_true(pg_mfa_screen_recovery_mode(false, false, '', 'totp'), 'the keys cannot be read');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/mfa.php');
	pg_assert_contains('<noscript>', $screen);
	pg_assert_contains("'?use=' . \$other_box", $screen, 'the link names the other box');
	pg_assert_contains("maxlength=\"' . (\$recovery ? 9 : 6) . '\"", $screen, 'a recovery code typed with its dash fits');
	pg_assert_contains('document.getElementById("mfa_recovery").maxLength = 8;', $screen, 'eight boxes with scripts');
	pg_assert_same(2, preg_match_all('/id="mfa_use_(?:recovery|totp)" hidden="hidden"/', $screen), 'a button that needs scripts waits for them');
}
