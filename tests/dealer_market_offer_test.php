<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a member's agreed price weighed against an offer in a cart kept
 * in a market's currency: the list price, the agreed price and the terms the
 * cart weighs (pg_market_cart_member_prices_for(), includes/fn/market_cart.php)
 * are figures of one currency, so erp_storefront_price() picks what the
 * product page shows.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/storefront.php');

// A member's row as pg_erp_member_prices() gives it, in the base currency.
function dealer_market_row($list, $terms)
{
	return array('price' => erp_storefront_price($list, $terms)['price'], 'list' => $list, 'terms' => $terms);
}

// What a cart weighs for an offer that makes the product $offer_price.
function dealer_market_pick($state, $row, $offer_price)
{
	$member = pg_market_cart_member_prices_for($state, array(70 => $row))[70];

	return erp_storefront_price($member['list'], $member['terms'], $offer_price);
}

// 200.00 agreed is 100.00 EUR at 0.5: an offer at 134.98 EUR is dearer.
function test_dealer_market_offer_dearer_than_the_agreed_price()
{
	$eur = pg_market_cart_state_for(2, 'EUR', 0.5, 'none', 'USD');
	$own = dealer_market_row(29995, array('price' => 20000, 'discount_rate' => 0));
	$rate = dealer_market_row(29995, array('price' => 0, 'discount_rate' => 20));

	pg_assert_same(array('price' => 10000, 'source' => 'account'), dealer_market_pick($eur, $own, 13498), 'an own price');
	pg_assert_same(array('price' => 11998, 'source' => 'account'), dealer_market_pick($eur, $rate, 13498), 'a discount on the list price');
	pg_assert_same('offer', dealer_market_pick($eur, $own, 9000)['source'], 'a cheaper offer takes the line');
	pg_assert_same('offer', dealer_market_pick($eur, $own, 10000)['source'], 'a tie leaves the offer');
}

// With a weaker currency the offer is a larger figure than the base price
// and still the lower one: 5,400.00 against 200.00 at 30, which is 6,000.00.
function test_dealer_market_offer_cheaper_in_a_weaker_currency()
{
	$try = pg_market_cart_state_for(3, 'TRY', 30, 'none', 'USD');
	$own = dealer_market_row(29995, array('price' => 20000, 'discount_rate' => 0));

	pg_assert_same('offer', dealer_market_pick($try, $own, 540000)['source']);
	pg_assert_same(array('price' => 600000, 'source' => 'account'), dealer_market_pick($try, $own, 809865));
}

// Terms that take the whole price off stay free, and a cart in the base
// currency weighs the row as it is.
function test_dealer_market_free_and_base()
{
	$eur = pg_market_cart_state_for(2, 'EUR', 0.5, 'none', 'USD');
	$free = dealer_market_row(29995, array('price' => 0, 'discount_rate' => 100));

	pg_assert_same(array('price' => 0, 'source' => 'account'), dealer_market_pick($eur, $free, 13498));

	$own = dealer_market_row(29995, array('price' => 20000, 'discount_rate' => 0));
	pg_assert_same(array(70 => $own), pg_market_cart_member_prices_for(null, array(70 => $own)));
}
