<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_product_store_name() in includes/fn/widgets_catalog.php and
 * its readers: a product saved with only its Product ID / SKU keeps a name
 * on cards, cart and order lines, the wishlist and the order form.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_product_store_name_cart_and_order_lines()
{
	$item = array('item_id' => 3, 'id' => 3, 'name' => 'TS-01', 'short_description' => '', 'qty' => 1, 'unit_price' => '5', 'line_total' => '5', 'image' => '', 'url' => '', 'remove_url' => '');
	$cart = pg_sw_list_cart_rows(array($item))['cart.items'][0][0];
	pg_assert_same('TS-01', $cart['__item_short_description'], 'cart line');
	pg_assert_same('TS-01', $cart['__item_image_alt'], 'cart picture');
	pg_assert_same('TS-01', pg_sw_list_order_item_row($item)['__item_short_description'], 'order line');

	$item['short_description'] = 'Blue shirt';
	pg_assert_same('Blue shirt', pg_sw_list_cart_rows(array($item))['cart.items'][0][0]['__item_short_description'], 'a named product keeps its name');
	pg_assert_same('Blue shirt', pg_sw_list_order_item_row($item)['__item_short_description']);
}

// The Order View widget's own line loop, whose rows are read in the renderer.
function test_product_store_name_order_view_line()
{
	pg_assert_contains("=> pg_product_store_name(\$r['short_description'], \$r['product_name'])", pg_test_function_source('_render_system_widget_order_view'));
}

function test_product_store_name_related_and_bundle_rows()
{
	$related = pg_sw_list_product_related_rows(array(array('id' => 4, 'name' => 'TS-01', 'short_description' => '')));
	pg_assert_same('TS-01', $related[0]['__related_short_description']);
	$bundle = pg_sw_list_product_bundle_rows(array(array('product_id' => 4, 'name' => 'TS-01', 'short_description' => null)), '');
	pg_assert_same('TS-01', $bundle[0]['__bundle_item_short_description']);
}

function test_product_store_name_wishlist_row()
{
	$row = array('id' => 4, 'name' => 'TS-01', 'short_description' => '', 'address_name' => '', 'image_name' => '', 'price' => 500,
		'inventory' => 0, 'inventory_quantity' => 0, 'backorder' => 0, 'added_at' => 0);
	pg_assert_same('TS-01', pg_wishlist_widget_row_values($row, array('currency_symbol' => '$'))['__short_description']);
}

function test_product_store_name_rule()
{
	pg_assert_same('Blue shirt', pg_product_store_name('Blue shirt', 'TS-01'));
	pg_assert_same('TS-01', pg_product_store_name(null, 'TS-01'), 'never filled in');
	pg_assert_same('TS-01', pg_product_store_name('  ', 'TS-01'), 'only spaces');
	pg_assert_same('0', pg_product_store_name('0', 'TS-01'), 'a name of one zero is a name');
}

// The classic catalogue and order form read their rows from the database, so
// the source is read: every list of cards names its items first.
function test_product_store_name_classic_pages()
{
	$catalog = file_get_contents(PG_FUNCTIONS_DIR . '/get_catalog.php');
	pg_assert_same(4, substr_count($catalog, "['short_description'] = pg_product_store_name("), 'featured, new, listed and custom layout items');
	pg_assert_contains("['short_description'] = pg_product_store_name(", file_get_contents(PG_FUNCTIONS_DIR . '/get_order_form.php'));
	pg_assert_contains("trim((string) \$product['name'])", pg_test_function_source('pg_sw_page_item'), 'the page title');
}

// The classic product page: the heading, the picture's alternative text and
// each product of the order form. The script that follows the options picked
// gets the products' own names, so one without a name keeps the group's.
function test_product_store_name_classic_product_page()
{
	$page = file_get_contents(PG_FUNCTIONS_DIR . '/get_catalog_detail.php');
	pg_assert_contains('$item[\'short_description\'] = pg_product_store_name($row[\'short_description\'], $row[\'name\']);', $page, 'the heading and the picture');
	pg_assert_same(2, preg_match_all('/"SELECT\s+(?:id,\s+)?(?:parent_id,\s+)?name,\s+image_name,\s+short_description,/', $page), 'the group and the product are read with their name');
	pg_assert_same(2, substr_count($page, 'h(pg_tr_data_text(pg_product_store_name($product[\'short_description\'], $product[\'name\']))) . ($product[\'amount_asked\'] ? \'\' : \' (\''), 'the lists of both layouts');
	pg_assert_false(strpos($page, 'h($product[\'short_description\'])') !== false, 'no list prints the bare field');
	pg_assert_same(2, substr_count($page, '$product_for_js[\'short_description\'] = $product[\'short_description\'];'));
}

// The site search names its products and groups once, before either layout
// draws them.
function test_product_store_name_site_search()
{
	$page = file_get_contents(PG_FUNCTIONS_DIR . '/get_search_results.php');
	$found = strpos($page, '$catalog_items = get_catalog_search_results(');
	$named = strpos($page, '$catalog_items[$key][\'short_description\'] = pg_product_store_name($item[\'short_description\'], $item[\'name\']);');
	pg_assert_true($found !== false && $named !== false, 'the results are named');
	pg_assert_true($found < $named && $named < strpos($page, 'if ($layout_type == \'system\')'), 'before the layouts');
}

// The checkout's refusal and the panel's pickers name a product by both its
// boxes; a missing one leaves no dash or empty brackets behind.
function test_product_pair_name()
{
	pg_assert_same('TS-01 - Blue shirt', pg_product_pair_name('TS-01', 'Blue shirt'));
	pg_assert_same('TS-01', pg_product_pair_name('TS-01', ''));
	pg_assert_same('TS-01', pg_product_pair_name('TS-01', null));
	pg_assert_same('Blue shirt', pg_product_pair_name(' ', 'Blue shirt'));
	pg_assert_same('0 - 0', pg_product_pair_name('0', '0'), 'a zero is a name');

	// Express Order and the shipping methods name a refused product through
	// pg_shipping_refused_names().
	foreach (array(
		'express_order.php' => 'pg_shipping_refused_names(',
		'shipping.php' => 'pg_shipping_refused_names(',
		'includes/fn/shipping_forced_methods.php' => 'pg_product_pair_name(',
		'edit_featured_and_new_items.php' => 'pg_product_pair_name(',
		'add_cart_quote.php' => 'pg_product_pair_name(',
	) as $file => $call) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains($call, $source, $file);
		pg_assert_false(strpos($source, "' - ' . \$item['short_description']") !== false, $file . ' joins no empty name');
	}
}

// The product select lists of the forms and the sold out notice name a
// product the same way: no "SKU - " for one without a short description.
function test_product_pair_name_in_select_lists_and_sold_out_notices()
{
	$forms = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/forms.php');
	$stock = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_restore_stock.php');
	$pair = "pg_product_pair_name(\$row['name'], \$row['short_description'])";

	$choice = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/product_choice_search.php');
	pg_assert_same(1, substr_count($forms, 'h(' . $pair . ')'), 'select_product(), escaped');
	pg_assert_same(1, substr_count($choice, 'h(' . $pair . ')'), 'get_product_options() and the product search, escaped');
	pg_assert_contains('pg_product_choice_label($row, ', $forms, 'get_product_options() takes that label');
	pg_assert_contains("=> " . $pair, $stock, 'the sold out notice');

	foreach (array('forms.php' => $forms, 'product_choice_search.php' => $choice, 'order_restore_stock.php' => $stock) as $file => $source) {
		pg_assert_same(0, preg_match("/' - ' \\. (h\\()?\\\$row\\['short_description'\\]/", $source), $file . ' joins no empty name');
	}
}

// The quick add list of the classic cart and Express Order, in the system and
// the custom layout: a product with only its SKU is named by it alone.
function test_product_pair_name_in_the_classic_quick_add_lists()
{
	foreach (array('get_shopping_cart.php', 'get_express_order.php') as $file) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains('$output_label = h(pg_product_pair_name($name, pg_tr_data_text((string) $short_description))) . $output_price;', $source, $file . ', system layout');
		pg_assert_contains("\$output_label = h(pg_product_pair_name(\$product['name'], pg_tr_data_text((string) \$product['short_description']))) . \$output_price;", $source, $file . ', custom layout');
		pg_assert_same(0, preg_match("/\\\$output_name = h\\([^;]*' - ';/", $source), $file . ' joins no empty name');
	}
}

// A quick add option of the cart widget: a name with quotes or markup is
// escaped once, a product without a name box has no dash.
function test_product_pair_name_in_the_widget_quick_add_option()
{
	$text = function ($name, $short) {
		$html = pg_cart_quick_add_option_html(5, pg_product_pair_name($name, $short) . ' ($25.00)', 'quantity', 0, 1, true);

		return substr($html, strpos($html, '>') + 1, -strlen('</option>'));
	};
	pg_assert_same('ONLYSKU ($25.00)', $text('ONLYSKU', ''));
	pg_assert_same('Only &quot;name&quot; &lt;b&gt; ($25.00)', $text('', 'Only "name" <b>'));
	pg_assert_same('SKU-1 - Mug &amp; cup ($25.00)', $text('SKU-1', 'Mug & cup'));
	pg_assert_same('', pg_product_pair_name('', null));
}
