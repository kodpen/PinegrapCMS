<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Catalog Manager's Publish/Unpublish of a product group
 * (pg_explorer_handle_catalog_enable()): a group goes through
 * update_product_group_status(), the Enabled switch of Edit Product Group,
 * so its subgroups and products follow with the SEO stale mark, the tag
 * cloud and the marketplace send, the Recycle Bin stays out, and a
 * selection that holds a group and its own members is written once.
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

function catalog_enable_group_cascade_test_body($relative, $name)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $relative);
	$start = strpos($source, 'function ' . $name . '(');

	if ($start === false) {
		return '';
	}

	$next = strpos($source, "\nfunction ", $start + 1);

	return preg_replace('/\s+/', ' ', ($next === false) ? substr($source, $start) : substr($source, $start, $next - $start));
}

function catalog_enable_group_cascade_test_map()
{
	// 1 > 2 > 3, 1 > 4, and 9 on its own.
	return array(
		1 => array('id' => 1, 'parent_id' => 0, 'name' => 'Shoes'),
		2 => array('id' => 2, 'parent_id' => 1, 'name' => 'Boots'),
		3 => array('id' => 3, 'parent_id' => 2, 'name' => 'Boot variants'),
		4 => array('id' => 4, 'parent_id' => 1, 'name' => 'Sandals'),
		9 => array('id' => 9, 'parent_id' => 0, 'name' => 'Hats'));
}

// A group whose own parent (or any group above it) is in the selection is
// left to that group's cascade, so it is written once.
function test_catalog_enable_top_groups_drop_selected_members()
{
	$map = catalog_enable_group_cascade_test_map();

	pg_assert_same(array(1, 9), pg_explorer_catalog_enable_top_groups(array(3, 1, 9, 2), $map));
	pg_assert_same(array(2, 4), pg_explorer_catalog_enable_top_groups(array(2, 3, 4), $map));
}

// A group outside the live map (binned or gone) and a repeated id are left out.
function test_catalog_enable_top_groups_skip_unknown_and_repeats()
{
	$map = catalog_enable_group_cascade_test_map();

	pg_assert_same(array(9), pg_explorer_catalog_enable_top_groups(array(9, 9, 77, 0), $map));
	pg_assert_same(array(), pg_explorer_catalog_enable_top_groups(array(), $map));
}

// Unpublish and Publish of a group go through the Edit Product Group switch,
// with the status the request asks for and the operator who asked.
function test_catalog_enable_group_goes_through_status_switch()
{
	$body = catalog_enable_group_cascade_test_body('includes/explorer/handle_catalog.php', 'pg_explorer_handle_catalog_enable');

	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/update_product_group_status.php')", $body);
	pg_assert_contains("update_product_group_status(array( 'id' => \$group_id, 'status' => (\$enabled == '1') ? 'enabled' : 'disabled', 'user' => (int) \$user['id'], 'alone' => \$exact))", $body);
	pg_assert_contains('pg_explorer_catalog_enable_top_groups(', $body);
	pg_assert_true(strpos($body, 'UPDATE product_groups') === false, 'no own write of a group row');
}

// The switch it goes through switches the subgroups and products, marks the
// SEO stale, syncs the tag cloud and queues the marketplace send, and leaves
// a binned group or product as it is.
function test_catalog_enable_status_switch_cascades_and_skips_the_bin()
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/update_product_group_status.php');

	pg_assert_contains("get_product_groups(array('id' => \$id, 'live' => true))", $source);
	pg_assert_contains("pg_catalog_bin_live_sql('products')", $source);
	pg_assert_contains('pg_marketplace_product_changed((int) $product[\'id\'])', $source);
	pg_assert_contains('pg_tag_cloud_follow_products(', $source);
}

// A selected product the group's cascade already wrote is not written again;
// one outside it keeps its own write, with its own marketplace send.
function test_catalog_enable_product_written_once()
{
	$body = catalog_enable_group_cascade_test_body('includes/explorer/handle_catalog.php', 'pg_explorer_handle_catalog_enable');

	$cascade = strpos($body, 'update_product_group_status(');
	$skip = strpos($body, 'isset($written_products[$item_id])');
	$product = strpos($body, 'UPDATE products');

	pg_assert_true($cascade !== false && $skip !== false && $product !== false, 'cascade, skip and product write found');
	pg_assert_true($cascade < $skip && $skip < $product, 'groups first, then products not yet written');
	pg_assert_contains("\$written_products[(int) \$written['id']] = true;", $body);
	pg_assert_contains('pg_marketplace_product_changed($item_id);', $body);
}
