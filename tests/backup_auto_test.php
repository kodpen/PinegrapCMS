<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the automatic backup that goes on where it stopped
 * (includes/fn/backup_auto.php): the archive written in parts, which parts are
 * gone on with, the time a run takes, and the alert's one word per gap.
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

function _backup_auto_folder()
{
	$folder = sys_get_temp_dir() . '/pg_backup_auto_' . bin2hex(random_bytes(6));
	mkdir($folder . '/sql', 0777, true);

	return $folder;
}

function _backup_auto_items($folder)
{
	mt_srand(7);
	$noise = '';
	for ($i = 0; $i < 5000; $i++) {
		$noise .= md5((string) mt_rand());
	}

	file_put_contents($folder . '/sql/note.sql', "-- note\n");
	file_put_contents($folder . '/sql/0.sql', str_repeat($noise, 16));
	file_put_contents($folder . '/sql/1.sql', '');
	file_put_contents($folder . '/sql/objects.sql', "-- end\n");
	file_put_contents($folder . '/a.txt', $noise);
	file_put_contents($folder . '/b.jpg', str_repeat($noise, 20));
	file_put_contents($folder . '/empty.txt', '');

	return array(
		array('name' => 'sql.sql', 'paths' => array($folder . '/sql/note.sql', $folder . '/sql/0.sql', $folder . '/sql/1.sql', $folder . '/sql/objects.sql')),
		array('name' => 'files/a.txt', 'paths' => array($folder . '/a.txt')),
		array('name' => 'files/gone.txt', 'paths' => array($folder . '/gone.txt')),
		array('name' => 'files/ığü ş.jpg', 'paths' => array($folder . '/b.jpg')),
		array('name' => 'layouts/empty.txt', 'paths' => array($folder . '/empty.txt')),
	);
}

function _backup_auto_contents(array $item)
{
	return implode('', array_map('file_get_contents', $item['paths']));
}

function test_backup_auto_crc_of_two_parts()
{
	foreach (array(array('', 'abc'), array('abc', ''), array('a', 'bc'), array(str_repeat('x', 1000), str_repeat("\0y", 70001))) as $parts) {
		pg_assert_same(crc32($parts[0] . $parts[1]), pg_backup_crc32_combine(crc32($parts[0]), crc32($parts[1]), strlen($parts[1])), strlen($parts[1]) . ' bytes joined');
	}
}

// Every unit stops after one read, inside an entry too, and a run cut off
// after it wrote but before it saved leaves bytes past the saved place.
function test_backup_auto_archive_written_in_parts_opens_whole()
{
	if (!class_exists('ZipArchive')) {
		return;
	}

	$folder = _backup_auto_folder();
	$items = _backup_auto_items($folder);
	$state = array('size' => 0, 'central' => 0, 'count' => 0, 'entry' => null);
	$next = 0;
	$units = 0;
	$inside = 0;

	while ($next < count($items)) {
		// Lost work of a stopped run.
		pg_backup_append_items($folder, $state, $items, $next, count($items), PG_BACKUP_READ_BYTES * 2);

		list($state, $next) = pg_backup_append_items($folder, json_decode(json_encode($state), true), $items, $next, count($items), PG_BACKUP_READ_BYTES);
		$inside += ($state['entry'] !== null) ? 1 : 0;
		pg_assert_true(++$units < 50, 'it gets on');
	}

	pg_assert_true($inside >= 3, 'stopped inside entries: ' . $inside);
	pg_assert_true(pg_backup_append_close($folder, $state), 'closed');
	pg_assert_true(pg_backup_append_close($folder, $state), 'closed again after a stop');

	$zip = new ZipArchive();
	pg_assert_true($zip->open($folder . '/archive.zip', ZipArchive::CHECKCONS) === true, 'consistent');
	pg_assert_same(4, $zip->numFiles, 'the missing file is left out');

	foreach ($items as $item) {
		if ($item['name'] !== 'files/gone.txt') {
			pg_assert_same(md5(_backup_auto_contents($item)), md5((string) $zip->getFromName($item['name'])), $item['name']);
		}
	}

	$zip->close();
	pg_backup_delete_tree($folder);
}

// A file changed between two runs: its entry starts again, never a mix.
function test_backup_auto_changed_file_starts_its_entry_again()
{
	if (!class_exists('ZipArchive')) {
		return;
	}

	$folder = _backup_auto_folder();
	$items = _backup_auto_items($folder);
	$state = array('size' => 0, 'central' => 0, 'count' => 0, 'entry' => null);

	list($state, $next) = pg_backup_append_items($folder, $state, $items, 0, 4, PG_BACKUP_READ_BYTES);
	pg_assert_same(0, $next, 'inside the first');

	file_put_contents($folder . '/sql/0.sql', str_repeat('new text ', 200000));
	list($state, $next) = pg_backup_append_items($folder, $state, $items, 0, 4, PHP_INT_MAX);
	pg_assert_same(4, $next, 'the rest');
	pg_assert_true(pg_backup_append_close($folder, $state), 'closed');

	$zip = new ZipArchive();
	$zip->open($folder . '/archive.zip');
	pg_assert_same(md5(_backup_auto_contents($items[0])), md5((string) $zip->getFromName('sql.sql')), 'the new text alone');
	$zip->close();
	pg_backup_delete_tree($folder);
}

// Sizes and places past what 32 bits hold go into the zip64 fields.
function test_backup_auto_large_archive_headers()
{
	// 32-bit PHP never gets here (pg_backup_append_fits()) and has no pack('P').
	if (PHP_INT_SIZE < 8) {
		return;
	}

	$entry = array('name' => 'files/a.mp4', 'start' => 5000000000, 'bytes' => 4500000000, 'crc' => 1, 'method' => 0, 'large' => true, 'time' => 0, 'date' => 0);
	$line = pg_backup_append_central_header($entry, 4500000001);

	pg_assert_same(array(0xFFFFFFFF, 0xFFFFFFFF), array_values(unpack('V2', substr($line, 20, 8))), 'both sizes elsewhere');
	pg_assert_same(array(4500000000, 4500000001, 5000000000), array_values(unpack('P3', substr($line, -24))), 'here');
	pg_assert_same(strlen(pg_backup_append_local_header($entry, 0)), strlen(pg_backup_append_local_header($entry, 4500000001)), 'the header can be written over');
	pg_assert_same(22, strlen(pg_backup_append_tail(10, 100, 1000)), 'a small archive has the short end');
	pg_assert_same(98, strlen(pg_backup_append_tail(70000, 100, 1000)), 'many entries the long one');
}

// 32-bit PHP counts to 2 GB: past it the backup stops with a reason rather
// than writing an archive nothing opens.
function test_backup_auto_archive_past_32_bits()
{
	$file = tempnam(sys_get_temp_dir(), 'pgfits');
	file_put_contents($file, 'twelve bytes');

	pg_assert_true(pg_backup_append_fits(5000000000.0, array($file), array(12), 8), '64-bit PHP');
	pg_assert_true(pg_backup_append_fits(1000, array($file), array(12), 4), 'a small one');
	pg_assert_false(pg_backup_append_fits(1999999995, array($file), array(12), 4), 'an archive past the end');
	pg_assert_false(pg_backup_append_fits(1000, array($file), array(-5), 4), 'a file past 2 GB');
	pg_assert_false(pg_backup_append_fits(1000, array($file), array(4), 4), 'a file whose size wrapped round');

	unlink($file);
}

function test_backup_auto_which_parts_are_gone_on_with()
{
	$now = 1800000000;
	$state = array('site' => 'here', 'tables' => array('a'), 'zip' => array(), 'began' => $now - 90000, 'packed' => false);

	pg_assert_true(pg_backup_parts_usable($state, 'here', $now - 86400, 0, $now), 'last night\'s');
	pg_assert_true(pg_backup_parts_usable($state, 'here', $now - 86400, $now - 700000, $now), 'an older whole backup changes nothing');
	pg_assert_false(pg_backup_parts_usable($state, 'here', $now - 86400, $now - 100, $now), 'a newer whole one exists');
	pg_assert_true(pg_backup_parts_usable(array('packing' => true) + $state, 'here', $now - 86400, $now - 100, $now), 'which is this one itself');
	pg_assert_false(pg_backup_parts_usable($state, 'here', $now - PG_BACKUP_PARTS_AGE - 1, 0, $now), 'untouched for a week');
	pg_assert_false(pg_backup_parts_usable($state, 'after the upgrade', $now - 100, 0, $now), 'another version or database');
	pg_assert_false(pg_backup_parts_usable(null, 'here', $now, 0, $now), 'no state');
}

function test_backup_auto_time_of_a_run()
{
	pg_assert_same(0, pg_backup_run_limit(0, 0, true, 0), 'no limit known');
	pg_assert_same(0, pg_backup_run_limit(0, 30, true, 0), 'lifted');
	pg_assert_same(30, pg_backup_run_limit(0, 30, false, 0), 'not lifted');
	pg_assert_same(50, pg_backup_run_limit(50, 30, true, 0), 'the host\'s word');
	pg_assert_same(40, pg_backup_run_limit(50, 0, true, 40), 'stopped earlier than that');
	pg_assert_same(10, pg_backup_run_limit(0, 0, true, 3), 'never less than ten');
}

function test_backup_auto_a_started_run()
{
	$state = array('table_next' => 3, 'objects_done' => false, 'file_next' => 0, 'zip' => array(), 'packed' => false, 'runs' => 0);

	$first = pg_backup_run_started($state, 1000.0);
	pg_assert_same(array(1, 0, false), array($first['runs'], $first['same'], isset($first['cut'])), 'the first');

	$first['saved'] = 1025.5;
	$first['table_next'] = 9;
	$second = pg_backup_run_started($first, 2000.0);
	pg_assert_same(array(2, 0, 26), array($second['runs'], $second['same'], $second['cut']), 'the first was cut after 26 seconds');

	$third = pg_backup_run_started($second, 3000.0);
	pg_assert_same(array(3, 1, 26), array($third['runs'], $third['same'], $third['cut']), 'got no further');

	$third['open'] = 0;
	$third['table_next'] = 10;
	pg_assert_same(0, pg_backup_run_started($third, 4000.0)['same'], 'got further');
}

// Nothing that lists, counts or prunes backups sees one that is not whole.
function test_backup_auto_unfinished_is_no_backup()
{
	pg_assert_false(pg_backup_is_auto_name('.auto_backup_2026-12-52.new'));
	pg_assert_false(pg_backup_is_auto_name('.auto_backup_2026-12-52.zip.part'));
	pg_assert_same(array(), pg_backup_prune_list(array('.auto_backup_2026-12-52.new'), 1));

	$unit = pg_test_function_source('pg_backup_run_unit');
	pg_assert_true(strpos($unit, 'pg_backup_append_close(') < strpos($unit, 'pg_backup_move_in('), 'whole before it is moved in');

	$run = pg_test_function_source('pg_backup_run_auto');
	pg_assert_true(strpos($run, 'pg_backup_parts_lock()') < strpos($run, 'pg_backup_run_parts('), 'one writer');
	pg_assert_true(strpos($run, "return 'more'") < strpos($run, 'pg_backup_run_close('), 'recorded and sent only when done');
}

// Before PHP 8.1 the size asked for before the archive was closed was answered
// again after it, and every automatic backup was thrown away as cut off. A size
// changed by another process is remembered the same way on every version.
function test_backup_auto_moved_in_by_its_size_now()
{
	$folder = _backup_auto_folder();
	file_put_contents($folder . '/archive.zip', 'x');

	$writer = proc_open(PHP_BINARY . ' -r ' . escapeshellarg('usleep(200000); file_put_contents($argv[1], "whole");') . ' ' . escapeshellarg($folder . '/archive.zip'), array(), $pipes);
	pg_assert_same(1, filesize($folder . '/archive.zip'), 'the size before the archive is closed');
	while (proc_get_status($writer)['running']) {
		usleep(20000);
	}

	pg_assert_true(pg_backup_move_in($folder . '/archive.zip', $folder . '/weekly.zip'), 'moved in');
	pg_assert_same('whole', (string) @file_get_contents($folder . '/weekly.zip'), 'whole');
	pg_backup_delete_tree($folder);
}


function test_backup_auto_gap_is_told_once()
{
	$now = 1800000000;
	$month = PG_BACKUP_WARN_AGE;

	pg_assert_same(0, pg_ops_backup_gap($now - $month, 0, $now), 'a month');
	pg_assert_same($now - $month - 1, pg_ops_backup_gap($now - $month - 1, $now - 50, $now), 'since the last whole one');
	pg_assert_same(0, pg_ops_backup_gap(0, 0, $now), 'never tried');
	pg_assert_same(0, pg_ops_backup_gap(0, $now - 86400, $now), 'begun yesterday');
	pg_assert_same($now - $month - 1, pg_ops_backup_gap(0, $now - $month - 1, $now), 'never finished');
	pg_assert_contains("if (pg_ops_alert_last_sent('backup_stale') <= \$since) {", pg_test_function_source('pg_ops_alerts_check_backup'));
}
