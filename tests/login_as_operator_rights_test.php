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

/**
 * The reason a "log in as" session ends, asked of the product's own code with
 * the sign-in rows given.
 */
function _login_as_token_reason(array $software, $rows, $failed = false)
{
	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/authentication.php'));
	$space = 'PgLoginAsToken' . bin2hex(random_bytes(6));
	$code = 'namespace ' . $space . '; class db { public static $con = true; public static $rows = array(); public static $failed = false; }
		function mysqli_query($con, $sql) { return db::$failed ? false : $sql; }
		function mysqli_fetch_assoc($sql) { preg_match("/selector = \'([^\']*)\'/", $sql, $match); return db::$rows[$match[1]] ?? null; }
		function escape($value) { return $value; }
		function pg_login_as_broken() { return false; }
		function pg_sign_in_cookie() { return ""; }';

	foreach (array('pg_auth_token_row_is_web', 'pg_login_as_token_broken', 'pg_session_token_binding_broken') as $function) {
		$code .= preg_match('/^function ' . $function . '\(.*?^\}$/ms', $source, $match) ? "\n" . $match[0] : '';
	}

	eval($code);
	$class = $space . '\\db';
	$class::$rows = $rows;
	$class::$failed = $failed;
	$_SESSION = array('sessionuserid' => 9, 'software' => $software);
	$reason = call_user_func($space . '\\pg_session_token_binding_broken');
	$_SESSION = array();

	return $reason;
}

function test_login_as_ends_with_the_operators_own_sign_in()
{
	$own = str_repeat('a', 24);
	$row = array('user_id' => 5, 'expires_at' => time() + 60);
	$software = array('logged_in_as_different_user' => true, 'login_as_operators' => array(5), 'login_as_selector' => $own);
	$ended = 'the operator\'s own sign-in ended';

	pg_assert_same('', _login_as_token_reason($software, array($own => $row)), 'the operator is signed in');
	pg_assert_same($ended, _login_as_token_reason($software, array()), 'signed out of all devices, a new password, switched off');
	pg_assert_same($ended, _login_as_token_reason($software, array($own => array('expires_at' => time() - 1) + $row)), 'the row is out of date');
	pg_assert_same($ended, _login_as_token_reason($software, array($own => array('user_id' => 6) + $row)), 'the row of another account');
	pg_assert_same('', _login_as_token_reason($software, array(), true), 'a query that fails ends nothing');

	pg_assert_same('', _login_as_token_reason(array('login_as_operators' => array(1, 5)) + $software, array($own => array('user_id' => 1) + $row)),
		'the row is the first operator\'s');

	unset($software['login_as_selector']);
	pg_assert_same($ended, _login_as_token_reason($software, array($own => $row)), 'a session that names no row');
	pg_assert_same('', _login_as_token_reason($software, array(), true), 'nor does it end by a query that fails');
	unset($software['login_as_operators']);
	pg_assert_same($ended, _login_as_token_reason($software, array($own => $row)), 'a session that names no operator either');
	pg_assert_same('', _login_as_token_reason(array(), array()), 'a session of the account\'s own');
}

function test_login_as_goes_on_when_the_operators_sign_in_is_renewed()
{
	$own = str_repeat('a', 24);
	$software = array('logged_in_as_different_user' => true, 'login_as_operators' => array(5), 'login_as_selector' => $own);

	pg_assert_same('', _login_as_token_reason($software, array($own => array('user_id' => 5, 'expires_at' => time() + 2592000,
		'last_used_at' => time(), 'validator_hash' => 'another'))));

	// What a renewal leaves alone: the row keeps its selector.
	foreach (array('includes/authentication.php', 'includes/fn/auth.php', 'includes/api/storefront_session.php', 'change_password.php', 'view_sessions.php') as $file) {
		preg_match_all('/UPDATE auth_tokens\s+SET(.*?)WHERE/s', file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $updates);
		pg_assert_true(count($updates[1]) > 0, $file . ' renews a row');

		foreach ($updates[1] as $set) {
			pg_assert_same(0, preg_match('/\bselector\s*=/', $set), $file . ': no statement renames a row');
		}
	}
}

function test_login_as_keeps_the_operators_sign_in_row()
{
	$_SESSION = array('software' => array('login_as_selector' => 'x', 'login_as_operators' => array(5)));
	pg_session_sign_in(9, 'bob');
	pg_assert_true(!isset($_SESSION['software']['login_as_selector']), 'a sign-in of its own forgets it');
	$_SESSION = array();

	$screen = file_get_contents(PG_FUNCTIONS_DIR . '/login_as_user.php');
	$sign_in = strpos($screen, 'pg_session_sign_in($login_as_user_id');
	pg_assert_true(strpos($screen, "['login_as_selector'] = ", $sign_in) !== false, 'set after the sign-in, which clears it');
	pg_assert_true(strpos($screen, '$login_as_selector = ') < strpos($screen, 'pg_session_install_open_fresh()'), 'read from the operator\'s own session');

	pg_assert_true(strpos($screen, 'pg_auth_token_verify(pg_sign_in_cookie()) === (int) USER_ID') !== false, 'or from the cookie, when that session noted none');

	$change = file_get_contents(PG_FUNCTIONS_DIR . '/change_password.php');
	pg_assert_true(strpos($change, "['login_as_selector'] = ") !== false, 'a password changed in the session keeps it');
}
