<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An imported file saved again with other line ends (CRLF against LF): a cell
 * that differs from the stored text in them alone changes nothing.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/import_cell.php');
require_once(PG_FUNCTIONS_DIR . '/import_products_f.php');

function test_import_line_ends_cell()
{
	pg_assert_same("a\r\nb", pg_import_line_ends_kept("a\nb", "a\r\nb"), 'LF over a stored CRLF');
	pg_assert_same("a\nb", pg_import_line_ends_kept("a\r\nb", "a\nb"), 'CRLF over a stored LF');
	pg_assert_same("a\r\nb\nc", pg_import_line_ends_kept("a\rb\rc", "a\r\nb\nc"), 'CR over a mix');
	pg_assert_same("a\nc", pg_import_line_ends_kept("a\nc", "a\r\nb"), 'another text is written as the file has it');
	pg_assert_same("a\n\nb", pg_import_line_ends_kept("a\n\nb", "a\r\nb"), 'one line break more is a change');
	pg_assert_same("a\nb", pg_import_line_ends_kept("a\nb", ''), 'nothing stored');
}

function test_import_line_ends_product_row()
{
	$positions = array('name' => 0, 'details' => 1, 'title' => 2, 'keywords' => 3);
	$row = array('A1', "one\ntwo", "new\ntitle", 'plain');
	$asked = array();
	$read = function ($columns) use (&$asked) {
		$asked[] = $columns;

		return array('details' => "one\r\ntwo", 'title' => "old\r\ntitle");
	};

	pg_assert_same(array('A1', "one\r\ntwo", "new\ntitle", 'plain'), pg_products_import_line_ends_row($row, $positions, $read), 'only the untouched cell takes the stored text');
	pg_assert_same(array(array('details', 'title')), $asked, 'only the columns whose cell has a line break are read');

	$asked = array();
	pg_assert_same(array('A1', 'x', 'y', ''), pg_products_import_line_ends_row(array('A1', 'x', 'y', ''), $positions, $read), 'a row of one line cells stays');
	pg_assert_same(array(), $asked, 'and reads nothing');

	$source = str_replace("\r\n", "\n", (string) file_get_contents(PG_FUNCTIONS_DIR . '/import_products.php'));
	$at = strpos($source, '$row = pg_products_import_line_ends_row(');
	pg_assert_true($at !== false, 'the import takes the stored line ends');
	pg_assert_true($at < strpos($source, '// Build update values to use in the query string'), 'before the values are put together');
}

function test_import_line_ends_key_code_notes()
{
	$existing = array(array('code' => 'P', 'offer_code' => 'G', 'notes' => "one\r\ntwo"));

	pg_assert_same(array(), pg_key_code_import_changes(array('code' => 'P', 'notes' => "one\ntwo"), $existing), 'line ends alone are no change');
	pg_assert_same(array('notes' => "one\nthree"), pg_key_code_import_changes(array('code' => 'P', 'notes' => "one\nthree"), $existing), 'another note is');
}

// The products export guards a text that begins with a line break; saved with
// LF the guard stayed in the description as an apostrophe.
function test_import_line_ends_export_guard()
{
	foreach (array("\r\n<p>one</p>\r\n", "\n<p>one</p>\n", "'\r\none", "'\none") as $stored) {
		$cell = pg_csv_formula_guard($stored);

		foreach (array($cell, str_replace("\r\n", "\n", $cell), preg_replace('/\r?\n/', "\r\n", $cell)) as $saved) {
			pg_assert_same($stored, pg_import_line_ends_kept(pg_csv_formula_unguard($saved), $stored), json_encode(array($stored, $saved)));
		}
	}
}
