<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Passkeys and two-step sign-in: a reset link opens no session for an
 * account that still owes the two-step setup its role requires
 * (pg_post_password_signin_refusal()), and the sign-outs of the passkey and
 * two-step code go through pg_auth_token_revoke(), so each browser's device
 * notifications end with its session.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_reset_link_refuses_an_owed_two_step_setup()
{
	pg_assert_same('factor', pg_post_password_signin_refusal(false, 2, false, true), 'a manager whose role requires two-step and who has none');
	pg_assert_same('factor', pg_post_password_signin_refusal(false, 3, true, true), 'the owed setup is named before the block list');
	pg_assert_same('factor', pg_post_password_signin_refusal(true, 0, false, false), 'a second factor still refuses');
	pg_assert_same('', pg_post_password_signin_refusal(false, 2, false, false), 'nothing owed opens the session');
	pg_assert_same('', pg_post_password_signin_refusal(false, 2, false), 'the owed setup defaults to none');
}

function test_reset_link_asks_whether_the_setup_is_owed()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/auth.php');
	$start = strpos($source, 'function pg_post_password_signin(');

	pg_assert_true($start !== false, 'pg_post_password_signin() is in auth.php');

	$body = substr($source, $start, 1200);

	pg_assert_true(strpos($body, 'pg_mfa_required_for_user(') !== false, 'the reset link asks whether the role requires a second factor');
}

function test_passkey_and_two_step_sign_outs_end_device_notifications()
{
	foreach (array('includes/fn/passkeys.php', 'includes/settings/security.save.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_true(stripos($source, 'DELETE FROM auth_tokens') === false,
			$file . ' signs browsers out through pg_auth_token_revoke(), not a bare DELETE that leaves their notifications');
		pg_assert_true(strpos($source, 'pg_auth_token_revoke_selectors(') !== false,
			$file . ' revokes the tokens it picks one by one');
	}
}
