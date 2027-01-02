<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the checks a signed software update passes before its package is
 * extracted (includes/fn/update.php): pg_vendor_update_steps() against every
 * case of tests/fixtures/vendor_api/update_steps.json that passes the check
 * step, a P-256 pair made at test time for the signature, a two-line
 * signature file (a P-384 pair made here and NIST's SLH-DSA vector), a ZIP built here
 * for the package facts, and a package swapped between the download and the
 * replace step.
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

// The vendor's vectors, kept byte for byte, predate the second signature:
// their baseline is given one that verifies.
function vendor_update_steps_test_vectors()
{
	$vectors = json_decode((string) file_get_contents(dirname(__FILE__) . '/fixtures/vendor_api/update_steps.json'), true);
	$vectors['baseline']['observed']['slh_dsa_verify_result'] = true;

	return $vectors;
}

function vendor_update_steps_test_set(&$array, $path, $value)
{
	$node = &$array;

	foreach (explode('.', $path) as $key) {
		$node = &$node[$key];
	}

	$node = $value;
	unset($node);
}

// The pin the check step made of the vector state's answer.
function vendor_update_steps_test_pin($release, $mode = 'update')
{
	return array(
		'mode'            => $mode,
		'version'         => $release['version'],
		'channel'         => $release['channel'],
		'build'           => $release['build'],
		'package_url'     => $release['update']['url'],
		'size'            => $release['update']['size'],
		'sha256'          => $release['update']['sha256'],
		'manifest_sha256' => $release['manifest_sha256'],
		'sig_key_id'      => $release['sig_key_id'],
		'manifest_url'    => $release['manifest_url'],
		'signature_url'   => $release['signature_url'],
		'package_file'    => 'vendor_update_0123456789abcdef.zip',
	);
}

function vendor_update_steps_test_site($state)
{
	return array(
		'installed_version'     => $state['installed_version'],
		'installed_build'       => $state['installed_build'],
		'update_channel'        => $state['update_channel'],
		'api_base'              => $state['api_base'],
		'openssl_verify_exists' => $state['openssl_verify_exists'],
	);
}

function vendor_update_steps_test_keys($state)
{
	$empty = "-----BEGIN PUBLIC KEY-----\n-----END PUBLIC KEY-----\n";

	return array_fill_keys($state['embedded_key_ids'], array('ecdsa' => $empty, 'slh_dsa' => $empty));
}

// A ZIP shaped like the update package: the codebase under pinegrap/ with
// its versions.php listing $versions.
function vendor_update_steps_test_zip($path, $versions, $extra = '')
{
	$zip = new ZipArchive();
	$zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
	$zip->addFromString('pinegrap/includes/migrations/versions.php', "<?php\nreturn array(\n    '" . implode("',\n    '", $versions) . "',\n);\n");
	$zip->addFromString('pinegrap/index.php', "<?php\n// " . $extra . "\n");
	$zip->close();
}

function vendor_update_steps_test_dir()
{
	$dir = sys_get_temp_dir() . '/pg_vendor_update_' . bin2hex(random_bytes(4));
	mkdir($dir);

	return $dir;
}

function vendor_update_steps_test_rmdir($dir)
{
	foreach ((array) glob($dir . '/*') as $file) {
		@unlink($file);
	}

	@rmdir($dir);
}

// Every case that passes the check step stops where the vectors say, with
// their outcome and reason. A server without openssl_verify() now updates
// on the second signature alone (decisions-made-product-244).
function test_vendor_update_steps_follow_the_vectors()
{
	$vectors = vendor_update_steps_test_vectors();
	$ran = 0;
	$superseded = array(
		'openssl_verify_missing' => array('outcome' => 'extract', 'stopped_at' => null, 'reason' => null),
	);

	foreach ($vectors['cases'] as $case) {
		if ($case['expect']['stopped_at'] === 'check') {
			continue;
		}

		if (isset($superseded[$case['id']])) {
			$case['expect'] = $superseded[$case['id']];
		}

		$state = $vectors['baseline'];

		foreach ($case['set'] as $path => $value) {
			vendor_update_steps_test_set($state, $path, $value);
		}

		$result = pg_vendor_update_steps(vendor_update_steps_test_pin($state['answer']), vendor_update_steps_test_site($state), vendor_update_steps_test_keys($state), $state['observed']);

		pg_assert_same($case['expect']['outcome'], $result['outcome'], $case['id']);
		pg_assert_same($case['expect']['stopped_at'], $result['stopped_at'], $case['id'] . ' step');
		pg_assert_same($case['expect']['reason'], $result['reason'], $case['id'] . ' reason');
		$ran++;
	}

	pg_assert_true($ran >= 20, 'the vectors are read');
}

// The steps ask for each observation in turn, so a run fetches nothing a
// check before it has refused.
function test_vendor_update_steps_ask_for_each_observation_in_turn()
{
	$state = vendor_update_steps_test_vectors()['baseline'];
	$pin = vendor_update_steps_test_pin($state['answer']);
	$site = vendor_update_steps_test_site($state);
	$keys = vendor_update_steps_test_keys($state);
	$observed = $state['observed'];

	$expect = array(
		array(array(), 'signature'),
		array(array('openssl_verify_result' => 1), 'signature'),
		array(array('openssl_verify_result' => 1, 'slh_dsa_verify_result' => true), 'manifest'),
		array(array('openssl_verify_result' => 1, 'slh_dsa_verify_result' => true, 'manifest_sha256' => $observed['manifest_sha256'], 'manifest' => $observed['manifest']), 'download'),
		array(array('openssl_verify_result' => 1, 'slh_dsa_verify_result' => true, 'manifest_sha256' => $observed['manifest_sha256'], 'manifest' => $observed['manifest'], 'download' => $observed['download']), 'package'),
	);

	foreach ($expect as $row) {
		$result = pg_vendor_update_steps($pin, $site, $keys, $row[0]);

		pg_assert_same(array('outcome' => 'pending', 'stopped_at' => $row[1], 'reason' => null), $result, 'waits for ' . $row[1]);
	}

	// The checks before an observation still run without it: no signature
	// is fetched for an unknown key, no package from a foreign host.
	$unknown = $pin;
	$unknown['sig_key_id'] = 'kp-2099z';

	pg_assert_same('unknown_key_id', pg_vendor_update_steps($unknown, $site, $keys, array())['reason']);
	pg_assert_same('unknown_key_id', pg_vendor_update_steps($pin, $site, array(), array())['reason'], 'no keys: every id is unknown');

	$foreign = $pin;
	$foreign['package_url'] = 'https://downloads.example.net/p.zip';
	$partial = $expect[3][0];

	pg_assert_same(array('outcome' => 'refuse', 'stopped_at' => 'download', 'reason' => 'download_refused'), pg_vendor_update_steps($foreign, $site, $keys, $partial));

	// The replace step checks the package again, from the package step on.
	$facts = array('size' => $observed['size'], 'sha256' => $observed['sha256'], 'first_bytes_hex' => $observed['first_bytes_hex'], 'zip_versions_last' => $observed['zip_versions_last']);

	pg_assert_same(array('outcome' => 'extract', 'stopped_at' => null, 'reason' => null), pg_vendor_update_steps($pin, $site, $keys, $facts, 'package'));

	// Without openssl_verify() only the second signature is waited for.
	$site['openssl_verify_exists'] = false;

	pg_assert_same('signature', pg_vendor_update_steps($pin, $site, $keys, array('openssl_verify_result' => null))['stopped_at'], 'waits for the second signature');
	pg_assert_same('manifest', pg_vendor_update_steps($pin, $site, $keys, array('slh_dsa_verify_result' => true))['stopped_at'], 'the first line is not waited for');
}

// Manifest and signature addresses are checked before they are fetched:
// https, the API's host and port, nothing that parses two ways.
function test_vendor_update_steps_address_rules()
{
	$base = 'https://api.kodpen.com/v1';
	$good = array(
		'https://api.kodpen.com/dl/2026.11.1/manifest.json',
		'https://API.kodpen.com/dl/x.zip',
		'https://api.kodpen.com:443/dl/x.zip',
	);
	$bad = array(
		'http://api.kodpen.com/dl/x.zip',
		'https://api.kodpen.com:8443/dl/x.zip',
		'https://user@api.kodpen.com/dl/x.zip',
		'https://user:pass@api.kodpen.com/dl/x.zip',
		'https://api.kodpen.com\\@evil.example/x.zip',
		'https://api.kodpen.com/dl/a b.zip',
		"https://api.kodpen.com/dl/x.zip\n",
		"https://api.kodpen.com/dl/\x01x.zip",
		'https://api.kodpen.com.evil.example/x.zip',
		'//api.kodpen.com/x.zip',
		'',
	);

	foreach ($good as $url) {
		pg_assert_true(pg_vendor_update_url_ok($url, $base), $url);
	}

	foreach ($bad as $url) {
		pg_assert_false(pg_vendor_update_url_ok($url, $base), json_encode($url));
	}

	pg_assert_true(pg_vendor_update_url_ok('https://localhost:8443/dl/x.zip', 'https://localhost:8443/v1'), 'a test server\'s port');
	pg_assert_false(pg_vendor_update_url_ok('https://localhost/dl/x.zip', 'https://localhost:8443/v1'), 'another port');
	pg_assert_false(pg_vendor_update_url_ok('https://api.kodpen.com/dl/x.zip', ''), 'no base');

	$state = vendor_update_steps_test_vectors()['baseline'];
	$pin = vendor_update_steps_test_pin($state['answer']);
	$pin['signature_url'] = 'https://cdn.example.net/manifest.json.sig';

	pg_assert_same(array('outcome' => 'refuse', 'stopped_at' => 'signature', 'reason' => 'download_refused'), pg_vendor_update_steps($pin, vendor_update_steps_test_site($state), vendor_update_steps_test_keys($state), array()));
}

// The manifest's one update artifact maps to the vectors' flat manifest;
// none or two of them, or another schema, is no manifest.
function test_vendor_update_manifest_read()
{
	$artifact = array('kind' => 'update', 'name' => 'pinegrap_software_update.zip', 'size' => 31000000, 'sha256' => str_repeat('AB', 32));
	$full = array('kind' => 'full', 'name' => 'pinegrap.zip', 'size' => 52000000, 'sha256' => str_repeat('cd', 32));
	$manifest = array('schema' => 1, 'version' => '2026.11.1', 'channel' => 'stable', 'artifacts' => array($full, $artifact));

	pg_assert_same(
		array('version' => '2026.11.1', 'channel' => 'stable', 'build' => '', 'git_ref' => '', 'update' => array('size' => 31000000, 'sha256' => str_repeat('ab', 32)), 'languages' => array()),
		pg_vendor_manifest_read(json_encode($manifest))
	);

	$beta = $manifest;
	$beta['channel'] = 'beta';
	$beta['build'] = 'bbbbbbb.202611051500';

	pg_assert_same('bbbbbbb.202611051500', pg_vendor_manifest_read(json_encode($beta))['build'], 'a beta build');

	// The tag or commit the build was made from, optional.
	$beta['git_ref'] = 'v2026.11.1-beta.202611051500';
	pg_assert_same('v2026.11.1-beta.202611051500', pg_vendor_manifest_read(json_encode($beta))['git_ref'], 'a git_ref');

	$broken = array(
		'two update artifacts' => array('artifacts', array($artifact, $artifact)),
		'no update artifact'   => array('artifacts', array($full)),
		'another schema'       => array('schema', 2),
		'size as text'         => array('artifacts', array(array('kind' => 'update', 'size' => '31000000', 'sha256' => str_repeat('ab', 32)))),
		'short sha256'         => array('artifacts', array(array('kind' => 'update', 'size' => 1, 'sha256' => 'ab'))),
		'version missing'      => array('version', null),
		'build not a string'   => array('build', 7),
		'git_ref not a string' => array('git_ref', 7),
		'git_ref with a slash' => array('git_ref', 'refs/tags/x'),
	);

	foreach ($broken as $label => $change) {
		$copy = $manifest;
		$copy[$change[0]] = $change[1];

		pg_assert_same(null, pg_vendor_manifest_read(json_encode($copy)), $label);
	}

	pg_assert_same(null, pg_vendor_manifest_read(''), 'empty');
	pg_assert_same(null, pg_vendor_manifest_read('[1]'), 'a list');
}

// A manifest whose artifacts are the update and the given language entries.
function vendor_update_steps_test_language_manifest($entries)
{
	$update = array('kind' => 'update', 'file' => 'pinegrap_software_update.zip', 'size' => 31000000, 'sha256' => str_repeat('ab', 32));

	return json_encode(array('schema' => 1, 'version' => '2026.11.1', 'channel' => 'stable', 'artifacts' => array_merge(array($update), $entries)));
}

function vendor_update_steps_test_language_entry($code, $change = array())
{
	return array_merge(array('kind' => 'language', 'code' => $code, 'file' => 'pinegrap_language_' . $code . '.zip', 'size' => 3100000, 'sha256' => str_repeat('CD', 32)), $change);
}

// The language packs a manifest names, by code; the rest of the manifest
// reads as it does without them.
function test_vendor_update_manifest_languages()
{
	$read = pg_vendor_manifest_read(vendor_update_steps_test_language_manifest(array(
		vendor_update_steps_test_language_entry('de'),
		vendor_update_steps_test_language_entry('es', array('size' => 1)),
		vendor_update_steps_test_language_entry('fr'),
	)));
	$hash = str_repeat('cd', 32);

	pg_assert_same(array(
		'de' => array('file' => 'pinegrap_language_de.zip', 'size' => 3100000, 'sha256' => $hash),
		'es' => array('file' => 'pinegrap_language_es.zip', 'size' => 1, 'sha256' => $hash),
		'fr' => array('file' => 'pinegrap_language_fr.zip', 'size' => 3100000, 'sha256' => $hash),
	), $read['languages'], 'three packs');

	$plain = pg_vendor_manifest_read(vendor_update_steps_test_language_manifest(array()));
	pg_assert_same(array(), $plain['languages'], 'no pack');

	unset($read['languages'], $plain['languages']);
	pg_assert_same($plain, $read, 'the rest of the manifest');
}

// A well-formed code that is no pack language here is left out: a later
// release may ship one more language. English and Turkish are no packs.
function test_vendor_update_manifest_languages_left_out()
{
	$read = pg_vendor_manifest_read(vendor_update_steps_test_language_manifest(array(
		vendor_update_steps_test_language_entry('ar'),
		vendor_update_steps_test_language_entry('pt-br'),
		vendor_update_steps_test_language_entry('en'),
		vendor_update_steps_test_language_entry('tr'),
		vendor_update_steps_test_language_entry('de'),
	)));

	pg_assert_same(array('de'), array_keys($read['languages']));
}

// One entry of another shape, or a code named twice, is no manifest, also
// when this software does not know the code.
function test_vendor_update_manifest_languages_of_another_shape()
{
	$broken = array(
		'code not a string'     => array('code' => 7),
		'code a list'           => array('code' => array('de')),
		'code empty'            => array('code' => '', 'file' => 'pinegrap_language_.zip'),
		'code in capitals'      => array('code' => 'DE', 'file' => 'pinegrap_language_DE.zip'),
		'code a path'           => array('code' => '../de', 'file' => 'pinegrap_language_../de.zip'),
		'code with a line end'  => array('code' => "de\n", 'file' => "pinegrap_language_de\n.zip"),
		'file not a string'     => array('file' => 7),
		'file of another code'  => array('file' => 'pinegrap_language_fr.zip'),
		'file with a folder'    => array('file' => 'x/pinegrap_language_de.zip'),
		'file with a line end'  => array('file' => "pinegrap_language_de.zip\n"),
		'size as text'          => array('size' => '3100000'),
		'size a fraction'       => array('size' => 1.5),
		'size zero'             => array('size' => 0),
		'size below zero'       => array('size' => -1),
		'sha256 not a string'   => array('sha256' => 7),
		'sha256 short'          => array('sha256' => 'cd'),
		'sha256 not hex'        => array('sha256' => str_repeat('zz', 32)),
		'sha256 with a newline' => array('sha256' => str_repeat('cd', 32) . "\n"),
	);

	foreach ($broken as $label => $change) {
		pg_assert_same(null, pg_vendor_manifest_read(vendor_update_steps_test_language_manifest(array(vendor_update_steps_test_language_entry('de', $change)))), $label);
	}

	foreach (array('code', 'file', 'size', 'sha256') as $field) {
		$entry = vendor_update_steps_test_language_entry('de');
		unset($entry[$field]);

		pg_assert_same(null, pg_vendor_manifest_read(vendor_update_steps_test_language_manifest(array($entry))), $field . ' missing');
	}

	foreach (array('de', 'ar') as $code) {
		$entry = vendor_update_steps_test_language_entry($code);

		pg_assert_same(null, pg_vendor_manifest_read(vendor_update_steps_test_language_manifest(array($entry, $entry))), $code . ' twice');
		pg_assert_same(null, pg_vendor_manifest_read(vendor_update_steps_test_language_manifest(array(vendor_update_steps_test_language_entry($code, array('size' => 0))))), $code . ' without a size');
	}
}

// A P-256 pair made here signs a manifest; only the right signature of the
// same bytes gives 1. The signature file may carry blanks and line breaks.
function test_vendor_update_signature_with_a_test_pair()
{
	if (!function_exists('openssl_sign') || !defined('OPENSSL_KEYTYPE_EC')) {
		pg_assert_true(true, 'OpenSSL is not available here');
		return;
	}

	$made = pg_openssl_key_new(array('private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'));

	pg_assert_true(is_array($made), 'a P-256 pair is made');

	$details = openssl_pkey_get_details($made['key']);
	$public = $details['key'];
	$manifest = json_encode(array('schema' => 1, 'version' => '2026.11.1', 'channel' => 'stable'));

	openssl_sign($manifest, $signature, $made['key'], OPENSSL_ALGO_SHA256);

	$text = chunk_split(base64_encode($signature), 20, "\r\n") . "  \n";

	pg_assert_same(1, pg_vendor_update_verify($manifest, $text, $public), 'verifies');
	pg_assert_same(0, pg_vendor_update_verify($manifest . ' ', $text, $public), 'other bytes');

	$other = pg_openssl_key_new(array('private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'));
	$other_public = openssl_pkey_get_details($other['key'])['key'];

	pg_assert_same(0, pg_vendor_update_verify($manifest, $text, $other_public), 'another key');
	pg_assert_same(null, pg_vendor_update_verify($manifest, 'not*base64', $public), 'not base64');
	pg_assert_same(null, pg_vendor_update_verify($manifest, '', $public), 'empty');
	pg_assert_true(pg_vendor_update_verify($manifest, $text, 'not a key') !== 1, 'not a key');
}

// The digest follows the key's curve: a P-384 key verifies a SHA-384
// signature and a P-256 key a SHA-256 one, never the other digest. A key of
// neither curve is refused; a curve this OpenSSL lacks is unverifiable.
function test_vendor_update_signature_digest_follows_the_curve()
{
	if (!function_exists('openssl_sign') || !defined('OPENSSL_KEYTYPE_EC')) {
		pg_assert_true(true, 'OpenSSL is not available here');
		return;
	}

	$manifest = json_encode(array('schema' => 1, 'version' => '2026.12.1', 'channel' => 'stable'));
	$pair = function ($curve) {
		$made = pg_openssl_key_new(array('private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => $curve));
		return array($made['key'], openssl_pkey_get_details($made['key'])['key']);
	};
	$sign = function ($private, $algorithm) use ($manifest) {
		openssl_sign($manifest, $signature, $private, $algorithm);
		return base64_encode($signature);
	};

	list($p384, $p384_public) = $pair('secp384r1');
	list($p256, $p256_public) = $pair('prime256v1');

	pg_assert_same(1, pg_vendor_update_verify($manifest, $sign($p384, OPENSSL_ALGO_SHA384), $p384_public), 'P-384 with SHA-384 verifies');
	pg_assert_same(0, pg_vendor_update_verify($manifest, $sign($p384, OPENSSL_ALGO_SHA256), $p384_public), 'P-384 with SHA-256 does not');
	pg_assert_same(1, pg_vendor_update_verify($manifest, $sign($p256, OPENSSL_ALGO_SHA256), $p256_public), 'P-256 with SHA-256 verifies');
	pg_assert_same(0, pg_vendor_update_verify($manifest, $sign($p256, OPENSSL_ALGO_SHA384), $p256_public), 'P-256 with SHA-384 does not');

	pg_assert_same('unverifiable', pg_vendor_update_verify($manifest, $sign($p384, OPENSSL_ALGO_SHA384), $p384_public, array('prime256v1')), 'an OpenSSL without P-384');
	pg_assert_same(1, pg_vendor_update_verify($manifest, $sign($p256, OPENSSL_ALGO_SHA256), $p256_public, array('prime256v1')), 'P-256 on that OpenSSL');

	foreach (pg_vendor_release_keys() as $id => $pair) {
		pg_assert_same(0, pg_vendor_update_verify($manifest, $sign($p256, OPENSSL_ALGO_SHA256), $pair['ecdsa']), $id . ' is read as a key');
	}

	$other = pg_openssl_key_new(array('private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp521r1'));

	if (is_array($other)) {
		openssl_sign($manifest, $signature, $other['key'], OPENSSL_ALGO_SHA512);
		pg_assert_same(false, pg_vendor_update_verify($manifest, base64_encode($signature), openssl_pkey_get_details($other['key'])['key']), 'a P-521 key is refused');
	}

	$rsa = pg_openssl_key_new(array('private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048));

	if (is_array($rsa)) {
		openssl_sign($manifest, $signature, $rsa['key'], OPENSSL_ALGO_SHA256);
		pg_assert_same(false, pg_vendor_update_verify($manifest, base64_encode($signature), openssl_pkey_get_details($rsa['key'])['key']), 'an RSA key is refused');
	}
}

// A signature this server's OpenSSL cannot check stops at the signature
// step as signature_unverifiable, not as a forged signature.
function test_vendor_update_steps_unverifiable_curve()
{
	$state = vendor_update_steps_test_vectors()['baseline'];
	$pin = vendor_update_steps_test_pin($state['answer']);
	$site = vendor_update_steps_test_site($state);
	$keys = vendor_update_steps_test_keys($state);
	$arrived = array('http_status' => 200, 'bytes' => 96);
	$observed = array_merge($state['observed'], array('manifest_fetch' => $arrived, 'signature_fetch' => $arrived, 'openssl_verify_result' => 'unverifiable'));
	$result = pg_vendor_update_steps($pin, $site, $keys, $observed);

	pg_assert_same(array('outcome' => 'refuse', 'stopped_at' => 'signature', 'reason' => 'signature_unverifiable'), $result, 'refused as unverifiable');
	pg_assert_false(pg_vendor_update_security_event($result['reason']), 'not a security event');
}

// The facts of a ZIP built here; a package swapped after the download
// step fails the replace step's check.
function test_vendor_update_package_facts_and_a_swapped_file()
{
	if (!class_exists('ZipArchive')) {
		pg_assert_true(true, 'ZipArchive is not available here');
		return;
	}

	$dir = vendor_update_steps_test_dir();
	$path = $dir . '/vendor_update_0123456789abcdef.zip';

	vendor_update_steps_test_zip($path, array('2026.11.0', '2026.11.1'));

	$facts = pg_vendor_update_package_facts($path);

	pg_assert_same((int) filesize($path), $facts['size'], 'size');
	pg_assert_same(hash_file('sha256', $path), $facts['sha256'], 'sha256');
	pg_assert_same('504b0304', $facts['first_bytes_hex'], 'first bytes');
	pg_assert_same('2026.11.1', $facts['zip_versions_last'], 'the last version');

	$state = vendor_update_steps_test_vectors()['baseline'];
	$pin = vendor_update_steps_test_pin($state['answer']);
	$pin['size'] = $facts['size'];
	$pin['sha256'] = $facts['sha256'];
	$site = vendor_update_steps_test_site($state);
	$keys = vendor_update_steps_test_keys($state);

	pg_assert_same('extract', pg_vendor_update_steps($pin, $site, $keys, $facts, 'package')['outcome'], 'the downloaded package');

	// Another package under the same name before replace.
	vendor_update_steps_test_zip($path, array('2026.11.0', '2026.11.1'), 'changed');

	pg_assert_same(array('outcome' => 'refuse', 'stopped_at' => 'package', 'reason' => 'package_mismatch'), pg_vendor_update_steps($pin, $site, $keys, pg_vendor_update_package_facts($path), 'package'), 'swapped');

	// A package without versions.php.
	$zip = new ZipArchive();
	$zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
	$zip->addFromString('pinegrap/index.php', '<?php');
	$zip->close();

	pg_assert_same(null, pg_vendor_update_package_facts($path)['zip_versions_last'], 'no versions.php');

	file_put_contents($path, '<html>blocked</html>');
	$facts = pg_vendor_update_package_facts($path);

	pg_assert_same('3c68746d', $facts['first_bytes_hex'], 'an HTML page');
	pg_assert_same(null, $facts['zip_versions_last'], 'not a zip');

	@unlink($path);

	pg_assert_same(null, pg_vendor_update_package_facts($path), 'a missing file');

	vendor_update_steps_test_rmdir($dir);
}

// The package lives only under its own name in data/temp/.
function test_vendor_update_package_path()
{
	pg_assert_same(PG_FUNCTIONS_DIR . '/data/temp/vendor_update_0123456789abcdef.zip', pg_vendor_update_package_path('vendor_update_0123456789abcdef.zip'));

	foreach (array('', '../config.php', 'vendor_update_0123456789ABCDEF.zip', 'vendor_update_0123.zip', 'pinegrap_software_update.zip', null) as $name) {
		pg_assert_same('', pg_vendor_update_package_path($name), json_encode($name));
	}
}

// Two release key ids ship, each naming a pair: lower-case ids the release
// answer's sig_key_id may name, a P-384 and an SLH-DSA-SHA2-192s public key,
// pinned by the SHA-256 of their PEM text so an edit shows here.
function test_vendor_update_release_keys()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/slh_dsa.php');

	$keys = pg_vendor_release_keys();
	$fingerprints = array(
		'kp-2027a' => array(
			'ecdsa'   => 'dffc44a967727096e1fbf69acf32dd46097fe5fb5f01c1c51878ee2bda3010ba',
			'slh_dsa' => 'fbd4055f4a1fbb5923bd12ee26835d9a3f4f706d4e67344e099e9f3199eca66d',
		),
		'kp-2027b' => array(
			'ecdsa'   => '0bea36326a4b2e6ae6e7824b93dd5067876506fdebdb5ac2cd61b449c7851613',
			'slh_dsa' => 'd313807d7140f18482879f800b796a6f71261286f549b992389da4e7826754bd',
		),
	);

	pg_assert_same(array_keys($fingerprints), array_keys($keys), 'the two ids');

	foreach ($keys as $id => $pair) {
		pg_assert_same(1, preg_match('/\A[a-z0-9][a-z0-9._-]{0,15}\z/', $id), $id . ': an id the release check reads');
		pg_assert_same(array('ecdsa', 'slh_dsa'), array_keys($pair), $id . ': a pair');
		pg_assert_same($fingerprints[$id]['ecdsa'], hash('sha256', $pair['ecdsa']), $id . ': P-384 fingerprint');
		pg_assert_same($fingerprints[$id]['slh_dsa'], hash('sha256', $pair['slh_dsa']), $id . ': SLH-DSA fingerprint');
		pg_assert_same(48, strlen((string) pg_slh_dsa_public_key($pair['slh_dsa'])), $id . ': an SLH-DSA-SHA2-192s key');

		if (!function_exists('openssl_pkey_get_public')) {
			continue;
		}

		$details = openssl_pkey_get_details(openssl_pkey_get_public($pair['ecdsa']));

		pg_assert_same(OPENSSL_KEYTYPE_EC, $details['type'], $id . ': an EC key');
		pg_assert_same('secp384r1', $details['ec']['curve_name'], $id . ': P-384');
		pg_assert_same($pair['ecdsa'], $details['key'], $id . ': the PEM OpenSSL writes');
	}
}

// The signature file carries two lines, the P-384 signature and the SLH-DSA
// one; blanks and empty lines are ignored, any other count is no file.
function test_vendor_update_signature_lines()
{
	pg_assert_same(array('QUJD', 'REVG'), pg_vendor_update_signature_lines("QUJD\nREVG\n"), 'two lines');
	pg_assert_same(array('QUJD', 'REVG'), pg_vendor_update_signature_lines("  QU JD \r\n\r\n\tREVG\r\n  \n"), 'blanks, CRLF and empty lines');
	pg_assert_same(array('QUJD', 'REVG'), pg_vendor_update_signature_lines("QUJD\rREVG"), 'CR alone, no final line break');
	pg_assert_same(null, pg_vendor_update_signature_lines('QUJD'), 'one line');
	pg_assert_same(null, pg_vendor_update_signature_lines("QUJD\nREVG\nR0hJ\n"), 'three lines');
	pg_assert_same(null, pg_vendor_update_signature_lines(''), 'empty');
	pg_assert_same(null, pg_vendor_update_signature_lines(" \n\n"), 'blanks only');
}

// NIST's valid SLH-DSA-SHA2-192s vector with an empty context, the form a
// release signature takes: its message stands for the manifest bytes.
function vendor_update_steps_test_slh_vector()
{
	$file = json_decode((string) file_get_contents(dirname(__FILE__) . '/fixtures/slh_dsa/sha2_192s_sigver.json'), true);

	foreach ($file['tests'] as $test) {
		if ($test['testPassed'] && ($test['context'] === '')) {
			$key = hex2bin($test['pk']);
			$der = "\x30\x40\x30\x0b\x06\x09\x60\x86\x48\x01\x65\x03\x04\x03\x16\x03\x31\x00" . $key;

			return array(
				'message'   => hex2bin($test['message']),
				'signature' => hex2bin($test['signature']),
				'pem'       => "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n",
			);
		}
	}

	return null;
}

// Both lines of a signature file against a key pair: with OpenSSL both are
// verified, without it the second alone; a line of the other key, other
// bytes or a file of another shape never verifies.
function test_vendor_update_signature_pair()
{
	$vector = vendor_update_steps_test_slh_vector();
	pg_assert_true(is_array($vector), 'the vector is read');

	$manifest = $vector['message'];
	$slh_line = base64_encode($vector['signature']);

	// Without OpenSSL the first line is not read at all.
	$pair = array('ecdsa' => "-----BEGIN PUBLIC KEY-----\n-----END PUBLIC KEY-----\n", 'slh_dsa' => $vector['pem']);
	$file = "AAAA\n" . $slh_line . "\n";

	pg_assert_same(array('openssl_verify_result' => null, 'slh_dsa_verify_result' => true), pg_vendor_update_verify_pair($manifest, $file, $pair, false), 'no OpenSSL: the second line');
	pg_assert_same(array('openssl_verify_result' => null, 'slh_dsa_verify_result' => false), pg_vendor_update_verify_pair($manifest . ' ', $file, $pair, false), 'no OpenSSL: other bytes');
	pg_assert_same(array('openssl_verify_result' => null, 'slh_dsa_verify_result' => false), pg_vendor_update_verify_pair($manifest, $slh_line, $pair, false), 'no OpenSSL: one line');
	pg_assert_same(array('openssl_verify_result' => null, 'slh_dsa_verify_result' => false), pg_vendor_update_verify_pair($manifest, "AAAA\n" . substr($slh_line, 0, -4) . "\n", $pair, false), 'no OpenSSL: a short signature');
	pg_assert_same(array('openssl_verify_result' => null, 'slh_dsa_verify_result' => false), pg_vendor_update_verify_pair($manifest, "AAAA\n*" . $slh_line . "\n", $pair, false), 'no OpenSSL: not base64');
	pg_assert_same(array('openssl_verify_result' => null, 'slh_dsa_verify_result' => false), pg_vendor_update_verify_pair($manifest, $file, array('slh_dsa' => $vector['pem']), false), 'not a pair');

	if (!function_exists('openssl_sign') || !defined('OPENSSL_KEYTYPE_EC')) {
		pg_assert_true(true, 'OpenSSL is not available here');
		return;
	}

	$made = pg_openssl_key_new(array('private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1'));
	openssl_sign($manifest, $signature, $made['key'], OPENSSL_ALGO_SHA384);
	$pair['ecdsa'] = openssl_pkey_get_details($made['key'])['key'];
	$ecdsa_line = base64_encode($signature);
	$file = $ecdsa_line . "\n" . $slh_line . "\n";

	pg_assert_same(array('openssl_verify_result' => 1, 'slh_dsa_verify_result' => true), pg_vendor_update_verify_pair($manifest, $file, $pair, true), 'both lines verify');
	pg_assert_same(array('openssl_verify_result' => 0, 'slh_dsa_verify_result' => false), pg_vendor_update_verify_pair($manifest . ' ', $file, $pair, true), 'other bytes');
	$swapped_lines = pg_vendor_update_verify_pair($manifest, $slh_line . "\n" . $ecdsa_line . "\n", $pair, true);
	pg_assert_true($swapped_lines['openssl_verify_result'] !== 1, 'the lines swapped: the first does not verify');
	pg_assert_false($swapped_lines['slh_dsa_verify_result'], 'the lines swapped: nor the second');
	pg_assert_same(array('openssl_verify_result' => null, 'slh_dsa_verify_result' => false), pg_vendor_update_verify_pair($manifest, $ecdsa_line . "\n", $pair, true), 'the first line alone');
	pg_assert_same(array('openssl_verify_result' => null, 'slh_dsa_verify_result' => false), pg_vendor_update_verify_pair($manifest, chunk_split($ecdsa_line . $slh_line, 64, "\n"), $pair, true), 'one signature over many lines');

	$broken = $vector['signature'];
	$broken[100] = chr(ord($broken[100]) ^ 0x01);
	pg_assert_same(array('openssl_verify_result' => 1, 'slh_dsa_verify_result' => false), pg_vendor_update_verify_pair($manifest, $ecdsa_line . "\n" . base64_encode($broken) . "\n", $pair, true), 'the second line changed');

	$other = pg_openssl_key_new(array('private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp384r1'));
	$swapped = array('ecdsa' => openssl_pkey_get_details($other['key'])['key'], 'slh_dsa' => $vector['pem']);
	pg_assert_same(array('openssl_verify_result' => 0, 'slh_dsa_verify_result' => true), pg_vendor_update_verify_pair($manifest, $file, $swapped, true), 'another P-384 key');

	pg_assert_same(array('openssl_verify_result' => 'unverifiable', 'slh_dsa_verify_result' => true), pg_vendor_update_verify_pair($manifest, $file, $pair, true, array('prime256v1')), 'an OpenSSL without P-384');

	foreach (pg_vendor_release_keys() as $id => $release) {
		pg_assert_same(array('openssl_verify_result' => 0, 'slh_dsa_verify_result' => false), pg_vendor_update_verify_pair($manifest, $file, $release, true), $id . ': a test signature does not verify');
	}
}

// A site without openssl_verify() updates on the second signature alone and
// System Status says so; a site that has it never skips the first line.
function test_vendor_update_one_signature_site()
{
	$state = vendor_update_steps_test_vectors()['baseline'];
	$pin = vendor_update_steps_test_pin($state['answer']);
	$site = vendor_update_steps_test_site($state);
	$keys = vendor_update_steps_test_keys($state);
	$observed = array_merge($state['observed'], array('openssl_verify_result' => null, 'slh_dsa_verify_result' => true));

	pg_assert_same('signature_invalid', pg_vendor_update_steps($pin, $site, $keys, $observed)['reason'], 'with OpenSSL the first line is required');
	pg_assert_same('signature_invalid', pg_vendor_update_steps($pin, $site, $keys, array_merge($observed, array('openssl_verify_result' => 1, 'slh_dsa_verify_result' => false)))['reason'], 'the first verifies, the second does not');
	pg_assert_same('signature_unverifiable', pg_vendor_update_steps($pin, $site, $keys, array_merge($observed, array('openssl_verify_result' => 'unverifiable')))['reason'], 'an OpenSSL without the curve, whatever the second says');
	pg_assert_same('extract', pg_vendor_update_steps($pin, $site, $keys, array_merge($observed, array('openssl_verify_result' => 1)))['outcome'], 'both verify');

	$site['openssl_verify_exists'] = false;

	pg_assert_same('extract', pg_vendor_update_steps($pin, $site, $keys, $observed)['outcome'], 'without OpenSSL the second line is enough');

	$observed['slh_dsa_verify_result'] = false;

	pg_assert_same('signature_invalid', pg_vendor_update_steps($pin, $site, $keys, $observed)['reason'], 'without OpenSSL the second must verify');

	$observed['openssl_verify_result'] = 1;
	$observed['slh_dsa_verify_result'] = null;

	pg_assert_same('signature_invalid', pg_vendor_update_steps($pin, $site, $keys, $observed)['reason'], 'without OpenSSL a first line is no help');

	pg_assert_same("Updates are verified with one signature: this server's PHP has no OpenSSL.", pg_update_one_signature_warning(false), 'the warning');
	pg_assert_same('', pg_update_one_signature_warning(true), 'none with OpenSSL');
}

// Every refusal has its own text; the security events are the ones a
// complete answer can show.
function test_vendor_update_refusal_texts()
{
	$reasons = array('signature_unverifiable', 'signature_invalid', 'unknown_key_id', 'manifest_mismatch', 'download_refused', 'package_mismatch', 'not_a_zip', 'zip_version_mismatch', 'not_newer');
	$texts = array();

	foreach ($reasons as $reason) {
		$texts[] = pg_vendor_update_refusal_message($reason);
	}

	pg_assert_same(count($reasons), count(array_unique($texts)), 'one text each');
	pg_assert_true(pg_vendor_update_security_event('signature_invalid'), 'a bad signature');
	pg_assert_true(pg_vendor_update_security_event('package_mismatch'), 'another package');
	pg_assert_true(pg_vendor_update_security_event('manifest_mismatch'), 'another manifest');
	pg_assert_false(pg_vendor_update_security_event('signature_unverifiable'), 'a server without OpenSSL');
	pg_assert_false(pg_vendor_update_security_event('not_newer'), 'already installed');
	pg_assert_false(pg_vendor_update_security_event('manifest_unavailable'), 'a manifest not downloaded');
	pg_assert_false(pg_vendor_update_security_event('signature_unavailable'), 'a signature not downloaded');
}

// A manifest or signature the server did not give (not 200, or an empty
// body) is a download failure; files that arrived and do not verify stay
// signature_invalid. The vendor's vectors carry no fetch observations.
function test_vendor_update_steps_unavailable_files()
{
	$state = vendor_update_steps_test_vectors()['baseline'];
	$pin = vendor_update_steps_test_pin($state['answer']);
	$site = vendor_update_steps_test_site($state);
	$keys = vendor_update_steps_test_keys($state);
	$arrived = array('http_status' => 200, 'bytes' => 96);
	$cases = array(
		'manifest HTTP 500'      => array(array('http_status' => 500, 'bytes' => 21), $arrived, null, 'manifest_unavailable'),
		'manifest empty body'    => array(array('http_status' => 200, 'bytes' => 0), $arrived, null, 'manifest_unavailable'),
		'signature HTTP 404'     => array($arrived, array('http_status' => 404, 'bytes' => 9), null, 'signature_unavailable'),
		'signature empty body'   => array($arrived, array('http_status' => 200, 'bytes' => 0), null, 'signature_unavailable'),
		'both HTTP 500'          => array(array('http_status' => 500, 'bytes' => 21), array('http_status' => 500, 'bytes' => 21), null, 'manifest_unavailable'),
		'arrived, verify 0'      => array($arrived, $arrived, 0, 'signature_invalid'),
		'arrived, verify -1'     => array($arrived, $arrived, -1, 'signature_invalid'),
		'arrived, not a signature' => array($arrived, $arrived, null, 'signature_invalid'),
	);

	foreach ($cases as $label => $case) {
		$observed = array_merge($state['observed'], array('manifest_fetch' => $case[0], 'signature_fetch' => $case[1], 'openssl_verify_result' => $case[2]));
		$result = pg_vendor_update_steps($pin, $site, $keys, $observed);

		pg_assert_same('refuse', $result['outcome'], $label);
		pg_assert_same('signature', $result['stopped_at'], $label . ' step');
		pg_assert_same($case[3], $result['reason'], $label . ' reason');
	}

	$observed = array_merge($state['observed'], array('manifest_fetch' => $arrived, 'signature_fetch' => $arrived));
	pg_assert_same('extract', pg_vendor_update_steps($pin, $site, $keys, $observed)['outcome'], 'both arrived and verify');
}

// A manifest or signature not downloaded is told as a download problem with
// the server's HTTP status, never as a signature that does not verify.
function test_vendor_update_unavailable_files_texts()
{
	$http = pg_vendor_update_refusal_message('signature_unavailable', 500);
	pg_assert_true(strpos($http, 'HTTP 500') !== false, 'the status is named');
	pg_assert_same($http, pg_vendor_update_refusal_message('manifest_unavailable', 500), 'one text for both files');
	pg_assert_true($http !== pg_vendor_update_refusal_message('signature_invalid'), 'not the signature text');

	$empty = pg_vendor_update_refusal_message('signature_unavailable', 200);
	pg_assert_true(strpos($empty, 'HTTP') === false, 'an empty body names no status');
	pg_assert_true($empty !== pg_vendor_update_refusal_message('signature_invalid'), 'an empty body is not the signature text');
}

// The verified manifest's git_ref goes into the pin; the installed build is
// the build file's.
function test_vendor_update_git_ref_pin_and_installed_build()
{
	pg_assert_same(
		array('version' => '2026.11.0', 'build' => 'b1', 'git_ref' => 'v2026.11.0-beta.1'),
		array_intersect_key(pg_vendor_update_pin_manifest(array('version' => '2026.11.0', 'build' => 'b1'), array('git_ref' => 'v2026.11.0-beta.1')), array('version' => 1, 'build' => 1, 'git_ref' => 1))
	);
	pg_assert_same('', pg_vendor_update_pin_manifest(array('version' => '2026.11.0', 'git_ref' => 'old'), array('git_ref' => ''))['git_ref'], 'none in the manifest');

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/update.php');

	foreach (array('function pg_vendor_update_site(', 'function pg_vendor_release_check(') as $name) {
		$start = strpos($source, $name);
		$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

		pg_assert_contains("pg_update_build_read()['build']", $body, $name);
	}
}

// A beta site installs a stable release it was offered: the manifest step
// checks the channel the site was on at the check and that this channel
// takes the release's; the zip step takes the stable release of the
// installed version over a recorded beta build as another build.
function test_vendor_update_steps_stable_release_on_beta()
{
	$state = vendor_update_steps_test_vectors()['baseline'];
	$keys = vendor_update_steps_test_keys($state);
	$pin = vendor_update_steps_test_pin($state['answer']);
	$pin['site_channel'] = 'beta';
	$site = vendor_update_steps_test_site($state);
	$site['update_channel'] = 'beta';

	pg_assert_same('extract', pg_vendor_update_steps($pin, $site, $keys, $state['observed'])['outcome'], 'a newer stable release on beta');

	$site['update_channel'] = 'stable';
	pg_assert_same('manifest_mismatch', pg_vendor_update_steps($pin, $site, $keys, $state['observed'])['reason'], 'the site left beta after the check');

	// A beta release pinned for a stable site is never installed, whatever
	// the pin says of the site.
	$beta = $state;
	$beta['answer']['channel'] = 'beta';
	$beta['answer']['build'] = 'bbbbbbb.202611051500';
	$beta['observed']['manifest']['channel'] = 'beta';
	$beta['observed']['manifest']['build'] = 'bbbbbbb.202611051500';
	$beta_pin = vendor_update_steps_test_pin($beta['answer']);
	$beta_pin['site_channel'] = 'stable';

	pg_assert_same('manifest_mismatch', pg_vendor_update_steps($beta_pin, $site, $keys, $beta['observed'])['reason'], 'a beta release on stable');

	// The stable release of the installed version over a recorded beta
	// build, on either channel; over no build it is not newer.
	$same = $state;
	$same['observed']['zip_versions_last'] = '2026.11.0';
	$same['answer']['version'] = '2026.11.0';
	$same['observed']['manifest']['version'] = '2026.11.0';
	$same_pin = vendor_update_steps_test_pin($same['answer']);
	$same_pin['site_channel'] = 'beta';
	$site = vendor_update_steps_test_site($same);
	$site['update_channel'] = 'beta';
	$site['installed_build'] = 'aaaaaaa.202611010900';

	pg_assert_same('extract', pg_vendor_update_steps($same_pin, $site, $keys, $same['observed'])['outcome'], 'stable over a beta build on beta');

	$same_pin['site_channel'] = 'stable';
	$site['update_channel'] = 'stable';
	pg_assert_same('extract', pg_vendor_update_steps($same_pin, $site, $keys, $same['observed'])['outcome'], 'stable over a beta build on stable');

	$site['installed_build'] = '';
	pg_assert_same('not_newer', pg_vendor_update_steps($same_pin, $site, $keys, $same['observed'])['reason'], 'stable over no build');
}

// An error page larger than the cap (a 4 KB signature, a 64 KB manifest) ends
// the transfer at the cap; its status still makes it a file the server did
// not give, named with that status, not a failed transfer.
function test_vendor_update_file_answer_capped_error_page()
{
	$capped = array('ok' => false, 'status' => 0, 'body' => '', 'errno' => 23, 'error' => 'Failure writing output to destination', 'received' => 0, 'capped' => true, 'write_failed' => false, 'capped_status' => 500);
	$read = pg_vendor_update_file_answer($capped);
	pg_assert_same(500, $read['status'], 'the error page keeps its status');
	pg_assert_same('', $read['body'], 'and no body');

	$state = vendor_update_steps_test_vectors()['baseline'];
	$arrived = array('http_status' => 200, 'bytes' => 96);
	$observed = array_merge($state['observed'], array('manifest_fetch' => $arrived, 'signature_fetch' => array('http_status' => $read['status'], 'bytes' => strlen($read['body'])), 'openssl_verify_result' => null));
	$result = pg_vendor_update_steps(vendor_update_steps_test_pin($state['answer']), vendor_update_steps_test_site($state), vendor_update_steps_test_keys($state), $observed);
	pg_assert_same('signature_unavailable', $result['reason'], 'refused as not downloaded');
	pg_assert_true(strpos(pg_vendor_update_refusal_message($result['reason'], $read['status']), 'HTTP 500') !== false, 'the text names the status');

	// A 200 body past the cap is too large, not missing: still a failed transfer.
	$large = array_merge($capped, array('capped_status' => 200));
	pg_assert_same(0, pg_vendor_update_file_answer($large)['status'], 'a 200 past the cap stays a failed transfer');

	// A transfer that failed without an answer stays as it is.
	$none = array('ok' => false, 'status' => 0, 'body' => '', 'errno' => 28, 'error' => 'timeout', 'received' => 0, 'capped' => false, 'write_failed' => false);
	pg_assert_same($none, pg_vendor_update_file_answer($none), 'a timeout stays as it is');

	// A whole answer stays as it is.
	$whole = array('ok' => true, 'status' => 200, 'body' => 'abc', 'errno' => 0, 'error' => '', 'received' => 3, 'capped' => false, 'write_failed' => false);
	pg_assert_same($whole, pg_vendor_update_file_answer($whole), 'a whole answer stays as it is');
}

// A package the update server answered with another status than 200 (no
// redirect) was not downloaded: the vectors keep it download_refused, but the
// screen names the status and the log does not call it a security event.
function test_vendor_update_package_not_given()
{
	$state = vendor_update_steps_test_vectors()['baseline'];
	$pin = vendor_update_steps_test_pin($state['answer']);
	$site = vendor_update_steps_test_site($state);
	$keys = vendor_update_steps_test_keys($state);
	$host = strtolower((string) parse_url($pin['package_url'], PHP_URL_HOST));

	foreach (array(404 => true, 500 => true, 302 => false) as $status => $not_given) {
		$download = array('url_host' => $host, 'http_status' => $status, 'redirected' => ($status >= 300) && ($status < 400));
		$observed = array_merge($state['observed'], array('download' => $download));
		$result = pg_vendor_update_steps($pin, $site, $keys, $observed);

		pg_assert_same('download_refused', $result['reason'], $status . ' stays the vectors\' reason');
		pg_assert_same($not_given, pg_vendor_update_package_not_given($result, $download, $site['api_base']), $status . ' not given');
	}

	$foreign = array('url_host' => 'downloads.example.net', 'http_status' => 404, 'redirected' => false);
	$result = pg_vendor_update_steps($pin, $site, $keys, array_merge($state['observed'], array('download' => $foreign)));
	pg_assert_same(false, pg_vendor_update_package_not_given($result, $foreign, $site['api_base']), 'another host stays a refusal');

	$text = pg_vendor_update_refusal_message('package_unavailable', 404);
	pg_assert_true(strpos($text, 'HTTP 404') !== false, 'the status is named');
	pg_assert_true($text !== pg_vendor_update_refusal_message('download_refused'), 'not the address text');
	pg_assert_same(false, pg_vendor_update_security_event('package_unavailable'), 'not a security event');
}

// A server without the ZipArchive extension is told before the download:
// afterwards the package would read as one of another version.
function test_vendor_update_server_without_zip_is_told_first()
{
	pg_assert_same('', pg_vendor_update_server_error(true));
	pg_assert_contains('ZipArchive', pg_vendor_update_server_error(false));
	pg_assert_same(pg_vendor_update_server_error(class_exists('ZipArchive')), pg_vendor_update_server_error());

	$panel = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/software.php');
	$check = strpos($panel, 'pg_vendor_update_server_error()');

	pg_assert_true($check !== false && $check < strpos($panel, '$server = pg_update_server_version($repair'), 'asked in the check step, before the update server');

	$assistant = (string) file_get_contents(dirname(PG_FUNCTIONS_DIR) . '/download_assistant.php');
	$check = strpos($assistant, "class_exists('ZipArchive')");

	pg_assert_true($check !== false && $check < strpos($assistant, '$signature = da_signature_state('), 'the Download Assistant asks before it downloads');
}

// A server whose OpenSSL lacks the curve: the message says what helps.
function test_vendor_update_unverifiable_says_what_to_do()
{
	pg_assert_contains('Ask your hosting provider to update OpenSSL', pg_vendor_update_refusal_message('signature_unverifiable'));
}
