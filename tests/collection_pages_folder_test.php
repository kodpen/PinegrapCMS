<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the folder "New collection with pages" keeps a collection's page
 * in (includes/fn/collection_pages.php): the folder the site's collection
 * pages already sit in is taken whatever its name
 * (pg_coll_pages_folder_by_pages()), and a folder made new is named
 * "Content collections", a wording the ERP's "Collections" (payments
 * received) does not share.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/collection_pages.php');

// Folders directly under the top folder (12) with the count of collection
// pages each holds, as the finder reads them.
function collection_pages_folder_rows()
{
	return array(
		array('folder_id' => 20, 'folder_parent' => 12, 'folder_access_control_type' => 'public', 'collection_pages' => 5),
		array('folder_id' => 21, 'folder_parent' => 12, 'folder_access_control_type' => 'private', 'collection_pages' => 1),
		array('folder_id' => 22, 'folder_parent' => 12, 'folder_access_control_type' => 'private', 'collection_pages' => 3),
		array('folder_id' => 23, 'folder_parent' => 12, 'folder_access_control_type' => 'private', 'collection_pages' => 0),
		array('folder_id' => 24, 'folder_parent' => 13, 'folder_access_control_type' => 'private', 'collection_pages' => 9),
	);
}

function test_collection_pages_folder_by_pages()
{
	$rows = collection_pages_folder_rows();
	pg_assert_same(22, pg_coll_pages_folder_by_pages($rows, 12, array()), 'the private folder holding the most collection pages, whatever its name');
	pg_assert_same(21, pg_coll_pages_folder_by_pages($rows, 12, array(22)), 'one in the recycle bin is not taken');
	pg_assert_same(0, pg_coll_pages_folder_by_pages($rows, 12, array(21, 22)), 'a public folder, an empty one or one deeper down is not taken');

	$rows[] = array('folder_id' => 19, 'folder_parent' => 12, 'folder_access_control_type' => 'private', 'collection_pages' => 3);
	pg_assert_same(19, pg_coll_pages_folder_by_pages($rows, 12, array()), 'a tie goes to the older folder');
	pg_assert_same(0, pg_coll_pages_folder_by_pages(array(), 12, array()), 'a site with no collection pages gets a folder made');
}

function test_collection_pages_folder_name()
{
	pg_assert_same('Content collections', pg_coll_pages_folder_name_key(), 'the English name of a folder made new');
	pg_assert_true(pg_coll_pages_folder_name_key() !== 'Collections', 'not the ERP\'s word for payments received');

	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/collection_pages.php');
	pg_assert_true(strpos($src, "lang('Collections')") === false, 'the folder is not named through the ERP\'s key');
	pg_assert_contains("lang('Content collections')", $src, 'the name is a literal the language check sees');

	$tr = json_decode((string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/tr/c.json'), true);
	pg_assert_same('İçerik koleksiyonları', isset($tr['Content collections']) ? $tr['Content collections'] : '', 'the Turkish name');
}
