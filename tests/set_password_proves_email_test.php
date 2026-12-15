<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that setting a password through the forgotten password e-mail's link
 * records the account's address as proven (user.user_email_verified_at), and
 * that a set password link issued by the panel or drawn on an order receipt
 * does not (pg_set_password_link_proves_email(), set_password.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A forgot password token is a random 16 character string.
function test_forgot_password_link_proves_email()
{
	pg_assert_same(true, pg_set_password_link_proves_email('aB3dE5fG7hJ9kL1m', 5, 1700000000, 'site-key'), 'the forgotten password mail link proves the address');
	pg_assert_same(true, pg_set_password_link_proves_email('aB3dE5fG7hJ9kL1m', 5, 1700000000, ''), 'also on a site without an encryption key');
}

// pg_set_password_link_issue(): Create User, an import, Reset Password & Send
// Link and the order receipt's link.
function test_issued_set_password_link_does_not_prove_email()
{
	$token = pg_set_password_link_token(5, 1700000000, 'site-key');

	pg_assert_same(false, pg_set_password_link_proves_email($token, 5, 1700000000, 'site-key'), 'a link the panel issued is no proof');
	pg_assert_same(false, pg_set_password_link_proves_email($token, 5, 1700000000, 'another-key'), 'nor after the encryption key changed');
	pg_assert_same(false, pg_set_password_link_proves_email(strtoupper($token), 5, 1700000000, 'another-key'), 'whatever the letter case');
}

function test_empty_token_does_not_prove_email()
{
	pg_assert_same(false, pg_set_password_link_proves_email('', 5, 1700000000, 'site-key'), 'no token, no proof');
}

// The stamp follows the write that spends the token, and only for a link the
// forgotten password mail carried.
function test_set_password_stamps_after_the_password_is_saved()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/set_password.php');

	$spent = strpos($source, 'if (mysqli_affected_rows(db::$con) < 1) {');
	$stamp = strpos($source, 'pg_user_email_verified_stamp($user[\'id\']);');
	$proves = strpos($source, 'if (pg_set_password_link_proves_email($token, $user[\'id\'], $user[\'token_timestamp\'], defined(\'ENCRYPTION_KEY\') ? (string) ENCRYPTION_KEY : \'\')) {');

	pg_assert_true($spent !== false, 'the token write is checked');
	pg_assert_true(($proves !== false) && ($proves > $spent), 'the check follows the saved password');
	pg_assert_true(($stamp !== false) && ($stamp > $proves), 'the stamp is inside the check');
	pg_assert_same(1, substr_count($source, 'pg_user_email_verified_stamp($'), 'one stamp');
}
