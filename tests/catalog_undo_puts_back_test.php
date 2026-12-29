<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Undo and Redo in the Catalog Manager put back what the step changed and
 * nothing else: a figure an order or another screen moved since is refused,
 * and unpublishing a group is undone for the rows it really switched.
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

function catalog_undo_puts_back_test_source($relative)
{
	return preg_replace('/\s+/', ' ', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $relative));
}

// 10 became 50, three were sold: Undo must not write 10 over the 47.
function test_catalog_undo_enable_names_only_the_rows_it_switched()
{
	$written = array(
		array('id' => 23, 'type' => 'product_group', 'status' => 'disabled', 'changed' => true),
		array('id' => 24, 'type' => 'product_group', 'status' => 'disabled', 'changed' => false),
		array('id' => 36, 'type' => 'product', 'status' => 'disabled', 'changed' => true),
		array('id' => 37, 'type' => 'product', 'status' => 'disabled', 'changed' => false));

	pg_assert_same(array(array('kind' => 'group', 'id' => 23), array('kind' => 'product', 'id' => 36)), pg_explorer_catalog_enable_switched($written));
}

function test_catalog_undo_enable_puts_back_those_rows_alone()
{
	$screen = catalog_undo_puts_back_test_source('view_folders.php');
	$handler = catalog_undo_puts_back_test_source('includes/explorer/handle_catalog.php');
	$switch = catalog_undo_puts_back_test_source('update_product_group_status.php');

	pg_assert_contains("undo: { type: 'catalog_enable', items: switched, enabled: !enabled, exact: true }", $screen);
	pg_assert_contains("'alone' => \$exact", $handler);
	pg_assert_contains('$products = $alone ? array() : db_items(', $switch);
}
