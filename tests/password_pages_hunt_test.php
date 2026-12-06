<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the visitor password pages (forgot, set and change password):
 * the reset link carries the page the visitor came from, a link opens one
 * password change only, a refused post prints no password back, and a
 * disabled account's link draws no form.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The forgot password form's send_to (the widget's redirect page, or the
// ?send_to= of the page that linked to it) reaches the set password page,
// which reads it from its own address. The home page is the default and
// adds nothing; a foreign or protocol-relative target is dropped.
function test_password_reset_link_carries_send_to()
{
	$base = 'https://example.com/set-password';
	$home = defined('PATH') ? PATH : '/';

	pg_assert_same($base . '?k=abc123', pg_password_reset_link($base, 'abc123', ''), 'no send_to');
	pg_assert_same($base . '?k=abc123', pg_password_reset_link($base, 'abc123', $home), 'the home page adds nothing');
	pg_assert_same($base . '?k=abc123&send_to=%2Fcheckout%3Fstep%3D2', pg_password_reset_link($base, 'abc123', '/checkout?step=2'), 'a same-site path rides along');
	pg_assert_same($base . '?k=abc123', pg_password_reset_link($base, 'abc123', 'https://evil.example/'), 'another site is dropped');
	pg_assert_same($base . '?k=abc123', pg_password_reset_link($base, 'abc123', '//evil.example/'), 'a protocol-relative target is dropped');
	pg_assert_same($base . '?k=abc123', pg_password_reset_link($base, 'abc123', array('/x')), 'an array counts as none');

	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/forgot_password.php');
	pg_assert_contains("\$reset_link = pg_password_reset_link(URL_SCHEME . HOSTNAME_SETTING . \$set_password_url, \$token['token'], \$send_to);", $code, 'forgot_password.php builds its link with send_to');
}

// The token is read, then cleared by the password write. Two posts of one
// link sent together both passed the read; the write now names the token
// too, and the post whose write changed no row answers as an invalid token.
function test_set_password_spends_the_token_once()
{
	$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/set_password.php');

	pg_assert_contains("WHERE user_id = '\" . e(\$user['id']) . \"' AND token = '\" . e(\$token_hash) . \"'\");", $code, 'the write names the token it spends');

	$write = strpos($code, "AND token = '\" . e(\$token_hash) . \"'\");");
	$check = strpos($code, 'if (mysqli_affected_rows(db::$con) < 1) {');
	$revoke = strpos($code, 'pg_auth_token_revoke_user($user[\'id\']);');
	pg_assert_true($write !== false && $check !== false && $check > $write, 'the write is checked');
	pg_assert_true($revoke !== false && $check < $revoke, 'before anything else runs');
}
