<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the authenticated sealed form ("pgenc2:", AES-256-GCM) the
 * forms iv, connect, ical and card write: a new value opens, a value in the older
 * AES-256-CBC shape still opens, a wrong key and a changed byte give each
 * opener's failure value, and every column that keeps a sealed value holds
 * the new form's longest value.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/personal_ical.php');

/**
 * A value in the older shape, as the writers sealed it before the
 * authenticated form: AES-256-CBC with the SHA-256 of the key, no MAC.
 *
 * @param string $plain
 * @param string $key
 * @return array [base64 ciphertext, base64 iv]
 */
function sealed_form_test_old($plain, $key)
{
	$iv = random_bytes(16);

	return array(base64_encode(openssl_encrypt($plain, 'aes-256-cbc', hash('sha256', $key, true), OPENSSL_RAW_DATA, $iv)), base64_encode($iv));
}

/**
 * $stored with one byte of its sealed part changed.
 *
 * @param string $stored a "pgenc2:" value
 * @return string
 */
function sealed_form_test_changed($stored)
{
	$raw = base64_decode(substr($stored, 7));
	$raw[strlen($raw) - 1] = chr(ord($raw[strlen($raw) - 1]) ^ 1);

	return 'pgenc2:' . base64_encode($raw);
}

function test_sealed_form_pair_round_trip()
{
	$sealed = pg_sealed_value_seal('a secret', 'key-a');

	pg_assert_same(0, strpos($sealed, 'pgenc2:'), 'the authenticated form');
	pg_assert_true(pg_sealed_value_is_sealed($sealed));
	pg_assert_same('a secret', pg_sealed_value_open($sealed, 'key-a'));
	pg_assert_same('', pg_sealed_value_open(pg_sealed_value_seal('', 'key-a'), 'key-a'), 'an empty value opens to empty');
	pg_assert_same(null, pg_sealed_value_open($sealed, 'key-b'), 'a wrong key');
	pg_assert_same(null, pg_sealed_value_open(sealed_form_test_changed($sealed), 'key-a'), 'a changed byte');
	pg_assert_same(null, pg_sealed_value_open($sealed, ''), 'no key');
	pg_assert_same(null, pg_sealed_value_open('plain text', 'key-a'), 'not the form');
	pg_assert_same('', pg_sealed_value_seal('a secret', ''), 'no key, nothing sealed');
}

// The gateway secrets keep their form: a value sealed before the pair opens.
function test_sealed_form_gateway_values_open_with_the_pair()
{
	$iv = random_bytes(12);
	$tag = '';
	$cipher = openssl_encrypt('gw-secret', 'aes-256-gcm', hash_hmac('sha256', 'pinegrap-gateway-secret-v2', 'key-a', true), OPENSSL_RAW_DATA, $iv, $tag, '', 16);
	$stored = 'pgenc2:' . base64_encode($iv . $tag . $cipher);

	pg_assert_same('gw-secret', pg_sealed_value_open($stored, 'key-a'));
	pg_assert_same('gw-secret', pg_gateway_secret_open($stored, 'key-a'));
	pg_assert_same('gw-secret', pg_gateway_secret_open(pg_gateway_secret_seal('gw-secret', 'key-a'), 'key-a'));
	pg_assert_same('gw-secret', pg_sealed_value_open(pg_gateway_secret_seal('gw-secret', 'key-a'), 'key-a'));
}

function test_sealed_form_iv_writes_the_new_form()
{
	$parts = encrypt_string_with_iv('token-1', 'key-a');
	$stored = $parts[0] . ':' . $parts[1];

	pg_assert_same(0, strpos($stored, 'pgenc2:'), 'stored as the authenticated form');
	pg_assert_same('token-1', pg_sealed_value_open($stored, 'key-a'));

	list($cipher, $iv) = explode(':', $stored, 2);

	pg_assert_same('token-1', decode_ssl_keys($cipher, $iv, 'key-a'), 'the readers split at the first colon');
	pg_assert_same('token-1', pg_ssl_keys_open($cipher, $iv, 'key-a'));
	pg_assert_same('token-1', decode_ssl_keys($stored, '', 'key-a'), 'whole beside an empty IV column');
	pg_assert_same(null, pg_ssl_keys_open($cipher, $iv, 'key-b'), 'a wrong key');
	pg_assert_same('', decode_ssl_keys($cipher, $iv, 'key-b'));

	list($changed_cipher, $changed_iv) = explode(':', sealed_form_test_changed($stored), 2);

	pg_assert_same(null, pg_ssl_keys_open($changed_cipher, $changed_iv, 'key-a'), 'a changed byte');
	pg_assert_same('', decode_ssl_keys($changed_cipher, $changed_iv, 'key-a'));
	pg_assert_same(array('', ''), encrypt_string_with_iv('token-1', ''), 'no key, nothing sealed');
}

function test_sealed_form_iv_old_values_still_open()
{
	list($cipher, $iv) = sealed_form_test_old('token-old', 'key-a');

	pg_assert_same('token-old', decode_ssl_keys($cipher, $iv, 'key-a'));
	pg_assert_same('token-old', pg_ssl_keys_open($cipher, $iv, 'key-a'));
}

function test_sealed_form_connect()
{
	$stored = pg_connect_seal(array('token' => 'abc'), 'key-a');

	pg_assert_same(0, strpos($stored, 'pgenc2:'), 'the authenticated form');
	pg_assert_same(array('token' => 'abc'), pg_connect_unseal($stored, 'key-a'));
	pg_assert_same(array(), pg_connect_unseal($stored, 'key-b'), 'a wrong key');
	pg_assert_same(array(), pg_connect_unseal(sealed_form_test_changed($stored), 'key-a'), 'a changed byte');

	list($cipher, $iv) = sealed_form_test_old(json_encode(array('token' => 'old')), 'key-a');

	pg_assert_same(array('token' => 'old'), pg_connect_unseal($cipher . ':' . $iv, 'key-a'), 'an older value opens');
}

function test_sealed_form_ical()
{
	$stored = ws_personal_ical_seal_with(array('url' => 'https://calendar.example.com/a.ics'), 'key-a');

	pg_assert_same(0, strpos($stored, 'pgenc2:'), 'the authenticated form');
	pg_assert_same(array('url' => 'https://calendar.example.com/a.ics'), ws_personal_ical_unseal_with($stored, 'key-a'));
	pg_assert_same(array(), ws_personal_ical_unseal_with($stored, 'key-b'), 'a wrong key');
	pg_assert_same(array(), ws_personal_ical_unseal_with(sealed_form_test_changed($stored), 'key-a'), 'a changed byte');

	list($cipher, $iv) = sealed_form_test_old(json_encode(array('url' => 'https://old.example.com/b.ics')), 'key-a');

	pg_assert_same(array('url' => 'https://old.example.com/b.ics'), ws_personal_ical_unseal_with($cipher . ':' . $iv, 'key-a'), 'an older value opens');
}

function test_sealed_form_reseal_writes_the_new_form()
{
	list($cipher, $iv) = sealed_form_test_old('token-old', 'old-key');
	$result = pg_reseal_value(array('area' => 't', 'kind' => 'iv'), $cipher . ':' . $iv, '', 'old-key', 'new-key');

	pg_assert_same('done', $result['status']);
	pg_assert_same(0, strpos($result['value'], 'pgenc2:'));
	pg_assert_same('token-old', pg_sealed_value_open($result['value'], 'new-key'));
}

// The card form: a new number is written in the authenticated form; a number
// sealed in the older "pgc1:" form still opens; a wrong key and a changed
// byte give '', which the order screens' is_numeric() check reports.
function test_sealed_form_card()
{
	$stored = encrypt_credit_card_number('4111111111111111', 'key-a');

	pg_assert_same(0, strpos($stored, 'pgenc2:'), 'the authenticated form');
	pg_assert_same('4111111111111111', decrypt_credit_card_number($stored, 'key-a'));
	pg_assert_same('', decrypt_credit_card_number($stored, 'key-b'), 'a wrong key');
	pg_assert_same('', decrypt_credit_card_number(sealed_form_test_changed($stored), 'key-a'), 'a changed byte');
	pg_assert_same('************1111', pg_card_number_cleared($stored, 'key-a'), 'the cleared number reads the new form');
	pg_assert_same('', pg_card_number_cleared($stored, 'key-b'));
	pg_assert_true(mb_strlen($stored) > 16, 'the screens tell a sealed number by a length over 16');

	$iv = random_bytes(16);
	$old = 'pgc1:' . base64_encode($iv . openssl_encrypt('5555555555554444', 'aes-256-cbc', hash('sha256', 'key-a', true), OPENSSL_RAW_DATA, $iv));

	pg_assert_same('5555555555554444', decrypt_credit_card_number($old, 'key-a'), 'an older value opens');
	pg_assert_same('', decrypt_credit_card_number('pgenc2:not base64!', 'key-a'), 'not base64');
}

function test_sealed_form_reseal_writes_the_new_card_form()
{
	$iv = random_bytes(16);
	$old = 'pgc1:' . base64_encode($iv . openssl_encrypt('4111111111111111', 'aes-256-cbc', hash('sha256', 'old-key', true), OPENSSL_RAW_DATA, $iv));
	$result = pg_reseal_value(array('area' => 'cards', 'kind' => 'card'), $old, '', 'old-key', 'new-key');

	pg_assert_same('done', $result['status']);
	pg_assert_same(0, strpos($result['value'], 'pgenc2:'));
	pg_assert_same('4111111111111111', decrypt_credit_card_number($result['value'], 'new-key'));
}

function test_sealed_form_subscription_card_ref()
{
	$parts = encrypt_string_with_iv('cus_1|pm_2', 'key-a');
	$sealed = $parts[0] . ':' . $parts[1];

	pg_assert_true(pg_subscription_card_ref_is_sealed($sealed), 'the new form has the sealed shape');
	pg_assert_true(pg_subscription_card_ref_is_sealed(implode(':', sealed_form_test_old('cus_1|pm_2', 'key-a'))), 'the older shape still has it');
	pg_assert_false(pg_subscription_card_ref_is_sealed('pgenc2:not base64!'), 'only base64 after the prefix');
}

/**
 * The length of the authenticated form of a plain value of $bytes bytes.
 *
 * @param int $bytes
 * @return int
 */
function sealed_form_test_length($bytes)
{
	return 7 + 4 * (int) ceil((28 + $bytes) / 3);
}

/**
 * Each column's width from the install baseline, in characters (bytes for
 * the text types), keyed "table.column".
 *
 * @return array
 */
function sealed_form_test_widths()
{
	$widths = array();
	$table = '';
	$text = array('tinytext' => 255, 'text' => 65535, 'mediumtext' => 16777215, 'longtext' => 4294967295);

	foreach (file(dirname(__DIR__) . '/pinegrap/includes/install/baseline.sql') as $line) {
		if (preg_match('/^CREATE TABLE `([a-z0-9_]+)`/', $line, $match)) {
			$table = $match[1];
		} elseif (preg_match('/^  `([a-z0-9_]+)` ([a-z]+)(?:\((\d+)\))?/', $line, $match)) {
			$type = $match[2];

			if (isset($text[$type])) {
				$widths[$table . '.' . $match[1]] = $text[$type];
			} elseif (in_array($type, array('varchar', 'char', 'varbinary', 'binary'), true)) {
				$widths[$table . '.' . $match[1]] = (int) $match[3];
			}
		}
	}

	return $widths;
}

// Every column sealed-values-places.md names holds the new form of its
// longest plain value. A column of a fixed width names its longest value
// here; a text column holds a JSON blob of up to 16 KB unless named.
function test_sealed_form_every_column_holds_the_longest_value()
{
	$longest = array(
		'user_mfa.totp_secret'   => 32,    // base32 of 20 bytes
		'user_mfa.pending_secret' => 32,
		'subscriptions.card_ref' => 158,   // pg_subscription_card_ref_seal() refuses a longer token
		'orders.card_number'     => 19,
		'ws_holiday_feeds.url'   => 42100, // WS_PERSONAL_ICAL_PAYLOAD_MAX of events, the address and the keys
	);
	$places = (string) file_get_contents(dirname(__DIR__) . '/docs/memory/core/sealed-values-places.md');
	$widths = sealed_form_test_widths();

	preg_match_all('/`([a-z0-9_]+)\.([a-z0-9_]+)`/', $places, $matches, PREG_SET_ORDER);

	$checked = array();
	$cut = array();

	foreach ($matches as $match) {
		$name = $match[1] . '.' . $match[2];

		if (($match[2] === 'php') || !isset($widths[$name]) || isset($checked[$name])) {
			continue;
		}

		$checked[$name] = true;
		$fixed = $widths[$name] < 65535;

		if ($fixed && !isset($longest[$name])) {
			$cut[] = $name . ' (width ' . $widths[$name] . ', no longest value named)';
		} elseif (sealed_form_test_length(isset($longest[$name]) ? $longest[$name] : 16384) > $widths[$name]) {
			$cut[] = $name . ' (width ' . $widths[$name] . ')';
		}
	}

	pg_assert_true(count($checked) >= 20, 'the places name their columns');
	pg_assert_true(isset($checked['subscriptions.card_ref']) && isset($checked['user_mfa.pending_secret']), 'the fixed-width columns are among them');
	pg_assert_same(array(), $cut, 'columns that could cut the longest sealed value');
	pg_assert_same(strlen(pg_sealed_value_seal(str_repeat('x', 158), 'k')), sealed_form_test_length(158), 'the length the check counts');
}
