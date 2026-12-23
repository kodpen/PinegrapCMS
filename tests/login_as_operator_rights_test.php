<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * "Login as User" lasts only while the operator behind it may still open the
 * account: the operators are kept in the session and asked on every request
 * (pg_login_as_refused() in includes/authentication.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _login_as_people($roles, $disabled = array())
{
	$people = array();

	foreach ($roles as $id => $role) {
		$people[$id] = array('role' => $role, 'disabled' => in_array($id, $disabled, true));
	}

	return $people;
}

function test_login_as_stands_while_the_operator_outranks_the_account()
{
	pg_assert_same(false, pg_login_as_refused(array(5), 9, _login_as_people(array(5 => 2, 9 => 3))), 'a manager in a user');
	pg_assert_same(false, pg_login_as_refused(array(5), 9, _login_as_people(array(5 => 0, 9 => 0))), 'an administrator in an administrator');
	pg_assert_same(false, pg_login_as_refused(array(1, 5), 9, _login_as_people(array(1 => 0, 5 => 2, 9 => 3))), 'an administrator through a manager');
	pg_assert_same(false, pg_login_as_refused(array(), 9, _login_as_people(array(9 => 3))), 'a session that names no operator');
}

function test_login_as_ends_when_the_account_is_promoted()
{
	pg_assert_same(true, pg_login_as_refused(array(5), 9, _login_as_people(array(5 => 2, 9 => 0))), 'the user became an administrator');
	pg_assert_same(true, pg_login_as_refused(array(5), 9, _login_as_people(array(5 => 2, 9 => 2))), 'the user became a manager');
}

function test_login_as_ends_when_the_operator_loses_the_right()
{
	pg_assert_same(true, pg_login_as_refused(array(5), 9, _login_as_people(array(5 => 3, 9 => 3))), 'demoted to a user');
	pg_assert_same(true, pg_login_as_refused(array(5), 9, _login_as_people(array(9 => 3))), 'deleted');
	pg_assert_same(true, pg_login_as_refused(array(5), 9, _login_as_people(array(5 => 0, 9 => 3), array(5))), 'disabled');
	pg_assert_same(true, pg_login_as_refused(array(1, 5), 9, _login_as_people(array(1 => 3, 5 => 2, 9 => 3))), 'the first operator of two');
}

function test_a_sign_in_of_its_own_forgets_the_operators()
{
	$_SESSION = array('software' => array('logged_in_as_different_user' => true, 'login_as_operators' => array(5)));
	pg_session_sign_in(9, 'bob');
	pg_assert_true(!isset($_SESSION['software']['login_as_operators']));
	$_SESSION = array();
}

function test_login_as_names_its_operator_and_is_asked_on_every_request()
{
	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/login_as_user.php');
	$sign_in = strpos($screen, 'pg_session_sign_in($login_as_user_id');
	pg_assert_true($sign_in !== false && strpos($screen, "['login_as_operators'] = ", $sign_in) !== false, 'set after the sign-in, which clears it');

	$shared = file_get_contents(PG_FUNCTIONS_DIR . '/includes/authentication.php');
	$check = substr($shared, strpos($shared, 'function pg_session_token_binding_broken()'), 900);
	pg_assert_true(strpos($check, 'pg_login_as_broken()') !== false, 'the check both initialize_user()s run asks it');

	$change = file_get_contents(PG_FUNCTIONS_DIR . '/change_password.php');
	pg_assert_true(strpos($change, "['login_as_operators'] = ") !== false, 'a password changed in the session keeps the operators');
}
