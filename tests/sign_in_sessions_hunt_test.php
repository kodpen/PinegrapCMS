<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Sign-in sessions: which remember-me tokens a sign-out revokes
 * (pg_logout_token_plan()), and the quiet bind that never mints a token
 * for a "log in as" session.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_logout_revokes_the_bound_token_without_a_cookie()
{
	$bound = str_repeat('a', 24);

	pg_assert_same(
		array('revoke' => array($bound), 'clear_cookie' => true),
		pg_logout_token_plan('', 0, $bound, 7, 7, false),
		'a browser that stopped sending the cookie still has its session token revoked');
}

function test_logout_revokes_a_verified_cookie_once()
{
	$selector = str_repeat('b', 24);

	pg_assert_same(
		array('revoke' => array($selector), 'clear_cookie' => true),
		pg_logout_token_plan($selector, 7, $selector, 7, 7, false),
		'the cookie and the binding naming the same token revoke it once');

	pg_assert_same(
		array('revoke' => array($selector), 'clear_cookie' => true),
		pg_logout_token_plan($selector, 7, '', 0, 0, false),
		'a cookie whose validator verified is revoked without a session');
}

function test_logout_leaves_an_unverified_cookie_selector_alone()
{
	pg_assert_same(
		array('revoke' => array(), 'clear_cookie' => true),
		pg_logout_token_plan(str_repeat('c', 24), 0, '', 0, 0, false),
		'a selector whose validator did not verify is not revoked, only the cookie is cleared');

	pg_assert_same(
		array('revoke' => array(), 'clear_cookie' => true),
		pg_logout_token_plan('not-a-selector', 9, '', 0, 0, false),
		'a malformed selector is never revoked');
}

function test_logout_after_log_in_as_keeps_the_operator_token()
{
	$operator = str_repeat('d', 24);
	$member = str_repeat('e', 24);

	pg_assert_same(
		array('revoke' => array(), 'clear_cookie' => false),
		pg_logout_token_plan($operator, 0, '', 0, 7, true),
		'the operator\'s cookie stays so the operator is signed back in');

	pg_assert_same(
		array('revoke' => array($member), 'clear_cookie' => true),
		pg_logout_token_plan($member, 0, $member, 7, 7, true),
		'a token minted for the account left is revoked and its cookie cleared');

	pg_assert_same(
		array('revoke' => array(), 'clear_cookie' => false),
		pg_logout_token_plan($operator, 0, $operator, 3, 7, true),
		'a binding of another account is never revoked by this sign-out');
}

function test_logout_uses_the_plan()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/forms.php');
	$start = strpos($source, 'function logout()');
	$body = ($start === false) ? '' : substr($source, $start, 3000);

	pg_assert_contains('pg_logout_token_plan(', $body, 'logout() asks the plan');
	pg_assert_contains("\$_SESSION['software']['auth_selector']", $body, 'logout() reads the session binding before the session ends');
}

function test_quiet_bind_skips_a_log_in_as_session()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/auth.php');
	$at = strpos($source, "} elseif (empty(\$_SESSION['software']['auth_bind_attempted'])");
	$block = ($at === false) ? '' : substr($source, $at, 400);

	pg_assert_contains("empty(\$_SESSION['software']['logged_in_as_different_user'])", $block,
		'the quiet bind mints no token into the operator\'s cookie');
}
