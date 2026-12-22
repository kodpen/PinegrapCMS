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

require_once(__DIR__ . '/helpers/source_reader.php');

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

// A forgotten password link that first proves a member's address (value 0)
// removes the passkeys, the second step and every provider link; the new
// password stays. Value 1 (counted at the upgrade), a time, staff, a link
// that is no proof and a site before the upgrade remove nothing.
function test_set_password_proof_removes()
{
	$all = array('passkeys', 'two_step', 'other_providers');

	pg_assert_same($all, pg_set_password_proof_removes(true, 0, 3), 'member, never proven');
	pg_assert_same($all, pg_set_password_proof_removes(true, '0', '3'), 'values as the database gives them');
	pg_assert_same(array(), pg_set_password_proof_removes(true, 1, 3), 'member counted at the upgrade');
	pg_assert_same(array(), pg_set_password_proof_removes(true, '1', '3'), 'counted at the upgrade, as a string');
	pg_assert_same(array(), pg_set_password_proof_removes(true, 1765800000, 3), 'member proven before');
	pg_assert_same(array(), pg_set_password_proof_removes(true, 0, 2), 'Manager');
	pg_assert_same(array(), pg_set_password_proof_removes(true, 0, 1), 'Designer');
	pg_assert_same(array(), pg_set_password_proof_removes(true, '0', '0'), 'Administrator');
	pg_assert_same(array(), pg_set_password_proof_removes(false, 0, 3), 'a link that is no proof');
	pg_assert_same(array(), pg_set_password_proof_removes(true, null, 3), 'no column yet');
}

// The notice names only what the account had, and nothing when it had none.
function test_set_password_proof_notice_text()
{
	pg_assert_same('', pg_set_password_proof_notice_text(array()), 'nothing removed, nothing said');

	$text = pg_set_password_proof_notice_text(array('passkeys', 'two_step'));
	pg_assert_contains('passkeys', $text, 'names the passkeys');
	pg_assert_contains('two-step sign-in', $text, 'names the second step');
	pg_assert_contains('added again later', $text, 'says they can be added again');
	pg_assert_false(strpos($text, 'links to other sign-in providers') !== false, 'no provider links named when it had none');
}

// The stamp follows the write that spends the token, and only for a link the
// forgotten password mail carried. What the proof removes is read before the
// stamp, and the removal is the one the provider tie uses.
function test_set_password_stamps_after_the_password_is_saved()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/set_password.php');

	$spent = strpos($source, 'if (mysqli_affected_rows(db::$con) < 1) {');
	$proves = strpos($source, 'pg_set_password_link_proves_email($token, $user[\'id\'], $user[\'token_timestamp\'], defined(\'ENCRYPTION_KEY\') ? (string) ENCRYPTION_KEY : \'\')');
	$apply = strpos($source, 'pg_set_password_link_proof_apply($user[\'id\'], $pg_link_proves)');
	$signin = strpos($source, 'pg_post_password_signin($user[\'id\']');

	pg_assert_true($spent !== false, 'the token write is checked');
	pg_assert_true(($proves !== false) && ($proves > $spent), 'the check follows the saved password');
	pg_assert_true(($apply !== false) && ($apply > $proves), 'the proof is applied after the check');
	pg_assert_true(($signin !== false) && ($signin > $apply), 'before the sign-in, which a second step would refuse');
	pg_assert_same(0, substr_count($source, 'pg_user_email_verified_stamp($'), 'the stamp is inside the apply');

	$auth = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/auth.php');
	$start = strpos($auth, "\nfunction pg_set_password_link_proof_apply(");
	$end = ($start === false) ? false : strpos($auth, "\n}\n", $start);
	$body = ($end === false) ? '' : substr($auth, $start, $end - $start);

	$plan = strpos($body, 'pg_set_password_proof_removes(');
	$remove = strpos($body, 'pg_signin_ways_in_remove($user_id, $remove)');
	$stamp = strpos($body, 'pg_user_email_verified_stamp($user_id)');

	pg_assert_true(($plan !== false) && ($remove !== false) && ($remove > $plan), 'removes what the plan names');
	pg_assert_true(($stamp !== false) && ($stamp > $remove), 'stamps after the value was read and used');
	pg_assert_false(strpos($body, 'pg_mfa_reset(') !== false, 'no copy of the removal');
}
