<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for what follows a product group's change made in the panel
 * (includes/fn/product_group_changes.php): a product put in or taken out of
 * a group, and a group moved under another one, are sent to the marketplaces
 * again, because a category's price rule may now give another price.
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

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/product_group_changes.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_group_changes.php');
}

function pg_test_group_changes_body($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . $file);
	$start = strpos($source, 'function ' . $function . '(');

	return ($start === false) ? '' : substr($source, $start, strpos($source, "\n}\n", $start) - $start);
}

function test_product_group_tree_ids()
{
	$parents = array(1 => 0, 2 => 1, 3 => 2, 4 => 2, 5 => 1);

	pg_assert_same(array(2, 3, 4), pg_product_group_tree_ids(array(2), $parents), 'the group and what is under it');
	pg_assert_same(array(3, 2, 4), pg_product_group_tree_ids(array(3, 2), $parents), 'each group once');
	pg_assert_same(array(), pg_product_group_tree_ids(array(0), $parents), 'no group is not every group');
	pg_assert_same(array(6, 7), pg_product_group_tree_ids(array(6), array(6 => 7, 7 => 6)), 'a ring ends');
}

function test_catalog_moves_reach_the_marketplaces()
{
	$paste = pg_test_group_changes_body('/includes/explorer/handle_catalog.php', 'pg_explorer_handle_catalog_paste');
	pg_assert_contains('pg_product_groups_moved_prices($moved_groups)', $paste, 'a moved group');
	pg_assert_contains('pg_marketplace_products_changed($moved_products)', $paste, 'a moved product');

	$remove = pg_test_group_changes_body('/includes/explorer/handle_catalog.php', 'pg_explorer_handle_catalog_membership_remove');
	pg_assert_contains('pg_marketplace_products_changed(array($product_id))', $remove, 'a product taken out');

	$bulk = pg_test_group_changes_body('/includes/explorer/handle_products_bulk.php', 'pg_explorer_handle_products_bulk_edit');
	pg_assert_contains("|| (\$bulk_tax_sql !== '') || \$group_changed)", $bulk, 'a bulk change of group');
	pg_assert_contains('$group_changed = false;', $bulk, 'for this product alone');

	$edit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_product_group.php');
	pg_assert_contains('pg_product_groups_moved_prices(array($id))', $edit, 'Edit Product Group, another parent');
	pg_assert_contains('pg_marketplace_products_changed(array_merge(array_diff($members_after, $members_before), array_diff($members_before, $members_after)))', $edit, 'and its products');
}

// A move, a rename or a change of products made in the panel moves the
// group's timestamp (GET /product-groups?updated_since) and is announced.
function test_catalog_group_changes_are_told()
{
	$paste = pg_test_group_changes_body('/includes/explorer/handle_catalog.php', 'pg_explorer_handle_catalog_paste');
	pg_assert_contains("lang(array('string' => 'The product group, {var:1}, was moved into the product group, {var:2}.'", $paste, 'the Site Log names the move');
	pg_assert_contains("lang(array('string' => 'The products of the product group, {var:1}, were changed.'", $paste, 'and whose products changed');
	pg_assert_contains("pg_product_groups_changed(array_merge(\$moved_groups, \$listing_groups), \$user['id']);", $paste, 'the groups are announced');

	$rename = pg_test_group_changes_body('/includes/explorer/handle_catalog.php', 'pg_explorer_handle_catalog_rename');
	pg_assert_contains("lang(array('string' => '{var:1} was renamed to {var:2}'", $rename, 'the Site Log names the rename');
	pg_assert_contains("pg_product_groups_changed(array(\$item_id), \$user['id']);", $rename, 'a renamed group');

	$remove = pg_test_group_changes_body('/includes/explorer/handle_catalog.php', 'pg_explorer_handle_catalog_membership_remove');
	pg_assert_contains("pg_product_groups_changed(array(\$group_id), \$user['id']);", $remove, 'a product taken out');

	$bulk = pg_test_group_changes_body('/includes/explorer/handle_products_bulk.php', 'pg_explorer_handle_products_bulk_edit');
	pg_assert_contains("pg_product_groups_changed(array_keys(\$changed_groups), \$user['id']);", $bulk, 'a bulk change of group');

	$edit = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/edit_product_group.php');
	pg_assert_contains("pg_product_groups_changed(array(\$id), \$user['id']);", $edit, 'Edit Product Group');
}

// A bulk change of group lets the tag clouds of the search pages follow the
// products once all of them are written.
function test_bulk_group_change_lets_tag_clouds_follow()
{
	$bulk = pg_test_group_changes_body('/includes/explorer/handle_products_bulk.php', 'pg_explorer_handle_products_bulk_edit');
	$follow = strpos($bulk, 'pg_tag_cloud_follow_products($cloud_product_ids);');

	pg_assert_contains("if (\$group_changed) {\n            \$cloud_product_ids[] = (int) \$product_id;", $bulk, 'a product whose groups changed is noted');
	pg_assert_true(($follow !== false) && ($follow > strrpos($bulk, 'DELETE FROM products_groups_xref')), 'after the last write');
}
