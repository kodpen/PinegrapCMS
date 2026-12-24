<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a product's price in a market (pg_market_list_price_for() and
 * pg_market_product_price_for(), includes/fn/market_cart.php): the fixed
 * price first, the offer taken off it, a member's agreed price, and the
 * same figure as the cart's own steps give for the same product.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once dirname(__DIR__) . '/pinegrap/includes/erp/storefront.php';

// The shop of the report: base USD, a market in EUR at 0.90, 100.10 with a
// fixed 120.00. The pages said 90.09 and, with 20% off, 72.07.
function test_market_product_price_fixed()
{
	$eur = pg_market_cart_state_for(2, 'EUR', 0.9, 'none', 'USD');
	$percent = array(array('amount' => '0', 'percentage' => '20'));

	pg_assert_same(array('list' => 9009, 'price' => 9009, 'source' => 'list', 'offer' => null), pg_market_product_price_for($eur, 10010), 'no fixed price: converted');
	pg_assert_same(array('list' => 12000, 'price' => 12000, 'source' => 'list', 'offer' => null), pg_market_product_price_for($eur, 10010, 12000), 'the fixed price');
	pg_assert_same(array('list' => 12000, 'price' => 9600, 'source' => 'offer', 'offer' => 0), pg_market_product_price_for($eur, 10010, 12000, $percent), 'a percentage of the fixed price');
	pg_assert_same(11100, pg_market_product_price_for($eur, 10010, 12000, array(array('amount' => 1000, 'percentage' => 0)))['price'], 'an amount at the rate: 10.00 USD is 9.00 EUR');
	pg_assert_same(array('list' => 10010, 'price' => 8008, 'source' => 'offer', 'offer' => 0), pg_market_product_price_for(null, 10010, 12000, $percent), 'no market: the base price, whatever is fixed');
	pg_assert_same(0, pg_market_product_price_for($eur, 10010, 500, array(array('amount' => 1000)))['price'], 'never below nothing');
}

// The rule rounds the list price, not what an offer leaves of it, and never
// a fixed price.
function test_market_product_price_rounding_rule()
{
	$end99 = pg_market_cart_state_for(2, 'EUR', 0.9, 'end99', 'USD');
	$percent = array(array('percentage' => '20'));

	pg_assert_same(array(9099, 7279), array_slice(array_values(pg_market_product_price_for($end99, 10010, null, $percent)), 0, 2), '90.09 becomes 90.99, then 20% off');
	pg_assert_same(array(12000, 9600), array_slice(array_values(pg_market_product_price_for($end99, 10010, 12000, $percent)), 0, 2));

	$yen = pg_market_cart_state_for(4, 'JPY', 150, 'none', 'USD');
	pg_assert_same(1330000, pg_market_product_price_for($yen, 10010, 1995000, array(array('percentage' => '33.333')))['price'], 'whole units in a currency without decimals');
}

// The best offer on the base price is not always the best on the fixed one.
function test_market_product_price_best_offer()
{
	$eur = pg_market_cart_state_for(2, 'EUR', 0.9, 'none', 'USD');
	$offers = array(7 => array('amount' => 2500), 9 => array('percentage' => '20'), 11 => array('amount' => 0, 'percentage' => 0));

	pg_assert_same(7, pg_market_product_price_for(null, 10010, null, $offers)['offer'], 'in base 25.00 off beats 20%');
	pg_assert_same(7, pg_market_product_price_for($eur, 10010, null, $offers)['offer']);

	$fixed = pg_market_product_price_for($eur, 10010, 20000, $offers);
	pg_assert_same(array(9, 16000), array($fixed['offer'], $fixed['price']), 'on 200.00 the 20% wins');
	pg_assert_same(null, pg_market_product_price_for($eur, 10010, 20000, array(11 => $offers[11]))['offer'], 'a row that takes nothing off is no offer');
}

// An agreed price is spent at the bare rate; only a lower offer beats it,
// and it stands above a fixed price, as in the cart.
function test_market_product_price_member()
{
	$end99 = pg_market_cart_state_for(2, 'EUR', 0.9, 'end99', 'USD');
	$member = array('price' => 8000, 'list' => 10010, 'terms' => array('price' => 8000, 'discount_rate' => 0));

	pg_assert_same(array('list' => 9099, 'price' => 7200, 'source' => 'account', 'offer' => null), pg_market_product_price_for($end99, 10010, null, array(), $member), '80.00 USD is 72.00 EUR, not 72.99');
	pg_assert_same('account', pg_market_product_price_for($end99, 10010, null, array(array('percentage' => 10)), $member)['source'], '81.89 is no better');
	pg_assert_same(array(6369, 'offer'), array_slice(array_values(pg_market_product_price_for($end99, 10010, null, array(array('percentage' => 30)), $member)), 1, 2));
	pg_assert_same(7200, pg_market_product_price_for($end99, 10010, 6000, array(), $member)['price'], 'the cart charges the agreed price above a fixed one too');

	$free = array('price' => 0, 'list' => 10010, 'terms' => array('price' => 0, 'discount_rate' => 100));
	pg_assert_same(0, pg_market_product_price_for($end99, 10010, 12000, array(array('percentage' => 10)), $free)['price'], 'free to the account');
	pg_assert_same(8000, pg_market_product_price_for(null, 10010, null, array(), $member)['price'], 'in base as it is');
}

// The cart's steps written out (the offer row converted, then the discount
// as apply_offers_to_cart() takes it) end at the same figure, for every
// rule, with and without a fixed price.
function test_market_product_price_is_the_carts()
{
	$different = array();

	foreach (array(array('EUR', 0.9), array('EUR', 0.02857), array('JPY', 150.37), array('USD', 1)) as $currency) {
		foreach (array('none', 'whole', 'end99') as $rule) {
			$state = pg_market_cart_state_for(2, $currency[0], $currency[1], $rule, 'USD');

			foreach (array(1, 99, 650, 10010, 599950) as $base) {
				foreach (array(null, 12000, 1999) as $fixed) {
					foreach (array(array(0, '20'), array(0, '12.5'), array(0, '55'), array(1000, '0')) as $offer) {
						$row = pg_market_cart_offer_row_for($state, array('product_id' => 5, 'product_price' => $base, 'discount_product_amount' => $offer[0]), function () use ($fixed) {
							return $fixed;
						});
						$cart = $offer[0]
							? $row['product_price'] - $row['discount_product_amount']
							: pg_round_to_step(pg_percent_off($row['product_price'], $offer[1]), $state['step']);
						$page = pg_market_product_price_for($state, $base, $fixed, array(array('amount' => $offer[0], 'percentage' => $offer[1])));

						if (($page['list'] !== $row['product_price']) || ($page['price'] !== (int) max(0, $cart))) {
							$different[] = json_encode(array($currency, $rule, $base, $fixed, $offer, $page, $cart));
						}
					}
				}
			}
		}
	}

	pg_assert_same(array(), $different);
}

// One reader for one product and for a list, so a list costs one query.
function test_market_fixed_prices_read_together()
{
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/includes/fn/market_prices.php');

	pg_assert_same(1, substr_count($source, 'FROM market_prices WHERE market_id = \'" . $market_id . "\' AND product_id'), 'one statement reads them');
	pg_assert_same(array(), pg_market_fixed_prices(0, array(1, 2)), 'no market');
	pg_assert_same(array(), pg_market_fixed_prices(2, array(0, 'x')), 'no product');
}
