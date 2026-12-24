<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Catalog Manager's paste, membership and publish write paths
 * (includes/explorer/handle_catalog.php): every group of a paste is checked
 * before anything moves, the Undo steps of a product paste put back exactly
 * what was there, and the search pages of every group a paste or a removal
 * touches are rebuilt.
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
require_once(PG_FUNCTIONS_DIR . '/view_folder_and_files_f.php');

// A small tree: 1 is the root, 2 and 3 under it, 4 under 3.
function catalog_manager_paste_test_map()
{
	return array(
		1 => array('id' => 1, 'parent_id' => 0, 'name' => 'Root'),
		2 => array('id' => 2, 'parent_id' => 1, 'name' => 'Shoes'),
		3 => array('id' => 3, 'parent_id' => 1, 'name' => 'Bags'),
		4 => array('id' => 4, 'parent_id' => 3, 'name' => 'Totes'));
}

// A cut of two groups into a subgroup of the second is refused as a whole:
// the first is not moved before the second is found to be refused.
function test_catalog_paste_refusal_checks_every_group_first()
{
	$map = catalog_manager_paste_test_map();

	$items = array(array('kind' => 'group', 'id' => 2), array('kind' => 'group', 'id' => 3));

	pg_assert_same(lang('A product group cannot be moved into itself.'), pg_explorer_catalog_paste_refusal($map, $items, 4, 'cut'), 'cut into a subgroup of the second');
	pg_assert_same(lang('A product group cannot be copied into itself.'), pg_explorer_catalog_paste_refusal($map, $items, 4, 'copy'), 'copy into a subgroup of the second');
	pg_assert_same(lang('A product group cannot be moved into itself.'), pg_explorer_catalog_paste_refusal($map, array(array('kind' => 'group', 'id' => 3)), 3, 'cut'), 'cut into itself');
	pg_assert_same(lang('The root product group cannot be moved.'), pg_explorer_catalog_paste_refusal($map, array(array('kind' => 'group', 'id' => 2), array('kind' => 'group', 'id' => 1)), 3, 'cut'), 'the root among them');
	pg_assert_same('', pg_explorer_catalog_paste_refusal($map, $items, 1, 'cut'), 'cut under the root');
	pg_assert_same('', pg_explorer_catalog_paste_refusal($map, array(array('kind' => 'product', 'id' => 4), array('kind' => 'group', 'id' => 99)), 4, 'cut'), 'products and unknown groups are not checked here');
}

// The handler asks the check before its loop writes anything.
function test_catalog_paste_handler_refuses_before_writing()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_catalog.php');
	$start = strpos($source, 'function pg_explorer_handle_catalog_paste(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	$check = strpos($body, 'pg_explorer_catalog_paste_refusal(');
	pg_assert_true($check !== false, 'the handler asks the check');
	pg_assert_true($check < strpos($body, 'UPDATE product_groups SET parent_id'), 'before the first move');
	pg_assert_false(strpos($body, "respond(array('status' => 'error', 'message' => lang('A product group cannot be moved into itself.')))") !== false, 'no refusal inside the loop');
}

// Undo of a product paste puts back exactly what was there: a cut into a
// group that already listed the product only lists it in its old group again,
// and a cut with no group to take it from is undone by un-listing it.
function test_catalog_product_paste_undo_steps()
{
	$back_to_five = array(array(
		'type' => 'paste',
		'mode' => 'cut',
		'target_group_id' => 5,
		'source_group_id' => 7,
		'items' => array(array('kind' => 'product', 'id' => 9))));

	pg_assert_same($back_to_five, pg_explorer_catalog_product_paste_undo('cut', 9, 5, 7, false), 'a move');

	pg_assert_same(array(array(
		'type' => 'paste',
		'mode' => 'copy',
		'target_group_id' => 5,
		'source_group_id' => 7,
		'items' => array(array('kind' => 'product', 'id' => 9)))), pg_explorer_catalog_product_paste_undo('cut', 9, 5, 7, true), 'a move into a group that already listed it keeps that listing');

	$unlist = array(array('type' => 'membership_remove', 'product_id' => 9, 'group_id' => 7));

	pg_assert_same($unlist, pg_explorer_catalog_product_paste_undo('copy', 9, 5, 7, false), 'a copy');
	pg_assert_same($unlist, pg_explorer_catalog_product_paste_undo('cut', 9, 0, 7, false), 'a cut from All Products');
	pg_assert_same(array(), pg_explorer_catalog_product_paste_undo('copy', 9, 5, 7, true), 'a copy into a group that already listed it');
	pg_assert_same(array(), pg_explorer_catalog_product_paste_undo('cut', 9, 7, 7, true), 'a cut into its own group');
}

// Undo of a move also gives back what the old group's listing held: its
// place, the featured mark with its order, and the New on Date.
function test_catalog_product_paste_undo_keeps_the_listing()
{
	$listing = array('sort_order' => 3, 'featured' => 1, 'featured_sort_order' => 2, 'new_date' => '2026-12-01');
	$steps = pg_explorer_catalog_product_paste_undo('cut', 9, 5, 7, false, $listing);

	pg_assert_same(array('kind' => 'product', 'id' => 9, 'listing' => $listing), $steps[0]['items'][0], 'the step carries it');
	pg_assert_same($listing, pg_explorer_catalog_paste_listing(json_decode(json_encode($steps[0]['items'][0]), true)), 'and the paste reads it back');

	pg_assert_same(null, pg_explorer_catalog_paste_listing(array('kind' => 'product', 'id' => 9)), 'an ordinary paste names no place');
	pg_assert_same(null, pg_explorer_catalog_paste_listing(array('listing' => 'x')), 'not a list');
	pg_assert_same(null, pg_explorer_catalog_paste_listing(array('listing' => array())), 'the old group did not list it');
	pg_assert_same(array('sort_order' => 0, 'featured' => 1, 'featured_sort_order' => 0, 'new_date' => '0000-00-00'),
		pg_explorer_catalog_paste_listing(array('listing' => array('sort_order' => array(1), 'featured' => '5', 'featured_sort_order' => null, 'new_date' => "2026-13-45' OR 1"))), 'anything else is held to the columns');
}

// The search pages rebuilt after a paste cover the target, every group pasted
// and, for a cut of products, the group they were taken out of.
function test_catalog_paste_cloud_groups()
{
	$products = array(array('kind' => 'product', 'id' => 9), array('kind' => 'group', 'id' => 4));

	pg_assert_same(array(7, 4, 5), pg_explorer_catalog_paste_cloud_groups($products, 7, 5, 'cut'), 'a cut of products');
	pg_assert_same(array(7, 4), pg_explorer_catalog_paste_cloud_groups($products, 7, 5, 'copy'), 'a copy takes nothing out');
	pg_assert_same(array(7, 4), pg_explorer_catalog_paste_cloud_groups(array(array('kind' => 'group', 'id' => 4)), 7, 5, 'cut'), 'a cut of groups only');
	pg_assert_same(array(7), pg_explorer_catalog_paste_cloud_groups($products = array(array('kind' => 'product', 'id' => 9)), 7, 0, 'cut'), 'a cut from All Products');
}

// Taking a product out of a group rebuilds the search pages that cover the
// group, as a paste does.
function test_catalog_membership_remove_rebuilds_search_pages()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_catalog.php');
	$start = strpos($source, 'function pg_explorer_handle_catalog_membership_remove(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	$pages = strpos($body, 'pg_catalog_search_pages_for_groups(array($group_id))');
	pg_assert_true($pages !== false, 'the pages are read');
	pg_assert_true($pages < strpos($body, 'DELETE FROM products_groups_xref'), 'before the listing goes');
	pg_assert_contains('pg_catalog_rebuild_search_tag_clouds(', $body, 'and rebuilt');
}

// Publish and Unpublish of a product keep the tag cloud in step, as the
// group switch does: an unpublished product's keywords leave the cloud.
function test_catalog_enable_syncs_tag_cloud_keywords()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_catalog.php');
	$start = strpos($source, 'function pg_explorer_handle_catalog_enable(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_contains('SELECT id, name, short_description, enabled, keywords FROM products', $body, 'the state and keywords are read first');
	pg_assert_contains("pg_pb_sync_tag_cloud_keywords(\$item_id, \$product['keywords'], (\$enabled == '1'));", $body, 'the cloud follows');
	pg_assert_contains("if ((string) \$product['enabled'] !== \$enabled) {", $body, 'only when the state changes');
}

// A group restored from the bin gets a fresh SEO score: the full refresh
// scored it while it was switched off, as a restored product does.
function test_catalog_group_restore_marks_seo_stale()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_catalog.php');
	$start = strpos($source, 'function pg_explorer_handle_catalog_restore(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	pg_assert_contains("UPDATE product_groups\n                SET recycled = '0',\n                    enabled = recycled_enabled,\n                    seo_analysis_current = '0',\n                    timestamp = UNIX_TIMESTAMP()\n                WHERE id IN (", $body, 'the restored groups are marked');
}

// A paste lists only a product that is still in the shop: one deleted or
// binned since it was cut or copied is skipped, not listed in the target.
function test_catalog_paste_skips_a_product_not_live()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/explorer/handle_catalog.php');
	$start = strpos($source, 'function pg_explorer_handle_catalog_paste(');
	$body = substr($source, $start, strpos($source, "\n}\n", $start) - $start);

	$live = strpos($body, "db_value(\"SELECT COUNT(*) FROM products WHERE id = '\" . e(\$item_id) . \"'\" . pg_catalog_live_filter('products'))");
	pg_assert_true($live !== false, 'the product is looked up');
	pg_assert_true($live < strpos($body, 'DELETE FROM products_groups_xref'), 'before its listing moves');
}
