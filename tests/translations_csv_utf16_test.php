<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Translations screen's CSV import reading a file Excel saved
 * as "Unicode Text": UTF-16 LE or BE with a byte order mark gives the same
 * rows as the UTF-8 file, tab or comma separated, with CRLF or LF lines.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/translate/store.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/engines.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/context.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/jobs.php');

// The rows the import's reader gives for a file in hand, and its separator.
function translations_csv_utf16_rows($csv, &$delimiter)
{
	$delimiter = '';
	$handle = pg_tr_csv_import_open($csv, $delimiter);
	$rows = array();

	while (($row = fgetcsv($handle, 0, $delimiter, '"', '\\')) !== false) {
		$rows[] = $row;
	}

	fclose($handle);

	return $rows;
}

// The same rows from UTF-8, UTF-16 LE and UTF-16 BE (each with its mark),
// tab and comma separated, CRLF and LF lines; a Turkish letter and a letter
// outside the basic plane (a surrogate pair in UTF-16) come through.
function test_translations_csv_import_reads_utf16_with_mark()
{
	$hash = str_repeat('d', 40);
	$expected = array(
		array('hash', 'translation'),
		array($hash, "Merhaba dünya \u{1F600}"),
		array($hash, 'Şeker, ğ'),
	);

	foreach (array("\t", ',') as $separator) {
		foreach (array("\r\n", "\n") as $eol) {
			$text = 'hash' . $separator . 'translation' . $eol
				. $hash . $separator . "Merhaba dünya \u{1F600}" . $eol
				. $hash . $separator . '"Şeker, ğ"' . $eol;
			$files = array(
				'UTF-8' => "\xEF\xBB\xBF" . $text,
				'UTF-16LE' => "\xFF\xFE" . mb_convert_encoding($text, 'UTF-16LE', 'UTF-8'),
				'UTF-16BE' => "\xFE\xFF" . mb_convert_encoding($text, 'UTF-16BE', 'UTF-8'),
			);
			$label = (($separator === "\t") ? 'tab' : 'comma') . (($eol === "\n") ? ' LF' : ' CRLF');

			foreach ($files as $encoding => $file) {
				$delimiter = '';
				pg_assert_same($expected, translations_csv_utf16_rows($file, $delimiter), $encoding . ' ' . $label . ' rows');
				pg_assert_same($separator, $delimiter, $encoding . ' ' . $label . ' separator');
			}
		}
	}
}

// A UTF-16 LE file with CR-only lines is converted before its line ends are
// read, so the CR fix does not split its code units.
function test_translations_csv_import_reads_utf16_cr_lines()
{
	$hash = str_repeat('e', 40);
	$file = "\xFF\xFE" . mb_convert_encoding("hash\ttranslation\r$hash\tGüle güle\r", 'UTF-16LE', 'UTF-8');
	$delimiter = '';

	pg_assert_same(array(array('hash', 'translation'), array($hash, 'Güle güle')), translations_csv_utf16_rows($file, $delimiter), 'CR lines');
}
