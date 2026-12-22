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
	pg_assert_same(array('line' => 2, 'from' => '/c', 'to' => '/d', 'code' => '301', 'mode' => '', 'expiry' => ''), $rows[1], 'the line after it');
	pg_assert_same(array('line' => 3, 'from' => '/e', 'to' => '/f', 'code' => '', 'mode' => '', 'expiry' => ''), $rows[2], 'the last line');
}

// A cell closing on a backslash (an address saved before the backslash rule)
// took the next line into its cell.
function test_short_link_import_reader_keeps_a_backslash_cell_to_its_own_line()
{
	$rows = pg_short_link_csv_rows("from,to,code\r\n\"/a\",\"http://x/\\\",301\r\n\"/b\",\"/c\",301\r\n");

	pg_assert_same(2, count($rows), 'both lines');
	pg_assert_same(array('line' => 3, 'from' => '/b', 'to' => '/c', 'code' => '301', 'mode' => '', 'expiry' => ''), $rows[1], 'the line after the backslash');
}

// A line number names the line of the file even after a quoted cell spanning
// two lines.
function test_short_link_import_reader_numbers_the_lines_of_the_file()
{
	$rows = pg_short_link_csv_rows("/a,\"/b\n/x\",301\n/c,/d\n");

	pg_assert_same(3, end($rows)['line'], 'the third line of the file');
}

// A stored url link as the import finds it under a line's name.
function short_link_import_test_stored($url, $code = 301, $type = 'url')
{
	return array('id' => 4, 'name' => 'eski', 'destination_type' => $type, 'url' => $url, 'redirect_code' => (string) $code);
}

function test_short_link_import_line_checks_name_address_and_code()
{
	$row = array('line' => 2, 'from' => '/eski', 'to' => '/yeni', 'code' => '');

	pg_assert_same(array('action' => 'add', 'name' => 'eski', 'url' => '/yeni', 'code' => 301, 'expires' => 0, 'mode_given' => false, 'message' => ''), pg_short_link_import_line($row, null, 0, false), 'an empty code is 301');
	pg_assert_same('error', pg_short_link_import_line(array('to' => 'javascript:alert(1)') + $row, null, 0, false)['action'], 'another scheme');
	pg_assert_same('error', pg_short_link_import_line(array('code' => '307') + $row, null, 0, false)['action'], 'a code no link answers with');
	pg_assert_same('error', pg_short_link_import_line(array('from' => '/<x>') + $row, null, 0, false)['action'], 'the name rule');
}

// Two lines of one file with the same name: the second overwrote the first
// with Replace and was counted as a link that had the name already without.
function test_short_link_import_line_refuses_a_name_an_earlier_line_used()
{
	$row = array('line' => 7, 'from' => '/urun.php?id=2', 'to' => '/canta', 'code' => '301');

	$with = pg_short_link_import_line($row, short_link_import_test_stored('/kalem'), 3, true);
	pg_assert_same('error', $with['action'], 'not saved over line 3 with Replace');
	pg_assert_true(strpos($with['message'], '3') !== false, 'the message names line 3');

	pg_assert_same('error', pg_short_link_import_line($row, short_link_import_test_stored('/kalem'), 3, false)['action'], 'not counted as skipped without Replace');
	pg_assert_same('update', pg_short_link_import_line($row, short_link_import_test_stored('/kalem'), 0, true)['action'], 'no earlier line: the stored link changes');
}

// With Replace, a line that gives a link the address and code it has was
// counted as changed and written again (a new Last Modified).
function test_short_link_import_line_leaves_an_unchanged_link_alone()
{
	$row = array('line' => 2, 'from' => '/eski', 'to' => '/yeni', 'code' => '');

	pg_assert_same('skip', pg_short_link_import_line($row, short_link_import_test_stored('/yeni', 301), 0, true)['action'], 'same address, empty code is 301');
	pg_assert_same('update', pg_short_link_import_line(array('code' => '302') + $row, short_link_import_test_stored('/yeni', 301), 0, true)['action'], 'another code');
	pg_assert_same('update', pg_short_link_import_line(array('to' => '/yeni2') + $row, short_link_import_test_stored('/yeni', 301), 0, true)['action'], 'another address');
	pg_assert_same('skip', pg_short_link_import_line($row, short_link_import_test_stored('/kalem'), 0, false)['action'], 'without Replace: skipped');
	pg_assert_same('error', pg_short_link_import_line($row, short_link_import_test_stored('', 0, 'page'), 0, true)['action'], 'a link to a page is never replaced');
}

// Excel writes a row whose cells were emptied as a line of separators; it
// was reported as a link without a name.
function test_short_link_import_reader_passes_over_an_emptied_row()
{
	$rows = pg_short_link_csv_rows("from;to;code;note;mode;expiry\n;;;;;\n/a;/b;301;;permanent;\n; ;;;;\n;;;a note;;\n");

	pg_assert_same(array(3, 5), array_column($rows, 'line'), 'only the rows that hold something');
}
