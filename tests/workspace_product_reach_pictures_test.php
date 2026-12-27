<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for how the Workspace's product change reads a product's pictures
 * (ws_pr_record(), includes/workspace/product_reach.php): through the shared
 * reader the product screens use.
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

function test_workspace_product_reach_pictures_use_the_shared_reader()
{
	$source = pg_test_function_source('ws_pr_record');

	pg_assert_true(strpos($source, 'pg_product_more_images(') !== false, 'ws_pr_record() reads the pictures with pg_product_more_images()');
	pg_assert_true(strpos($source, 'products_images_xref') === false, 'ws_pr_record() runs no query of its own on products_images_xref');
}
