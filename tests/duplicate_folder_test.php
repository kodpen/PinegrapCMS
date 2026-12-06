<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Duplicate Folder screen (duplicate_folder.php,
 * duplicate_folder_f.php): which folders it refuses, and the names the copy
 * and its pages take after Find & Replace.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/duplicate_folder_f.php');

// The Recycle Bin and everything in it stay behind: a copy of the bin would
// be an ordinary folder that puts its binned pages back on the site.
function test_duplicate_folder_refuses_the_bin_and_the_root()
{
	$bin = array(40, 41, 42);

	pg_assert_same('root', pg_duplicate_folder_refusal(array('id' => 1, 'parent' => 0), $bin), 'root');
	pg_assert_same('bin', pg_duplicate_folder_refusal(array('id' => 40, 'parent' => 1), $bin), 'the bin itself');
	pg_assert_same('bin', pg_duplicate_folder_refusal(array('id' => '42', 'parent' => '40'), $bin), 'a folder inside the bin');
	pg_assert_same('', pg_duplicate_folder_refusal(array('id' => 7, 'parent' => 1), $bin), 'an ordinary folder');
	pg_assert_same('', pg_duplicate_folder_refusal(array('id' => 7, 'parent' => 1), array()), 'no bin yet');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/duplicate_folder.php');
	pg_assert_contains('pg_duplicate_folder_refusal(', $screen, 'the screen refuses before the form');
}

// The copy's name after Find & Replace fits the column (100 characters)
// before get_unique_name() looks for a free one: a longer name was cut by
// the column afterwards and could come out as another folder's name.
function test_duplicate_folder_name_fits_before_the_unique_check()
{
	$keywords = array(array('find' => 'Shop', 'replace' => str_repeat('b', 120)));

	pg_assert_same(100, mb_strlen(pg_duplicate_folder_name('Shop', $keywords)), 'cut to 100');
	pg_assert_same('Shop 2026', pg_duplicate_folder_name('Shop 2025', array(array('find' => '2025', 'replace' => '2026'))), 'replaced');
	pg_assert_same('', pg_duplicate_folder_name('Shop', array(array('find' => 'Shop', 'replace' => '  '))), 'blank once trimmed');
	pg_assert_same('Ürünler', pg_duplicate_folder_name('Ürünler', array()), 'no keywords');
}
