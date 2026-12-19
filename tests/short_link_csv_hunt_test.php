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
	pg_assert_same(array('line' => 1, 'from' => '/a', 'to' => '/b', 'code' => '301', 'mode' => '', 'expiry' => ''), $rows[0], 'the first line');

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

// A file written before the mode and expiry columns (from,to,code and a note)
// reads as permanent links.
function test_short_link_csv_hunt_old_file_reads_as_permanent()
{
	$rows = pg_short_link_csv_rows("from,to,code\n/a,/b,301\n/c,/d,302,a note\n");

	pg_assert_same(2, count($rows), 'two lines');
	pg_assert_same('', $rows[0]['mode'] . $rows[0]['expiry'], 'three columns: no mode, no expiry');
	pg_assert_same('', $rows[1]['mode'] . $rows[1]['expiry'], 'a note column: no mode, no expiry');

	$plan = pg_short_link_import_line($rows[1], null, 0, false);
	pg_assert_same('add', $plan['action'], 'added');
	pg_assert_same(0, $plan['expires'], 'as a permanent link');
	pg_assert_false($plan['mode_given'], 'the line names no mode');

	// With Replace, an old line leaves a timed link's mode as it is.
	$timed = array('id' => 3, 'name' => 'c', 'destination_type' => 'url', 'url' => '/d', 'redirect_code' => 302, 'expires_at' => time() + 3600);
	pg_assert_same('skip', pg_short_link_import_line($rows[1], $timed, 0, true)['action'], 'an unchanged timed link is skipped');
}

// An open timed link is exported with its mode and expiry and read back to
// the same second; a one-time link has no name and is never a row.
function test_short_link_csv_hunt_timed_link_round_trips()
{
	$expires = mktime(18, 30, 15, 12, 31, 2030);
	$link = array('destination_type' => 'url', 'url' => '/b', 'redirect_code' => 302);

	$csv = pg_short_link_csv(array(
		array('name' => 'kampanya', 'link_mode' => 'timed', 'expires_at' => $expires) + $link,
		array('name' => 'kalici', 'link_mode' => 'permanent', 'expires_at' => 0) + $link,
	), '/');

	pg_assert_true(strpos($csv, "from,to,code,note,mode,expiry\r\n") !== false, 'the heading names the new columns');
	pg_assert_true(strpos($csv, '"/kampanya","/b",302,"","timed","' . date('Y-m-d H:i:s P', $expires) . '"') !== false, 'the timed line');

	$rows = pg_short_link_csv_rows($csv, $heading);
	pg_assert_same('own', $heading, 'our own heading');
	pg_assert_same(2, count($rows), 'both lines back');
	pg_assert_same('timed', $rows[0]['mode'], 'mode back');
	pg_assert_same('permanent', $rows[1]['mode'], 'permanent back');

	$plan = pg_short_link_import_line($rows[0], null, 0, false, $expires - 60);
	pg_assert_same('add', $plan['action'], 'an open timed line is added');
	pg_assert_same($expires, $plan['expires'], 'to the same second');
	pg_assert_same(0, pg_short_link_import_line($rows[1], null, 0, false)['expires'], 'the permanent line stays permanent');

	pg_assert_same($expires, pg_short_link_csv_expiry_read(pg_short_link_csv_expiry_cell($expires)), 'cell and reader agree');
	pg_assert_same(gmmktime(15, 0, 0, 12, 31, 2030), pg_short_link_csv_expiry_read('2030-12-31 18:00:00 +03:00'), 'an offset');
	pg_assert_same(gmmktime(15, 0, 0, 12, 31, 2030), pg_short_link_csv_expiry_read('2030-12-31T18:00+0300'), 'an offset without a colon');
	pg_assert_same(gmmktime(18, 0, 0, 12, 31, 2030), pg_short_link_csv_expiry_read('2030-12-31 18:00 Z'), 'UTC');
	pg_assert_same(mktime(18, 0, 0, 12, 31, 2030), pg_short_link_csv_expiry_read('2030-12-31 18:00'), 'no offset: the site clock');

	// Replace with the same line skips; a new expiry changes the link.
	$stored = array('id' => 5, 'name' => 'kampanya', 'destination_type' => 'url', 'url' => '/b', 'redirect_code' => 302, 'expires_at' => $expires);
	pg_assert_same('skip', pg_short_link_import_line($rows[0], $stored, 0, true, $expires - 60)['action'], 'the export\'s own line is skipped');
	$stored['expires_at'] = $expires - 3600;
	pg_assert_same('update', pg_short_link_import_line($rows[0], $stored, 0, true, $expires - 7200)['action'], 'a new expiry is written');
	pg_assert_same('update', pg_short_link_import_line($rows[1] + array(), array('expires_at' => $expires, 'name' => 'kalici') + $stored, 0, true)['action'], 'timed made permanent by an explicit mode');

	// A one-time link cannot be carried: the export never has it, the import refuses it.
	$once = pg_short_link_import_line(array('line' => 2, 'from' => '/x', 'to' => '/b', 'code' => '', 'mode' => 'once', 'expiry' => ''), null, 0, false);
	pg_assert_same('error', $once['action'], 'once is refused');
	pg_assert_true(strpos($once['message'], 'one-time') !== false, 'with its own sentence');
}

// A line whose expiry has passed is skipped and counted, not refused and not
// added as a permanent link; an unknown mode or an unreadable expiry is a line error.
function test_short_link_csv_hunt_past_expiry_and_bad_cells()
{
	$row = array('line' => 2, 'from' => '/a', 'to' => '/b', 'code' => '301', 'mode' => 'timed', 'expiry' => '2020-01-01 10:00');
	pg_assert_same('expired', pg_short_link_import_line($row, null, 0, false)['action'], 'a past expiry');
	pg_assert_same('expired', pg_short_link_import_line(array('mode' => '') + $row, null, 0, false)['action'], 'an expiry without a mode is timed');

	$bad = array(
		'unknown mode'      => array('mode' => 'forever', 'expiry' => ''),
		'unreadable expiry' => array('mode' => 'timed', 'expiry' => '31.12.2030'),
		'no such day'       => array('mode' => 'timed', 'expiry' => '2030-02-30 10:00'),
		'timed, no expiry'  => array('mode' => 'timed', 'expiry' => ''),
		'permanent, expiry' => array('mode' => 'permanent', 'expiry' => '2030-01-01 10:00'),
	);

	foreach ($bad as $label => $cells) {
		$plan = pg_short_link_import_line($cells + $row, null, 0, false);
		pg_assert_same('error', $plan['action'], $label);
		pg_assert_true($plan['message'] !== '', $label . ': a sentence');
	}

	pg_assert_same('add', pg_short_link_import_line(array('mode' => 'TIMED', 'expiry' => '2099-01-01 10:00') + $row, null, 0, false)['action'], 'the mode in any case');

	// The formula guard comes off a guarded cell.
	$rows = pg_short_link_csv_rows("/a,/b,301,,'=timed,2099-01-01 10:00\n");
	pg_assert_same('=timed', $rows[0]['mode'], 'the apostrophe comes off');
}

// A first line taken for a heading is reported unless it is the list's own heading.
function test_short_link_csv_hunt_heading_reported()
{
	pg_short_link_csv_rows("old,new\n/a,/b\n", $heading);
	pg_assert_same('other', $heading, 'a data line taken for a heading');

	pg_short_link_csv_rows("Eski adres;Yeni adres\n/a;/b\n", $heading);
	pg_assert_same('other', $heading, 'another heading');

	pg_short_link_csv_rows("from,to,code\n/a,/b\n", $heading);
	pg_assert_same('own', $heading, 'the old export\'s heading');

	pg_short_link_csv_rows("FROM;To;Code;note;Mode;Expiry\n/a;/b\n", $heading);
	pg_assert_same('own', $heading, 'the new heading in any case');

	pg_short_link_csv_rows("/a,/b\n", $heading);
	pg_assert_same('', $heading, 'no heading');
}
