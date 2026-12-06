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
