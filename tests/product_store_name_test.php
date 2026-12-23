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

// The checkout's refusal and the panel's pickers name a product by both its
// boxes; a missing one leaves no dash or empty brackets behind.
function test_product_pair_name()
{
	pg_assert_same('TS-01 - Blue shirt', pg_product_pair_name('TS-01', 'Blue shirt'));
	pg_assert_same('TS-01', pg_product_pair_name('TS-01', ''));
	pg_assert_same('TS-01', pg_product_pair_name('TS-01', null));
	pg_assert_same('Blue shirt', pg_product_pair_name(' ', 'Blue shirt'));
	pg_assert_same('0 - 0', pg_product_pair_name('0', '0'), 'a zero is a name');

	foreach (array('express_order.php', 'shipping.php', 'edit_featured_and_new_items.php', 'add_cart_quote.php') as $file) {
		$source = file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_contains('pg_product_pair_name(', $source, $file);
		pg_assert_false(strpos($source, "' - ' . \$item['short_description']") !== false, $file . ' joins no empty name');
	}
}
