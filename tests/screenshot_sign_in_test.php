<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The browser scripts that open the panel on a sandbox sign in through one
 * function (tools/screenshots/sign_in.js). Each had its own copy, which
 * pressed input[type="submit"] and typed a username: a sign-in page with a
 * button, or with an e-mail only field, stopped every one of them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_browser_scripts_share_one_sign_in()
{
	$root = dirname(__DIR__);
	$scripts = array_merge(
		glob($root . '/tools/screenshots/*.js'),
		glob($root . '/tools/prototype_speed/*.js'),
		glob($root . '/tests/js/*.js')
	);
	$users = 0;

	foreach ($scripts as $script) {
		$name = substr($script, strlen($root) + 1);
		$source = (string) file_get_contents($script);

		if ($name === 'tools/screenshots/sign_in.js') {
			continue;
		}

		pg_assert_false((bool) preg_match('/fill\([^\n]*name="password"/', $source), $name . ': fills no password field of its own');

		if (strpos($source, 'sign_in.js') !== false) {
			$users++;
		}
	}

	pg_assert_same(7, $users, 'the scripts that sign in use the shared function');
}

function test_sign_in_uses_the_sandbox_account_and_either_button()
{
	$root = dirname(__DIR__);
	$source = (string) file_get_contents($root . '/tools/screenshots/sign_in.js');
	$sandbox = (string) file_get_contents($root . '/tools/setup_sandbox.sh');

	preg_match('/^ADMIN_EMAIL="([^"]+)"/m', $sandbox, $email);
	preg_match('/^ADMIN_PASSWORD="([^"]+)"/m', $sandbox, $password);

	pg_assert_contains("'" . ($email[1] ?? '?') . "'", $source, 'the address the sandbox gives its administrator');
	pg_assert_contains("'" . ($password[1] ?? '?') . "'", $source, 'and its password');
	pg_assert_contains('button[type="submit"]', $source, 'a button');
	pg_assert_contains('input[type="submit"]', $source, 'or an input');
}
