<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A sign-in waiting at its second step or at the device-limit question ends
 * when the account behind it was deleted, disabled or given another password
 * meanwhile (pg_sign_in_step_refused() in includes/fn/mfa.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_a_waiting_sign_in_goes_on_while_the_account_is_as_it_was()
{
	pg_assert_same(false, pg_sign_in_step_refused(array('user_password_changed_at' => '900', 'user_disabled_at' => '0'), 1000));
	pg_assert_same(false, pg_sign_in_step_refused(array('user_password_changed_at' => '1000', 'user_disabled_at' => '0'), 1000), 'signed in within the second of the change');
	pg_assert_same(false, pg_sign_in_step_refused(array('user_id' => '5'), 1000), 'the columns do not exist yet');
}

function test_a_waiting_sign_in_ends_with_the_account()
{
	pg_assert_same(true, pg_sign_in_step_refused(array('user_password_changed_at' => '1001', 'user_disabled_at' => '0'), 1000), 'the password was replaced after it');
	pg_assert_same(true, pg_sign_in_step_refused(array('user_password_changed_at' => '900', 'user_disabled_at' => '1001'), 1000), 'disabled');
	pg_assert_same(true, pg_sign_in_step_refused(null, 1000), 'deleted');
}

function test_both_waiting_screens_ask_before_anything_is_carried_out()
{
	foreach (array('mfa.php', 'device_limit.php') as $file) {
		$screen = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		$asked = strpos($screen, 'pg_sign_in_step_account_refused($pending)');

		pg_assert_true($asked !== false, $file . ' asks the account again');
		pg_assert_true($asked !== false && $asked < strpos($screen, "\$_SERVER['REQUEST_METHOD'] === 'POST'"), $file . ' asks it before a posted choice');
	}
}
