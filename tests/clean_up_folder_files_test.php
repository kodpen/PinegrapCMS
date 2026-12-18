<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A folder Clean Up deletes whole (a retired place, a folder in data/temp)
 * shows what goes with it: the files it holds are read, counted on its row
 * and listed when the row is opened (the first PG_CLEAN_UP_FOLDER_SHOWN,
 * then "and N more"); the list key covers them, so a file that entered the
 * folder after the list was shown stops the delete; and Fix the selected's
 * confirm says how many files a folder holds. Every file is made in a
 * temporary directory.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/clean_up_tool.php');

function clean_up_folder_files_test_dir()
{
	$dir = sys_get_temp_dir() . '/pg_clean_up_folder_' . bin2hex(random_bytes(4));
	mkdir($dir, 0755, true);

	return $dir;
}

function clean_up_folder_files_test_remove($path)
{
	if (is_link($path) || is_file($path)) {
		@unlink($path);
		return;
	}

	foreach (array_diff((array) @scandir($path), array('.', '..')) as $item) {
		clean_up_folder_files_test_remove($path . '/' . $item);
	}

	@rmdir($path);
}

function test_clean_up_folder_files_lists_every_file_inside()
{
	$root = clean_up_folder_files_test_dir();

	mkdir($root . '/layouts/custom/deep', 0755, true);
	file_put_contents($root . '/layouts/a.php', 'x');
	file_put_contents($root . '/layouts/custom/site.css', 'x');
	file_put_contents($root . '/layouts/custom/deep/b.js', 'x');
	mkdir($root . '/layouts/empty', 0755, true);

	$outside = clean_up_folder_files_test_dir();
	file_put_contents($outside . '/far.txt', 'x');

	if (function_exists('symlink')) {
		@symlink($outside, $root . '/layouts/link');
	}

	$files = pg_clean_up_folder_files($root . '/', 'layouts');
	$expected = array('layouts/a.php', 'layouts/custom/deep/b.js', 'layouts/custom/site.css');

	if (is_link($root . '/layouts/link')) {
		// A link is one entry that goes, never followed into what it names.
		$expected[] = 'layouts/link';
		sort($expected, SORT_STRING);
	}

	pg_assert_same($expected, $files, 'every file inside, sorted, paths from the software folder');
	pg_assert_same(array(), pg_clean_up_folder_files($root . '/', 'layouts/empty'), 'an empty folder holds none');

	clean_up_folder_files_test_remove($root);
	clean_up_folder_files_test_remove($outside);
}

function test_clean_up_list_key_covers_the_files_inside()
{
	$a = array(
		array('path' => 'layouts', 'folder' => true, 'orphan' => false, 'files' => array('layouts/a.php')),
		array('path' => 'changelog.php', 'folder' => false, 'orphan' => false),
	);
	$b = $a;
	$b[0]['files'][] = 'layouts/custom.css';

	pg_assert_false(pg_clean_up_list_key($a) === pg_clean_up_list_key($b), 'a file that entered a folder changes the key');

	$c = array_reverse($a);
	pg_assert_same(pg_clean_up_list_key($a), pg_clean_up_list_key($c), 'the order still does not matter');
}

function test_clean_up_folder_row_counts_and_folds_its_files()
{
	$files = array();

	for ($i = 1; $i <= 60; $i++) {
		$files[] = sprintf('layouts/f%02d.php', $i);
	}

	$items = array(
		array('path' => 'layouts', 'folder' => true, 'orphan' => false, 'files' => $files),
		array('path' => 'files', 'folder' => true, 'orphan' => false, 'files' => array('files/one.txt')),
		array('path' => 'templates', 'folder' => true, 'orphan' => false, 'files' => array()),
	);
	$answer = pg_clean_up_list_answer(array('items' => $items, 'records' => null));
	$html = $answer['html'];

	pg_assert_same(61, $answer['inside'], 'the answer counts the files inside the folders');
	pg_assert_contains('folder, 60 files', $html, 'the row says how many files it holds');
	pg_assert_contains('folder, 1 file', $html, 'one file reads in the singular');
	pg_assert_contains('folder, no files', $html, 'an empty folder says so');
	pg_assert_contains('<details class="pg-sub-fold', $html, 'a folder with files opens');
	pg_assert_contains('layouts/f50.php', $html, 'the first fifty paths are shown');
	pg_assert_false(strpos($html, 'layouts/f51.php') !== false, 'the fifty-first is not');
	pg_assert_contains('and 10 more', $html, 'the rest is counted');
	pg_assert_contains('files/one.txt', $html, 'a short folder shows every path');
	pg_assert_false(strpos($html, 'type="checkbox"') !== false, 'none is ticked one by one');
	pg_assert_contains('61 files inside the folders', $html, 'the counts name the files inside');
	pg_assert_contains('data-pg-clean-up-key="' . pg_clean_up_list_key($items) . '"', $html, 'the button carries the key with the files inside');

	$escaped = pg_clean_up_list_answer(array('items' => array(
		array('path' => 'layouts', 'folder' => true, 'orphan' => false, 'files' => array('layouts/<b>x</b>.php')),
	), 'records' => null))['html'];
	pg_assert_false(strpos($escaped, '<b>x</b>') !== false, 'a path inside prints as text');
}

function test_clean_up_fix_confirm_says_the_files_a_folder_holds()
{
	pg_assert_same('changelog.php is deleted', pg_clean_up_deleted_text('changelog.php', null), 'a file reads as before');
	pg_assert_contains('14 files', pg_clean_up_deleted_text('layouts', 14), 'a folder says how many files it holds');
	pg_assert_contains('layouts', pg_clean_up_deleted_text('layouts', 14), 'and names itself');
	pg_assert_contains('1 file', pg_clean_up_deleted_text('layouts', 1), 'one file in the singular');
	pg_assert_contains('empty', pg_clean_up_deleted_text('layouts', 0), 'an empty folder says so');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/maintenance_scan_fix.php');
	pg_assert_contains('pg_clean_up_deleted_text(', $source, 'Fix the selected\'s confirm uses it');
	pg_assert_contains('pg_clean_up_folder_files(', $source, 'and counts the files on the disk');
}

function test_clean_up_read_gives_folders_their_files()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/clean_up_tool.php');

	pg_assert_true(substr_count($source, '$item[\'files\'] = pg_clean_up_folder_files(') >= 2, 'a retired folder and a data/temp folder carry their files');
}
