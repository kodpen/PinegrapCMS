<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the cross-sell items: the cards of products bought together on
 * a catalog detail page (_civ_get_cross_sell_items(),
 * _civ_normalize_xsell_item() in includes/fn/widgets_catalog.php) and the
 * public get_cross_sell_items action (get_cross_sell_items.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A percentage offer leaves half a minor unit (29995 * 0.9 = 26995.5): the
// card rounds it as the product page and the listing do, never cuts it.
function test_cross_sell_offer_price_is_rounded_not_cut()
{
	$item = _civ_normalize_xsell_item(array('id' => 7, 'price_cents' => 29995, 'address_name' => 'mug'), '/shop/', array(7 => 26995.5));
	pg_assert_same(26996, $item['price_cents'], 'half a kurus rounds up');
	pg_assert_same('269.96', $item['price'], 'the decimal price');
	pg_assert_same('1', $item['has_discount'], 'still a discount');
	pg_assert_same(29995, $item['original_price_cents'], 'the sticker price');
}

// A product bought together that sits in a select (variant) group comes as
// its group (get_catalog_item(): price_range in major units, no price):
// the card shows the group's lowest price, never 0, and an offer on a
// product whose id matches the group's id is not the group's discount.
function test_cross_sell_group_item_shows_its_lowest_price()
{
	$range = array('smallest_price' => 49.5, 'largest_price' => 80, 'number_of_products' => 3, 'discounted_products_exist' => false, 'original_price' => 0);
	$item = _civ_normalize_xsell_item(array('id' => 12, 'type' => 'product group', 'address_name' => 'chair', 'price_range' => $range), '/shop/', array(12 => 100));
	pg_assert_same(4950, $item['price_cents'], 'the lowest price of the group');
	pg_assert_same('0', $item['has_discount'], 'no discount from a product with the same id');

	// One product, discounted: the sticker and the offer price, as the
	// classic catalog shows it.
	$one = array('smallest_price' => 45, 'largest_price' => 45, 'number_of_products' => 1, 'discounted_products_exist' => true, 'original_price' => 50);
	$item = _civ_normalize_xsell_item(array('id' => 12, 'type' => 'product group', 'address_name' => 'chair', 'price_range' => $one), '/shop/', array());
	pg_assert_same(4500, $item['price_cents'], 'the offer price');
	pg_assert_same(5000, $item['original_price_cents'], 'the sticker price');
	pg_assert_same('1', $item['has_discount'], 'a discount');
}
