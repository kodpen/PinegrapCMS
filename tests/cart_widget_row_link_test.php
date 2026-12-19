<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the product link of the Shopping Cart widget's own rows
 * (`__item_url`, includes/fn/widgets_cart.php) and the express order's item
 * query: a row links to the product under the detail page only when the
 * product is switched on and the site has a detail page, else to '#'.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function _cart_widget_row_link_source()
{
	return (string)file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_cart.php');
}

// The row link goes through the shared builder, never a bare address.
function test_cart_widget_row_link_uses_the_shared_builder()
{
	$source = _cart_widget_row_link_source();
	pg_assert_true(strpos($source, "pg_sw_order_item_url((string)\$r['address_name'], !empty(\$r['product_enabled']), \$detail_page_name, \$output_base)") !== false, 'row link built by pg_sw_order_item_url()');
	pg_assert_true(strpos($source, "\$detail_url = \$output_base . encode_url_path((string)\$r['address_name']);") === false, 'no bare /<address> link');
}

// Both the cart rows' query and the express order's item query read whether
// the product is switched on.
function test_cart_widget_queries_select_product_enabled()
{
	$source = _cart_widget_row_link_source();
	pg_assert_same(2, substr_count($source, 'p.enabled AS product_enabled'), 'cart rows and express order items');
}

// The builder's answers the rows rely on.
function test_cart_widget_row_link_builder_answers()
{
	pg_assert_same('/shop/linen-shirt', pg_sw_order_item_url('linen-shirt', true, 'shop', '/'), 'under the detail page');
	pg_assert_same('', pg_sw_order_item_url('linen-shirt', true, '', '/'), 'no detail page');
	pg_assert_same('', pg_sw_order_item_url('linen-shirt', false, 'shop', '/'), 'switched-off product');
}
