<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The order history's Reorder carries a donation line's amount into the new
 * cart (pg_market_cart_carried_amount_for()): the placed order's amount is in
 * the currency it was charged in, the new cart follows the visitor's market,
 * and update_order_item_prices() never prices a donation again. Before, the
 * amount was copied as it was: 100.00 TRY given became EUR 100.00 in a euro
 * market's cart.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_order_history_reorder_donation_same_currency()
{
	$eur = pg_market_cart_state_for(2, 'EUR', '0.03', 'end99', 'TRY');
	$placed_eur = array('charged_currency' => 'EUR', 'charged_rate' => '33.3333');

	pg_assert_same(1000, pg_market_cart_carried_amount_for(null, 1000, array('charged_currency' => '', 'charged_rate' => 0), 'TRY'), 'base order into a base cart: as it is');
	pg_assert_same(1000, pg_market_cart_carried_amount_for(null, '1000', array(), 'TRY'), 'an order row without the columns is base');
	pg_assert_same(1234, pg_market_cart_carried_amount_for($eur, 1234, $placed_eur, 'TRY'), 'euro order into a euro cart: as it is, no rule applied');
	pg_assert_same(1000, pg_market_cart_carried_amount_for(pg_market_cart_state_for(4, 'TRY', 0, 'whole', 'TRY'), 1000, array('charged_currency' => 'TRY'), 'TRY'), 'a market in the base currency');
}

function test_order_history_reorder_donation_other_currency()
{
	$eur = pg_market_cart_state_for(2, 'EUR', '0.03', 'end99', 'TRY');
	$jpy = pg_market_cart_state_for(3, 'JPY', '4.30', 'none', 'TRY');

	pg_assert_same(300, pg_market_cart_carried_amount_for($eur, 10000, array('charged_currency' => ''), 'TRY'), '100.00 TRY given is 3.00 EUR at the rate, never by the price rule');
	pg_assert_same(43000, pg_market_cart_carried_amount_for($jpy, 10000, array('charged_currency' => 'TRY'), 'TRY'), '100.00 TRY is 430 JPY, in whole yen');
	pg_assert_same(10000, pg_market_cart_carried_amount_for(null, 300, array('charged_currency' => 'EUR', 'charged_rate' => '33.3333'), 'TRY'), '3.00 EUR at the placed rate is 100.00 TRY in a base cart');
}

function test_order_history_reorder_donation_rate_unknown()
{
	pg_assert_same(null, pg_market_cart_carried_amount_for(null, 300, array('charged_currency' => 'EUR', 'charged_rate' => 0), 'TRY'), 'no placed rate: nothing to carry');
}

function test_order_history_reorder_donation_wiring()
{
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/order_history_reorder.php');

	pg_assert_contains('pg_market_cart_carried_amount_for(', $source, 'the donation is carried into the cart currency');
	pg_assert_contains('pg_market_cart_sync()', $source, 'the new cart follows the market before its lines are written');
	pg_assert_same(true, strpos($source, 'pg_market_cart_sync()') < strpos($source, 'pg_market_cart_carried_amount_for('), 'sync comes first');
}
