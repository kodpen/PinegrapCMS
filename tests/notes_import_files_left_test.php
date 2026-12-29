<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the files a note import cannot bring in
 * (includes/workspace/notes_import.php): one too large is counted as missing
 * before the import, and one that fails while it runs is told with the note
 * it belongs to, wherever in the upload it stands.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/files.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notes_io.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notes_import.php');

/**
 * The import's own writing functions, copied into a namespace where the
 * folder store refuses a file named bad.pdf and a note is written by its
 * file links alone.
 */
function notes_import_files_left_load()
{
	if (function_exists('pg_notes_files_left\ws_note_import_batch')) {
		return;
	}

	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/notes_import.php');
	$code = 'namespace pg_notes_files_left;
		function ws_note_export_attachments($note) { return array(); }
		function ws_upload_max_bytes() { return 1000; }
		function ws_note_file_store_bytes($viewer, $note, $name, $bytes) {
			return ($name === "bad.pdf") ? array("ok" => false, "error" => "refused") : array("ok" => true, "url" => "/" . $name);
		}
		function ws_note_import_write($viewer, &$stage, $index, $row, $mode) {
			$left = 0;
			$body = ws_note_import_attach($viewer, $stage, $index, (int) $row["i"], array("id" => 1), $stage["bodies"][$row["i"]], false, $left);
			$stage["written"][] = $body;
			return array("state" => "added", "note_id" => 1, "written" => 1, "links" => false, "left" => $left, "error" => "");
		}';

	foreach (array('ws_note_import_count_files', 'ws_note_import_attach', 'ws_note_import_batch') as $function) {
		$start = strpos($source, 'function ' . $function . '(');
		$code .= "\n" . substr($source, $start, strpos($source, "\n}\n", $start) + 3 - $start);
	}

	eval($code);
}

/**
 * A staged upload of three notes that all link good.pdf, the one at $place
 * a second file too.
 *
 * @param int    $place 0, 1 or 2
 * @param string $file  the second file's name
 * @param int    $size  its size as the upload lists it
 * @return array
 */
function notes_import_files_left_stage($place, $file, $size)
{
	$dir = sys_get_temp_dir() . '/pg_notes_files_left_' . bin2hex(random_bytes(4));
	mkdir($dir . '/files', 0755, true);
	file_put_contents($dir . '/files/3.txt', 'good');
	file_put_contents($dir . '/files/4.txt', 'other');

	$stage = array('dir' => $dir, 'zip' => false, 'entries' => array(), 'rows' => array(), 'bodies' => array());

	foreach (array('a', 'b', 'c') as $i => $name) {
		$stage['entries'][] = array($name . '.md', 10, 0, $i);
		$stage['rows'][] = array('i' => $i, 'path' => $name . '.md', 'title' => $name, 'kind' => 'new');
		$stage['bodies'][] = '[doc](good.pdf)' . (($i === $place) ? ' [other](' . $file . ')' : '');
	}

	$stage['entries'][] = array('good.pdf', 4, 0, 3);
	$stage['entries'][] = array($file, $size, 0, 4);

	return $stage;
}

function notes_import_files_left_clean($stage)
{
	array_map('unlink', glob($stage['dir'] . '/files/*'));
	rmdir($stage['dir'] . '/files');
	rmdir($stage['dir']);
}

function test_notes_import_counts_a_file_too_large_as_missing()
{
	notes_import_files_left_load();

	foreach (array(0, 1, 2) as $place) {
		$stage = notes_import_files_left_stage($place, 'big.pdf', 1001);
		$index = ws_note_import_index($stage);

		foreach (array(0, 1, 2) as $i) {
			$count = \pg_notes_files_left\ws_note_import_count_files($stage, $index, $i, $stage['bodies'][$i]);

			pg_assert_same(array('found' => 1, 'missing' => ($i === $place) ? 1 : 0), $count, 'note ' . $i . ', the large file in ' . $place);
		}

		notes_import_files_left_clean($stage);
	}
}

function test_notes_import_tells_the_note_whose_file_was_refused()
{
	notes_import_files_left_load();

	foreach (array(0, 1, 2) as $place) {
		$stage = notes_import_files_left_stage($place, 'bad.pdf', 5);
		$answer = \pg_notes_files_left\ws_note_import_batch(array('id' => 1), $stage, 'update', array());

		pg_assert_same(3, $answer['counts']['added'], 'every note is written');
		pg_assert_same(array($stage['rows'][$place]['title']), array_column($answer['failed'], 'title'), 'the note is named, the file in ' . $place);
		pg_assert_contains('1 linked file(s)', $answer['failed'][0]['error'] ?? '', 'and says how many files');
		pg_assert_same('[doc](/good.pdf) other', $stage['written'][$place], 'the good file is kept, the other reads as its words');

		$again = \pg_notes_files_left\ws_note_import_batch(array('id' => 1), $stage, 'update', array());

		pg_assert_same(3, count($stage['written']), 'a second request writes nothing twice');
		pg_assert_same(array(), $again['failed']);

		notes_import_files_left_clean($stage);
	}
}

function test_notes_import_does_not_repeat_what_the_plan_said()
{
	notes_import_files_left_load();

	$stage = notes_import_files_left_stage(1, 'big.pdf', 1001);
	$stage['rows'][1]['missing'] = 1;

	$answer = \pg_notes_files_left\ws_note_import_batch(array('id' => 1), $stage, 'update', array());

	pg_assert_same(array(), $answer['failed'], 'the person was told before the import');

	notes_import_files_left_clean($stage);
}
