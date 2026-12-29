<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the two-step sign-in primitives in includes/fn/mfa.php: base32
 * (RFC 4648), TOTP (RFC 6238 / RFC 4226), the key URI and recovery codes.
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

// The SHA1 seed of the RFC 6238 Appendix B test vectors.
function mfa_test_rfc_secret()
{
	return '12345678901234567890';
}

// RFC 4648 section 10 test vectors, encoded with padding.
function test_mfa_base32_encode_rfc4648_vectors()
{
	$vectors = array(
		'' => '',
		'f' => 'MY======',
		'fo' => 'MZXQ====',
		'foo' => 'MZXW6===',
		'foob' => 'MZXW6YQ=',
		'fooba' => 'MZXW6YTB',
		'foobar' => 'MZXW6YTBOI======',
	);

	foreach ($vectors as $plain => $encoded) {
		pg_assert_same($encoded, pg_base32_encode((string) $plain), var_export($plain, true));
	}
}

// Every RFC 4648 vector decodes back to its input, and random bytes survive
// the round trip.
function test_mfa_base32_decode_round_trip()
{
	foreach (array('', 'f', 'fo', 'foo', 'foob', 'fooba', 'foobar') as $plain) {
		pg_assert_same($plain, pg_base32_decode(pg_base32_encode($plain)), var_export($plain, true));
	}

	$bytes = random_bytes(37);
	pg_assert_same($bytes, pg_base32_decode(pg_base32_encode($bytes)), 'random bytes');
}

// A hand-typed key: lower case, spaces, no padding - decodes the same.
function test_mfa_base32_decode_is_tolerant()
{
	pg_assert_same('foobar', pg_base32_decode('mzxw 6ytb oi'));
	pg_assert_same('foobar', pg_base32_decode('MZXW6YTBOI'));
	pg_assert_same('foob', pg_base32_decode(" mzxw6yq\t"));
}

// A character outside the alphabet rejects the whole input.
function test_mfa_base32_decode_rejects_invalid_character()
{
	pg_assert_same('', pg_base32_decode('MZXW1'));
	pg_assert_same('', pg_base32_decode('MZ=XW6'), 'padding inside');
	pg_assert_same('', pg_base32_decode('MZXW-6YTB'), 'separator');
}

// RFC 6238 Appendix B, SHA1, eight digits.
function test_mfa_totp_code_rfc6238_vectors()
{
	$vectors = array(
		59 => '94287082',
		1111111109 => '07081804',
		1111111111 => '14050471',
		1234567890 => '89005924',
		2000000000 => '69279037',
		20000000000 => '65353130',
	);

	foreach ($vectors as $time => $code) {
		pg_assert_same($code, pg_totp_code(mfa_test_rfc_secret(), pg_totp_step($time), 8), 'T=' . $time);
	}
}

// The six-digit code is the last six digits of the same value.
function test_mfa_totp_code_six_digits()
{
	pg_assert_same(1, pg_totp_step(59));
	pg_assert_same('287082', pg_totp_code(mfa_test_rfc_secret(), 1));
	pg_assert_same('081804', pg_totp_code(mfa_test_rfc_secret(), pg_totp_step(1111111109)), 'leading zero kept');
}

// The step is the whole number of 30-second periods.
function test_mfa_totp_step_floors()
{
	pg_assert_same(0, pg_totp_step(29));
	pg_assert_same(1, pg_totp_step(30));
	pg_assert_same(37037036, pg_totp_step(1111111109));
	pg_assert_same(2, pg_totp_step(59, 20), 'custom period');
}

// The current code is accepted and the accepted step is returned.
function test_mfa_totp_verify_accepts_current_code()
{
	$secret = mfa_test_rfc_secret();
	$now = 1111111109;
	$step = pg_totp_step($now);

	pg_assert_same($step, pg_totp_verify($secret, pg_totp_code($secret, $step), $now, 0));
}

// One step of drift either way is accepted; two is not.
function test_mfa_totp_verify_window()
{
	$secret = mfa_test_rfc_secret();
	$now = 1111111109;
	$step = pg_totp_step($now);

	pg_assert_same($step - 1, pg_totp_verify($secret, pg_totp_code($secret, $step - 1), $now, 0), '-1');
	pg_assert_same($step + 1, pg_totp_verify($secret, pg_totp_code($secret, $step + 1), $now, 0), '+1');
	pg_assert_false(pg_totp_verify($secret, pg_totp_code($secret, $step - 2), $now, 0), '-2');
	pg_assert_false(pg_totp_verify($secret, pg_totp_code($secret, $step + 2), $now, 0), '+2');
}

// A code whose step was already accepted is refused, as is an earlier step
// once a later one was accepted.
function test_mfa_totp_verify_refuses_replay()
{
	$secret = mfa_test_rfc_secret();
	$now = 1111111109;
	$step = pg_totp_step($now);
	$code = pg_totp_code($secret, $step);

	$accepted = pg_totp_verify($secret, $code, $now, 0);
	pg_assert_same($step, $accepted);
	pg_assert_false(pg_totp_verify($secret, $code, $now, $accepted), 'same code again');
	pg_assert_false(pg_totp_verify($secret, pg_totp_code($secret, $step - 1), $now, $step), 'earlier window');
}

// Only exactly six ASCII digits are checked at all.
function test_mfa_totp_verify_refuses_malformed_code()
{
	$secret = mfa_test_rfc_secret();
	$now = 1111111109;
	$code = pg_totp_code($secret, pg_totp_step($now));

	pg_assert_false(pg_totp_verify($secret, substr($code, 1), $now, 0), 'five digits');
	pg_assert_false(pg_totp_verify($secret, '12a456', $now, 0), 'letter');
	pg_assert_false(pg_totp_verify($secret, $code . "\n", $now, 0), 'trailing newline');
	pg_assert_false(pg_totp_verify($secret, pg_totp_code($secret, pg_totp_step($now), 8), $now, 0), 'eight digits');
}

// A wrong code is refused, and so is any code against an empty key.
function test_mfa_totp_verify_refuses_wrong_code()
{
	$secret = mfa_test_rfc_secret();
	$now = 1111111109;
	$step = pg_totp_step($now);
	$good = pg_totp_code($secret, $step);
	$wrong = str_pad((string) (((int) $good + 1) % 1000000), 6, '0', STR_PAD_LEFT);

	pg_assert_false(pg_totp_verify($secret, $wrong, $now, 0));
	pg_assert_false(pg_totp_verify('', pg_totp_code('', $step), $now, 0), 'empty key');
}

// A new secret is 20 random bytes.
function test_mfa_totp_secret_is_twenty_random_bytes()
{
	$first = pg_totp_secret();

	pg_assert_same(20, strlen($first));
	pg_assert_false($first === pg_totp_secret());
}

// Ten distinct codes in the XXXX-XXXX shape, without I, O, 0 or 1.
function test_mfa_recovery_codes_shape()
{
	$codes = pg_mfa_recovery_codes(10);

	pg_assert_same(10, count($codes));
	pg_assert_same(10, count(array_unique($codes)), 'distinct');

	foreach ($codes as $code) {
		pg_assert_same(1, preg_match('/^[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}$/D', $code), $code);
	}
}

// Case, separator and spaces do not matter; the hash is SHA-256 hex.
function test_mfa_recovery_normalize_and_hash()
{
	pg_assert_same('AB12CD34', pg_mfa_recovery_normalize('ab12-cd34 '));
	pg_assert_same(1, preg_match('/^[0-9a-f]{64}$/D', pg_mfa_recovery_hash('ABCD-EFGH')));
	pg_assert_same(pg_mfa_recovery_hash('ABCDEFGH'), pg_mfa_recovery_hash('abcd-efgh'));
	pg_assert_same(hash('sha256', 'ABCDEFGH'), pg_mfa_recovery_hash('ABCD EFGH'));
}

// Six digits are a TOTP code, eight code characters in any case or spacing
// a recovery code; anything else is neither.
function test_mfa_code_kind()
{
	pg_assert_same('totp', pg_mfa_code_kind('123456'));
	pg_assert_same('totp', pg_mfa_code_kind(' 123 456 '));
	pg_assert_same('recovery', pg_mfa_code_kind('ABCD-EFGH'));
	pg_assert_same('recovery', pg_mfa_code_kind('abcdefgh'));
	pg_assert_same('recovery', pg_mfa_code_kind('2345 6789'));
	pg_assert_same('recovery', pg_mfa_code_kind('12345678'));
	pg_assert_same('', pg_mfa_code_kind('12345'));
	pg_assert_same('', pg_mfa_code_kind('1234567'));
	pg_assert_same('', pg_mfa_code_kind('ABCD-EFG'));
	pg_assert_same('', pg_mfa_code_kind(''));
}

// The key URI: issuer and account percent-encoded, unpadded secret, the
// defaults spelled out.
function test_mfa_totp_uri()
{
	$uri = pg_totp_uri('My Site', 'ayşe@example.com', mfa_test_rfc_secret());

	pg_assert_same(
		'otpauth://totp/My%20Site:ay%C5%9Fe%40example.com?secret=GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'
			. '&issuer=My%20Site&algorithm=SHA1&digits=6&period=30',
		$uri);

	// A key whose base32 form is padded loses the padding in the URI.
	parse_str((string) parse_url(pg_totp_uri('X', 'y', 'foo'), PHP_URL_QUERY), $query);
	pg_assert_same('MZXW6', $query['secret'], 'no padding');
}

// The label is "issuer:account" and apps split it at its first colon, so
// neither part may carry one; the issuer parameter matches the label's prefix.
function test_mfa_totp_uri_strips_colons_from_label()
{
	$uri = pg_totp_uri('Acme: Shop', 'team:ops', 'foo');
	$label = rawurldecode((string) parse_url($uri, PHP_URL_PATH));

	pg_assert_same('/Acme Shop:teamops', $label, 'one colon, between issuer and account');

	parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);
	pg_assert_same('Acme Shop', $query['issuer'], 'issuer parameter matches the label');
}

// The key for typing: unpadded base32 in groups of four, read back as is.
function test_mfa_format_secret_groups_of_four()
{
	pg_assert_same('GEZD GNBV GY3T QOJQ GEZD GNBV GY3T QOJQ', pg_mfa_format_secret(mfa_test_rfc_secret()));
	pg_assert_same('MZXW 6', pg_mfa_format_secret('foo'));
	pg_assert_same('', pg_mfa_format_secret(''));
	pg_assert_same(mfa_test_rfc_secret(), pg_base32_decode(pg_mfa_format_secret(mfa_test_rfc_secret())));
}

// Each refusal of the shared proof check has its sentence; the password and
// code sentences are the ones the sign-in and account screens already show.
// The lockout minutes are given: read from the settings they need a database.
function test_mfa_reauth_message()
{
	pg_assert_same('', pg_mfa_reauth_message('', 15));

	$sentences = array();

	foreach (array('attempts', 'locked', 'password', 'code', 'email_code', 'email_expired') as $refusal) {
		$sentences[$refusal] = pg_mfa_reauth_message($refusal, 15);
		pg_assert_true($sentences[$refusal] !== '', $refusal);
	}

	pg_assert_same(count($sentences), count(array_unique($sentences)), 'each its own sentence');

	pg_assert_same(
		lang('The password you entered is incorrect. Please remember that passwords are case sensitive.'),
		pg_mfa_reauth_message('password'));
	pg_assert_same(
		lang('That code was not accepted. Each code works once: wait for the next one, and check the time on your phone.'),
		pg_mfa_reauth_message('code'));
	pg_assert_same(
		lang('Too many attempts. Please wait a few minutes and try again.'),
		pg_mfa_reauth_message('attempts'));
	pg_assert_contains('15', pg_mfa_reauth_message('locked', 15), 'lockout minutes');
}

// Which step a sign-in owes: a code or a passkey is asked for when the
// account has either; setup only when its role requires a factor and it
// has neither.
function test_mfa_gate_mode()
{
	pg_assert_same('verify', pg_mfa_gate_mode(true, false, false));
	pg_assert_same('verify', pg_mfa_gate_mode(true, false, true));
	pg_assert_same('verify', pg_mfa_gate_mode(false, true, false));
	pg_assert_same('verify', pg_mfa_gate_mode(false, true, true));
	pg_assert_same('verify', pg_mfa_gate_mode(true, true, true));
	pg_assert_same('setup', pg_mfa_gate_mode(false, false, true));
	pg_assert_same('', pg_mfa_gate_mode(false, false, false));
}

// What POST /auth/login asks of an account: the authenticator code while
// TOTP is on, a refusal for an account whose only second step is a passkey
// (a device cannot run the ceremony), setup when the role requires a factor
// and the account has none, nothing otherwise.
function test_mfa_device_step()
{
	pg_assert_same('otp', pg_mfa_device_step(true, false, false));
	pg_assert_same('otp', pg_mfa_device_step(true, true, false), 'TOTP is asked for when both are kept');
	pg_assert_same('otp', pg_mfa_device_step(true, true, true));
	pg_assert_same('unsupported', pg_mfa_device_step(false, true, false), 'passkey only');
	pg_assert_same('unsupported', pg_mfa_device_step(false, true, true), 'passkey only, required role');
	pg_assert_same('setup', pg_mfa_device_step(false, false, true));
	pg_assert_same('', pg_mfa_device_step(false, false, false));
}

// New recovery codes ask for a TOTP code while TOTP is on, an e-mailed code
// for an account whose second factor is its passkeys, nothing otherwise.
function test_mfa_recovery_proof()
{
	pg_assert_same('totp', pg_mfa_recovery_proof(true, false));
	pg_assert_same('totp', pg_mfa_recovery_proof(true, true), 'TOTP wins over passkeys');
	pg_assert_same('email', pg_mfa_recovery_proof(false, true));
	pg_assert_same('', pg_mfa_recovery_proof(false, false));
}

// A passkey counts as a second step wherever a code does: a request that
// carries only a password (api.php, ShipWorks) is refused for an account
// with either, and the user screen shows two-step on, with its reset, for
// an account whose only factor is a passkey.
function test_mfa_password_only_paths_count_passkeys()
{
	$auth = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/auth.php');
	pg_assert_contains("if (\$api_password_ok && pg_mfa_has_factor(\$cred['user_id']))", $auth, 'api.php password sign-in');
	$shipworks = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/shipworks.php');
	pg_assert_contains("pg_mfa_has_factor((int) \$user['id'])", $shipworks, 'ShipWorks');
	$edit_user = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_user.php');
	pg_assert_contains("pg_mfa_table_exists() && pg_mfa_has_factor((int) \$_GET['id'])", $edit_user, 'user screen state and reset');
}

// New recovery codes are proved with a TOTP code alone. A recovery code
// typed there is refused before it reaches pg_mfa_verify_code(), which
// would spend it: the account lost one of its codes and got no new set.
function test_mfa_verify_totp_never_spends_a_recovery_code()
{
	pg_assert_true(function_exists('pg_mfa_verify_totp'), 'pg_mfa_verify_totp() exists');

	if (!function_exists('pg_mfa_verify_totp')) {
		return;
	}

	// These return before any query: there is no database here.
	pg_assert_same(false, pg_mfa_verify_totp(5, 'abcd-efgh'), 'a recovery code');
	pg_assert_same(false, pg_mfa_verify_totp(5, 'ABCDEFGH'), 'a recovery code without its dash');
	pg_assert_same(false, pg_mfa_verify_totp(5, ''), 'nothing typed');
	pg_assert_same(false, pg_mfa_verify_totp(5, '12345'), 'five digits');

	$endpoint = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/account_security.php');
	pg_assert_contains('if (!pg_mfa_verify_totp($user_id, $mfa_code)) {', $endpoint, 'account_security.php asks for a TOTP code only');
	pg_assert_true(strpos($endpoint, 'pg_mfa_verify_code(') === false, 'account_security.php never calls pg_mfa_verify_code()');
}

// Turning on an authenticator key asks for the session alone. An account
// whose second factor is already its passkeys keeps its unused recovery
// codes then: new codes for such an account need the password and an
// e-mailed code (account_security.php), and a stolen session must not get a
// fresh set while the owner's own codes stop working.
function test_mfa_setup_keeps_codes_of_a_passkey_account()
{
	pg_assert_true(function_exists('pg_mfa_setup_keeps_codes'), 'pg_mfa_setup_keeps_codes() exists');

	if (!function_exists('pg_mfa_setup_keeps_codes')) {
		return;
	}

	pg_assert_same(true, pg_mfa_setup_keeps_codes(true, 10), 'passkey account with codes left');
	pg_assert_same(true, pg_mfa_setup_keeps_codes(true, 1), 'passkey account with one code left');
	pg_assert_same(false, pg_mfa_setup_keeps_codes(true, 0), 'passkey account with no code left');
	pg_assert_same(false, pg_mfa_setup_keeps_codes(false, 4), 'no passkey: a fresh set as before');
	pg_assert_same(false, pg_mfa_setup_keeps_codes(false, 0), 'no passkey, no codes');

	// mfa.php completes the sign-in when no codes are to be shown.
	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/mfa.php');
	pg_assert_contains('if ($codes === array()) {', $screen, 'mfa.php signs in when the codes were kept');
}

// The tokens a two-step change revokes go through pg_auth_token_revoke(),
// which also ends the device notifications of their browsers.
function test_mfa_revoke_other_sessions_ends_their_notifications()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/mfa.php');
	$start = strpos($source, 'function pg_mfa_revoke_other_sessions(');
	pg_assert_true($start !== false, 'pg_mfa_revoke_other_sessions() found');
	$body = substr($source, (int) $start, 2500);
	$body = substr($body, 0, (int) strpos($body, "\n}\n"));

	pg_assert_contains('pg_auth_token_revoke((string) $selector)', $body, 'each other token revoked with its notifications');
	pg_assert_true(strpos($body, 'DELETE FROM auth_tokens') === false, 'no bare DELETE that leaves push subscriptions behind');
}

// On a server without the key the secrets were sealed with, a right code was
// refused with "check the time on your phone", for ever.
function test_mfa_refused_code_says_when_the_app_cannot_be_read()
{
	pg_assert_contains('recovery codes', pg_mfa_code_refused_text('123456', ''), 'the way in that still works');
	pg_assert_contains('check the time', pg_mfa_code_refused_text('123456', 'secret'), 'a wrong code');
	pg_assert_contains('check the time', pg_mfa_code_refused_text('ABCD-FGHJ', ''), 'a wrong recovery code is no matter of the key');
	pg_assert_contains('pg_mfa_code_refused_text($code, ', (string) file_get_contents(PG_FUNCTIONS_DIR . '/mfa.php'), 'the sign-in asks it');
}
