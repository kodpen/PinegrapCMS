<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * A product whose picture is an address on another site (a CDN): the address
 * the feeds, the marketplaces, the e-mail service and the pages get.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/asset_version.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_pictures.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_feeds.php');
require_once(PG_FUNCTIONS_DIR . '/includes/image_engine.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/etsy.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tiktok_shop.php');
require_once(PG_FUNCTIONS_DIR . '/includes/api/outbound/listings.php');
require_once(__DIR__ . '/helpers/source_reader.php');

function test_product_picture_other_site_address()
{
	$base = 'https://shop.example/';

	foreach (array(
		array('bag.jpg', $base . 'bag.jpg', false, 'a file of the site'),
		array(' red bag.jpg ', $base . 'red%20bag.jpg', false, 'its name encoded'),
		array('100%25 cotton.jpg', $base . '100%2525%20cotton.jpg', false, 'a file name is no address: its % is a %'),
		array('', '', false, 'none'),
		array(null, '', false, 'none stored'),
		array('https://images.example.com/bag.jpg', 'https://images.example.com/bag.jpg', true, 'as it is'),
		array('HTTP://images.example.com/bag.jpg?w=800&h=600#x', 'HTTP://images.example.com/bag.jpg?w=800&h=600#x', true, 'http and a query too'),
		array('//cdn.example.com/a/bag.jpg', 'https://cdn.example.com/a/bag.jpg', true, 'no scheme: a feed has no page to take it from'),
		array('https://cdn.example.com/red bag.jpg', 'https://cdn.example.com/red%20bag.jpg', true, 'a space'),
		array('https://cdn.example.com/red%20bag.jpg', 'https://cdn.example.com/red%20bag.jpg', true, 'encoded once, not twice'),
		array('https://cdn.example.com/çanta.jpg', 'https://cdn.example.com/%C3%A7anta.jpg', true, 'Turkish'),
		array('https://cdn.example.com/حقيبة 1%20a.jpg', 'https://cdn.example.com/%D8%AD%D9%82%D9%8A%D8%A8%D8%A9%201%20a.jpg', true, 'Arabic beside an encoded space'),
		array('https://cdn.example.com/50%off.jpg', 'https://cdn.example.com/50%25off.jpg', true, 'a lone %'),
		array('https://cdn.example.com/a"onerror=x<b>.jpg', 'https://cdn.example.com/a%22onerror=x%3Cb%3E.jpg', true, 'no quote or tag'),
		array('https://', '', true, 'no host'),
		array('data:image/png;base64,iVBORw0KGgo=', '', false, 'a picture written in the text'),
		array(' JavaScript:alert(1)', '', false, 'a script'),
	) as $case) {
		pg_assert_same($case[1], pg_product_picture_url($case[0], $base), $case[3]);
		pg_assert_same($case[2], pg_product_picture_is_address($case[0]), 'is_address: ' . $case[3]);
	}

	if (function_exists('idn_to_ascii')) {
		pg_assert_same('https://xn--anta-zoa.example/a.jpg', pg_product_picture_url('https://çanta.example/a.jpg', $base), 'the host in its ASCII form');
	}

	// The pages' twin adds the version to the site's own files alone.
	pg_assert_same('https://cdn.example.com/red%20bag.jpg', pg_file_page_address('https://cdn.example.com/red bag.jpg', '/'), 'drawn by its own address');
	pg_assert_same('/no%20such%20file.png', pg_file_page_address('no such file.png', '/'), 'a file here as before');

	// The small copies are made here: another site has none.
	pg_assert_same('https://cdn.example.com/bag.jpg', pg_image_panel_thumb_url('https://cdn.example.com/bag.jpg'), 'no size asked of another site');
	pg_assert_same('/bag.jpg?w=320&f=webp', pg_image_panel_thumb_url('/bag.jpg'), 'asked of this one');
}

function test_product_picture_other_site_kept_open()
{
	$open = array('front.jpg' => true);

	pg_assert_same(
		array('https://cdn.example.com/bag.jpg', 'front.jpg', '//cdn.example.com/Bag.jpg'),
		pg_product_pictures_keep_open(array('https://cdn.example.com/bag.jpg', 'gone.jpg', 'front.jpg', 'https://cdn.example.com/bag.jpg', '//cdn.example.com/Bag.jpg', 'https://', 'data:image/png;base64,AA', 'javascript:alert(1)'), $open),
		'an address goes through, a repeat does not; its letters\' case tells two apart');
}

// A shop in the United States whose photos are on a CDN.
function test_product_picture_other_site_feeds()
{
	$site = array('base_url' => 'https://shop.example/', 'detail_page' => 'item', 'currency' => 'USD', 'default_brand' => 'Acme', 'market' => null);
	$product = array('id' => 7, 'name' => 'BAG-1', 'title' => '', 'short_description' => 'Canvas bag', 'full_description' => '', 'meta_description' => '',
		'price' => 2499, 'image_name' => 'https://cdn.example.com/bag.jpg?v=2', 'address_name' => 'canvas-bag', 'selection_type' => '', 'recurring' => 0,
		'inventory' => 0, 'inventory_quantity' => 0, 'backorder' => 0, 'gtin' => '', 'brand' => '', 'mpn' => '', 'google_product_category' => '');

	$item = pg_product_feed_item($product, array('gallery' => array('side.jpg', 'https://cdn.example.com/photos/8812', '//cdn.example.com/back view.png', 'https://cdn.example.com/drawing.svg', 'readme')), $site);

	$row = pg_product_feed_google_row($item, $reason);
	pg_assert_same('', $reason, 'the product goes into the feed');
	pg_assert_same('https://cdn.example.com/bag.jpg?v=2', $row['image_link'], 'its address as it is');
	pg_assert_same(array('https://shop.example/side.jpg', 'https://cdn.example.com/photos/8812', 'https://cdn.example.com/back%20view.png'), $row['additional_image_link'],
		'an address that names no kind of file is sent, a drawing and a file here without one are not');

	$row = pg_product_feed_openai_row($item, array('name' => 'Acme'), $reason);
	pg_assert_same('https://cdn.example.com/bag.jpg?v=2', $row['image_url'], 'the OpenAI feed too');
}

function test_product_picture_other_site_listings()
{
	pg_assert_same(array('https://shop.example/a.jpg', 'https://cdn.example.com/b.jpg'),
		mp_listing_image_urls(array('a.jpg', 'http://old.example.com/a.jpg', 'https://cdn.example.com/b.jpg', '//cdn.example.com/b.jpg'), 'https://shop.example/'),
		'a marketplace refuses the whole product for one http picture');
	pg_assert_same(array(), mp_listing_image_urls(array('http://old.example.com/a.jpg'), 'https://shop.example/'),
		'the only one too: the article is stopped here with the reason');
	pg_assert_same(array('http://shop.example/a.jpg'), mp_listing_image_urls(array('a.jpg'), 'http://shop.example/'),
		'a file of a site on http stays: the marketplace\'s own sentence names the site address');

	// Etsy and TikTok Shop are sent the bytes, which another site's picture
	// has none of here.
	$items = array(array('images' => array('https://cdn.example.com/a.jpg', 'https://shop.example/b.jpg')));

	foreach (array('pg_etsy_listing_images', 'pg_tiktok_shop_listing_images') as $images) {
		pg_assert_same(array('https://shop.example/b.jpg'), $images($items, 'https://shop.example/'), $images . ': the ones here');
		pg_assert_same(array('https://cdn.example.com/a.jpg'), $images(array(array('images' => array('https://cdn.example.com/a.jpg'))), 'https://shop.example/'), $images . ': none here, so it is named');
	}
}

// The Product block and the share picture: no row in Files stands behind the
// address, so the check for an open folder is not asked of it.
function test_product_picture_other_site_structured_data()
{
	$base = 'https://shop.example/';

	pg_assert_same(array('https://cdn.example.com/red%20bag.jpg?w=800', 'https://shop.example/side.jpg', 'https://cdn.example.com/back.jpg'),
		pg_product_jsonld_image_value(array('https://cdn.example.com/red bag.jpg?w=800', 'closed.jpg', 'side.jpg', '//cdn.example.com/back.jpg', 'https://cdn.example.com/back.jpg'), array('side.jpg'), $base),
		'each address once, a closed file left out');
	pg_assert_same('https://cdn.example.com/a.jpg', pg_product_jsonld_image_value(array('https://cdn.example.com/a.jpg', 'data:image/png;base64,AA'), null, $base), 'a text that is no address is left out');

	$share = array('width' => 0, 'height' => 0, 'alt' => '');
	pg_assert_same(array('url' => 'https://cdn.example.com/bag.jpg?w=800') + $share, pg_og_image_from_file_name('https://cdn.example.com/bag.jpg?w=800'), 'its own address');
	pg_assert_same(array('url' => 'https://images.example.com/photo-1523?w=800') + $share, pg_og_image_from_file_name('https://images.example.com/photo-1523?w=800'), 'one that names no kind of file');
	pg_assert_same(null, pg_og_image_from_file_name('https://cdn.example.com/manual.pdf'), 'another kind of file');
}

// The page's own RSS feed.
function test_product_picture_other_site_rss()
{
	pg_assert_same(
		'<g:additional_image_link>https://cdn.example.com/back.jpg?w=1&amp;h=2</g:additional_image_link><g:additional_image_link>https://shop.example/side%20a.jpg</g:additional_image_link>',
		_pg_product_rss_additional_images_xml('//cdn.example.com/bag.jpg', array('https://cdn.example.com/bag.jpg', 'https://cdn.example.com/back.jpg?w=1&h=2', '', 'side a.jpg', 'data:image/png;base64,AA'), 'https://shop.example/'),
		'the picture\'s own address is not repeated');

	$row = array('id' => 7, 'name' => 'BAG-1', 'title' => 'Bag', 'price' => 2499, 'selection_type' => 'checkbox');
	pg_assert_contains("pg_product_picture_url(\$product['image_name'], URL_SCHEME . HOSTNAME_SETTING", pg_test_function_source('_pg_build_product_rss_item'), 'the picture itself');
	pg_assert_contains("h(pg_product_picture_url(\$image_name, URL_SCHEME . HOSTNAME_SETTING", pg_test_read_source(PG_FUNCTIONS_DIR . '/get_page.php'), 'the classic feed too');
	pg_assert_same(false, strpos(_pg_build_product_rss_item($row, 'https://shop.example/bag'), 'g:image_link'), 'none stored');

	$galleries = pg_test_function_source('_pg_product_rss_galleries');
	pg_assert_contains('pg_product_pictures_keep_open($names, $open)', $galleries, 'a picture with no row in Files is read, and a file only when it is open');
}

// The API: what a GET names is taken back by a PATCH.
function test_product_picture_other_site_api_held()
{
	$held = array('bag.jpg', '//cdn.example.com/red bag.jpg', 'https://cdn.example.com/back.jpg');

	pg_assert_same('//cdn.example.com/red bag.jpg', api_products_held_picture(pg_product_picture_url($held[1], 'https://shop.example/'), $held), 'as the answer writes it');
	pg_assert_same('//cdn.example.com/red bag.jpg', api_products_held_picture($held[1], $held), 'as it is stored');
	pg_assert_same('', api_products_held_picture('https://cdn.example.com/other.jpg', $held), 'one the product does not have');
	pg_assert_same('', api_products_held_picture('https://', $held), 'no address');
	pg_assert_same('', api_products_held_picture('https://cdn.example.com/back.jpg', array()), 'a new product has none');
}

// The counter sale asks which of its pictures are there; an address is no
// file to be asked for and is drawn.
function test_product_picture_other_site_local_sale()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/product_own_picture.php');
	$lines = array(array('image_name' => 'https://cdn.example.com/bag.jpg'), array('image_name' => ''));

	pg_assert_same($lines, pg_product_rows_pictures_shown($lines), 'an address is drawn, not looked for');
	pg_assert_contains('$lines = pg_product_rows_pictures_shown($lines);', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/local_sale.php'));
}

// Every place that wrote the site's address in front of a picture's
// name asks for the address instead.
function test_product_picture_other_site_callers()
{
	foreach (array(
		'get_catalog.php', 'get_catalog_detail.php', 'get_catalog_item.php', 'get_order_form.php', 'get_order_preview.php',
		'get_search_results.php', 'get_shipping_method.php', 'mailchimp.php', 'marketplace_products.php',
		'includes/api/resources/product_groups.php', 'includes/dashboard/widgets/widget_9.php', 'includes/fn/collections.php',
		'includes/fn/product_feeds.php', 'includes/fn/widgets_lists_cart.php', 'includes/fn/widgets_lists_checkout.php',
		'includes/fn/widgets_lists_product.php', 'includes/fn/widgets_order_form.php', 'includes/fn/widgets_wishlist.php',
		'get_page.php', 'product_builder.php', 'get_shopping_cart.php', 'get_express_order.php', 'get_order_receipt.php',
		'get_view_order_screen_content.php', 'print_order.php', 'includes/api/resources/products.php',
		'includes/fn/widgets_express_order.php', 'includes/fn/widgets_cart.php', 'includes/fn/widgets_catalog.php',
		'includes/fn/widgets.php', 'includes/fn/designer.php', 'includes/fn/seo.php',
	) as $file) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);
		// pg_file_page_address() gives the same address with the file's version.
		pg_assert_same(1, preg_match('/pg_product_picture_url\(|pg_file_page_address\(/', $source), $file . ' asks for the picture\'s address');
		pg_assert_same(0, preg_match('/encode_url_path\((\(string\) ?)?\$\w+\[\'(image_name|image)\'\]\)|OUTPUT_PATH \. \$image\[\'file_name\'\]|PATH \. (h\(|encode_url_path\()?\$(image_name|values\[\'image_name\'\])/', $source), $file . ' writes no picture address by hand');
	}
}
