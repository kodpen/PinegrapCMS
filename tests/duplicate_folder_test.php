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

// A page name changed by Duplicate Folder's Find & Replace keeps the rules
// the page screens apply: a space, &, ?, % or + becomes _, a catalog page
// takes no /, and the name fits its column before the unique check.
function test_duplicate_folder_replaced_page_name_follows_page_rules()
{
	require_once(PG_FUNCTIONS_DIR . '/duplicate_page_f.php');

	pg_assert_same('about_us', pg_duplicate_page_replaced_name('about us', 'standard'), 'space');
	pg_assert_same('a_b_c_d_e', pg_duplicate_page_replaced_name('a&b?c%d+e', 'standard'), 'URL characters');
	pg_assert_same('shop_new', pg_duplicate_page_replaced_name('shop/new', 'catalog'), 'catalog slash');
	pg_assert_same('help/faq', pg_duplicate_page_replaced_name('help/faq', 'standard'), 'other pages keep a slash');
	pg_assert_same(100, mb_strlen(pg_duplicate_page_replaced_name(str_repeat('x', 130), 'standard')), 'cut to 100');
	pg_assert_same('no-name', pg_duplicate_page_replaced_name('   ', 'standard'), 'blank');
}

// Duplicate Folder skips a draft (duplicate_page() refuses it) and the
// screen says so: the refusals come back with the copy's answer.
function test_duplicate_folder_answers_the_pages_it_skipped()
{
	$copy = (string) file_get_contents(PG_FUNCTIONS_DIR . '/duplicate_folder_f.php');
	pg_assert_contains("'skipped' => array_values(array_unique(\$skipped))", $copy, 'the refusals are answered, each once');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/duplicate_folder.php');
	pg_assert_contains("\$response['skipped']", $screen, 'the screen reads them');
	pg_assert_contains('add_warning(h(', $screen, 'and shows them escaped');
}
