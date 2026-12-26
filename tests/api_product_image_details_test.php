<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the details of a product's pictures on the external API: the
 * list beside images (address, alt text, place) and what
 * POST /products/{id}/image-details reads of a request. And for a change of
 * images in the Workspace: its Undo brings the texts back with the pictures.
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

require_once(__DIR__ . '/helpers/source_reader.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/schema.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/resources/product_image_details.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bootstrap.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/agent_tiers.php');

function test_api_product_image_details_list()
{
	$details = api_product_image_details(array(
		'front.jpg' => 'https://shop.example/front.jpg',
		'Yan Görünüş.jpg' => 'https://shop.example/Yan%20G%C3%B6r%C3%BCn%C3%BC%C5%9F.jpg',
	), array('yan görünüş.jpg' => 'From the side'));

	pg_assert_same(array(
		array('url' => 'https://shop.example/front.jpg', 'alt' => '', 'position' => 1),
		array('url' => 'https://shop.example/Yan%20G%C3%B6r%C3%BCn%C3%BC%C5%9F.jpg', 'alt' => 'From the side', 'position' => 2),
	), $details, 'in the order of images, by the same addresses');
	pg_assert_same(array(array('url' => 'string', 'alt' => 'string', 'position' => 'integer')), api_product_schema()['image_details'] ?? null);
	pg_assert_same('string[]', api_product_schema()['images'], 'images stays as it was');
}

function test_api_product_image_details_read()
{
	$names = array('front.jpg', 'Side View.jpg', 'https://cdn.example.com/a b.jpg');
	$read = function ($entries) use ($names) {
		return api_product_image_details_read($entries, $names, 'https://shop.example/');
	};

	pg_assert_same(array('alts' => array('front.jpg' => 'A lamp', 'Side View.jpg' => '', 'https://cdn.example.com/a b.jpg' => 'Box'), 'problem' => '', 'at' => 0), $read(array(
		array('url' => 'https://shop.example/front.jpg', 'alt' => 'A lamp', 'position' => 1),
		array('url' => 'https://shop.example/Side%20View.jpg', 'alt' => null),
		array('url' => 'https://cdn.example.com/a%20b.jpg', 'alt' => 'Box'),
	)), 'the addresses images gives, as they were read');
	pg_assert_same(array('Side View.jpg' => 'x'), $read(array(array('url' => 'side view.jpg', 'alt' => 'x')))['alts'], 'a file name');
	pg_assert_same(array('unknown', 1), array_values(array_slice($read(array(array('url' => 'front.jpg', 'alt' => 'x'), array('url' => 'other.jpg', 'alt' => 'x'))), 1)), 'no picture of this product');
	pg_assert_same('unknown', $read(array(array('url' => '', 'alt' => 'x')))['problem']);
	pg_assert_same('unknown', $read(array(array('url' => array('front.jpg'), 'alt' => 'x')))['problem']);
	pg_assert_same('text', $read(array(array('url' => 'front.jpg')))['problem'], 'no text named: nothing is guessed');
	pg_assert_same('text', $read(array(array('url' => 'front.jpg', 'alt' => array('x'))))['problem']);
	pg_assert_same('', $read(array(array('url' => 'front.jpg', 'alt' => str_repeat('ş', 255))))['problem']);
	pg_assert_same('text', $read(array(array('url' => 'front.jpg', 'alt' => str_repeat('ş', 256))))['problem'], 'never cut in silence');
}

function test_api_product_image_details_route()
{
	$route = null;

	foreach (api_schema() as $row) {
		$route = ($row['id'] === 'products.image_details') ? $row : $route;
	}

	pg_assert_same(array('POST', '/products/{id}/image-details', 'products:write', 'Product', true), array($route['method'], $route['path'], $route['scope'], $route['returns'], $route['dry_run']));

	$source = pg_test_function_source('api_products_image_details');
	pg_assert_true(strpos($source, 'api_catalog_row_binned(') < strpos($source, 'api_dry_run_stop('), 'refused in the Recycle Bin, a dry run too');
	pg_assert_true(strpos($source, 'api_dry_run_stop(') < strpos($source, 'pg_product_images_write('), 'a dry run writes nothing');
}

// What a change of images takes off a product goes back with its Undo.
function test_workspace_product_images_undo_brings_the_texts_back()
{
	pg_assert_same(array('side.jpg' => 'Side'), ws_pr_alts_taken(array('front.jpg' => 'Front', 'side.jpg' => 'Side'), array('FRONT.jpg', 'new.jpg')));

	$row = array('record_type' => 'product', 'action' => 'update', 'record_id' => 5, 'fields' => json_encode(array(
		array('name' => 'images', 'from' => array('front.jpg', 'side.jpg'), 'to' => array('front.jpg'), 'alts_was' => array('side.jpg' => 'Side')))));
	$types = array('product' => array('actions' => array('update'), 'fields' => array('images' => array('images', array(30, 100), 'Pictures', '__images'))));

	pg_assert_same(array('side.jpg' => 'Side'), ws_pr_alts_back(json_decode($row['fields'], true)));
	pg_assert_same(null, ws_pr_alts_back(array(array('name' => 'images', 'from' => array(), 'to' => array()))), 'a change from before they were kept');
	pg_assert_same(null, ws_pr_alts_back(array(array('name' => 'images', 'alts_was' => 'x'))));

	pg_assert_contains('ws_pr_alts_keep(', pg_test_function_source('ws_change_apply'), 'kept with the change');
	pg_assert_contains('$values = array_diff_key($values, $alts_back);', pg_test_function_source('ws_change_write_product'), 'it is no column of the product');
	pg_assert_contains("\$values['__alts_back'] = ", pg_test_function_source('ws_agent_change_undo'), 'and given to the writer');
}
