<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the install screen's lock (install/index.php) keeping the
 * control panel's sign-in rules: a disabled administrator cannot open it,
 * and an administrator with a second step set up, or whose role must have
 * one, passes that step on the panel's second-step screen (mfa.php) before
 * the installation screen opens.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * The body of one function of the install screen.
 *
 * @param string $name
 * @return string
 */
function install_unlock_second_step_test_function($name)
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/install/index.php');
	$from = strpos($source, 'function ' . $name . '(');

	pg_assert_true($from !== false, $name);

	$body = (string) substr($source, (int) $from);
	$next = preg_match('/\nfunction [a-z_]+\(/', $body, $match, PREG_OFFSET_CAPTURE, 1);

	return $next ? substr($body, 0, $match[0][1]) : $body;
}

// The outcome of a right password on the lock: a disabled account is refused
// whatever factor it has; a factor asks for it; a role that must have one and
// has none sets it up; otherwise the lock opens.
function test_install_unlock_step_outcomes()
{
	pg_assert_same('refuse', pg_mfa_install_unlock_step(true, false, false, false));
	pg_assert_same('refuse', pg_mfa_install_unlock_step(true, true, true, true), 'disabled wins over a factor');
	pg_assert_same('verify', pg_mfa_install_unlock_step(false, true, false, false));
	pg_assert_same('verify', pg_mfa_install_unlock_step(false, false, true, false), 'a passkey is a factor');
	pg_assert_same('verify', pg_mfa_install_unlock_step(false, true, true, true));
	pg_assert_same('setup', pg_mfa_install_unlock_step(false, false, false, true));
	pg_assert_same('open', pg_mfa_install_unlock_step(false, false, false, false));
}

// The lock screen asks the outcome only after the password checked out, and
// opens itself only when nothing more is owed.
function test_install_lock_screen_asks_the_second_step_before_unlocking()
{
	$screen = install_unlock_second_step_test_function('output_install_lock_screen');

	$password = strpos($screen, 'pg_password_verify(');
	$step = strpos($screen, 'pg_mfa_install_unlock_step(');
	$unlock = strpos($screen, 'set_install_unlocked(');

	pg_assert_true($step !== false, 'the outcome is asked');
	pg_assert_true(($password !== false) && ($step !== false) && ($password < $step), 'after the password');
	pg_assert_true(($step !== false) && ($unlock !== false) && ($step < $unlock), 'before the screen is unlocked');
	pg_assert_contains("'open'", $screen, 'only an open outcome unlocks');
	pg_assert_contains('pg_user_id_is_disabled(', $screen, 'the disabled state is read');
	pg_assert_contains('pg_mfa_pending_begin(', $screen, 'a factor is handed to the second-step screen');
	pg_assert_contains('/mfa.php', $screen, 'which is mfa.php');
}

// The panel's gate and the lock start the second step the same way.
function test_mfa_gate_and_install_lock_share_the_pending_record()
{
	$mfa = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/mfa.php');
	$from = strpos($mfa, 'function pg_mfa_gate(');

	pg_assert_true($from !== false, 'pg_mfa_gate');
	pg_assert_contains('pg_mfa_pending_begin(', (string) substr($mfa, (int) $from, 2000), 'the gate writes the record through the shared helper');
}

// A session that is signed in to the panel opens the screen only while its
// account is enabled; the legacy bridge pairs are read the same way.
function test_install_signed_in_administrator_must_be_enabled()
{
	$check = install_unlock_second_step_test_function('check_if_administrator_is_logged_in');

	pg_assert_same(2, substr_count($check, 'pg_user_enabled_sql('), 'both the session and the bridge queries');
}
