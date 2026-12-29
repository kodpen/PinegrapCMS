<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Translations screen's glossary and CSV files: a glossary
 * term found beside a tag or an entity of an inline text, an export cell
 * ending in a backslash read back as its own row, and an imported file
 * saved by a spreadsheet in Windows-1254, with tabs or with CR line breaks.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/csv_row_read.php');

require_once(PG_FUNCTIONS_DIR . '/includes/translate/store.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/engines.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/context.php');
require_once(PG_FUNCTIONS_DIR . '/includes/translate/jobs.php');

// An inline text keeps its tags and entities: a term after a <br>, one
// spelled with &amp; and one whose words stand apart with &nbsp; are found,
// so the engine is told the translation to use.
function test_translations_glossary_hit_reads_inline_markup()
{
	pg_assert_true(pg_tr_glossary_hit('World', 'Hello<br>World', false), 'term after a line break tag');
	pg_assert_true(pg_tr_glossary_hit('Ben & Jerry', 'Ben &amp; Jerry ice cream', false), 'term with an escaped ampersand');
	pg_assert_true(pg_tr_glossary_hit('Kodpen CMS', 'Try Kodpen&nbsp;CMS today', false), 'two words apart with a no-break space');
	pg_assert_true(pg_tr_glossary_hit('Pinegrap', 'Use <b>Pinegrap</b> now', true), 'term inside a tag pair');
	pg_assert_true(pg_tr_glossary_hit('Pinegrap', '<b>Pine</b>grap', false), 'a word split by an inline tag stays one word');
	pg_assert_true(!pg_tr_glossary_hit('class', '<span class="x">Text</span>', false), 'not matched inside a tag');
	pg_assert_true(!pg_tr_glossary_hit('World', 'HelloWorld', false), 'still a whole word');
}

// The export writes a cell ending in a backslash so that the import's reader
// ends the cell there: the row keeps its translation and the next row is
// read as its own.
function test_translations_csv_export_cell_ending_in_backslash()
{
	$hash_a = str_repeat('a', 40);
	$hash_b = str_repeat('b', 40);
	$csv = pg_tr_csv_build(array(
		array('hash' => $hash_a, 'format' => 'text', 'source_text' => 'Folder C:\\', 'text' => 'Klasör C:\\', 'status' => 'reviewed'),
		array('hash' => $hash_b, 'format' => 'text', 'source_text' => 'Say \\"hi"', 'text' => null, 'status' => null),
		array('hash' => $hash_b, 'format' => 'text', 'source_text' => '=SUM(A1)', 'text' => '+90 532', 'status' => 'machine'),
	));

	pg_assert_same("\xEF\xBB\xBF", substr($csv, 0, 3), 'byte order mark');

	$handle = fopen('php://temp', 'r+');
	fwrite($handle, substr($csv, 3));
	rewind($handle);
	$rows = array();

	while (($row = pg_csv_row_read($handle, ';')) !== false) {
		$rows[] = $row;
	}

	fclose($handle);

	pg_assert_same(array('hash', 'format', 'status', 'source', 'translation', 'exported'), $rows[0], 'header');
	pg_assert_same(4, count($rows), 'three rows after the header');
	pg_assert_same(array($hash_a, 'text', 'reviewed', 'Folder C:\\', 'Klasör C:\\', pg_tr_csv_mark('', 'Klasör C:\\')), $rows[1], 'backslash row');
	pg_assert_same(array($hash_b, 'text', 'pending', 'Say \\"hi"', '', ''), $rows[2], 'quote after a backslash');
	pg_assert_same(array($hash_b, 'text', 'machine', "'=SUM(A1)", "'+90 532", pg_tr_csv_mark('', '+90 532')), $rows[3], 'formula guard');
	pg_assert_same($rows, translations_glossary_csv_hunt_rows($csv), 'the import reads the export as written');
}

// The rows pg_tr_csv_import() reads from a file in hand.
function translations_glossary_csv_hunt_rows($csv)
{
	$delimiter = '';
	$handle = pg_tr_csv_import_open($csv, $delimiter);
	$rows = array();

	while (($row = pg_csv_row_read($handle, $delimiter)) !== false) {
		$rows[] = $row;
	}

	fclose($handle);

	return $rows;
}

// Excel in Turkish saves "CSV (Comma delimited)" in Windows-1254 with
// semicolons: the letters are read as UTF-8, not stored as broken bytes.
function test_translations_csv_import_reads_windows_1254()
{
	$rows = translations_glossary_csv_hunt_rows("hash;translation\n" . str_repeat('a', 40) . ";Merhaba d\xFCnya \xFE\xF0\n");

	pg_assert_same(2, count($rows), 'two rows');
	pg_assert_same('Merhaba dünya şğ', $rows[1][1], 'Turkish letters');
}

// A tab-separated file and a file with CR line breaks (an old Mac
// spreadsheet) are read row by row; a UTF-8 file with its mark as before.
function test_translations_csv_import_reads_tabs_and_cr_lines()
{
	$hash = str_repeat('c', 40);

	pg_assert_same(array(array('hash', 'translation'), array($hash, 'Merhaba')), translations_glossary_csv_hunt_rows("hash\ttranslation\n$hash\tMerhaba\n"), 'tabs');
	pg_assert_same(array(array('hash', 'translation'), array($hash, 'Merhaba')), translations_glossary_csv_hunt_rows("hash;translation\r$hash;Merhaba\r"), 'CR lines');
	pg_assert_same(array(array('hash', 'translation'), array($hash, 'Merhaba, dünya')), translations_glossary_csv_hunt_rows("\xEF\xBB\xBFhash,translation\r\n$hash,\"Merhaba, dünya\"\r\n"), 'comma file with its mark');

	// The counts follow: a tab file's bad hash is rejected, not the file.
	$summary = pg_tr_csv_import('tr', "hash\ttranslation\nnot-a-hash\tMerhaba\n");

	pg_assert_same('', $summary['error'], 'header found');
	pg_assert_same(1, $summary['rejected'], 'the row is rejected');
}
