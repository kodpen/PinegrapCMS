<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the picker's product kind (includes/fn/picker_products.php): the
 * registry row, who may ask for it, an item and a stored value's state, the
 * field without Browse; the two screens that search through it, Create and
 * Edit Product Group's "Products to Include" card and Edit Featured & New
 * Items' product view, with the names each form posts.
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
require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker.php');

function picker_product_test_source($path)
{
	return (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $path);
}

function test_picker_product_kind_row()
{
	$kinds = pg_picker_kinds();

	pg_assert_true(isset($kinds['product']), 'the registry has a product kind');
	$kind = $kinds['product'];
	pg_assert_same('products', $kind['source']);
	pg_assert_same('id', $kind['value'], 'a pick stores the product id');
	pg_assert_false($kind['tree'], 'no folder tree');
	pg_assert_false($kind['upload'], 'nothing is uploaded');
	pg_assert_true(!empty($kind['commerce']), 'kept to the people who manage the catalog');
	pg_assert_same(3, $kind['role']);
	pg_assert_true(in_array('product', pg_picker_config_record_kinds(), true), 'the script knows it is a record kind');
	pg_assert_false(in_array('page', pg_picker_config_record_kinds(), true));
}

function test_picker_product_rights()
{
	pg_assert_true(pg_picker_commerce_kind('product'));
	pg_assert_false(pg_picker_commerce_kind('page'));
	pg_assert_false(pg_picker_commerce_kind('nothing'));

	// A User reaches the kind with the commerce right, never by folder rights.
	pg_assert_true(pg_picker_commerce_rights(array('role' => 3, 'manage_ecommerce' => '1')));
	pg_assert_false(pg_picker_commerce_rights(array('role' => 3, 'manage_ecommerce' => '0')));
	pg_assert_false(pg_picker_commerce_rights(array('role' => 3)));
	pg_assert_same('ok', pg_picker_access_verdict('product', 3, pg_picker_commerce_rights(array('manage_ecommerce' => 1))));
	pg_assert_same('denied', pg_picker_access_verdict('product', 3, pg_picker_commerce_rights(array('manage_ecommerce' => 0))));
	pg_assert_same('ok', pg_picker_access_verdict('product', 2, false), 'a Manager always');

	foreach (array('picker.php', 'picker_frame.php') as $file) {
		pg_assert_contains('pg_picker_role_rights($', picker_product_test_source($file), $file . ' asks the kind\'s own right');
	}
}

function test_picker_product_item_and_state()
{
	$item = pg_picker_product_item(array('id' => '42', 'name' => 'Lamp', 'short_description' => 'Brass desk lamp', 'enabled' => '0'), '/t/lamp.jpg');

	pg_assert_same(42, $item['id']);
	pg_assert_same(42, $item['value']);
	pg_assert_same('Lamp', $item['text']);
	pg_assert_same('product', $item['type']);
	pg_assert_same('Brass desk lamp · ' . lang('Disabled'), $item['detail'], 'the short description and a disabled product in words');
	pg_assert_same('/t/lamp.jpg', $item['thumb']);
	pg_assert_same('', pg_picker_product_item(array('id' => 1, 'name' => 'Cap', 'short_description' => '', 'enabled' => 1), '')['detail']);

	pg_assert_same('missing', pg_picker_product_state(null));
	pg_assert_same('binned', pg_picker_product_state(array('recycled' => '1')));
	pg_assert_same('ok', pg_picker_product_state(array('recycled' => '0')));
	pg_assert_same('ok', pg_picker_product_state(array()), 'a site before the bin column');
}

function test_picker_product_field()
{
	$kinds = pg_picker_kinds();

	$gone = pg_picker_field_view($kinds['product'], 42, null);
	pg_assert_same(array('missing', lang('Product not found'), 'bi-box-seam', 'warning'), array($gone['state'], $gone['text'], $gone['icon'], $gone['tone']), 'a product is told as a product');
	pg_assert_same(lang('This product is no longer in Products; choose another.'), $gone['note']);

	$binned = pg_picker_field_view($kinds['product'], 42, array('value' => 42, 'text' => 'Lamp', 'state' => 'binned', 'detail' => 'Brass'));
	pg_assert_same(array('Lamp', 'Brass', 'danger'), array($binned['text'], $binned['meta'], $binned['tone']));
	pg_assert_same(lang('This product is in the Recycle Bin. Restore it or choose another.'), $binned['note']);

	pg_assert_same('Brass desk lamp', pg_picker_field_meta(array('detail' => 'Brass desk lamp')), 'the detail is the line under the name');

	$html = pg_picker_field_markup('product', 'product', '', pg_picker_field_view($kinds['product'], '', null), array('browse' => false, 'value_attributes' => array('form' => 'pg_fn_product_form')));
	pg_assert_false(strpos($html, 'pg-pfield-browse') !== false, 'no Browse button without a dialog list');
	pg_assert_contains('data-pg-picker-browse="off"', $html, 'the script leaves the Browse row out');
	pg_assert_contains('<input type="hidden" name="product" value="" form="pg_fn_product_form" data-pg-picker-value/>', $html);

	pg_assert_contains('pg-pfield-browse', pg_picker_field_markup('page', 'p', '', pg_picker_field_view($kinds['page'], '', null)), 'other kinds keep Browse');

	$js = picker_product_test_source('assets/js/pg_picker.js');
	pg_assert_contains("node.getAttribute('data-pg-picker-browse') !== 'off'", $js);
	pg_assert_contains('(conf().record_kinds || [])', $js);
}

function test_picker_product_answers_are_routed()
{
	$fn = picker_product_test_source('includes/fn/picker.php');

	pg_assert_contains("require_once(PG_FUNCTIONS_DIR . '/includes/fn/picker_products.php');", $fn);
	pg_assert_contains("if (\$kinds[\$request['kind']]['source'] === 'products') {\n        return \$answer + pg_picker_product_answer(\$request, \$user);", $fn, 'every request of the kind goes to its own answer');
	pg_assert_contains("return pg_picker_product_resolve_answer(\$request, \$user);", $fn, 'the field resolves a product as a product');

	$products = picker_product_test_source('includes/fn/picker_products.php');
	pg_assert_contains("pg_catalog_bin_live_sql('products')", $products, 'a binned product is never offered');
	pg_assert_contains('pg_picker_product_matches(', $products, 'the picker\'s folded match: "isik" finds "Işık"');
}

function test_product_group_card_searches_through_the_picker()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/forms/product_group_form.php');

	pg_assert_same('', pg_product_group_form_ids_sql(array()), 'no ids');
	pg_assert_same('', pg_product_group_form_ids_sql('7'), 'not a list');
	pg_assert_same(' AND id IN (7,9)', pg_product_group_form_ids_sql(array('7', 9, '7', 0, -3, 'x', '9')), 'positive ids, each once');
	pg_assert_same(100, substr_count(pg_product_group_form_ids_sql(range(1, 300)), ',') + 1, 'at most 100 ids');
	pg_assert_false(function_exists('pg_product_group_form_search_sql'), 'the card has no search of its own');

	$html = pg_product_group_form_products_card(array(
		'table_id' => 't',
		'title' => 'Products',
		'card_class' => '',
		'image_header' => '',
		'rows' => '',
		'total_unselected' => 300,
		'loaded' => 50,
		'product_group_id' => 3));
	pg_assert_contains('kind: "product",', $html, 'the search asks the picker\'s product kind');
	pg_assert_contains('request: "search",', $html);
	pg_assert_contains('ids: ids', $html, 'the rows of what it found are drawn by id');
	pg_assert_contains('var q = fold(query);', $html, 'the rows a search brought are shown: "isik" keeps the "Işık" row');
	pg_assert_contains('.replace(/[İIı]/g, "i")', $html);
	$row_request = substr($html, strpos($html, 'action: "get_unselected_products",'), 200);
	pg_assert_false(strpos(substr($row_request, 0, strpos($row_request, '})')), 'q:') !== false, 'no text goes to the row action');

	$action = picker_product_test_source('includes/panel/commerce.php');
	$fn = substr($action, strpos($action, 'function pg_panel_get_unselected_products('));
	pg_assert_contains("\$ids_sql = pg_product_group_form_ids_sql(\$request['ids'] ?? array());", $fn);
}

function test_featured_new_product_view()
{
	pg_assert_same(0, pg_featured_new_product_id(array()));
	pg_assert_same(42, pg_featured_new_product_id(array('product' => '42')));
	pg_assert_same(0, pg_featured_new_product_id(array('product' => '4x')));
	pg_assert_same(0, pg_featured_new_product_id(array('product' => array('4'))));
	pg_assert_same(0, pg_featured_new_product_id(array('product' => '0')));

	pg_assert_same('?product=42', pg_featured_new_product_query('', 42));
	pg_assert_same('?show=new&product=42', pg_featured_new_product_query('?show=new', 42));
	pg_assert_same('?show=new', pg_featured_new_product_query('?show=new', 0));

	$items = array(
		array('type' => 'product group', 'id' => 1, 'parent_product_group_id' => 0, 'level' => 0),
		array('type' => 'product group', 'id' => 2, 'parent_product_group_id' => 1, 'level' => 1),
		array('type' => 'product', 'id' => 10, 'parent_product_group_id' => 2, 'level' => 2),
		array('type' => 'product', 'id' => 11, 'parent_product_group_id' => 2, 'level' => 2),
		array('type' => 'product group', 'id' => 3, 'parent_product_group_id' => 1, 'level' => 1),
		array('type' => 'product group', 'id' => 10, 'parent_product_group_id' => 3, 'level' => 2),
		array('type' => 'product', 'id' => 10, 'parent_product_group_id' => 10, 'level' => 3),
	);

	pg_assert_same(array(1, 2, 4, 5, 6), pg_featured_new_product_rows($items, 10), 'each of its rows with the groups above, never a group of the same id');
	pg_assert_same(array(1, 3), pg_featured_new_product_rows($items, 11));
	pg_assert_same(array(), pg_featured_new_product_rows($items, 99), 'a product in no group');
	pg_assert_same(array(), pg_featured_new_product_rows($items, 0));
}

function test_featured_new_product_field_posts_nothing_to_the_save()
{
	$source = picker_product_test_source('edit_featured_and_new_items.php');

	pg_assert_contains("pg_picker_field('product', 'product', \$product_id ?: '', array(", $source, 'the product field');
	pg_assert_contains("'value_attributes' => array('form' => 'pg_fn_product_form')", $source, 'its value belongs to a GET form of its own');
	pg_assert_contains('<form id="pg_fn_product_form" action="edit_featured_and_new_items.php" method="get" data-pg-fn-leave></form>', $source);
	pg_assert_contains("'browse' => false", $source);
	pg_assert_contains('pg_picker_script()', $source);
	pg_assert_contains("pg_featured_new_product_query(pg_featured_new_view_query(\$view), \$product_id)", $source, 'a save goes back to the product view');

	$script = picker_product_test_source('assets/js/featured_new_items.js');
	pg_assert_contains('pg_fn_product_form', $script, 'a pick opens the product view');
}
