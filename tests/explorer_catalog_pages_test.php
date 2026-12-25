<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the catalog page and copy helpers
 * (includes/explorer/catalog_pages.php): the moved functions live there,
 * behind the gate, and the explorer loads them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

// The helpers live in their own file, loaded by the explorer's functions.
function test_explorer_catalog_pages_live_in_their_own_file()
{
	$pages = (string) @file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/catalog_pages.php');
	$explorer = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

	foreach (array('pg_catalog_widget_pages', 'pg_catalog_pages_for_group', 'pg_catalog_pages_for_product', 'pg_catalog_search_pages_for_groups', 'pg_catalog_rebuild_search_tag_clouds', 'pg_catalog_copy_group') as $function) {
		pg_assert_contains('function ' . $function . '(', $pages, $function);
		pg_assert_false(strpos($explorer, 'function ' . $function . '(') !== false, $function . ' not defined twice');
		pg_assert_true(function_exists($function), $function . ' loaded');
	}

	pg_assert_contains("if (!defined('PG_FUNCTIONS_DIR')) {", $pages, 'gate');
	pg_assert_false(strpos($pages, '__FILE__') !== false, 'paths built from PG_FUNCTIONS_DIR');
	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/explorer/catalog_pages.php');", $explorer, 'loaded by the explorer');
}

// A subgroup is reached through every page that lists one of its ancestors:
// the group itself first, then each parent up to the root. A broken parent
// chain (a loop or a missing parent) ends the walk.
function test_explorer_catalog_group_lineage()
{
	$map = array(
		1 => array('parent_id' => 0),
		2 => array('parent_id' => 1),
		3 => array('parent_id' => 2),
		7 => array('parent_id' => 8),
		8 => array('parent_id' => 7),
		9 => array('parent_id' => 44));

	pg_assert_same(array(3, 2, 1), pg_catalog_group_lineage($map, 3), 'subgroup, parent, root');
	pg_assert_same(array(1), pg_catalog_group_lineage($map, 1), 'the root alone');
	pg_assert_same(array(7, 8), pg_catalog_group_lineage($map, 7), 'a loop ends');
	pg_assert_same(array(9), pg_catalog_group_lineage($map, 9), 'a missing parent ends');
	pg_assert_same(array(), pg_catalog_group_lineage($map, 55), 'not in the map: binned or gone');
	pg_assert_same(array(), pg_catalog_group_lineage($map, 0), 'no group');
}

// The group a catalog widget shows: the one it is pinned to, or the whole
// catalog (the root group) for a Catalog listing set to no group, which
// shows every group. Any other widget without a group shows none.
function test_explorer_catalog_widget_group()
{
	pg_assert_same(12, pg_catalog_widget_group(array('regionType' => 'catalog_listing', 'product_group_id' => '12'), 1), 'pinned');
	pg_assert_same(1, pg_catalog_widget_group(array('regionType' => 'catalog_listing', 'product_group_id' => 0), 1), 'listing of all groups');
	pg_assert_same(1, pg_catalog_widget_group(array('regionType' => 'catalog_listing'), 1), 'listing without the key');
	pg_assert_same(0, pg_catalog_widget_group(array('regionType' => 'catalog_listing'), 0), 'no root group');
	pg_assert_same(0, pg_catalog_widget_group(array('regionType' => 'tag_cloud', 'product_group_id' => 0), 1), 'other widget, no group');
	pg_assert_same(0, pg_catalog_widget_group('not an array', 1), 'unreadable config');
}

// A copied group's name: the number at its end, room made for it in the
// 100 characters of the column, and a copy of a copy counting on.
function test_explorer_catalog_copy_name()
{
	pg_assert_same('Ayakkabı [1]', pg_catalog_copy_name('Ayakkabı', 1));
	pg_assert_same('Shoes [2]', pg_catalog_copy_name('Shoes [1]', 2), 'copy of a copy');
	pg_assert_same('shoes', pg_catalog_copy_base('shoes[1]'), 'address');
	pg_assert_same('[3]', pg_catalog_copy_base('[3]'), 'only a number');

	$name = pg_catalog_copy_name(str_repeat('ş', 100), 12);
	pg_assert_same(100, mb_strlen($name, 'UTF-8'), 'fits the column');
	pg_assert_same(str_repeat('ş', 95) . ' [12]', $name, 'the number is kept');
}

// The root group: the one without a parent.
function test_explorer_catalog_root_group_id()
{
	pg_assert_same(4, pg_catalog_root_group_id(array(5 => array('parent_id' => 4), 4 => array('parent_id' => 0))), 'root');
	pg_assert_same(0, pg_catalog_root_group_id(array()), 'empty catalog');
}

// Pages in the Recycle Bin or the Drafts folder are not on the site, so the
// list of pages that show a group leaves them out.
function test_explorer_catalog_pages_off_site_sql()
{
	pg_assert_same(" AND (page.page_folder NOT IN (5,9))", pg_catalog_pages_off_site_sql(array('5', 9, 0, 'x')), 'folders');
	pg_assert_same('', pg_catalog_pages_off_site_sql(array()), 'no bin, no drafts folder');

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/explorer/catalog_pages.php');

	pg_assert_same(2, substr_count($source, 'pg_catalog_pages_off_site_sql(pg_catalog_off_site_folder_ids())'), 'both routes leave them out');
}
