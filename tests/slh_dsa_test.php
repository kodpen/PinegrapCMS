<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the SLH-DSA-SHA2-192s verifier (includes/fn/slh_dsa.php) and its
 * twin in download_assistant.php: NIST's published signature verification
 * vectors for the set (tests/fixtures/slh_dsa/sha2_192s_sigver.json, the
 * pure external interface), the public key as raw bytes and as PEM, and a
 * changed byte of message, signature or key refused.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

/**
 * Loads both verifiers.
 */
function slh_dsa_test_load()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/slh_dsa.php');

	if (!defined('DA_FUNCTIONS_ONLY')) {
		define('DA_FUNCTIONS_ONLY', true);
	}

	include_once(dirname(PG_FUNCTIONS_DIR) . '/download_assistant.php');
}

/**
 * The verifiers under test, by name.
 *
 * @return array
 */
function slh_dsa_test_verifiers()
{
	slh_dsa_test_load();

	return array('pg_slh_dsa_verify', 'da_slh_dsa_verify');
}

/**
 * NIST's vectors, decoded to bytes.
 *
 * @return array
 */
function slh_dsa_test_vectors()
{
	$file = json_decode((string) file_get_contents(dirname(__FILE__) . '/fixtures/slh_dsa/sha2_192s_sigver.json'), true);
	$vectors = array();

	foreach ($file['tests'] as $test) {
		$vectors[] = array(
			'id'        => $test['tcId'],
			'passed'    => $test['testPassed'],
			'reason'    => $test['reason'],
			'key'       => hex2bin($test['pk']),
			'message'   => hex2bin($test['message']),
			'context'   => hex2bin($test['context']),
			'signature' => hex2bin($test['signature']),
		);
	}

	return $vectors;
}

/**
 * The vector with a valid signature and an empty context, the form a release
 * signature takes.
 *
 * @return array
 */
function slh_dsa_test_valid()
{
	foreach (slh_dsa_test_vectors() as $vector) {
		if ($vector['passed'] && $vector['context'] === '') {
			return $vector;
		}
	}

	return null;
}

/**
 * The SubjectPublicKeyInfo PEM of a raw key, as OpenSSL writes it.
 *
 * @param string $key 48 bytes
 * @param string $oid_last the last arc of the algorithm identifier
 * @return string
 */
function slh_dsa_test_pem($key, $oid_last = "\x16")
{
	$der = "\x30\x40\x30\x0b\x06\x09\x60\x86\x48\x01\x65\x03\x04\x03" . $oid_last . "\x03\x31\x00" . $key;

	return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
}

/**
 * $bytes with the byte at $offset changed.
 */
function slh_dsa_test_flip($bytes, $offset)
{
	$bytes[$offset] = chr(ord($bytes[$offset]) ^ 0x01);

	return $bytes;
}

function test_slh_dsa_nist_vectors()
{
	$vectors = slh_dsa_test_vectors();
	$valid = 0;

	foreach (slh_dsa_test_verifiers() as $verify) {
		foreach ($vectors as $vector) {
			pg_assert_same($vector['passed'], $verify($vector['message'], $vector['signature'], $vector['key'], $vector['context']), $verify . ' tcId ' . $vector['id'] . ' (' . $vector['reason'] . ')');
			$valid += $vector['passed'] ? 1 : 0;
		}
	}

	// Both verifiers saw the two valid signatures, not only refusals.
	pg_assert_same(4, $valid);
}

function test_slh_dsa_empty_context_is_the_default()
{
	$vector = slh_dsa_test_valid();
	pg_assert_true(is_array($vector));

	foreach (slh_dsa_test_verifiers() as $verify) {
		pg_assert_true($verify($vector['message'], $vector['signature'], $vector['key']), $verify);

		// The same signature under a context is another message.
		pg_assert_false($verify($vector['message'], $vector['signature'], $vector['key'], 'x'), $verify . ' with a context');
	}
}

function test_slh_dsa_pem_public_key()
{
	$vector = slh_dsa_test_valid();

	foreach (slh_dsa_test_verifiers() as $verify) {
		pg_assert_true($verify($vector['message'], $vector['signature'], slh_dsa_test_pem($vector['key'])), $verify . ' PEM');

		// The identifier of SLH-DSA-SHA2-128s with the same bytes is refused.
		pg_assert_false($verify($vector['message'], $vector['signature'], slh_dsa_test_pem($vector['key'], "\x14")), $verify . ' other set');

		// A PEM whose key is one byte short is refused.
		pg_assert_false($verify($vector['message'], $vector['signature'], slh_dsa_test_pem(substr($vector['key'], 0, 47))), $verify . ' short PEM');
	}
}

function test_slh_dsa_changed_byte_refused()
{
	$vector = slh_dsa_test_valid();
	$message = $vector['message'];
	$signature = $vector['signature'];
	$key = $vector['key'];

	// R, the first and last FORS bytes, the first hypertree layer, the last byte.
	$signature_offsets = array(0, 23, 24, 6143, 6144, 9000, 16223);

	foreach (slh_dsa_test_verifiers() as $verify) {
		pg_assert_false($verify(slh_dsa_test_flip($message, 0), $signature, $key), $verify . ' message first byte');
		pg_assert_false($verify(slh_dsa_test_flip($message, strlen($message) - 1), $signature, $key), $verify . ' message last byte');
		pg_assert_false($verify($message . "\x00", $signature, $key), $verify . ' message one byte longer');

		foreach ($signature_offsets as $offset) {
			pg_assert_false($verify($message, slh_dsa_test_flip($signature, $offset), $key), $verify . ' signature byte ' . $offset);
		}

		// PK.seed and PK.root.
		pg_assert_false($verify($message, $signature, slh_dsa_test_flip($key, 0)), $verify . ' key seed');
		pg_assert_false($verify($message, $signature, slh_dsa_test_flip($key, 47)), $verify . ' key root');
	}
}

function test_slh_dsa_malformed_input_refused()
{
	$vector = slh_dsa_test_valid();

	foreach (slh_dsa_test_verifiers() as $verify) {
		pg_assert_false($verify($vector['message'], substr($vector['signature'], 0, -1), $vector['key']), $verify . ' short signature');
		pg_assert_false($verify($vector['message'], $vector['signature'] . "\x00", $vector['key']), $verify . ' long signature');
		pg_assert_false($verify($vector['message'], $vector['signature'], substr($vector['key'], 0, 47)), $verify . ' short key');
		pg_assert_false($verify($vector['message'], $vector['signature'], ''), $verify . ' empty key');
		pg_assert_false($verify($vector['message'], '', $vector['key']), $verify . ' empty signature');
		pg_assert_false($verify($vector['message'], $vector['signature'], $vector['key'], str_repeat('c', 256)), $verify . ' context over 255 bytes');
		pg_assert_false($verify(null, $vector['signature'], $vector['key']), $verify . ' message not a string');
		pg_assert_false($verify($vector['message'], array(), $vector['key']), $verify . ' signature not a string');
	}
}
