<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a backup that runs out of disk space (includes/fn/backup_full_disk.php):
 * the full disk is found before the half-written file is removed, and named
 * with the free space and about how much is needed; every place that writes
 * a backup says it. The files are written in a process that runs out of
 * space (tests/helpers/full_disk.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/full_disk.php');
require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/backup_full_disk.php');

// A folder that takes a file is no full disk, whatever failed.
function test_backup_full_disk_is_not_said_with_room()
{
	$root = pg_test_full_disk_folder();
	error_clear_last();
	pg_backup_full_disk_look($root, $root . '/none');
	pg_assert_same('', pg_backup_full_disk_text(100, 'x'), 'another reason');
	pg_assert_same(array(), pg_test_full_disk_clean($root), 'the trial file is gone');
}

// What the system said counts when the archive removed its own file.
function test_backup_full_disk_from_the_last_error()
{
	$root = pg_test_full_disk_folder();
	@trigger_error('ZipArchive::close(): Write error: No space left on device');
	pg_backup_full_disk_look($root);
	pg_assert_same('Not made. The server\'s disk is full. Free some disk space and try again.', pg_backup_full_disk_text(0, 'Not made.'), 'no figure that would puzzle');
	pg_assert_same('', pg_backup_full_disk_text(0, 'Not made.'), 'said once');

	@trigger_error('ZipArchive::close(): Write error: No space left on device');
	pg_backup_full_disk_look($root . '/gone');
	pg_assert_contains('Not made. The server\'s disk is full: up to ', pg_backup_full_disk_text(1e30, 'Not made.'), 'with the need; the half-made folder is gone');

	error_clear_last();
	pg_test_full_disk_clean($root);
}

// The dump, the files and the archive of a backup that does not fit. Each
// writer in a process of its own.
function test_backup_full_disk_is_found_by_each_writer()
{
	$root = pg_test_full_disk_folder();
	mkdir($root . '/site');
	mkdir($root . '/copy');
	file_put_contents($root . '/site/a.jpg', random_bytes(20000));
	file_put_contents($root . '/move.zip', random_bytes(20000));
	$say = ' echo json_encode(array($done, function_exists("pg_backup_full_disk_text") ? pg_backup_full_disk_text(0, "kept") : "not looked for"));';
	$full = 'kept The server\'s disk is full';

	$answer = pg_test_full_disk_run('$done = pg_backup_copy_folder($argv[1] . "/site", $argv[1] . "/copy");' . $say, array($root));

	if ($answer !== null) {
		pg_assert_same(array('a.jpg'), $answer[0]);
		pg_assert_contains($full, $answer[1], 'the files');
	}

	if (class_exists('ZipArchive')) {
		$answer = pg_test_full_disk_run('$done = pg_backup_zip_create($argv[1] . "/x.zip", array(array("path" => $argv[1] . "/site/a.jpg", "local" => "a.jpg")));' . $say, array($root));

		if ($answer !== null) {
			pg_assert_same(false, $answer[0]);
			pg_assert_contains($full, $answer[1], 'the archive');
		}

		pg_assert_false(file_exists($root . '/x.zip'), 'nothing half-made');
	}

	pg_backup_delete_tree($root);
}

// The space comes back with the half-made file, so each writer looks first.
function test_backup_full_disk_is_looked_for_before_the_removal()
{
	foreach (array(
		'pg_backup_dump_database' => '@unlink($part);',
		'pg_backup_move_in' => '@unlink($part);',
		'pg_backup_zip_create' => '@unlink($zip_path);',
		'pg_backup_run_parts' => 'pg_backup_parts_delete($work, $state);',
		'pg_update_backup_dump_unit' => '@unlink($file);',
		'pg_update_backup_create' => 'pg_backup_delete_tree($work);',
	) as $writer => $removal) {
		$source = pg_test_function_source($writer);
		$look = strpos($source, 'pg_backup_full_disk_look(');
		pg_assert_true(($look !== false) && ($look < strpos($source, $removal)), $writer);
	}
}

// Every door that takes a backup: the Backup Manager's steps, the automatic
// backup, the ones before an update and before the version's steps, and an
// archive brought from the bucket.
function test_backup_full_disk_said_by_the_backup_manager()
{
	$steps = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/software.php');

	pg_assert_contains('return pg_backup_full_disk_text(pg_backup_needed_bytes($dump), $kept', $steps);
	pg_assert_same(5, substr_count($steps, '= $backup_full_text('), 'folder, dump, files, layouts, .htaccess');
}

function test_backup_full_disk_said_by_the_automatic_backup()
{
	foreach (array('pg_backup_run_open', 'pg_backup_run_parts') as $name) {
		$source = pg_test_function_source($name);
		$text = strpos($source, '$full = pg_backup_full_disk_text(');
		pg_assert_true(($text !== false) && ($text < strpos($source, 'pg_backup_last_error(', $text)), $name . ': the log, the bell and the e-mail read it there');
	}
}

function test_backup_full_disk_said_before_an_update()
{
	pg_assert_contains('pg_update_backup_failed(', pg_test_function_source('pg_update_backup_create'));
	pg_assert_contains('pg_update_backup_failed(', pg_test_function_source('pg_update_backup_begin'));
	pg_assert_contains("!empty(\$update_backup['disk_full'])", pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/panel/software.php'));

	$other = pg_update_backup_failed(array('ok' => false), array(), 'another reason');
	pg_assert_same(array('ok' => false, 'error' => 'another reason', 'disk_full' => false), $other);
}

function test_backup_full_disk_said_before_the_version_steps()
{
	$runner = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/migrations/runner.php');
	pg_assert_same(2, substr_count($runner, '$full = pg_backup_full_disk_text('), 'the folder and the dump');
}

function test_backup_full_disk_said_of_an_archive_from_the_bucket()
{
	$fetch = pg_test_function_source('pg_backup_s3_fetch');
	pg_assert_contains('pg_disk_full_message($temp, (float) $size + 67108864)', $fetch, 'before it is fetched');
	pg_assert_contains('pg_backup_full_disk_text($size', $fetch, 'and when it does not fit in');
}

// Only a backup that failed needs these functions.
function test_backup_full_disk_is_loaded_on_failure_alone()
{
	pg_assert_same(false, strpos(pg_test_read_source(PG_FUNCTIONS_DIR . '/functions.php'), 'backup_full_disk'));
}
