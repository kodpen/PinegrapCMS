<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the ItemList a list page writes (includes/fn/seo.php): the
 * catalog list's from the products its widget shows, the form list's from
 * the records its widget shows, and the list of what a widget showed.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Positions from one in the order given; an entry without an address is
// left out, an empty name is not written.
function test_list_item_list_jsonld_positions_and_names()
{
	$list = pg_item_list_jsonld(array(
		array('url' => 'https://example.com/a', 'name' => 'A'),
		array('url' => '', 'name' => 'No address'),
		array('url' => 'https://example.com/b', 'name' => '  '),
	));

	pg_assert_same('https://schema.org/', $list['@context']);
	pg_assert_same('ItemList', $list['@type']);
	pg_assert_same(array(
		array('@type' => 'ListItem', 'position' => 1, 'url' => 'https://example.com/a', 'name' => 'A'),
		array('@type' => 'ListItem', 'position' => 2, 'url' => 'https://example.com/b'),
	), $list['itemListElement']);
	pg_assert_same(null, pg_item_list_jsonld(array()), 'nothing shown');
	pg_assert_same(null, pg_item_list_jsonld(array(array('url' => '', 'name' => 'A'))), 'nothing with an address');
}

// The products in the order and number the widget showed them, each at its
// detail page's address, or the list's ?pid= without one.
function test_list_item_list_jsonld_catalog()
{
	$products = array(
		array('id' => 7, 'name' => 'SKU-7', 'short_description' => 'Blue chair', 'address_name' => 'blue-chair'),
		array('id' => 3, 'name' => 'SKU-3', 'short_description' => '', 'address_name' => ''),
	);

	$list = pg_catalog_list_jsonld($products, 'https://example.com/', 'shop', 'product');
	pg_assert_same(array(
		array('@type' => 'ListItem', 'position' => 1, 'url' => 'https://example.com/product/blue-chair', 'name' => 'Blue chair'),
		array('@type' => 'ListItem', 'position' => 2, 'url' => 'https://example.com/shop?pid=3', 'name' => 'SKU-3'),
	), $list['itemListElement']);

	$list = pg_catalog_list_jsonld(array($products[0]), 'https://example.com/', 'my shop', '');
	pg_assert_same('https://example.com/my%20shop?pid=7', $list['itemListElement'][0]['url'], 'no detail page');
	pg_assert_same(null, pg_catalog_list_jsonld(array(), 'https://example.com/', 'shop', 'product'), 'no product shown');
}

// The records at their record page's address, pretty or ?r=, named by their
// title; no detail page gives no list.
function test_list_item_list_jsonld_form()
{
	$records = array(
		array('reference_code' => 'AB12', 'address_name' => 'first-post', 'name' => 'First post'),
		array('reference_code' => 'CD34', 'address_name' => '', 'name' => ''),
	);

	$list = pg_form_list_jsonld($records, 'https://example.com', '/', 'blog-post', true);
	pg_assert_same(array(
		array('@type' => 'ListItem', 'position' => 1, 'url' => 'https://example.com/blog-post/first-post', 'name' => 'First post'),
		array('@type' => 'ListItem', 'position' => 2, 'url' => 'https://example.com/blog-post?r=CD34'),
	), $list['itemListElement']);

	$list = pg_form_list_jsonld($records, 'https://example.com', '/', 'blog-post', false);
	pg_assert_same('https://example.com/blog-post?r=AB12', $list['itemListElement'][0]['url'], 'not pretty');
	pg_assert_same(null, pg_form_list_jsonld($records, 'https://example.com', '/', '', true), 'no detail page');
	pg_assert_same(null, pg_form_list_jsonld(array(array('reference_code' => '', 'address_name' => 'x', 'name' => 'X')), 'https://example.com', '/', 'blog-post', true), 'no reference code');
}

// What a widget showed is kept once per widget for the request: a second
// drawing of the same widget does not replace the first.
function test_list_item_list_jsonld_shown_registry()
{
	pg_assert_same(null, pg_jsonld_list_shown(990001));
	pg_jsonld_list_shown(990001, array('rows' => array(1)));
	pg_jsonld_list_shown(990001, array('rows' => array(2)));
	pg_assert_same(array('rows' => array(1)), pg_jsonld_list_shown(990001));
	pg_assert_same(null, pg_jsonld_list_shown(0, array('rows' => array())), 'no widget');
}

// A product group shown on a classic catalog detail page lists its products
// at /<detail page>/<address name>; a product with no address name has no
// page of its own there and is left out (it was written as the detail page's
// bare address), and an empty name is not written.
function test_catalog_group_list_jsonld()
{
	$list = pg_catalog_group_list_jsonld(array(
		array('name' => 'SKU-1', 'short_description' => 'Blue mug', 'address_name' => 'blue-mug'),
		array('name' => 'SKU-2', 'short_description' => 'Red mug', 'address_name' => ''),
		array('name' => '', 'short_description' => '', 'address_name' => 'plain mug'),
	), 'https://example.com/', 'product');
	pg_assert_same(array(
		array('@type' => 'ListItem', 'position' => 1, 'url' => 'https://example.com/product/blue-mug', 'name' => 'Blue mug'),
		array('@type' => 'ListItem', 'position' => 2, 'url' => 'https://example.com/product/plain%20mug'),
	), $list['itemListElement']);
	pg_assert_same(null, pg_catalog_group_list_jsonld(array(array('name' => 'SKU-2', 'address_name' => '')), 'https://example.com/', 'product'));
}
