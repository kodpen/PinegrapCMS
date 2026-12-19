<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Word document Link window's address (linkAddress() in
 * assets/js/pg_office_view.js) when it carries a port and no scheme: a
 * host and port read as a web address, never as a scheme, and the result
 * taken by the server (pg_office_docx_link_value()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Runs a script in Node after pg_office_view.js, with its marks functions
// as M; the decoded JSON it prints, or null when Node cannot run here.
function office_docx_link_port_test_node($script)
{
	if (!function_exists('exec')) {
		return null;
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$file = @tempnam(sys_get_temp_dir(), 'pgdp');

	if ($file === false) {
		return null;
	}

	file_put_contents($file, "var window = {};\n" . file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/pg_office_view.js')
		. "\nvar M = window.pgOfficeView.docMarks;\n" . $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'the Node script runs: ' . implode("\n", array_slice($out, 0, 8)));

	return json_decode(implode("\n", $out), true);
}

// A host with a port and no scheme gets https://, with or without a dot in
// the host and whatever follows the port.
function test_office_docx_link_port_host_and_port()
{
	$result = office_docx_link_port_test_node(<<<'JS'
var asked = ['example.com:8080/docs', 'localhost:3000', 'example.com:8080', 'localhost:3000/a b', 'example.com:443?q=1', 'example.com:8080#top'];
console.log(JSON.stringify(asked.map(M.linkAddress)));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('https://example.com:8080/docs', 'https://localhost:3000', 'https://example.com:8080', 'https://localhost:3000/a%20b',
		'https://example.com:443?q=1', 'https://example.com:8080#top'), $result, 'a host and port given https://');

	foreach ($result as $address) {
		pg_assert_same($address, pg_office_docx_link_value($address), 'the server takes it: ' . $address);
	}
}

// What the port rule must not change: a real scheme kept or refused as
// before, an anchor and a relative address refused, a port too long or
// followed by text read as a scheme.
function test_office_docx_link_port_schemes_unchanged()
{
	$result = office_docx_link_port_test_node(<<<'JS'
var asked = ['https://example.com:8080/docs', 'http://localhost:3000', 'mailto:a@b.co', 'ayse@example.com', 'tel:+90 555 111', '+90 555 111 22 33',
	'javascript:alert(1)', 'ftp://example.com', '#Bolum', '/docs/a', 'docs/a', 'example.com:123456', 'x:80abc', 'example.com/fiyat'];
console.log(JSON.stringify(asked.map(M.linkAddress)));
JS
	);

	if ($result === null) {
		return;
	}

	pg_assert_same(array('https://example.com:8080/docs', 'http://localhost:3000', 'mailto:a@b.co', 'mailto:ayse@example.com', 'tel:+90555111', 'tel:+905551112233',
		null, null, null, null, null, null, null, 'https://example.com/fiyat'), $result, 'each address as before');
}
