<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests of the download assistant's signature check (download_assistant.php
 * at the root): its copy of the release keys, the manifest it reads, the
 * verdict from what was fetched, the two-line signature file against a key
 * pair (a P-384 pair made here and NIST's SLH-DSA vector), the package
 * against the signed entry, and, read as text, the order of the checks
 * around the download.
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
		'key_id'    => 'kp-2027a',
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
	pg_assert_same('signature', $no_openssl['reason'], 'published, no OpenSSL and nothing verifies: refused, never unsigned');
}

// The signed manifest once both signatures verified: the entry of the kind
// asked, a manifest the software would not read, an older version.
function test_download_assistant_signed_manifest_verdict()
{
	download_assistant_signature_test_load();

	$manifest = json_encode(download_assistant_signature_test_manifest());

	$passed = da_signed_manifest_verdict($manifest, 'full', '');
	pg_assert_same('verified', $passed['verdict'], 'verified');
	pg_assert_same(array('size' => 3400, 'sha256' => str_repeat('b', 64)), $passed['entry'], 'the full entry for an install');

	$update = da_signed_manifest_verdict($manifest, 'update', '2026.11.0');
	pg_assert_same('verified', $update['verdict'], 'an update from an older version');
	pg_assert_same(1200, $update['entry']['size'], 'the update entry for an update');

	$same = da_signed_manifest_verdict($manifest, 'update', '2026.12.0');
	pg_assert_same('verified', $same['verdict'], 'the same version is not older');

	$older = da_signed_manifest_verdict($manifest, 'update', '2026.12.1');
	pg_assert_same('older', $older['reason'], 'an update older than the installed version');

	$unread = da_signed_manifest_verdict(json_encode(download_assistant_signature_test_manifest(array('schema' => 2))), 'full', '');
	pg_assert_same('manifest', $unread['reason'], 'signed but not a manifest the software reads');
}

/**
 * NIST's valid SLH-DSA-SHA2-192s vector with an empty context: its message
 * stands for the manifest bytes, its key as the PEM OpenSSL writes.
 *
 * @return array message, signature (raw), pem
 */
function download_assistant_signature_test_slh_vector()
{
	$file = json_decode((string) file_get_contents(dirname(__FILE__) . '/fixtures/slh_dsa/sha2_192s_sigver.json'), true);

	foreach ($file['tests'] as $test) {
		if ($test['testPassed'] && ($test['context'] === '')) {
			$der = "\x30\x40\x30\x0b\x06\x09\x60\x86\x48\x01\x65\x03\x04\x03\x16\x03\x31\x00" . hex2bin($test['pk']);

			return array(
				'message'   => hex2bin($test['message']),
				'signature' => hex2bin($test['signature']),
				'pem'       => "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n",
			);
		}
	}

	return null;
}

// The two-line signature file against key pairs: with OpenSSL both lines
// must verify under one pair, without it the second alone. The vector's
// message is no manifest, so a file that verifies stops at 'manifest'.
function test_download_assistant_signature_pair()
{
	download_assistant_signature_test_load();

	$f = 'download_assistant_signature_test_fetched';
	$vector = download_assistant_signature_test_slh_vector();
	$message = $vector['message'];
	$slh_line = base64_encode($vector['signature']);
	$broken = $vector['signature'];
	$broken[100] = chr(ord($broken[100]) ^ 0x01);
	$empty = "-----BEGIN PUBLIC KEY-----\n-----END PUBLIC KEY-----\n";

	// Without OpenSSL: the second line alone.
	$keys = array('test-a' => array('ecdsa' => $empty, 'slh_dsa' => $vector['pem']));

	pg_assert_same('manifest', da_signature_verdict($f(200, $message), $f(200, "AAAA\n" . $slh_line . "\n"), 'full', '', $keys, false)['reason'], 'no OpenSSL: the second line verifies');
	pg_assert_same('signature', da_signature_verdict($f(200, $message), $f(200, "AAAA\n" . base64_encode($broken) . "\n"), 'full', '', $keys, false)['reason'], 'no OpenSSL: the second line changed');
	pg_assert_same('signature', da_signature_verdict($f(200, $message), $f(200, $slh_line), 'full', '', $keys, false)['reason'], 'no OpenSSL: one line');
	pg_assert_same('signature', da_signature_verdict($f(200, $message . ' '), $f(200, "AAAA\n" . $slh_line . "\n"), 'full', '', $keys, false)['reason'], 'no OpenSSL: other bytes');

	if (!function_exists('openssl_sign') || !defined('OPENSSL_KEYTYPE_EC')) {
		pg_assert_true(true, 'OpenSSL is not available here');
		return;
	}

	$made = pg_openssl_key_new(array('private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1'));
	openssl_sign($message, $signature, $made['key'], OPENSSL_ALGO_SHA384);
	$ecdsa_line = base64_encode($signature);
	$pair = array('ecdsa' => openssl_pkey_get_details($made['key'])['key'], 'slh_dsa' => $vector['pem']);
	$other = pg_openssl_key_new(array('private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1'));
	$other_pair = array('ecdsa' => openssl_pkey_get_details($other['key'])['key'], 'slh_dsa' => $vector['pem']);
	$file = $ecdsa_line . "\r\n" . $slh_line . "\r\n";

	pg_assert_same('manifest', da_signature_verdict($f(200, $message), $f(200, $file), 'full', '', array('test-other' => $other_pair, 'test-a' => $pair), true)['reason'], 'both lines verify under one of the pairs');
	pg_assert_same('signature', da_signature_verdict($f(200, $message), $f(200, $file), 'full', '', array('test-other' => $other_pair), true)['reason'], 'the first line under another key');
	pg_assert_same('signature', da_signature_verdict($f(200, $message), $f(200, $ecdsa_line . "\n" . base64_encode($broken)), 'full', '', array('test-a' => $pair), true)['reason'], 'the second line changed');
	pg_assert_same('signature', da_signature_verdict($f(200, $message), $f(200, "AAAA\n" . $slh_line), 'full', '', array('test-a' => $pair), true)['reason'], 'with OpenSSL the first line is never skipped');
	pg_assert_same('signature', da_signature_verdict($f(200, $message), $f(200, $ecdsa_line), 'full', '', array('test-a' => $pair), true)['reason'], 'the first line alone');
	pg_assert_same('openssl', da_signature_verdict($f(200, $message), $f(200, $file), 'full', '', array('test-a' => $pair), true, array('prime256v1'))['reason'], 'an OpenSSL without P-384');

	// The assistant's pair check answers as the software's does.
	$files = array($file, $ecdsa_line . "\n" . base64_encode($broken), $slh_line . "\n" . $ecdsa_line, $ecdsa_line, '');

	foreach ($files as $index => $text) {
		foreach (array(true, false) as $openssl) {
			pg_assert_same(pg_vendor_update_verify_pair($message, $text, $pair, $openssl), da_signature_verify_pair($message, $text, $pair, $openssl), 'file ' . $index . ($openssl ? ' with' : ' without') . ' OpenSSL: the same answer');
		}
	}

	pg_assert_same(pg_vendor_update_signature_lines(" a b\r\n\n\tc\n"), da_signature_lines(" a b\r\n\n\tc\n"), 'the same lines');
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
	pg_assert_contains('OpenSSL', da_signature_message('openssl', '', ''), 'OpenSSL is named');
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
	pg_assert_contains("da_fetch_small('https://kodpen.com/manifest.json.sig', 32768)", $source, 'signature capped at 32 KB');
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
// a P-384 signature verifies with SHA-384 only; a curve this OpenSSL lacks
// is unverifiable.
function test_download_assistant_signature_digest_follows_the_curve()
{
	download_assistant_signature_test_load();

	if (!function_exists('openssl_sign') || !defined('OPENSSL_KEYTYPE_EC')) {
		pg_assert_true(true, 'OpenSSL is not available here');
		return;
	}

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
}

// The site's opcode cache still holds the replaced files: it is cleared once
// the package is unpacked and before anything opens the upgrade screen, or
// the previous version's upgrade screen runs over the new files.
function test_download_assistant_clears_the_opcode_cache()
{
	download_assistant_signature_test_load();

	$answer = da_clear_opcache(array('/nowhere/file.php'));

	pg_assert_same(array('running', 'cleared'), array_keys($answer));
	pg_assert_same(pg_update_clear_opcache(array('/nowhere/file.php')), $answer, 'the panel\'s twin answers the same');

	$file = dirname(PG_FUNCTIONS_DIR) . '/download_assistant.php';
	$answers = array();

	foreach (array(0, 1) as $on) {
		$answers[] = exec(escapeshellarg(PHP_BINARY) . ' -d opcache.enable=1 -d opcache.file_cache_only=0 -d opcache.enable_cli=' . $on . ' -r '
			. escapeshellarg('define("DA_FUNCTIONS_ONLY", true); include $argv[1]; echo json_encode(array(extension_loaded("Zend OPcache"), da_clear_opcache(array())));') . ' ' . escapeshellarg($file));
	}

	if (strpos((string) $answers[1], '[true,') === 0) {
		pg_assert_contains('"cleared":false}', $answers[0], 'the cache is off');
		pg_assert_contains('{"running":true,"cleared":true}', $answers[1], 'the cache runs');
	}

	$source = (string) file_get_contents($file);
	$extract = strpos($source, '$extracted = $zip->extractTo($root);');
	$clear = strpos($source, '    da_clear_opcache(array_map(');
	$upgrade = strpos($source, "/install/index.php?automated_upgrade=true');");

	pg_assert_true($extract !== false && $clear !== false && $extract < $clear && $clear < $upgrade, 'after the unpacking, before the upgrade screen');
}

// Without cURL an answer cut short is no answer: read as whole, it would be
// told as a signature that does not verify.
function test_download_assistant_stream_answer_cut_short()
{
	download_assistant_signature_test_load();

	$meta = function (array $headers, $timed_out = false) {
		return array('timed_out' => $timed_out, 'wrapper_data' => array_merge(array('HTTP/1.1 200 OK'), $headers));
	};

	pg_assert_true(da_stream_whole($meta(array('Content-Length: 5')), 5));
	pg_assert_true(da_stream_whole($meta(array('content-length:5')), 5), 'a header in small letters');
	pg_assert_false(da_stream_whole($meta(array('Content-Length: 5')), 4), 'the line dropped');
	pg_assert_false(da_stream_whole($meta(array('Content-Length: 5'), true), 5), 'timed out');
	pg_assert_true(da_stream_whole($meta(array()), 5), 'no length told');
	pg_assert_true(da_stream_whole(array(), 5), 'nothing told');

	$source = (string) file_get_contents(dirname(PG_FUNCTIONS_DIR) . '/download_assistant.php');

	pg_assert_same(3, substr_count($source, 'da_stream_whole('), 'the small files and the package both ask');
}
