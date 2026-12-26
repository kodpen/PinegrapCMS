<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The design template's request killed by the server is asked again: its note
 * is free once the process is gone, a run still at work keeps it, and what
 * was already in place is not made twice (includes/fn/install_design_cut.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/install_design_cut.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function install_design_cut_test_path()
{
	$path = sys_get_temp_dir() . '/pg_design_cut_' . getmypid() . '.json';

	foreach (array('', '.running', '.done', '.lock') as $end) {
		@unlink($path . $end);
	}

	return $path;
}

function test_install_design_cut_a_killed_runs_note_waits()
{
	$path = install_design_cut_test_path();

	pg_assert_false(pg_install_design_waits($path), 'no note');

	file_put_contents($path . '.running', '{}');
	$lock = pg_install_design_lock($path);

	if (!is_resource($lock)) {
		return; // this folder takes no lock
	}

	pg_assert_same(false, pg_install_design_lock($path), 'a second request does not get the lock');
	pg_assert_false(pg_install_design_waits($path), 'a run at work keeps its note');

	fclose($lock);
	pg_assert_true(pg_install_design_waits($path), 'the process is gone: the note waits again');

	install_design_cut_test_path();
}

function test_install_design_cut_only_the_key_opens_a_note()
{
	$path = install_design_cut_test_path();
	$key = str_repeat('a', 32);

	pg_assert_same(array('file' => '', 'note' => null, 'known' => false), pg_install_design_note($path, $key), 'nothing there');

	foreach (array('', '.running', '.done') as $end) {
		file_put_contents($path . $end, json_encode(array('key' => hash('sha256', $key), 'template' => 'x')));

		$found = pg_install_design_note($path, $key);
		pg_assert_same($path . $end, $found['file'], 'the key opens it: ' . $end);

		$other = pg_install_design_note($path, str_repeat('b', 32));
		pg_assert_same('', $other['file'], 'another key does not: ' . $end);
		pg_assert_true($other['known'], 'and only learns that the key is wrong');

		unlink($path . $end);
	}
}

function test_install_design_cut_what_was_written_is_kept_with_the_starters()
{
	$path = install_design_cut_test_path();

	pg_install_design_written($path, array('key' => 'k', 'starters' => array('a' => 1)), array('style_id' => 5));
	$note = json_decode((string) file_get_contents($path), true);

	pg_assert_same(5, $note['written']['style_id'], 'the design it made');
	pg_assert_same(array('a' => 1), $note['starters'], 'the layouts stay: a run killed before the commit needs them again');

	install_design_cut_test_path();
}

function test_install_design_cut_wiring()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/install_design_template.php');

	$start = strpos($source, 'db("START TRANSACTION");');
	$install = strpos($source, 'pg_design_template_install(');
	$note = strpos($source, "pg_install_design_written(\$idt_path . '.running'");
	$commit = strpos($source, 'db("COMMIT");');
	$clear = strpos($source, 'pg_restore_state_clear();');

	pg_assert_true(($start !== false) && ($start < $install) && ($install < $note) && ($note < $commit) && ($commit < $clear), 'the template is written, noted, committed, and only then no longer owed');
}
