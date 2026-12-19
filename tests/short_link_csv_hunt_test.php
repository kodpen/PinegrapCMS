<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the faults found in the short link CSV file: the export of the
 * short link list (pg_short_link_csv()) and its import (import_short_links.php,
 * pg_short_link_csv_rows(), pg_short_link_import_line()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A file whose lines were saved in two encodings (a UTF-8 export with lines
// added in a Windows-1254 editor) had every UTF-8 line read as 1254 too, so
// /çay became /Ã§ay.
function test_short_link_csv_hunt_reads_each_line_in_its_own_encoding()
{
	$rows = pg_short_link_csv_rows("/çay,/a,301\n/\xE7ay2,/b,301\n");

	pg_assert_same('/çay', $rows[0]['from'], 'the UTF-8 line stays as it is');
	pg_assert_same('/çay2', $rows[1]['from'], 'the 1254 line is converted');

	pg_assert_same("/ş\n/\xC4\xB1", pg_short_link_csv_text("/ş\n/\xFD"), 'line ends are kept');
}

// A semicolon file with a fourth column (a note) was read with commas when a
// note held one: its first line was dropped as a heading, the rest refused.
function test_short_link_csv_hunt_separator_takes_a_file_with_more_columns()
{
	$text = "/a;/b;301;note, more\n/c;/d;301;x\n";

	pg_assert_same(';', pg_short_link_csv_separator($text), 'the semicolon splits every line');

	$rows = pg_short_link_csv_rows($text);

	pg_assert_same(2, count($rows), 'no line is taken for a heading');
	pg_assert_same(array('line' => 1, 'from' => '/a', 'to' => '/b', 'code' => '301'), $rows[0], 'the first line');

	pg_assert_same(',', pg_short_link_csv_separator("/a,/b;c,301\n/d,/e,301\n"), 'a comma file whose address holds a semicolon');
	pg_assert_same(';', pg_short_link_csv_separator("/a,b;/c;301\n/d;/e;301\n"), 'a semicolon file whose name holds a comma');
}

// With Replace, importing the list's own export again reported every link to
// a page, product or file as a line error, though the line changed nothing.
function test_short_link_csv_hunt_replace_skips_an_unchanged_page_link()
{
	$existing = array('id' => 4, 'name' => 'p', 'destination_type' => 'page', 'url' => '', 'redirect_code' => 0, 'csv_target' => '/about?t=x');

	$same = pg_short_link_import_line(array('line' => 2, 'from' => '/p', 'to' => '/about?t=x', 'code' => '0'), $existing, 0, true);
	pg_assert_same('skip', $same['action'], 'the line the export wrote is skipped');

	$code = pg_short_link_import_line(array('line' => 2, 'from' => '/p', 'to' => '/about?t=x', 'code' => '301'), $existing, 0, true);
	pg_assert_same('error', $code['action'], 'a new code is still refused');

	$other = pg_short_link_import_line(array('line' => 2, 'from' => '/p', 'to' => '/new', 'code' => '0'), $existing, 0, true);
	pg_assert_same('error', $other['action'], 'a new address is still refused');

	unset($existing['csv_target']);
	$unknown = pg_short_link_import_line(array('line' => 2, 'from' => '/p', 'to' => '/about?t=x', 'code' => '0'), $existing, 0, true);
	pg_assert_same('error', $unknown['action'], 'without the link\'s address nothing is assumed');
}

// An expired timed link (and a used one-time link) was exported; imported on
// another site it came back as a permanent redirect.
function test_short_link_csv_hunt_export_leaves_closed_links_out()
{
	$link = array('destination_type' => 'url', 'url' => '/b', 'redirect_code' => 301);

	$csv = pg_short_link_csv(array(
		array('name' => 'open') + $link,
		array('name' => 'timed', 'link_mode' => 'permanent', 'expires_at' => time() + 3600) + $link,
		array('name' => 'expired', 'link_mode' => 'permanent', 'expires_at' => time() - 1) + $link,
		array('name' => 'used', 'link_mode' => 'once', 'expires_at' => 0, 'used_at' => time() - 5) + $link,
	), '/');

	pg_assert_true(strpos($csv, '"/open"') !== false, 'a permanent link is written');
	pg_assert_true(strpos($csv, '"/timed"') !== false, 'an open timed link is written');
	pg_assert_true(strpos($csv, '"/expired"') === false, 'an expired link is left out');
	pg_assert_true(strpos($csv, '"/used"') === false, 'a used one-time link is left out');
}
