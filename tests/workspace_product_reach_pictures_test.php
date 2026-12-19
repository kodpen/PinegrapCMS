<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how the Workspace's product change reads a product's pictures
 * (ws_pr_record(), includes/workspace/product_reach.php): through the shared
 * reader the product screens use, and no read of products_images_xref orders
 * by a column the table does not have.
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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/product_reach.php');

/**
 * The columns of products_images_xref as the install schema creates them.
 *
 * @return string[]
 */
function workspace_product_reach_pictures_test_columns()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/migrations/legacy.php');

	pg_assert_true((bool) preg_match('/CREATE TABLE products_images_xref\s*\((.*?)\)"/s', $source, $match), 'the install schema creates products_images_xref');
	preg_match_all('/^\s*([a-z_]+)\s+(?:INT|VARCHAR)/mi', $match[1], $columns);

	return $columns[1];
}

function test_workspace_product_reach_pictures_install_columns()
{
	pg_assert_same(array('product', 'file_name'), workspace_product_reach_pictures_test_columns(), 'columns');
}

function test_workspace_product_reach_pictures_use_the_shared_reader()
{
	$source = pg_test_function_source('ws_pr_record');

	pg_assert_true(strpos($source, 'pg_product_more_images(') !== false, 'ws_pr_record() reads the pictures with pg_product_more_images()');
	pg_assert_true(strpos($source, 'products_images_xref') === false, 'ws_pr_record() runs no query of its own on products_images_xref');
}

function test_workspace_product_reach_pictures_no_order_by_a_missing_column()
{
	$columns = workspace_product_reach_pictures_test_columns();
	$bad = array();
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(PG_FUNCTIONS_DIR, FilesystemIterator::SKIP_DOTS));

	foreach ($files as $file) {
		if (substr($file->getFilename(), -4) !== '.php') {
			continue;
		}

		$code = file_get_contents($file->getPathname());

		if (strpos($code, 'products_images_xref') === false) {
			continue;
		}

		// A query on the table up to the quote that closes it, across the
		// values concatenated into it.
		preg_match_all('/FROM\s+products_images_xref\b.*?"\s*[),;]/is', $code, $queries);

		foreach ($queries[0] as $query) {
			if (!preg_match('/ORDER\s+BY\s+([a-z_.,\s]+?)\s*(?:LIMIT\b|")/is', $query, $order)) {
				continue;
			}

			foreach (explode(',', $order[1]) as $term) {
				$column = preg_replace('/^products_images_xref\./i', '', strtolower(trim(preg_replace('/\s+(ASC|DESC)\s*$/i', '', trim($term)))));

				if (!in_array($column, $columns, true)) {
					$bad[] = substr($file->getPathname(), strlen(PG_FUNCTIONS_DIR) + 1) . ': ' . $column;
				}
			}
		}
	}

	pg_assert_same(array(), $bad, 'ORDER BY columns of products_images_xref');
}
