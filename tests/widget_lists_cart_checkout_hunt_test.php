<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the cart and express order lists (widgets_lists_cart.php,
 * widgets_lists_checkout.php): the product link of a mini cart or express
 * order line, and the page a mini cart's remove link comes back to.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A cart line as pg_sw_list_cart_read() reads it.
function _cart_hunt_row($id, $slug, $enabled = 1)
{
	return array('item_id' => $id, 'product_name' => 'SKU-' . $id, 'quantity' => 2, 'price' => 250, 'ship_to_id' => 0,
		'address_name' => $slug, 'image_name' => '', 'short_description' => 'Tea', 'product_enabled' => $enabled);
}

// A line's product link is the product under the detail page; a bare
// /<address> does not resolve, nor does a switched-off product's page.
function test_cart_hunt_mini_cart_product_link()
{
	$fmt = function ($c) { return (string)$c; };
	$items = pg_sw_list_cart_read_items(array(_cart_hunt_row(1, 'tea'), _cart_hunt_row(2, 'off', 0), _cart_hunt_row(3, '')),
		$fmt, 'shop', '/', 'software', '/page', 't');
	pg_assert_same('/shop/tea', $items[0]['url']);
	pg_assert_same('', $items[1]['url'], 'a switched-off product links nowhere');
	pg_assert_same('', $items[2]['url'], 'a removed product links nowhere');
	pg_assert_same('500', $items[0]['line_total']);
	$items = pg_sw_list_cart_read_items(array(_cart_hunt_row(1, 'tea')), $fmt, '', '/', 'software', '/page', 't');
	pg_assert_same('', $items[0]['url'], 'without a detail page, no bare /<address>');
	$rows = pg_sw_list_cart_rows($items);
	pg_assert_same('#', $rows['cart.items'][0][0]['__item_url']);
}

function test_cart_hunt_express_order_product_link()
{
	$fmt = function ($c) { return (string)$c; };
	$rm = function ($id) { return '/rm?' . $id; };
	$line = array('item_id' => 3, 'product_name' => 'SKU', 'short_description' => 'Tea', 'quantity' => 1, 'price' => 250,
		'image_name' => '', 'address_name' => 'tea', 'ship_to_id' => 0);
	$items = pg_sw_list_checkout_cart_items(array($line), $fmt, $rm, '');
	pg_assert_same('', $items[0]['url'], 'without a detail page, no bare /<address>');
	$items = pg_sw_list_checkout_cart_items(array($line), $fmt, $rm, 'shop');
	pg_assert_same('/shop/tea', $items[0]['url']);
	$items = pg_sw_list_checkout_cart_items(array($line + array('product_enabled' => 0)), $fmt, $rm, 'shop');
	pg_assert_same('', $items[0]['url'], 'a switched-off product links nowhere');
}

// After an add to cart the page carries ?cart_added=<id>, which shows the
// "added" notice once; a removal must not come back to it.
function test_cart_hunt_remove_link_drops_cart_added()
{
	pg_assert_same('/shop?page_number=2', pg_sw_list_cart_back_uri('/shop?cart_added=7&page_number=2'));
	pg_assert_same('/shop', pg_sw_list_cart_back_uri('/shop?cart_added=7'));
	pg_assert_same('/shop?a=1&b=2', pg_sw_list_cart_back_uri('/shop?a=1&cart_added=7&b=2'));
	pg_assert_same('/shop?xcart_added=1', pg_sw_list_cart_back_uri('/shop?xcart_added=1'), 'only that parameter');
	pg_assert_same('/shop?q=a%20b', pg_sw_list_cart_back_uri('/shop?q=a%20b'), 'the rest kept as written');
	$items = pg_sw_list_cart_read_items(array(_cart_hunt_row(4, 'tea')), function ($c) { return (string)$c; },
		'shop', '/', 'software', '/shop?cart_added=7', 'tk');
	pg_assert_same('/software/remove_item_from_cart.php?order_item_id=4&screen=shopping_cart&send_to=' . urlencode('/shop') . '&token=tk',
		$items[0]['remove_url']);
}
