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
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/api.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/changes.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/bulk.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/quick_edit.php');
require_once(PG_FUNCTIONS_DIR . '/includes/workspace/assistant_talk_cards.php');
require_once(PG_FUNCTIONS_DIR . '/product_builder.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_list.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');

foreach (array('PATH' => '/', 'SOFTWARE_DIRECTORY' => 'pinegrap') as $product_own_picture_test_name => $product_own_picture_test_value) {
	if (!defined($product_own_picture_test_name)) {
		define($product_own_picture_test_name, $product_own_picture_test_value);
	}
}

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

function product_own_picture_test_code($file, $function)
{
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . $file);
	$start = strpos($source, 'function ' . $function . '(');

	pg_assert_true($start !== false, $function . '() is there');

	return substr($source, $start, strpos($source, "\n}\n", $start) - $start);
}

function test_ws_picture_line_change()
{
	pg_assert_same(null, ws_picture_line_change('product', 'create', 0, array('name' => 'A', 'enabled' => false)), 'off sale: nothing is said');
	pg_assert_same(null, ws_picture_line_change('product', 'update', 4, array('price' => 100)), 'nor of a change that does not put it on sale');
	pg_assert_same(null, ws_picture_line_change('product', 'delete', 4, array('enabled' => true)));
	pg_assert_same(null, ws_picture_line_change('product_group', 'create', 0, array('enabled' => true)), 'a group is no product');

	$line = ws_picture_line_change('product', 'create', 0, array('name' => 'A', 'enabled' => true));
	pg_assert_same(ws_picture_line_new_text(), $line['text']);
	pg_assert_same('', $line['url'], 'no screen before it is made');

	$line = ws_picture_line_change('product', 'update', 4, array('enabled' => true, 'images' => array()));
	pg_assert_contains('edit_product.php?id=4#pg_pb_sec_images', $line['url'], 'the way to its Pictures card');

	$line = ws_picture_line_change('variant_set', 'create', 0, array('enabled' => true, 'variants' => array(array(), array(), array())));
	pg_assert_contains('3 of 3', $line['text'], 'the rows of a set take no pictures');
}

function test_ws_picture_line_bulk()
{
	$create = function ($rows) {
		return ws_picture_line_bulk(array('type' => 'product', 'action' => 'create', 'rows' => $rows));
	};

	pg_assert_same(null, $create(array(array('name' => 'A'), array('name' => 'B', 'enabled' => false))), 'all off sale');

	$line = $create(array(array('name' => 'A', 'enabled' => true), array('name' => 'B', 'enabled' => true, 'placeholder' => true), array('name' => 'C')));
	pg_assert_contains('2 of 2', $line['text'], 'one line, a placeholder counted as none');
	pg_assert_contains('filter=no_picture_products', $line['url'], 'the list of them');

	foreach (array(
		array('type' => 'stock', 'action' => 'update', 'field' => 'enabled', 'operation' => 'set', 'value' => true),
		array('type' => 'product', 'action' => 'delete'),
		array('type' => 'product', 'action' => 'update', 'field' => 'price', 'operation' => 'set', 'value' => 100),
		array('type' => 'product', 'action' => 'update', 'field' => 'enabled', 'operation' => 'set', 'value' => false),
		array('type' => 'product', 'action' => 'update', 'field' => 'enabled', 'operation' => 'values', 'values' => array(4 => false)),
	) as $spec) {
		pg_assert_same(null, ws_picture_line_bulk($spec), json_encode($spec));
	}

	pg_assert_same(null, ws_picture_line_many(0, 7), 'every one has a picture');
}

// The line stands beside warning, which Apply asks about first; this one is
// only said.
function test_picture_line_is_carried_to_the_cards()
{
	$map = product_own_picture_test_code('/includes/workspace/changes.php', 'ws_changes_map');
	pg_assert_contains("'picture'      => (\$pending && \$sees) ? ws_picture_line_bulk(", $map);
	pg_assert_contains("'picture'      => (\$pending && \$sees) ? ws_picture_line_change(", $map);

	$card = ws_talk_change_card(array('id' => 1, 'type' => 'product', 'action' => 'update', 'status' => 'pending', 'picture' => ws_picture_line_many(1, 2)), '');
	pg_assert_contains('1 of 2', $card['picture']['text'], 'the assistant\'s card');
	pg_assert_same('', $card['warning']);
	pg_assert_same('', $card['confirm'], 'Apply asks nothing more');
	pg_assert_same(null, ws_talk_change_card(array('id' => 1, 'type' => 'product', 'action' => 'update', 'status' => 'pending'), '')['picture']);
}

// The new product's form: no input for what the drawer cannot draw or what
// a create refuses ("set once the product is made").
function test_quick_create_leaves_out_what_a_new_product_does_not_take()
{
	pg_assert_same(ws_pr_field_names(), ws_quick_create_left_out('product'));
	pg_assert_same(array('product_ids'), ws_quick_create_left_out('product_group'));
	pg_assert_same(array(), ws_quick_create_left_out('contact'));
}
