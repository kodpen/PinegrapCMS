<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a product on sale without a picture of its own
 * (includes/fn/product_own_picture.php): the condition the products list's
 * view and the warnings share, the view, and what the Workspace's quick
 * create and change cards say.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_API_PANEL')) {
	define('PG_API_PANEL', true);
}

if (!defined('PG_INIT_LOADED')) {
	define('PG_INIT_LOADED', true);
}

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');

function test_product_no_picture_sql()
{
	$sql = pg_product_no_picture_sql();

	pg_assert_contains("products.image_name = ''", $sql, 'no main picture');
	pg_assert_contains('products.id NOT IN (SELECT products_images_xref.product', $sql, 'and none in the gallery');
	pg_assert_same(2, substr_count($sql, pg_product_placeholder_names_sql()), 'a tile is no picture, as the main one and in the gallery');
	pg_assert_contains('files.name IS NOT NULL', $sql, 'a file without a name does not empty the answer');

	// The gallery table has no index: a subquery that named the outer
	// product would read it whole for every product.
	pg_assert_same(1, substr_count($sql, 'products.id'), 'nothing correlated');
	pg_assert_false(stripos($sql, 'exists') !== false);
}

function test_product_pictures_none()
{
	pg_assert_true(pg_product_pictures_none(array()));
	pg_assert_true(pg_product_pictures_none(null));
	pg_assert_true(pg_product_pictures_none(array('', ' ')));
}

function test_product_list_no_picture_view()
{
	$filters = pg_product_list_filters();

	pg_assert_true(isset($filters['no_picture_products']), 'the view is offered');
	pg_assert_contains("products.enabled = '1'", $filters['no_picture_products']['where'], 'products on sale alone');
	pg_assert_contains(pg_product_no_picture_sql(), $filters['no_picture_products']['where'], 'the one condition');
	pg_assert_same('no_picture_products', pg_product_list_filter_name('no_picture_products'));
	pg_assert_same(
		pg_product_list_column_codes('all_products', true, true, array(1 => 'Colour', 2 => '', 3 => '', 4 => '')),
		pg_product_list_column_codes('no_picture_products', true, true, array(1 => 'Colour', 2 => '', 3 => '', 4 => '')),
		'the columns of all products');
}
