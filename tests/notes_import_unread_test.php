<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the notes an import could not read
 * (includes/workspace/notes_keep.php, notes_onenote.php): a Google Keep note
 * too large or broken is named, and so are the OneNote pages not tried and
 * the pictures that did not come, wherever among the others they stand.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/workspace/refs.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notes_io.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notes_import.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notes_enex.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notes_html.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notes_keep.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/notes_onenote.php');

/**
 * A fresh folder under the system's temporary folder.
 */
function notes_import_unread_dir()
{
	$dir = sys_get_temp_dir() . '/pg_notes_unread_' . bin2hex(random_bytes(4));
	mkdir($dir);

	return $dir;
}

function notes_import_unread_clean($dir)
{
	array_map('unlink', array_filter(array_merge(glob($dir . '/*'), glob($dir . '/files/*')), 'is_file'));

	if (is_dir($dir . '/files')) {
		rmdir($dir . '/files');
	}

	rmdir($dir);
}

/**
 * The staging of a Takeout whose files are given in their order.
 *
 * @param array $files path => bytes
 * @return array ws_note_keep_stage()
 */
function notes_import_unread_keep($files)
{
	$dir = notes_import_unread_dir();
	$archive = new ZipArchive();
	$archive->open($dir . '/source.zip', ZipArchive::CREATE);

	foreach ($files as $name => $bytes) {
		$archive->addFromString($name, $bytes);
	}

	$archive->close();
	$archive->open($dir . '/source.zip');
	$entries = array();

	for ($i = 0; $i < $archive->numFiles; $i++) {
		$stat = $archive->statIndex($i);
		$entries[] = array($stat['name'], (int) $stat['size'], (int) $stat['mtime'], $i);
	}

	$read = ws_note_keep_stage($dir, $archive, $entries);
	$archive->close();
	notes_import_unread_clean($dir);

	return $read;
}

function test_notes_keep_names_the_note_it_could_not_read()
{
	$note = function ($text) {
		return json_encode(array('title' => 'N', 'textContent' => $text, 'userEditedTimestampUsec' => 1696150000000000));
	};

	foreach (array('large' => $note(str_repeat('x', WS_NOTE_IMPORT_TEXT_MAX)), 'broken' => '{"title": "cut') as $kind => $bad) {
		foreach (array(0, 1, 2) as $place) {
			$files = array();

			foreach (array(0, 1, 2) as $i) {
				$files['Takeout/Keep/' . (($i === $place) ? 'Bad' : 'Good ' . $i) . '.json'] = ($i === $place) ? $bad : $note('text');
			}

			$read = notes_import_unread_keep($files);

			pg_assert_true($read['ok'], 'the good notes are staged');
			pg_assert_same(2, count($read['entries']), 'both of them');
			pg_assert_same(array('Bad.json could not be read.'), $read['warnings'] ?? null, $kind . ' in ' . $place);
		}
	}
}

function test_notes_keep_does_not_name_other_files()
{
	$read = notes_import_unread_keep(array(
		'Takeout/Keep/A.json'      => json_encode(array('textContent' => 'a', 'userEditedTimestampUsec' => 1696150000000000)),
		'Takeout/Keep/Other.json'  => '{"kind": "settings"}',
		'Takeout/Maps/Places.json' => 'not json',
	));

	pg_assert_true($read['ok']);
	pg_assert_same(array(), $read['warnings'] ?? null, 'a readable file that is no note, and another service\'s, are no lost notes');
}

/**
 * The OneNote staging copied into a namespace where Graph is played by
 * $answers (address part => ws_note_onenote_get()'s answer).
 *
 * @param array $answers
 * @param int   $pages   how many pages are picked
 * @return array ws_note_onenote_stage() with entries (the names staged)
 */
function notes_import_unread_onenote($answers, $pages)
{
	if (!function_exists('pg_notes_unread\ws_note_onenote_stage')) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/notes_onenote.php');
		$code = 'namespace pg_notes_unread;
			function ws_note_onenote_status($viewer) { return array("state" => "ready", "connection" => 1); }
			function ws_note_import_stage_dir($token) { return $GLOBALS["notes_import_unread"]["dir"]; }
			function ws_note_import_remove($dir) {}
			function ws_note_import_save($stage) { $GLOBALS["notes_import_unread"]["entries"] = array_column($stage["entries"], 0); return true; }
			function mkdir($dir, $mode) { return is_dir($dir) || \mkdir($dir, $mode); }
			function ws_note_onenote_get($connection, $url, $max = 0) {
				$out = array("ok" => true, "error" => "", "data" => null, "body" => "", "wait" => 0, "reauth" => false);
				foreach ($GLOBALS["notes_import_unread"]["answers"] as $part => $answer) {
					if (strpos($url, $part) !== false) { return $answer + $out; }
				}
				return array("data" => array("title" => "Page " . substr($url, strpos($url, "pages/") + 6, 2)), "body" => "<html><body><p>Text</p></body></html>") + $out;
			}';

		foreach (array('ws_note_onenote_download_images', 'ws_note_onenote_stage') as $function) {
			$start = strpos($source, 'function ' . $function . '(');
			$code .= "\n" . substr($source, $start, strpos($source, "\n}\n", $start) + 3 - $start);
		}

		eval($code);
	}

	$dir = notes_import_unread_dir();
	$GLOBALS['notes_import_unread'] = array('dir' => $dir, 'answers' => $answers, 'entries' => array());
	$ids = array();

	for ($i = 1; $i <= $pages; $i++) {
		$ids[] = 'p' . $i;
	}

	$read = \pg_notes_unread\ws_note_onenote_stage(array('id' => 1), $ids, 'token');
	$read['entries'] = $GLOBALS['notes_import_unread']['entries'];
	unset($GLOBALS['notes_import_unread']);
	notes_import_unread_clean($dir);

	return $read;
}

function test_notes_onenote_tells_the_pages_it_did_not_try()
{
	$busy = array('ok' => false, 'error' => 'busy', 'wait' => 600);

	$read = notes_import_unread_onenote(array('pages/p2' => $busy), 5);

	pg_assert_true($read['ok']);
	pg_assert_same(1, count($read['entries']), 'the page before it is staged');
	pg_assert_same(2, count($read['warnings']), 'the page that failed, and the rest');
	pg_assert_contains('The 3 page(s) picked after it', $read['warnings'][1] ?? '', 'how many were not tried');

	$read = notes_import_unread_onenote(array('pages/p5' => $busy), 5);

	pg_assert_same(1, count($read['warnings']), 'the last page: none are left after it');

	$read = notes_import_unread_onenote(array('pages/p1' => $busy), 5);

	pg_assert_false($read['ok'], 'the first page: nothing was read');
	pg_assert_same('busy', $read['error']);
}

function test_notes_onenote_tells_the_pictures_that_did_not_come()
{
	$png = "\x89PNG\r\n\x1A\n" . str_repeat("\0", 24);
	$address = WS_NOTE_ONENOTE_GRAPH . '/me/onenote/resources/';
	$body = '<html><body><p>Text</p>';

	foreach (array('r1', 'r2', 'r3') as $name) {
		$body .= '<img src="' . $address . $name . '/$value" />';
	}

	foreach (array('r1', 'r2', 'r3') as $bad) {
		$answers = array('pages/p2/content' => array('body' => $body . '</body></html>'), 'resources/' . $bad => array('ok' => false, 'error' => 'gone'));

		foreach (array('r1', 'r2', 'r3') as $name) {
			$answers += array('resources/' . $name => array('body' => $png . $name));
		}

		$read = notes_import_unread_onenote($answers, 3);

		pg_assert_true($read['ok']);
		pg_assert_same(5, count($read['entries']), 'three pages and two pictures');
		pg_assert_same(array('Page Page p2: 1 picture(s) could not be fetched and are left out.'), $read['warnings'], $bad . ' did not come');
	}
}
