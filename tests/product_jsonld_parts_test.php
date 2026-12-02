<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the parts both Product builders share (includes/fn/seo.php):
 * the picture and gallery addresses, the price end date of the offer that
 * gives the price, putting the parts into the block, and the product page's
 * breadcrumb.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The picture first, then the gallery, each once; a lone picture stays a
// string, as the block wrote it before.
function test_product_jsonld_image_value_orders_and_dedupes()
{
	$base = 'https://example.com/';

	pg_assert_same('https://example.com/main.jpg', pg_product_jsonld_image_value(array('main.jpg'), null, $base));
	pg_assert_same(array('https://example.com/main.jpg', 'https://example.com/a.jpg', 'https://example.com/b.jpg'),
		pg_product_jsonld_image_value(array('main.jpg', 'a.jpg', 'main.jpg', ' ', 'b.jpg'), null, $base));
	pg_assert_same('', pg_product_jsonld_image_value(array('', '  '), null, $base), 'no picture');
	pg_assert_same('https://example.com/a%20b.jpg', pg_product_jsonld_image_value(array('a b.jpg'), null, $base), 'encoded');
	pg_assert_same('https://example.com/a.jpg', pg_product_jsonld_image_value(array('a.jpg'), null, 'https://example.com//'), 'one slash');
}

// A file a visitor cannot open is left out, the picture too.
function test_product_jsonld_image_value_only_public_files()
{
	$base = 'https://example.com/';

	pg_assert_same('https://example.com/a.jpg', pg_product_jsonld_image_value(array('main.jpg', 'a.jpg'), array('a.jpg'), $base));
	pg_assert_same('', pg_product_jsonld_image_value(array('main.jpg'), array(), $base));
}

// Only the end date of an offer whose price is the one shown, a real date
// from today on.
function test_product_jsonld_price_valid_until()
{
	pg_assert_same('2027-01-31', pg_product_jsonld_price_valid_until(1000, 800, '2027-01-31', '2026-12-02'));
	pg_assert_same('2026-12-02', pg_product_jsonld_price_valid_until(1000, 800, '2026-12-02', '2026-12-02'), 'ends today');
	pg_assert_same('', pg_product_jsonld_price_valid_until(1000, null, null, '2026-12-02'), 'no offer');
	pg_assert_same('', pg_product_jsonld_price_valid_until(1000, 800, null, '2026-12-02'), 'no end known');
	pg_assert_same('', pg_product_jsonld_price_valid_until(1000, 1000, '2027-01-31', '2026-12-02'), 'the offer does not undercut');
	pg_assert_same('', pg_product_jsonld_price_valid_until(1000, 0, '2027-01-31', '2026-12-02'), 'a free offer price is not shown');
	pg_assert_same('', pg_product_jsonld_price_valid_until(1000, 800, '0000-00-00', '2026-12-02'), 'no date');
	pg_assert_same('', pg_product_jsonld_price_valid_until(1000, 800, '2026-02-30', '2026-12-02'), 'not a date');
	pg_assert_same('', pg_product_jsonld_price_valid_until(1000, 800, '2026-12-01', '2026-12-02'), 'in the past');
}

// The parts replace what the block held: no invented end date, no empty
// image or category.
function test_product_jsonld_apply_parts()
{
	$block = array('@type' => 'Product', 'image' => 'old', 'offers' => array('price' => '8.00', 'priceValidUntil' => '2027-12-02'));

	$out = pg_product_jsonld_apply_parts($block, array('image' => '', 'category' => '', 'price_valid_until' => ''));
	pg_assert_false(isset($out['image']), 'no image');
	pg_assert_false(isset($out['category']), 'no category');
	pg_assert_false(isset($out['offers']['priceValidUntil']), 'no end date');
	pg_assert_same('8.00', $out['offers']['price']);

	$out = pg_product_jsonld_apply_parts($block, array(
		'image' => array('https://e.com/a.jpg', 'https://e.com/b.jpg'),
		'category' => 'Office > Chairs',
		'price_valid_until' => '2027-01-31',
	));
	pg_assert_same(array('https://e.com/a.jpg', 'https://e.com/b.jpg'), $out['image']);
	pg_assert_same('Office > Chairs', $out['category']);
	pg_assert_same('2027-01-31', $out['offers']['priceValidUntil']);
}

// Home, the list page, the product; a list on the home page is the home
// step; no list page, no breadcrumb.
function test_product_breadcrumb_items()
{
	$list = array('name' => 'Shop', 'page_name' => 'shop', 'home' => false);

	pg_assert_same(array(
		array('name' => 'Site', 'url' => 'https://e.com/'),
		array('name' => 'Shop', 'url' => 'https://e.com/shop'),
		array('name' => 'Chair', 'url' => 'https://e.com/product/chair'),
	), pg_product_breadcrumb_items('Site', 'https://e.com/', $list, 'https://e.com/shop', 'Chair', 'https://e.com/product/chair'));

	pg_assert_same(2, count(pg_product_breadcrumb_items('Site', 'https://e.com/', array('name' => 'Home', 'page_name' => 'home', 'home' => true), 'https://e.com/home', 'Chair', 'https://e.com/product/chair')));
	pg_assert_same(array(), pg_product_breadcrumb_items('Site', 'https://e.com/', null, '', 'Chair', 'https://e.com/product/chair'));
	pg_assert_same(array(), pg_product_breadcrumb_items('Site', 'https://e.com/', $list, 'https://e.com/shop', ' ', 'https://e.com/product/chair'));
}

// Both builders take the shared parts and invent no end date; a designed
// page writes the Product block for an address that names a product beside
// a list widget, and og:type product without a picture.
function test_product_jsonld_builders_share_the_parts()
{
	$page = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_page_content.php');
	$catalog = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_catalog.php');

	foreach (array('get_page_content.php' => $page, 'widgets_catalog.php' => $catalog) as $file => $src) {
		pg_assert_false(strpos($src, "strtotime('+1 year')"), $file . ': no invented end date');
		pg_assert_contains('pg_product_jsonld_apply_parts(', $src, $file . ': the shared parts');
	}

	pg_assert_same(2, substr_count($page, 'pg_product_breadcrumb_jsonld('), 'both product pages write the breadcrumb');
	pg_assert_contains('_pg_catalog_item_address_product($_pg_sw_item_widget[', $page, 'a product beside a list widget');
	pg_assert_contains('$pg_og_sw_product = true;', $page, 'og:type without a picture');
	pg_assert_contains('get_discounted_product_prices(false, $offer_ends)', $catalog, 'the widget reads the offer end');
}

// The Product description: the meta description, else the full description
// as text; nothing when the product has neither. The classic catalog detail
// page skipped the full description, and both builders wrote the words
// "No Description" as the product's description.
function test_product_jsonld_description()
{
	pg_assert_same('Short & sweet', pg_product_jsonld_description(array('meta_description' => ' <b>Short</b> &amp; sweet ', 'full_description' => '<p>Long</p>')));
	pg_assert_same('Long text', pg_product_jsonld_description(array('meta_description' => '', 'full_description' => '<p>Long text</p>')));
	pg_assert_same('', pg_product_jsonld_description(array('meta_description' => '', 'full_description' => '')));
	pg_assert_same('', pg_product_jsonld_description(array()));
}

// Both builders take it, and neither writes a stand-in text.
function test_product_jsonld_builders_share_the_description()
{
	$page = file_get_contents(__DIR__ . '/../pinegrap/get_page_content.php');
	$widget = file_get_contents(__DIR__ . '/../pinegrap/includes/fn/widgets_catalog.php');
	pg_assert_true(strpos($page, 'pg_product_jsonld_description($item)') !== false, 'the classic page');
	pg_assert_true(strpos($widget, 'pg_product_jsonld_description($product)') !== false, 'the widget');
	pg_assert_same(false, strpos($page . $widget, "lang('No Description')"));
}
