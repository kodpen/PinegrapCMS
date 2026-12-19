<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in the outside sources of the "Complete with an
 * assistant" flow box (includes/workspace/assist_outside.php and its Job
 * tab twin assets/js/workspace_flow_assist_outside.js): a host in letters
 * of its own language, a dot segment with parameters, a page whose charset
 * is named wrongly or not at all, a binary page with no type, an MCP
 * service's error and arguments sent as JSON text, and the Job tab keeping
 * an address the server drops.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function workspace_flow_assist_outside_hunt_test_request($answer)
{
	return function ($url) use ($answer) {
		return $answer;
	};
}

function test_workspace_flow_assist_outside_hunt_idn_host()
{
	if (!function_exists('idn_to_ascii')) {
		return null;
	}

	// A host typed in its own letters is kept as the DNS knows it, and a
	// read of either form matches it.
	pg_assert_same('https://xn--trke-2oa7j.com/fiyat', ws_assist_outside_address('Türkçe.com/fiyat'));
	pg_assert_same('https://xn--trke-2oa7j.com/fiyat', ws_assist_outside_address_match('https://türkçe.com/fiyat/2026', array('https://xn--trke-2oa7j.com/fiyat')));
	pg_assert_same('', ws_assist_outside_address("https://\xC3.com/"));
}

function test_workspace_flow_assist_outside_hunt_dot_segment_with_parameters()
{
	$list = array('https://example.org/docs');

	pg_assert_same('', ws_assist_outside_address_match('https://example.org/docs/..;/admin', $list));
	pg_assert_same('', ws_assist_outside_address_match('https://example.org/docs/%2e%2e;x=1/admin', $list));
	pg_assert_same('https://example.org/docs', ws_assist_outside_address_match('https://example.org/docs/a;b/c', $list));
	pg_assert_same('', ws_assist_outside_address_match('https://example.org/docs-private', $list));
}

function test_workspace_flow_assist_outside_hunt_charset_named_wrongly()
{
	// The type says UTF-8 but the page is Windows-1254: its <meta> is read.
	$body = '<html><head><meta charset="windows-1254"></head><body><p>' . "\xDD\xFEyerleri \x93fiyat\x94" . '</p></body></html>';
	pg_assert_same('İşyerleri “fiyat”', ws_assist_outside_page_text($body, 'text/html; charset=utf-8'));

	// The <meta> names UTF-16, which a byte page cannot be: Windows-1252.
	$body = '<html><head><meta charset="utf-16"></head><body><p>caf' . "\xE9 \x80" . '5</p></body></html>';
	pg_assert_same('café €5', ws_assist_outside_page_text($body, 'text/html'));

	// No charset anywhere: Windows-1252, so curly quotes are not lost.
	pg_assert_same('“a”', ws_assist_outside_page_text("\x93a\x94", 'text/plain'));
}

function test_workspace_flow_assist_outside_hunt_latin_names_read_as_windows()
{
	// Browsers read ISO-8859-1 and -9 as Windows-1252 and -1254.
	$known = mb_list_encodings();

	pg_assert_same(in_array('Windows-1252', $known, true) ? 'Windows-1252' : 'ISO-8859-1', ws_assist_outside_charset('iso-8859-1'));
	pg_assert_same(in_array('Windows-1254', $known, true) ? 'Windows-1254' : 'ISO-8859-9', ws_assist_outside_charset('latin5'));
	pg_assert_same('Windows-1252', ws_assist_outside_charset('no-such-charset'));
	pg_assert_same('“ş”', ws_assist_outside_page_text("\x93\xFE\x94", 'text/plain; charset=iso-8859-9'));
}

function test_workspace_flow_assist_outside_hunt_bom_left_out()
{
	pg_assert_same('Merhaba', ws_assist_outside_page_text("\xEF\xBB\xBF<p>Merhaba</p>", 'text/html; charset=utf-8'));
}

function test_workspace_flow_assist_outside_hunt_binary_page_refused()
{
	if (!function_exists('ws_link_preview_url_allowed')) {
		return null;
	}

	// An image served with no type, or as text, is not read as letters.
	foreach (array('', 'text/plain') as $type) {
		$answer = array('ok' => true, 'status' => 200, 'body' => "\x89PNG\r\n\x1A\n\0\0\0\rIHDR", 'error' => '', 'headers' => ($type !== '') ? array('content-type' => $type) : array());
		$read = ws_assist_outside_fetch('https://example.org/logo', array('https://example.org/'), workspace_flow_assist_outside_hunt_test_request($answer));

		pg_assert_false($read['ok']);
		pg_assert_same('type', $read['refused']);
	}
}

function test_workspace_flow_assist_outside_hunt_mcp_arguments_as_text()
{
	pg_assert_same(array('q' => 'kargo'), ws_assist_outside_mcp_arguments(array('q' => 'kargo')));
	pg_assert_same(array('q' => 'kargo'), ws_assist_outside_mcp_arguments('{"q":"kargo"}'));
	pg_assert_same(array(), ws_assist_outside_mcp_arguments('not json'));
	pg_assert_same(array(), ws_assist_outside_mcp_arguments(null));
}

function test_workspace_flow_assist_outside_hunt_mcp_error_is_data()
{
	// The service's own error words reach the assistant as data.
	$source = pg_test_function_source('ws_assist_outside_mcp_run');
	$error = substr($source, strpos($source, "if (\$error !== '')"));
	$error = substr($error, 0, strpos($error, "if (!empty(\$out['task']))"));

	pg_assert_contains("ws_assist_outside_data('mcp', \$wanted, \$error, false)", $error);
	pg_assert_false(strpos($error, "' . \$error") !== false, 'the error is not glued to the text');
}

function test_workspace_flow_assist_outside_hunt_js_address_twin()
{
	@exec('node --version 2>&1', $out, $code);

	if ($code !== 0) {
		return null;
	}

	$cases = array('user@host.com', 'https://user:p@host.com/x', 'https://host.com:443/a', 'http://host.com:80', 'http://host.com:8080/x', 'Türkçe.com/ürün', 'EXAMPLE.com.', 'x.com/a?b=1#f', 'https://[::1]:443/', 'https://a.com\\@b.com/');
	$script = "var window = {};\n"
		. file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/workspace_flow_assist_outside.js') . "\n"
		. 'process.stdout.write(JSON.stringify(' . json_encode($cases) . '.map(window.PGWsFlowAssistOutside.pure.address)));';
	$file = tempnam(sys_get_temp_dir(), 'pgoutside') . '.js';
	file_put_contents($file, $script);
	$out = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $out, $code);
	@unlink($file);

	pg_assert_same(0, $code, 'node ran: ' . implode("\n", $out));
	$js = json_decode(implode("\n", $out), true);

	foreach ($cases as $at => $case) {
		if (!function_exists('idn_to_ascii') && preg_match('/[\x80-\xFF]/', $case)) {
			continue;
		}

		// The Job tab keeps what the server keeps: no chip that vanishes
		// on save, no two chips of one address.
		pg_assert_same(ws_assist_outside_address($case), $js[$at], $case);
	}
}
