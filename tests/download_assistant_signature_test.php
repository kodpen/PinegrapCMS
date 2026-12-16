<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the download assistant's signature check (download_assistant.php
 * at the root): its copy of the release keys, the manifest it reads, the
 * verdict from what was fetched, the package against the signed entry, and,
 * read as text, the order of the checks around the download.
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
 * Loads the assistant's functions without running it.
 */
function download_assistant_signature_test_load()
{
	if (!defined('DA_FUNCTIONS_ONLY')) {
		define('DA_FUNCTIONS_ONLY', true);
	}

	include_once(dirname(PG_FUNCTIONS_DIR) . '/download_assistant.php');
}

/**
 * A manifest as the release build writes it, with both packages.
 *
 * @param array $change keys replaced at the top level
 * @return array
 */
function download_assistant_signature_test_manifest(array $change = array())
{
	$manifest = array(
		'schema'    => 1,
		'version'   => '2026.12.0',
		'channel'   => 'stable',
		'git_ref'   => 'v2026.12.0',
		'key_id'    => 'kp-2026a',
		'artifacts' => array(
			array('kind' => 'update', 'file' => 'pinegrap_software_update.zip', 'size' => 1200, 'sha256' => str_repeat('a', 64)),
			array('kind' => 'full', 'file' => 'pinegrap_software.zip', 'size' => 3400, 'sha256' => str_repeat('B', 64)),
		),
	);

	foreach ($change as $key => $value) {
		$manifest[$key] = $value;
	}

	return $manifest;
}

/**
 * A throwaway P-256 pair: array(private key, public PEM), or null without
 * OpenSSL.
 *
 * @return array|null
 */
function download_assistant_signature_test_pair()
{
	if (!function_exists('openssl_sign') || !defined('OPENSSL_KEYTYPE_EC')) {
		return null;
	}

	$made = pg_openssl_key_new(array('private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'));

	if (!is_array($made)) {
		return null;
	}

	$details = openssl_pkey_get_details($made['key']);

	return array($made['key'], $details['key']);
}

/**
 * What da_fetch_small() answers.
 *
 * @return array
 */
function download_assistant_signature_test_fetched($status, $body = '', $error = '')
{
	return array('status' => $status, 'body' => $body, 'error' => $error);
}

// The keys the assistant carries are the software's, byte for byte: a key
// changed in one place fails until the other follows.
function test_download_assistant_release_keys_match_the_software()
{
	download_assistant_signature_test_load();

	pg_assert_same(pg_vendor_release_keys(), da_release_keys(), 'the same ids and PEM bytes');
}

// The manifest reads as the software reads it, and the entry of the kind
// asked is taken: update for an update, full for an install.
function test_download_assistant_manifest_read()
{
	download_assistant_signature_test_load();

	$bytes = json_encode(download_assistant_signature_test_manifest());

	$update = da_manifest_read($bytes, 'update');
	pg_assert_same('2026.12.0', $update['version'], 'the version');
	pg_assert_same(array('size' => 1200, 'sha256' => str_repeat('a', 64)), $update['entry'], 'the update entry');

	$full = da_manifest_read($bytes, 'full');
	pg_assert_same(array('size' => 3400, 'sha256' => str_repeat('b', 64)), $full['entry'], 'the full entry, hash lower-cased');

	pg_assert_same(null, da_manifest_read(json_encode(download_assistant_signature_test_manifest(array('schema' => 2))), 'update'), 'another schema');
	pg_assert_same(null, da_manifest_read(json_encode(download_assistant_signature_test_manifest(array('schema' => '1'))), 'update'), 'schema as text');
	pg_assert_same(null, da_manifest_read(json_encode(download_assistant_signature_test_manifest(array('version' => '12.0'))), 'update'), 'not a version');
	pg_assert_same(null, da_manifest_read(json_encode(download_assistant_signature_test_manifest(array('channel' => 'nightly'))), 'update'), 'another channel');
	pg_assert_same(null, da_manifest_read(json_encode(download_assistant_signature_test_manifest(array('git_ref' => 'a/b'))), 'update'), 'a ref with a slash');
	pg_assert_same(null, da_manifest_read(json_encode(download_assistant_signature_test_manifest(array('artifacts' => 'x'))), 'update'), 'artifacts not a list');
	pg_assert_same(null, da_manifest_read('not json', 'update'), 'not JSON');
	pg_assert_same(null, da_manifest_read($bytes, 'other'), 'an unknown kind');

	$only_full = download_assistant_signature_test_manifest();
	unset($only_full['artifacts'][0]);
	pg_assert_same(null, da_manifest_read(json_encode($only_full), 'full'), 'no update entry: not a manifest the software reads');

	$no_full = download_assistant_signature_test_manifest();
	unset($no_full['artifacts'][1]);
	pg_assert_true(is_array(da_manifest_read(json_encode($no_full), 'update')), 'an update needs no full entry');
	pg_assert_same(null, da_manifest_read(json_encode($no_full), 'full'), 'an install needs the full entry');

	$two = download_assistant_signature_test_manifest();
	$two['artifacts'][] = $two['artifacts'][1];
	pg_assert_same(null, da_manifest_read(json_encode($two), 'full'), 'two full entries');

	$bad_size = download_assistant_signature_test_manifest();
	$bad_size['artifacts'][1]['size'] = '3400';
	pg_assert_same(null, da_manifest_read(json_encode($bad_size), 'full'), 'a size as text');

	$bad_hash = download_assistant_signature_test_manifest();
	$bad_hash['artifacts'][1]['sha256'] = str_repeat('g', 64);
	pg_assert_same(null, da_manifest_read(json_encode($bad_hash), 'full'), 'not a hash');
}

// The verdict from what was fetched: none published, half an answer, a
// wrong status or a body past its cap, no OpenSSL, a wrong signature, a
// manifest the software would not read, an older version, and the pass.
function test_download_assistant_signature_verdict()
{
	download_assistant_signature_test_load();

	$f = 'download_assistant_signature_test_fetched';
	$none = $f(404);

	$unsigned = da_signature_verdict($none, $none, 'full', '', array());
	pg_assert_same('unsigned', $unsigned['verdict'], 'neither published: unsigned');

	$cases = array(
		'manifest without signature' => array($f(200, '{}'), $none, 'half'),
		'signature without manifest' => array($none, $f(200, 'AAAA'), 'half'),
		'another status'             => array($f(500), $none, 'answer'),
		'a redirect left'            => array($none, $f(302), 'answer'),
		'no answer'                  => array($f(0, '', 'unreachable'), $none, 'answer'),
		'past its cap'               => array($f(200, '', 'too_large'), $f(200, 'AAAA'), 'answer'),
	);

	foreach ($cases as $label => $case) {
		$verdict = da_signature_verdict($case[0], $case[1], 'full', '', array());
		pg_assert_same('failed', $verdict['verdict'], $label . ': failed');
		pg_assert_same($case[2], $verdict['reason'], $label . ': the reason');
	}

	$no_openssl = da_signature_verdict($f(200, '{}'), $f(200, 'AAAA'), 'full', '', array(), false);
	pg_assert_same('openssl', $no_openssl['reason'], 'published but no OpenSSL: refused, never unsigned');

	$pair = download_assistant_signature_test_pair();

	if ($pair === null) {
		pg_assert_true(true, 'OpenSSL is not available here');
		return;
	}

	list($private, $public) = $pair;
	$other = download_assistant_signature_test_pair();
	$keys = array('test-other' => $other[1], 'test-a' => $public);

	$sign = function ($bytes) use ($private) {
		openssl_sign($bytes, $signature, $private, OPENSSL_ALGO_SHA256);
		return chunk_split(base64_encode($signature), 20, "\r\n") . "  \n";
	};

	$manifest = json_encode(download_assistant_signature_test_manifest());

	$passed = da_signature_verdict($f(200, $manifest), $f(200, $sign($manifest)), 'full', '', $keys);
	pg_assert_same('verified', $passed['verdict'], 'signed by one of the keys: verified');
	pg_assert_same(array('size' => 3400, 'sha256' => str_repeat('b', 64)), $passed['entry'], 'the full entry for an install');

	$update = da_signature_verdict($f(200, $manifest), $f(200, $sign($manifest)), 'update', '2026.11.0', $keys);
	pg_assert_same('verified', $update['verdict'], 'an update from an older version');
	pg_assert_same(1200, $update['entry']['size'], 'the update entry for an update');

	$same = da_signature_verdict($f(200, $manifest), $f(200, $sign($manifest)), 'update', '2026.12.0', $keys);
	pg_assert_same('verified', $same['verdict'], 'the same version is not older');

	$older = da_signature_verdict($f(200, $manifest), $f(200, $sign($manifest)), 'update', '2026.12.1', $keys);
	pg_assert_same('older', $older['reason'], 'an update older than the installed version');

	$wrong = da_signature_verdict($f(200, $manifest . ' '), $f(200, $sign($manifest)), 'full', '', $keys);
	pg_assert_same('signature', $wrong['reason'], 'other bytes: the signature fails');

	$other_key = da_signature_verdict($f(200, $manifest), $f(200, $sign($manifest)), 'full', '', array('test-other' => $other[1]));
	pg_assert_same('signature', $other_key['reason'], 'not one of the keys');

	$garbled = da_signature_verdict($f(200, $manifest), $f(200, 'not*base64'), 'full', '', $keys);
	pg_assert_same('signature', $garbled['reason'], 'not base64');

	$unread = json_encode(download_assistant_signature_test_manifest(array('schema' => 2)));
	$bad_manifest = da_signature_verdict($f(200, $unread), $f(200, $sign($unread)), 'full', '', $keys);
	pg_assert_same('manifest', $bad_manifest['reason'], 'signed but not a manifest the software reads');
}

// The package on disk against the signed entry: size, then SHA-256.
function test_download_assistant_package_against_the_entry()
{
	download_assistant_signature_test_load();

	$path = tempnam(sys_get_temp_dir(), 'da_sig');
	file_put_contents($path, 'PK package bytes');

	$entry = array('size' => strlen('PK package bytes'), 'sha256' => hash('sha256', 'PK package bytes'));

	pg_assert_same('', da_package_verdict($path, $entry), 'size and hash match');
	pg_assert_same('size', da_package_verdict($path, array('size' => $entry['size'] + 1, 'sha256' => $entry['sha256'])), 'another size');
	pg_assert_same('sha256', da_package_verdict($path, array('size' => $entry['size'], 'sha256' => str_repeat('0', 64))), 'another hash');

	unlink($path);

	pg_assert_same('size', da_package_verdict($path, $entry), 'no file');
}

// Every reason has its own message, and a failed check says nothing was
// unpacked.
function test_download_assistant_signature_messages()
{
	download_assistant_signature_test_load();

	$texts = array();

	foreach (array('answer', 'half', 'openssl', 'signature', 'manifest', 'older', 'size', 'sha256') as $reason) {
		$text = da_signature_message($reason, '2026.12.0', '2026.12.1');
		pg_assert_true($text !== '', $reason . ': a message');
		$texts[$text] = true;
	}

	pg_assert_same(8, count($texts), 'one text per reason');
	pg_assert_contains('2026.12.0', da_signature_message('older', '2026.12.0', '2026.12.1'), 'the older text names the version');
	pg_assert_contains('openssl', da_signature_message('openssl', '', ''), 'the extension is named');
}

// The signature is asked before the package is downloaded, the package is
// checked against the entry before it is opened, and the unsigned line is
// drawn before the button.
function test_download_assistant_signature_order_and_screen()
{
	download_assistant_signature_test_load();

	$source = (string) file_get_contents(dirname(PG_FUNCTIONS_DIR) . '/download_assistant.php');

	$verdict = strpos($source, '$signature = da_signature_state(');
	$download = strpos($source, '$download_error = da_download(');
	$package = strpos($source, 'da_package_verdict($package,');
	$open = strpos($source, '$opened = $zip->open($package, ZipArchive::CHECKCONS);');

	pg_assert_true($verdict !== false && $verdict < $download, 'the signature before the download');
	pg_assert_true($package !== false && $download < $package && $package < $open, 'the package against the entry before it is opened');
	pg_assert_contains("da_fetch_small('https://kodpen.com/manifest.json', 65536)", $source, 'manifest capped at 64 KB');
	pg_assert_contains("da_fetch_small('https://kodpen.com/manifest.json.sig', 4096)", $source, 'signature capped at 4 KB');
	pg_assert_contains('if ((int) curl_getinfo($handle, CURLINFO_HTTP_CODE) !== 200) {', $source, 'a 404 page is not read against the cap');

	foreach (array('fresh', 'update') as $state) {
		$page = da_page($state, '2026.11.0', '2026.12.0', '', 'unsigned');
		$line = strpos($page, 'carries no signature');
		$button = strpos($page, '<button');

		pg_assert_true($line !== false && $line < $button, $state . ': the unsigned line before the button');
		pg_assert_false(strpos(da_page($state, '2026.11.0', '2026.12.0', '', 'verified'), 'carries no signature') !== false, $state . ': no line when signed');
		pg_assert_false(strpos(da_page($state, '2026.11.0', '2026.12.0', ''), 'carries no signature') !== false, $state . ': no line when not asked');
	}
}

// The assistant's verifier follows the key's curve as the software's does:
// a P-384 release verifies with SHA-384; on a server whose OpenSSL lacks the
// curve the package is refused for OpenSSL, never as a forged signature.
function test_download_assistant_signature_digest_follows_the_curve()
{
	download_assistant_signature_test_load();

	if (!function_exists('openssl_sign') || !defined('OPENSSL_KEYTYPE_EC')) {
		pg_assert_true(true, 'OpenSSL is not available here');
		return;
	}

	$f = 'download_assistant_signature_test_fetched';
	$made = pg_openssl_key_new(array('private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1'));
	$public = openssl_pkey_get_details($made['key'])['key'];
	$manifest = json_encode(download_assistant_signature_test_manifest());
	$sign = function ($algorithm) use ($made, $manifest) {
		openssl_sign($manifest, $signature, $made['key'], $algorithm);
		return base64_encode($signature);
	};

	pg_assert_same(1, da_signature_verify($manifest, $sign(OPENSSL_ALGO_SHA384), $public), 'P-384 with SHA-384 verifies');
	pg_assert_same(0, da_signature_verify($manifest, $sign(OPENSSL_ALGO_SHA256), $public), 'P-384 with SHA-256 does not');
	pg_assert_same('unverifiable', da_signature_verify($manifest, $sign(OPENSSL_ALGO_SHA384), $public, array('prime256v1')), 'an OpenSSL without P-384');

	$keys = array('test-384' => $public);
	$passed = da_signature_verdict($f(200, $manifest), $f(200, $sign(OPENSSL_ALGO_SHA384)), 'full', '', $keys);
	pg_assert_same('verified', $passed['verdict'], 'a P-384 release is verified');

	$lacking = da_signature_verdict($f(200, $manifest), $f(200, $sign(OPENSSL_ALGO_SHA384)), 'full', '', $keys, true, array('prime256v1'));
	pg_assert_same('openssl', $lacking['reason'], 'the curve missing: refused for OpenSSL');

	$wrong = da_signature_verdict($f(200, $manifest), $f(200, $sign(OPENSSL_ALGO_SHA256)), 'full', '', $keys);
	pg_assert_same('signature', $wrong['reason'], 'the other digest: a signature that does not verify');
}
