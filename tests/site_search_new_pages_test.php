<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the site search lines of the pages a design brings
 * (includes/fn/site_search_new_pages.php): which pages are noted, what a run
 * reads for them, the installer's key for its run, and who asks for one.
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

function _search_new_pages_source($file)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . $file);
}

function test_search_new_pages_are_noted_and_read_once()
{
	$answer = json_decode((string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/site_search_new_pages_run.php')), true);

	pg_assert_true(is_array($answer), 'the helper answered');

	if (!is_array($answer) || isset($answer['skipped'])) {
		return;
	}

	pg_assert_false($answer['none'], 'off the search, already in the index (its own line or a record\'s), a draft: nothing to ask for');
	pg_assert_same(array(), $answer['empty']);
	pg_assert_true($answer['noted']);
	pg_assert_true($answer['second'], 'a second save adds to the note');
	pg_assert_same(array(1, 2), array_map('intval', $answer['taken']), 'the new pages, once each');
	pg_assert_same(array(), $answer['again'], 'read once');
	pg_assert_same(array(1, 2), array_map('intval', $answer['targets']['pages']));
	pg_assert_same(array('B1' => true, 'B2' => true), $answer['targets']['records'], 'the records a new page shows, not the rest of the site\'s');
	pg_assert_same(array(), $answer['no_targets']['records'], 'no page, no record');
	pg_assert_same(array('update_search_index', 60), $answer['due'], 'what the time did not reach is due soon');
	pg_assert_same(array(2), array_map('intval', $answer['left']), 'only pages still without a line, so every run gets further');
}

function test_search_new_pages_merge_with_the_hourly_run()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/site_search_new_pages.php');

	pg_assert_same(60, pg_search_new_pages_budget(), 'time for the pages of the largest template');
	pg_assert_same(
		array('pages' => array(3, 4, 5), 'records' => array('A' => true, 'B' => true)),
		pg_search_new_pages_merge(
			array('pages' => array(3, 4), 'records' => array('A' => true)),
			array('pages' => array(4, 5), 'records' => array('B' => true, 'A' => true))));
}

function test_search_new_pages_are_asked_for_after_a_save_and_an_installation()
{
	$screen = _search_new_pages_source('/includes/designer_screen.php');
	pg_assert_contains('pg_search_new_pages_note($written)', $screen);
	pg_assert_contains("'search_new' => \$search_new && (int)\$user['role'] < 3", $screen, 'asked for by those the run is open to');

	$editor = _search_new_pages_source('/assets/js/style_designer.src.js');
	pg_assert_contains('if (data.search_new) _sdSearchNewPages(form);', $editor);
	pg_assert_contains("fetch('update_search_index.php', { method: 'POST', body: fd, credentials: 'same-origin', keepalive: true })", $editor, 'it goes on when the editor moves to the new design');

	// The note comes after the last way out that takes the pages back, so an
	// installation that fails leaves none.
	$design = _search_new_pages_source('/includes/fn/designer.php');
	$install = substr($design, strpos($design, 'function pg_design_template_install('));
	$install = substr($install, 0, strpos($install, "\n}\n"));
	$note = strpos($install, 'pg_search_new_pages_note($written_pages);');
	pg_assert_true($note !== false, 'an installation notes its pages');
	pg_assert_true(strrpos($install, '$undo();') < $note, 'after everything that can fail');

	pg_assert_contains("PG_INSTALL_SEARCH_INDEX'", _search_new_pages_source('/install/index.php'));
	pg_assert_contains("'search'   => \$idt_search_key,", _search_new_pages_source('/includes/install_design_template.php'));
}

function test_search_new_pages_run_leaves_the_full_pass_alone()
{
	$src = _search_new_pages_source('/update_search_index.php');
	$from = strpos($src, 'if ($search_index_new) {' . "\n" . '    $search_index_new_ids = pg_search_new_pages_take();');
	pg_assert_true($from !== false, 'the run reads the note');
	pg_assert_true(strpos($src, "if (!pg_cron_claim('update_search_index'") < $from, 'under the job\'s lock');

	$branch = substr($src, $from, 300);
	pg_assert_contains('$search_index_delta = pg_search_new_pages_targets($search_index_new_ids);', $branch, 'nothing but the new pages');
	pg_assert_contains('$search_index_saved_state = null;', $branch, 'a pass under way keeps its place');
	pg_assert_contains("(\$search_index_web && !empty(\$_POST['new_pages'])) || defined('PG_SEARCH_INDEX_INSTALL')", $src);
}

function test_search_new_pages_installer_key_runs_once()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/install_search_index_note.php');

	$path = tempnam(sys_get_temp_dir(), 'pgisi');
	$key = pg_isi_note_write($path, 'tr', 1000);

	pg_assert_same(1, preg_match('/^[a-f0-9]{32}$/', $key));
	pg_assert_false(strpos((string) file_get_contents($path), $key), 'the file holds the key\'s hash');
	pg_assert_same('', pg_isi_note_take(str_repeat('0', 32), $path, 1010), 'another key');
	pg_assert_same('', pg_isi_note_take(array($key), $path, 1010), 'no text');
	pg_assert_true(is_file($path), 'a wrong key leaves the note');
	pg_assert_same('tr', pg_isi_note_take($key, $path, 1010), 'its own key');
	pg_assert_same('', pg_isi_note_take($key, $path, 1010), 'once');

	$key = pg_isi_note_write($path, 'tr', 1000);
	pg_assert_same('', pg_isi_note_take($key, $path, 1000 + 3601), 'an hour later it is too late');
	pg_assert_false(is_file($path));
}
