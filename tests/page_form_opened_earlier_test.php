<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a save of Edit Page opened earlier: a field nobody changed on the
 * screen keeps what is stored now, so a page moved to a private folder
 * meanwhile is not moved back out of it (edit_page.php,
 * includes/forms/page_form.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/page_form.php');

function test_page_opened_earlier_keeps_the_folder_it_was_moved_to()
{
	$post = array('folder' => '5', 'folder_was' => '5', 'title' => 'New');

	pg_assert_same(true, pg_page_form_unmoved($post, 'folder'), 'nobody changed it here');
	$kept = pg_page_form_keep_unmoved($post, array('folder' => 9));
	pg_assert_same('9', $kept['folder'], 'the stored folder stays');
	pg_assert_same('New', $kept['title'], 'the other fields are as posted');

	$post['folder'] = '7';
	pg_assert_same(false, pg_page_form_unmoved($post, 'folder'));
	$kept = pg_page_form_keep_unmoved($post, array('folder' => 9));
	pg_assert_same('7', $kept['folder'], 'a folder chosen here is written, also after a move');

	$kept = pg_page_form_keep_unmoved(array('folder' => '5'), array('folder' => 9));
	pg_assert_same('5', $kept['folder'], 'a form opened before the field existed saves as before');

	pg_assert_same(false, pg_page_form_unmoved(array('folder' => '5', 'folder_was' => array('5')), 'folder'), 'a list is no opening value');
	pg_assert_same(false, pg_page_form_unmoved(array('folder' => array('5'), 'folder_was' => '5'), 'folder'), 'a list is no posted value');
}

function test_page_opened_earlier_keeps_the_switches()
{
	// An unticked box is missing from the post.
	$post = array('search' => '1', 'search_was' => '1', 'noindex_was' => '0', 'home' => 'yes', 'home_was' => 'yes', 'sitemap_was' => '1');
	$kept = pg_page_form_keep_unmoved($post, array('search' => null, 'noindex' => 1, 'home' => '0', 'sitemap' => 1));

	pg_assert_same('0', $kept['search'], 'taken out of the site search meanwhile');
	pg_assert_same('1', $kept['noindex'], 'closed to search engines meanwhile');
	pg_assert_same('no', pg_page_home_value($kept['home']), 'another page became the home page meanwhile');
	pg_assert_true(!isset($kept['sitemap']), 'a box unticked here stays unticked');

	$kept = pg_page_form_keep_unmoved(array('home_was' => '0'), array('home' => 'yes'));
	pg_assert_same('yes', $kept['home'], 'made the home page meanwhile');
}

function test_page_opened_earlier_carries_the_first_opening()
{
	$html = pg_page_form_was_fields(array('folder' => 9, 'search' => null, 'name' => 'a"b'), array());
	pg_assert_contains('<input type="hidden" name="folder_was" value="9" />', $html);
	pg_assert_contains('name="search_was" value="0"', $html, 'an empty switch is off');
	pg_assert_contains('name="name_was" value="a&quot;b"', $html);

	$html = pg_page_form_was_fields(array('folder' => 9), array('folder' => '5', 'folder_was' => '5'));
	pg_assert_contains('name="folder_was" value="5"', $html, 'a form drawn again after a refused save');
}

function test_page_opened_earlier_is_wired_into_edit_page()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/edit_page.php');

	pg_assert_contains('pg_page_form_was_fields($opened_values, $posted)', $source, 'the form posts what it opened with');

	$keep = strpos($source, '$_POST = pg_page_form_keep_unmoved($_POST,');
	pg_assert_true($keep !== false, 'the save keeps the untouched fields');

	foreach (array("(int) \$current_form_folder != (int) (\$_POST['folder'] ?? 0)", "pg_page_form_folder_errors(\$_POST['folder']", "pg_page_form_style_errors(\$_POST", 'pg_page_form_index_flags($sitemap, $_POST)', "pg_page_home_value(\$_POST['home']", "pg_page_form_folder_write(\$_POST['folder']", 'update_tag_cloud_keywords_for_page($_POST[\'id\'], $_POST[\'search\']') as $reader) {
		pg_assert_true(strpos($source, $reader) > $keep, 'read after it: ' . $reader);
	}
}
