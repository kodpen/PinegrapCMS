<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the social sign-in rules around a finished sign-in that need no
 * database: which connected provider still counts as a way in when another
 * one is disconnected (includes/fn/signin.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

function test_a_provider_that_is_off_is_not_another_way_in()
{
	pg_assert_same(false, pg_signin_other_way_in(3, array('google', 'microsoft'), array('microsoft'), 'microsoft'),
		'the provider left behind is turned off: the last working one stays');
	pg_assert_same(true, pg_signin_other_way_in(3, array('google', 'microsoft'), array('microsoft'), 'google'),
		'the one that is off may go while the other works');
	pg_assert_same(true, pg_signin_other_way_in(3, array('google', 'microsoft'), array('google', 'microsoft'), 'microsoft'),
		'both on: either may go');
	pg_assert_same(false, pg_signin_other_way_in(3, array('google'), array('google', 'apple'), 'google'),
		'a provider that is on but not connected is no way in');
	pg_assert_same(true, pg_signin_other_way_in(4, array('google'), array(), 'google'),
		'an account with a password keeps it');
}

function test_can_remove_asks_which_providers_are_on()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/signin.php');
	$start = strpos($source, 'function pg_signin_can_remove(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_same(true, strpos($body, 'pg_signin_enabled') !== false, 'the providers counted are the ones that work now');
	pg_assert_same(true, strpos($body, 'pg_signin_other_way_in(') !== false, 'the rule is the shared one');
}

function test_the_new_member_notice_waits_for_the_account_that_was_opened()
{
	$before = $_SESSION ?? null;

	$_SESSION = array('software' => array());
	pg_assert_same(false, pg_signin_opened_take(12), 'no account was opened');

	pg_signin_opened_mark(12);
	pg_assert_same(false, pg_signin_opened_take(13), 'another account signing in does not send it');
	pg_assert_same(true, pg_signin_opened_take(12), 'the opened account sends it once it is in');
	pg_assert_same(false, pg_signin_opened_take(12), 'and only once');

	$_SESSION = $before;
}

function test_every_end_of_a_provider_sign_in_sends_the_new_member_notice()
{
	$signin = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/signin.php');
	pg_assert_same(true, strpos($signin, 'pg_signin_opened_mark($user_id)') < strpos($signin, 'pg_mfa_gate($user_id'),
		'marked before the second step can end the request');

	foreach (array('signin.php', 'mfa.php', 'device_limit.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		$notice = strpos($source, 'pg_signin_opened_notice($user_id)');
		pg_assert_same(true, ($notice !== false) && ($notice > strpos($source, 'pg_session_sign_in($user_id')), $file . ' sends it after signing in');
	}
}

function test_the_second_step_goes_back_to_the_screen_the_button_was_on()
{
	pg_assert_same(array('index.php', '/sign-in'), pg_signin_step_origin('none', '/sign-in'),
		'a login form: its own page, which prints the sign-in messages');
	pg_assert_same(array('index.php', ''), pg_signin_step_origin('none', ''), 'no page known: the login screen');
	pg_assert_same(array('registration_entrance.php', ''), pg_signin_step_origin('create', '/register'),
		'a sign-up page prints no sign-in messages: the registration screen, which does');
	pg_assert_same(array('membership_entrance.php', ''), pg_signin_step_origin('membership', '/join'),
		'the membership screen');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/signin.php');
	pg_assert_same(true, strpos($source, 'pg_mfa_gate($user_id, $username, $send_to, $remember, $step_origin, $step_return, $label)') !== false,
		'signin.php hands both to the second step');
}

function test_the_membership_hand_over_reaches_the_designed_page()
{
	pg_assert_same('/join?send_to=%2Fmembers', pg_signin_membership_landing('/join', '/pinegrap/membership_entrance.php', '/members'),
		'the designed membership page, which reads the hand-over itself');
	pg_assert_same('/join', pg_signin_membership_landing('/join', '/pinegrap/membership_entrance.php', ''));
	pg_assert_same('/pinegrap/membership_entrance.php?send_to=%2Fmembers', pg_signin_membership_landing('', '/pinegrap/membership_entrance.php', '/members'),
		'no designed page: the classic screen');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/signin.php');
	pg_assert_same(true, strpos($source, 'pg_signin_membership_landing(pg_signin_membership_page_url()') !== false, 'signin.php asks for it');
}

function test_an_answer_that_comes_after_the_provider_was_turned_off_is_refused()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/signin.php');
	$start = strpos($source, 'function pg_signin_finish(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);
	$enabled = strpos($body, '!pg_signin_enabled($key)');

	pg_assert_same(true, ($enabled !== false) && ($enabled < strpos($body, 'token_request')), 'asked before the code is exchanged');
}
