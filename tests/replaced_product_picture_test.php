<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A product's picture replaced under its name shows at once where a script
 * or a panel list draws it: the pictures a picked variant brings (the page's
 * payload, the get_product answer) and the panel's thumbnails carry the
 * file's change time (pg_file_page_address(), includes/fn/output.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// pg_asset_path() looks in the files folder first.
if (!defined('FILE_DIRECTORY_PATH')) {
	define('FILE_DIRECTORY_PATH', PG_FUNCTIONS_DIR . '/data/files');
}

// The file only defines the panel actions; its gate is the dispatcher's.
if (!defined('PG_PANEL_ACTIONS')) {
	define('PG_PANEL_ACTIONS', true);
}
require_once(PG_FUNCTIONS_DIR . '/includes/panel/search.php');

// A picture of the software itself, as a name under the site's root.
function replaced_product_picture_name()
{
	$found = glob(PG_FUNCTIONS_DIR . '/assets/images/*.png');

	return array(basename(PG_FUNCTIONS_DIR) . '/assets/images/' . basename($found[0]), '?v=' . filemtime($found[0]));
}

function test_replaced_product_picture_address()
{
	list($name, $stamp) = replaced_product_picture_name();

	pg_assert_same('/' . $name . $stamp, pg_file_page_address($name, '/'), 'a file on this server');
	pg_assert_same('/no%20such%20file.png', pg_file_page_address('no such file.png', '/'), 'a file that is not here stays bare');
	pg_assert_same('', pg_file_page_address('', '/'), 'no picture');
}

function test_replaced_product_picture_in_the_variant_payload()
{
	list($name, $stamp) = replaced_product_picture_name();
	$url = '/' . $name;

	$products = _civ_variant_pictures_stamped(array(7 => array(
		'id' => 7, 'image_url' => $url, 'thumbnail_url' => $url, 'gallery' => array($url, 'https://images.example.org/b.png'), 'price' => '1.00',
	), 8 => array('id' => 8, 'image_url' => '', 'thumbnail_url' => '', 'gallery' => array())));

	pg_assert_same($url . $stamp, $products[7]['image_url'], 'the main picture');
	pg_assert_same($url . $stamp, $products[7]['thumbnail_url'], 'the thumbnail');
	pg_assert_same(array($url . $stamp, 'https://images.example.org/b.png'), $products[7]['gallery'], 'the gallery');
	pg_assert_same('1.00', $products[7]['price'], 'the rest stays');
	pg_assert_same('', $products[8]['image_url'], 'a product without a picture');
}

function test_replaced_product_picture_doors_use_the_address()
{
	foreach (array(
		'includes/fn/widgets_catalog.php' => 'array_values(_civ_variant_pictures_stamped($vproducts))',
		'includes/panel/commerce.php'     => "\$product['image_url']       = pg_file_page_address(\$_pg_main);",
	) as $file => $code) {
		pg_assert_contains($code, (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}

function test_replaced_picture_panel_thumbnails_use_the_address()
{
	list($name, $stamp) = replaced_product_picture_name();

	$items = pg_picker_product_items(array(array('id' => 1, 'name' => 'A', 'short_description' => 'A', 'enabled' => 1, 'image_name' => $name)));
	pg_assert_contains(ltrim($stamp, '?'), json_encode($items), 'the product picker');
	pg_assert_contains(ltrim($stamp, '?'), (string) pg_panel_search_picture($name), 'the panel search');

	foreach (array('pick_wave.php', 'marketplace_products.php', 'includes/fn/design_file_list_edit.php', 'includes/fn/ws_task_files.php') as $file) {
		pg_assert_contains('pg_file_page_address(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file), $file);
	}
}
