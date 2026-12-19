<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * pg_csv_open() hands the CSV importers a handle whose lines fgetcsv() splits
 * the same way for LF, CRLF and classic Mac (CR-only) files, without the
 * auto_detect_line_endings setting deprecated in PHP 8.1.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The rows fgetcsv() reads from $bytes through pg_csv_open().
function csv_line_endings_test_rows($bytes)
{
	$path = tempnam(sys_get_temp_dir(), 'pgcsv');
	file_put_contents($path, $bytes);
	$handle = pg_csv_open($path);
	$rows = array();

	while (($row = fgetcsv($handle, 100000, ',', '"', '\\')) !== false) {
		$rows[] = $row;
	}

	fclose($handle);
	unlink($path);

	return $rows;
}

function test_csv_line_endings_lf_crlf_and_cr_read_alike()
{
	$expected = array(array('name', 'email'), array('Ada', 'ada@example.com'), array('Bob', 'bob@example.com'));

	pg_assert_same($expected, csv_line_endings_test_rows("name,email\nAda,ada@example.com\nBob,bob@example.com\n"), 'LF');
	pg_assert_same($expected, csv_line_endings_test_rows("name,email\r\nAda,ada@example.com\r\nBob,bob@example.com\r\n"), 'CRLF');
	pg_assert_same($expected, csv_line_endings_test_rows("name,email\rAda,ada@example.com\rBob,bob@example.com\r"), 'CR');
	pg_assert_same($expected, csv_line_endings_test_rows("name,email\rAda,ada@example.com\rBob,bob@example.com"), 'CR, no final break');
}

function test_csv_line_endings_cr_file_longer_than_a_chunk()
{
	$lines = array();
	for ($i = 0; $i < 20000; $i++) {
		$lines[] = 'row' . $i . ',' . str_repeat('x', $i % 7);
	}

	$rows = csv_line_endings_test_rows(implode("\r", $lines) . "\r");

	pg_assert_same(20000, count($rows), 'row count');
	pg_assert_same(array('row19999', str_repeat('x', 19999 % 7)), $rows[19999], 'last row');
}

function test_csv_line_endings_crlf_split_at_the_first_look_is_not_cr()
{
	// The first break's CR is the last byte of the first 8 KB read.
	$first = str_repeat('a', 8191);
	$rows = csv_line_endings_test_rows($first . "\r\nb\r\n");

	pg_assert_same(array(array($first), array('b')), $rows);
}

function test_csv_line_endings_missing_file_is_false()
{
	pg_assert_false(pg_csv_open(sys_get_temp_dir() . '/pg-csv-missing-' . uniqid() . '.csv'));
}

function test_csv_line_endings_byte_order_mark_is_skipped()
{
	// Excel's "CSV UTF-8" starts the file with EF BB BF; left in place it
	// becomes part of the first heading.
	$expected = array(array('first_name', 'email'), array('Ayşe', 'a@example.com'));

	pg_assert_same($expected, csv_line_endings_test_rows("\xEF\xBB\xBFfirst_name,email\nAyşe,a@example.com\n"), 'LF');
	pg_assert_same($expected, csv_line_endings_test_rows("\xEF\xBB\xBFfirst_name,email\r\nAyşe,a@example.com\r\n"), 'CRLF');
	pg_assert_same($expected, csv_line_endings_test_rows("\xEF\xBB\xBFfirst_name,email\rAyşe,a@example.com\r"), 'CR');
	pg_assert_same(array(array('name'), array('x')), csv_line_endings_test_rows("\xEF\xBB\xBF\"name\"\n\"x\"\n"), 'quoted heading');
}

// The rows read with the separator pg_csv_read_separator() finds.
function csv_line_endings_test_rows_any_separator($bytes)
{
	$path = tempnam(sys_get_temp_dir(), 'pgcsv');
	file_put_contents($path, $bytes);
	$handle = pg_csv_open($path);
	$separator = pg_csv_read_separator($handle);
	$rows = array();

	while (($row = fgetcsv($handle, 100000, $separator, '"', '\\')) !== false) {
		$rows[] = $row;
	}

	fclose($handle);
	unlink($path);

	return $rows;
}

function test_csv_line_endings_utf16_with_a_mark_reads_like_utf8()
{
	// Excel's "Unicode Text" is UTF-16 LE with FF FE, tab separated.
	$expected = array(array('first_name', 'email'), array('Ayşe Güral', 'a@example.com'), array('😀 Bob', 'b@example.com'));

	foreach (array("\t", ',') as $separator) {
		foreach (array("\r\n", "\n") as $break) {
			$text = '';
			foreach ($expected as $row) {
				$text .= implode($separator, $row) . $break;
			}

			$label = (($separator === "\t") ? 'tab' : 'comma') . ', ' . (($break === "\n") ? 'LF' : 'CRLF');

			pg_assert_same($expected, csv_line_endings_test_rows_any_separator("\xEF\xBB\xBF" . $text), 'UTF-8, ' . $label);
			pg_assert_same($expected, csv_line_endings_test_rows_any_separator("\xFF\xFE" . mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')), 'UTF-16 LE, ' . $label);
			pg_assert_same($expected, csv_line_endings_test_rows_any_separator("\xFE\xFF" . mb_convert_encoding($text, 'UTF-16BE', 'UTF-8')), 'UTF-16 BE, ' . $label);
		}
	}
}

function test_csv_line_endings_utf16_longer_than_a_chunk_keeps_pairs_whole()
{
	// Odd-length lines and a surrogate pair on each line put code units and
	// pairs across every chunk edge.
	$lines = array();
	for ($i = 0; $i < 12000; $i++) {
		$lines[] = 'r' . $i . "\t" . str_repeat('ş', $i % 5) . '😀';
	}
	$text = implode("\r\n", $lines) . "\r\n";

	foreach (array('UTF-16LE' => "\xFF\xFE", 'UTF-16BE' => "\xFE\xFF") as $encoding => $mark) {
		$rows = csv_line_endings_test_rows_any_separator($mark . mb_convert_encoding($text, $encoding, 'UTF-8'));
		$bad = 0;
		foreach ($rows as $i => $row) {
			if ($row !== explode("\t", $lines[$i])) {
				$bad++;
			}
		}

		pg_assert_same(12000, count($rows), $encoding . ' row count');
		pg_assert_same(0, $bad, $encoding . ' rows changed');
	}
}

function test_csv_line_endings_utf32_mark_is_not_utf16()
{
	pg_assert_same('UTF-16LE', pg_csv_utf16_mark_encoding("\xFF\xFEa\x00"));
	pg_assert_same('UTF-16BE', pg_csv_utf16_mark_encoding("\xFE\xFF\x00a"));
	pg_assert_same('', pg_csv_utf16_mark_encoding("\xFF\xFE\x00\x00"));
	pg_assert_same('', pg_csv_utf16_mark_encoding("\xEF\xBB\xBFa"));
	pg_assert_same('', pg_csv_utf16_mark_encoding('a,b'));
}
