<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for faults found in Import My Site (import_design.php): a fetched
 * answer held to the single-file upload limit while it arrives, a page read
 * in the charset its server names, its XML declaration taken out.
 *
 * import_design.php runs a request when it is loaded, so its functions are
 * read out of the file by name and only they are declared here.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/update_imported_items.php');

// Declares the named functions of import_design.php, nothing else of it.
function _test_idh_load($names)
{
	$tokens = token_get_all(file_get_contents(PG_FUNCTIONS_DIR . '/import_design.php'));
	$count = count($tokens);

	for ($i = 0; $i < $count; $i++) {
		if (!is_array($tokens[$i]) || ($tokens[$i][0] !== T_FUNCTION)) {
			continue;
		}

		$j = $i + 1;
		while (($j < $count) && is_array($tokens[$j]) && ($tokens[$j][0] === T_WHITESPACE)) {
			$j++;
		}

		if (!is_array($tokens[$j]) || ($tokens[$j][0] !== T_STRING) || !in_array($tokens[$j][1], $names, true) || function_exists($tokens[$j][1])) {
			continue;
		}

		$source = '';
		$depth = 0;
		$opened = false;

		for ($k = $i; $k < $count; $k++) {
			$text = is_array($tokens[$k]) ? $tokens[$k][1] : $tokens[$k];
			$source .= $text;

			if (($text === '{') || (is_array($tokens[$k]) && in_array($tokens[$k][0], array(T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES), true))) {
				$depth++;
				$opened = true;
			} elseif ($text === '}') {
				$depth--;

				if ($opened && ($depth === 0)) {
					break;
				}
			}
		}

		eval($source);
	}
}

_test_idh_load(array(
	'import_design_take_chunk',
	'import_design_too_large',
	'remove_dynamic_code_blocks',
	'import_design_header_charset',
	'import_design_page_markup',
	'import_design_import_summary',
	'import_design_page_name_safe',
	'import_design_save_failure',
));

function test_import_design_take_chunk_keeps_pieces_within_limit()
{
	$buffer = '';

	pg_assert_true(import_design_take_chunk($buffer, 'abcd', 10), 'first piece');
	pg_assert_true(import_design_take_chunk($buffer, 'efghij', 10), 'up to the limit');
	pg_assert_same('abcdefghij', $buffer, 'body');
}

function test_import_design_take_chunk_refuses_past_limit()
{
	$buffer = 'abcdefgh';

	pg_assert_false(import_design_take_chunk($buffer, 'xyz', 10), 'one byte too many');
	pg_assert_same('abcdefgh', $buffer, 'nothing more kept');
}

function test_import_design_take_chunk_no_limit()
{
	$buffer = str_repeat('a', 100);

	pg_assert_true(import_design_take_chunk($buffer, 'b', 0), 'limit 0 keeps all');
	pg_assert_same(101, strlen($buffer), 'body');
}

function test_import_design_too_large_flag()
{
	import_design_too_large(true);
	pg_assert_true(import_design_too_large(), 'set');
	import_design_too_large(false);
	pg_assert_false(import_design_too_large(), 'cleared');
}

function test_import_design_header_charset()
{
	pg_assert_same('windows-1254', import_design_header_charset('text/html; charset=windows-1254'), 'plain');
	pg_assert_same('iso-8859-9', import_design_header_charset('text/html;Charset="ISO-8859-9"'), 'quoted, any case');
	pg_assert_same('', import_design_header_charset('text/html'), 'none');
}

function test_imported_page_to_utf8_header_charset_first()
{
	// 0xFE is "ş" in windows-1254 and "þ" in windows-1252; with no meta tag
	// the page reads in the charset its server named.
	$page = "<html><head></head><body>Ba\xFEla</body></html>";

	pg_assert_contains('Başla', pg_imported_page_to_utf8($page, 'windows-1254'), 'header charset');
	pg_assert_contains("Ba\xC3\xBEla", pg_imported_page_to_utf8($page), 'no charset given: windows-1252 as before');
}

function test_import_design_page_markup_drops_xml_declaration()
{
	$page = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<!DOCTYPE html><html><body><?php echo 1; ?></body></html>";
	$markup = import_design_page_markup($page, 'application/xhtml+xml');

	pg_assert_same(0, strpos($markup, '<!DOCTYPE html>'), 'declaration gone, not shown as text');
	pg_assert_contains('&lt;?php', $markup, 'PHP tag still defused');
}

function test_import_design_page_markup_reads_header_charset()
{
	$markup = import_design_page_markup("<html><body>Ba\xFEla</body></html>", 'text/html; charset=windows-1254');

	pg_assert_contains('Başla', $markup, 'converted to UTF-8');
}

function test_import_design_summary_names_too_large_item()
{
	$summary = import_design_import_summary(1, array(array('url' => 'https://example.com/big.zip', 'reason' => 'size')));

	pg_assert_contains('https://example.com/big.zip (' . h(lang('larger than the upload limit')) . ')', $summary['warning'], 'reason named');
}

function test_import_design_page_name_safe_replaces_address_characters()
{
	// A page name is the page's address: "?" starts the query string, "%"
	// and "+" are refused by IIS, "/" and "\\" make a path of it.
	pg_assert_same('menu-2', import_design_page_name_safe('menu?2'), 'question mark');
	pg_assert_same('50-off', import_design_page_name_safe('50%off'), 'percent');
	pg_assert_same('a-b', import_design_page_name_safe('a+b'), 'plus');
	pg_assert_same('a-b-c', import_design_page_name_safe('a/b\\c'), 'slashes');
	pg_assert_same('a-b', import_design_page_name_safe("a\x01b"), 'control character');
	pg_assert_same('café-menü', import_design_page_name_safe('café-menü'), 'letters kept');
	pg_assert_same('home', import_design_page_name_safe(''), 'empty is home');
}

function test_import_summary_names_disk_and_save_reasons()
{
	$summary = import_design_import_summary(3, array(
		array('url' => 'https://example.com/a.png', 'reason' => 'disk'),
		array('url' => 'https://example.com/b', 'reason' => 'save'),
	));

	pg_assert_contains('not enough free disk space', $summary['text'], 'disk');
	pg_assert_contains('could not be saved', $summary['text'], 'save');
}

function test_import_design_save_failure_reconnects_when_connection_is_gone()
{
	// 1153: the server refuses a packet over max_allowed_packet and closes
	// the connection; the item is named as too large for the database.
	pg_assert_same(array('reason' => 'packet', 'reconnect' => true), import_design_save_failure(1153), 'packet too large');

	// 2006 / 2013: server gone, connection lost during the query.
	pg_assert_same(array('reason' => 'save', 'reconnect' => true), import_design_save_failure(2006), 'server gone');
	pg_assert_same(array('reason' => 'save', 'reconnect' => true), import_design_save_failure(2013), 'lost during query');

	// No error number to read: the connection is checked.
	pg_assert_same(array('reason' => 'save', 'reconnect' => true), import_design_save_failure(0), 'unknown');
}

function test_import_design_save_failure_keeps_an_open_connection()
{
	// Strict mode and a lock timeout leave the connection open.
	pg_assert_same(array('reason' => 'save', 'reconnect' => false), import_design_save_failure(1406), 'data too long');
	pg_assert_same(array('reason' => 'save', 'reconnect' => false), import_design_save_failure(1364), 'no default');
	pg_assert_same(array('reason' => 'save', 'reconnect' => false), import_design_save_failure(1205), 'lock timeout');
}

function test_import_summary_names_packet_reason()
{
	$summary = import_design_import_summary(1, array(array('url' => 'https://example.com/big', 'reason' => 'packet')));

	pg_assert_contains('https://example.com/big (could not be saved: too large for the database)', $summary['text'], 'packet');
}
