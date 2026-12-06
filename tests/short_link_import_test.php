<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for Import Short Links (import_short_links.php): how the CSV reader
 * splits a file into lines and what each line of an import does before the
 * database checks (pg_short_link_import_line()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A quote left open on one line used to run on into the lines after it: they
// were read as part of its cell, so they were neither saved nor reported.
function test_short_link_import_reader_keeps_an_open_quote_to_its_own_line()
{
	$rows = pg_short_link_csv_rows("/a,\"/b,301\n/c,/d,301\n/e,/f\n");

	pg_assert_same(3, count($rows), 'every line is read');
	pg_assert_same(1, $rows[0]['line'], 'the broken line keeps its number');
	pg_assert_same(array('line' => 2, 'from' => '/c', 'to' => '/d', 'code' => '301'), $rows[1], 'the line after it');
	pg_assert_same(array('line' => 3, 'from' => '/e', 'to' => '/f', 'code' => ''), $rows[2], 'the last line');
}

// A cell closing on a backslash (an address saved before the backslash rule)
// took the next line into its cell.
function test_short_link_import_reader_keeps_a_backslash_cell_to_its_own_line()
{
	$rows = pg_short_link_csv_rows("from,to,code\r\n\"/a\",\"http://x/\\\",301\r\n\"/b\",\"/c\",301\r\n");

	pg_assert_same(2, count($rows), 'both lines');
	pg_assert_same(array('line' => 3, 'from' => '/b', 'to' => '/c', 'code' => '301'), $rows[1], 'the line after the backslash');
}

// A line number names the line of the file even after a quoted cell spanning
// two lines.
function test_short_link_import_reader_numbers_the_lines_of_the_file()
{
	$rows = pg_short_link_csv_rows("/a,\"/b\n/x\",301\n/c,/d\n");

	pg_assert_same(3, end($rows)['line'], 'the third line of the file');
}
