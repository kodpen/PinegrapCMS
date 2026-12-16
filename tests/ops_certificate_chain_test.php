<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the certificate chain's key check (includes/fn/ops_alerts.php):
 * a certificate authority on P-256 is told, the site's own key on P-256 is
 * not; a root the server did not send is looked up in the CA store, and a
 * root found nowhere is told as not read.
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
 * A certificate made for the test: its key on $curve (an EC curve name) or
 * RSA of $curve bits when numeric, signed by $issuer, or self-signed.
 *
 * @param string     $name   the common name
 * @param string|int $curve
 * @param array|null $issuer a certificate this function made
 * @return array array('pem' => string, 'key' => private key)
 */
function ops_certificate_chain_make($name, $curve, $issuer = null)
{
	$arguments = is_int($curve)
		? array('private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => $curve)
		: array('private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => $curve);

	$made = pg_openssl_key_new($arguments);
	$options = isset($made['arguments']['config']) ? array('config' => $made['arguments']['config'], 'digest_alg' => 'sha256') : array('digest_alg' => 'sha256');

	$csr = openssl_csr_new(array('commonName' => $name, 'organizationName' => 'Test'), $made['key'], $options);
	$certificate = openssl_csr_sign($csr, $issuer ? $issuer['pem'] : null, $issuer ? $issuer['key'] : $made['key'], 30, $options, random_int(1, 2147483647));

	openssl_x509_export($certificate, $pem);

	return array('pem' => $pem, 'key' => $made['key']);
}

// The key a certificate carries, and which of them are on P-256.
function test_ops_certificate_key_read()
{
	$p256 = pg_ops_certificate_key(ops_certificate_chain_make('a', 'prime256v1')['pem']);
	$p384 = pg_ops_certificate_key(ops_certificate_chain_make('b', 'secp384r1')['pem']);
	$rsa = pg_ops_certificate_key(ops_certificate_chain_make('c', 2048)['pem']);

	pg_assert_same(array('type' => 'ec', 'curve' => 'prime256v1', 'bits' => 256), $p256);
	pg_assert_same('secp384r1', $p384['curve']);
	pg_assert_same(array('type' => 'rsa', 'curve' => '', 'bits' => 2048), $rsa);
	pg_assert_same('', pg_ops_certificate_key('not a certificate')['type']);

	pg_assert_true(pg_ops_certificate_key_p256($p256));
	pg_assert_true(pg_ops_certificate_key_p256(array('type' => 'ec', 'curve' => 'secp256r1', 'bits' => 256)));
	pg_assert_true(!pg_ops_certificate_key_p256($p384));
	pg_assert_true(!pg_ops_certificate_key_p256($rsa));
}

// Only an authority's key warns; the leaf's is a quiet fact. A root not read
// is said, unless an authority read already warns.
function test_ops_certificate_chain_verdict()
{
	$p256 = array('type' => 'ec', 'curve' => 'prime256v1', 'bits' => 256);
	$p384 = array('type' => 'ec', 'curve' => 'secp384r1', 'bits' => 384);
	$rsa = array('type' => 'rsa', 'curve' => '', 'bits' => 4096);

	pg_assert_same(
		array('verdict' => 'ca_p256', 'authorities' => array('E7'), 'leaf_p256' => true),
		pg_ops_certificate_chain_verdict($p256, array(array('name' => 'E7', 'key' => $p256), array('name' => 'Root X2', 'key' => $p384)), true)
	);
	pg_assert_same(
		array('verdict' => 'clear', 'authorities' => array(), 'leaf_p256' => true),
		pg_ops_certificate_chain_verdict($p256, array(array('name' => 'E8', 'key' => $p384), array('name' => 'Root', 'key' => $rsa)), true)
	);
	pg_assert_same('root_unread', pg_ops_certificate_chain_verdict($p256, array(array('name' => 'E8', 'key' => $p384)), false)['verdict']);
	pg_assert_same('ca_p256', pg_ops_certificate_chain_verdict($rsa, array(array('name' => 'E7', 'key' => $p256)), false)['verdict']);
	pg_assert_same(false, pg_ops_certificate_chain_verdict($rsa, array(), false)['leaf_p256']);
}

// OpenSSL 1.1 prints the authority key as "keyid:…" with lines after it,
// OpenSSL 3 as the bare identifier.
function test_ops_certificate_key_id()
{
	pg_assert_same('A1B2C3', pg_ops_certificate_key_id("keyid:A1:B2:c3\nDirName:/CN=x\n"));
	pg_assert_same('A1B2C3', pg_ops_certificate_key_id("A1:B2:C3\n"));
	pg_assert_same('', pg_ops_certificate_key_id(''));
}

// Same name, another key: not the issuer.
function test_ops_certificate_issued_by()
{
	$child = array('issuer' => array('CN' => 'Root'), 'extensions' => array('authorityKeyIdentifier' => 'keyid:AA:BB'));

	pg_assert_true(pg_ops_certificate_issued_by($child, array('subject' => array('CN' => 'Root'), 'extensions' => array('subjectKeyIdentifier' => 'AA:BB'))));
	pg_assert_true(pg_ops_certificate_issued_by($child, array('subject' => array('CN' => 'Root'))));
	pg_assert_true(!pg_ops_certificate_issued_by($child, array('subject' => array('CN' => 'Root'), 'extensions' => array('subjectKeyIdentifier' => 'CC:DD'))));
	pg_assert_true(!pg_ops_certificate_issued_by($child, array('subject' => array('CN' => 'Other'))));
}

// The server sends leaf and intermediate; the root comes from the store, and
// with no store (or none that holds it) it is not read.
function test_ops_certificate_chain_read_root_from_store()
{
	$root = ops_certificate_chain_make('Test Root P256', 'prime256v1');
	$other = ops_certificate_chain_make('Other Root', 'secp384r1');
	$intermediate = ops_certificate_chain_make('Test CA P384', 'secp384r1', $root);
	$leaf = ops_certificate_chain_make('www.example.com', 'prime256v1', $intermediate);

	$store = tempnam(sys_get_temp_dir(), 'pgca');
	file_put_contents($store, "## A bundle\n\nOther\n=====\n" . $other['pem'] . "\nRoot\n====\n" . $root['pem']);

	$read = pg_ops_certificate_chain_read(array($leaf['pem'], $intermediate['pem']), $store);

	pg_assert_same('ca_p256', $read['verdict']);
	pg_assert_same(array('Test Root P256'), $read['authorities']);
	pg_assert_true($read['leaf_p256']);
	pg_assert_same(strtolower(openssl_x509_fingerprint($leaf['pem'], 'sha256')), $read['leaf']);

	pg_assert_same('root_unread', pg_ops_certificate_chain_read(array($leaf['pem'], $intermediate['pem']), '')['verdict']);

	file_put_contents($store, $other['pem']);
	pg_assert_same('root_unread', pg_ops_certificate_chain_read(array($leaf['pem'], $intermediate['pem']), $store)['verdict']);

	@unlink($store);

	pg_assert_same(array(), pg_ops_certificate_chain_read(array('garbage'), ''));
}

// A root the server sends itself is read from the chain.
function test_ops_certificate_chain_read_root_sent()
{
	$root = ops_certificate_chain_make('Test Root RSA', 3072);
	$intermediate = ops_certificate_chain_make('Test CA P384', 'secp384r1', $root);
	$leaf = ops_certificate_chain_make('www.example.com', 'prime256v1', $intermediate);

	$read = pg_ops_certificate_chain_read(array($leaf['pem'], $intermediate['pem'], $root['pem']), '');

	pg_assert_same('clear', $read['verdict']);
	pg_assert_same(true, $read['leaf_p256']);
}
