<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Uploaded files whose own address the web server refuses: the leftovers rule
 * of includes/server_config.php is written from one list, the same text as
 * before on all three servers, and the File Manager asks that list what to
 * say of a name (#24246).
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
require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

// Installed sites compare their files with these lines.
function test_file_address_refused_rule_text_is_kept()
{
	pg_assert_contains("# Version control folders, environment files, dumps and editor leftovers.\n<FilesMatch \"(^\\.|\\.(sql|bak|log|env|ini|swp|dist|orig|rej)\$)\">\n", pg_server_config_default('apache'));
	pg_assert_contains("location ~ \\.(sql|bak|log|env|ini|swp|dist|orig|rej)\$ {\n    deny all;\n    return 403;\n}\n", pg_server_config_default('nginx'));
	pg_assert_contains('                </hiddenSegments>
                <fileExtensions allowUnlisted="true">
                    <add fileExtension=".sql" allowed="false" />
                    <add fileExtension=".bak" allowed="false" />
                    <add fileExtension=".log" allowed="false" />
                    <add fileExtension=".env" allowed="false" />
                </fileExtensions>
', pg_server_config_default('iis'));
}

// Apache and nginx on Linux compare with case: notes.LOG reaches the router.
function test_file_address_refused_extension()
{
	foreach (array('apache', 'nginx', 'unknown') as $server) {
		pg_assert_same('log', pg_server_config_refused_extension('notes.log', $server, false), $server);
		pg_assert_same('orig', pg_server_config_refused_extension('a.txt.orig', $server, false), $server . ': the last one');
		pg_assert_same('', pg_server_config_refused_extension('notes.LOG', $server, false), $server . ': capitals open');
		pg_assert_same('LOG', pg_server_config_refused_extension('notes.LOG', $server, true), $server . ': not on Windows');
	}

	pg_assert_same('LOG', pg_server_config_refused_extension('notes.LOG', 'iis', true), 'IIS has no case');
	pg_assert_same('', pg_server_config_refused_extension('a.orig', 'iis', true), 'IIS refuses fewer');

	foreach (array('notes.txt', 'notes.log.txt', 'log', 'catalog', '', 'notes.') as $name) {
		pg_assert_same('', pg_server_config_refused_extension($name, 'apache', false), 'opens: ' . $name);
	}
}

function test_file_address_refused_message()
{
	pg_assert_contains('.log', pg_explorer_address_refused_message('notes.log', 'apache'));
	pg_assert_same('', pg_explorer_address_refused_message('notes.txt', 'apache'));
	pg_assert_same(1, count(pg_explorer_address_refused_messages(array('a.log', 'b.txt', 'c.log'))), 'an extension is said once');
}

// The server still accepts the upload, and every door that gives a file such
// a name says it.
function test_file_address_refused_is_a_notice()
{
	pg_assert_false(pg_upload_name_blocked('notes.log'), 'accepted');

	foreach (array('handle_upload.php', 'handle_items.php', 'handle_file_window.php', 'handle_zip.php') as $file) {
		pg_assert_contains('pg_explorer_address_refused_message', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/' . $file), $file);
	}
}

// The screen's own functions, run in Node with the server's list.
function test_file_address_refused_screen()
{
	$out = array();
	$status = 1;
	@exec('node --version 2>&1', $out, $status);

	if ($status !== 0) {
		return;
	}

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_folders.php');
	pg_assert_contains("'extensions' => pg_server_config_refused_extensions(), 'any_case' => pg_server_config_refuses_any_case()", $source, 'the list comes from the server');

	$script = 'var ADDRESS_REFUSED = ' . json_encode(array('extensions' => pg_server_config_refused_extensions('apache'), 'any_case' => false)) . ";\n"
		. "var L = { address_refused: 'no {var:1}', copied: 'copied', copy_failed: 'failed' }, said = [], copied = [];\n"
		. "function fmt(text, vars) { return text.replace('{var:1}', vars[0]); }\n"
		. "function toast(text) { said.push(text); }\nfunction copyText(text) { copied.push(text); }\nfunction itemAddress(item) { return item.url; }\n";

	foreach (array('addressRefusedText', 'itemAddressRefused', 'sayAddressRefused', 'copyAddresses', 'uploadWarningsGrouped') as $name) {
		$start = strpos($source, "\n    function " . $name . '(');
		pg_assert_true($start !== false, $name . '() found');
		$end = strpos($source, "\n    }\n", (int) $start);
		$script .= substr($source, (int) $start, $end - (int) $start + 7);
	}

	$script .= "
		var log = { kind: 'file', url: '/notes.log' }, txt = { kind: 'file', url: '/notes.txt?x=a.log' };
		var out = { log: itemAddressRefused(log), txt: itemAddressRefused(txt), capitals: addressRefusedText('notes.LOG'),
			others: ['backup', 'erp', 'short_link'].map(function (key) { var item = { kind: 'file', url: '/a.log' }; item[key] = true; return itemAddressRefused(item); }),
			page: itemAddressRefused({ kind: 'page', url: '/a.log' }) };
		copyAddresses([log], 'full'); out.only = [copied.slice(), said.slice()];
		copyAddresses([log, txt], 'full'); out.both = copied.slice();
		out.grouped = uploadWarningsGrouped(['a', 'b', 'c', 'd', 'e', 'f', 'g'].map(function (name) { return { name: name, text: 'same' }; }).concat([{ name: 'z', text: 'other' }]));
		console.log(JSON.stringify(out));";

	$tmp = tempnam(sys_get_temp_dir(), 'pgaddr');
	file_put_contents($tmp, $script);
	$out = array();
	@exec('node ' . escapeshellarg($tmp) . ' 2>&1', $out, $status);
	@unlink($tmp);

	pg_assert_same(0, $status, implode("\n", array_slice($out, 0, 8)));
	pg_assert_same(array(
		'log' => 'no .log',
		'txt' => '',
		'capitals' => '',
		'others' => array('', '', ''),
		'page' => '',
		'only' => array(array(), array('no .log')),
		'both' => array('/notes.txt?x=a.log'),
		'grouped' => array(array('name' => 'a, b, c, d, e +2', 'text' => 'same'), array('name' => 'z', 'text' => 'other')),
	), json_decode((string) end($out), true));
}
