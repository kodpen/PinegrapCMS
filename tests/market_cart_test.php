<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the cart in its market's currency (includes/fn/market_cart.php):
 * the cart's state, a line's price, an amount and a threshold at the rate,
 * an offer row and ladder, a member's price, the order row a visitor's
 * market asks for, and the wiring into the cart's writers.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A cart in no market, or in a currency without a rate, is worked in base.
function test_market_cart_state()
{
	pg_assert_same(null, pg_market_cart_state_for(0, 'EUR', 0.03, 'none', 'TRY'), 'no market');
	pg_assert_same(null, pg_market_cart_state_for(2, 'EUR', 0, 'none', 'TRY'), 'no rate');
	pg_assert_same(null, pg_market_cart_state_for(2, 'EUR', 'x', 'none', 'TRY'), 'a rate that is not a number');

	$state = pg_market_cart_state_for(2, 'eur', '0.03', 'end99', 'TRY');
	pg_assert_same(array('market_id' => 2, 'code' => 'EUR', 'rate' => 0.03, 'rounding' => 'end99', 'step' => 1), $state);

	// A market in the base currency rounds at rate 1, whatever the row says.
	$base = pg_market_cart_state_for(3, 'TRY', 0, 'whole', 'TRY');
	pg_assert_same(array('market_id' => 3, 'code' => '', 'rate' => 1.0, 'rounding' => 'whole', 'step' => 1), $base);
	pg_assert_same(3, pg_market_cart_state_for(3, '', 0, 'bogus', 'TRY')['market_id'], 'no code is base');
	pg_assert_same('none', pg_market_cart_state_for(3, '', 0, 'bogus', 'TRY')['rounding'], 'an unknown rule is none');
}

// A product's price is converted and rounded by the market's rule; any
// other amount only at the rate, half away from zero; back to base divides.
function test_market_cart_conversions()
{
	$eur = pg_market_cart_state_for(2, 'EUR', 0.03, 'end99', 'TRY');
	$cent = pg_market_cart_state_for(2, 'EUR', 0.03, 'none', 'TRY');

	// 1,000.00 TRY at 0.03 = 30.00 EUR, then up to 30.99.
	pg_assert_same(3099, pg_market_cart_price_for($eur, 100000));
	pg_assert_same(3000, pg_market_cart_price_for($cent, 100000));
	pg_assert_same(100000, pg_market_cart_price_for(null, '100000'), 'no market: as it is');

	// A shipping rate of 45.50 TRY = 1.365 EUR -> 1.37, never by the rule.
	pg_assert_same(137, pg_market_cart_amount_for($eur, 4550));
	pg_assert_same(-137, pg_market_cart_amount_for($eur, -4550), 'half away from zero both ways');
	pg_assert_same(4550, pg_market_cart_amount_for(null, 4550));
	pg_assert_same(0, pg_market_cart_amount_for($eur, ''), 'nothing is 0');

	// 30.99 EUR is 1,033.00 TRY for a base band.
	pg_assert_same(103300, pg_market_cart_base_for($eur, 3099));
	pg_assert_same(3099, pg_market_cart_base_for(null, 3099));

	// A base market keeps the figure and rounds a price only.
	$base = pg_market_cart_state_for(3, '', 0, 'whole', 'TRY');
	pg_assert_same(1300, pg_market_cart_price_for($base, 1234));
	pg_assert_same(1234, pg_market_cart_amount_for($base, 1234));
}

// An offer row: list prices as a line, amounts and thresholds at the rate;
// a key missing or null (no product joined) stays.
function test_market_cart_offer_row()
{
	$eur = pg_market_cart_state_for(2, 'EUR', 0.03, 'end99', 'TRY');
	$row = array(
		'id' => '7',
		'product_price' => '100000',
		'add_product_price' => null,
		'discount_order_amount' => '5000',
		'discount_product_percentage' => '10',
		'required_subtotal' => '200000',
		'upsell_trigger_subtotal' => '1000',
		'price' => '3099',
	);
	$converted = pg_market_cart_offer_row_for($eur, $row);

	pg_assert_same(3099, $converted['product_price']);
	pg_assert_same(null, $converted['add_product_price'], 'no product joined');
	pg_assert_same(150, $converted['discount_order_amount']);
	pg_assert_same('10', $converted['discount_product_percentage'], 'a percentage stays');
	pg_assert_same(6000, $converted['required_subtotal']);
	pg_assert_same(30, $converted['upsell_trigger_subtotal']);
	pg_assert_same('3099', $converted['price'], 'a line price is the cart\'s already');
	pg_assert_same('7', $converted['id']);

	pg_assert_same($row, pg_market_cart_offer_row_for(null, $row), 'no market: as it is');
	pg_assert_same(null, pg_market_cart_offer_row_for($eur, null), 'no row');
}

// An offer prices a product with a fixed price in the market at that price,
// as its line does, never the base price converted: the line's product, the
// product an action adds, and the added product of a row read without its
// own id.
function test_market_cart_offer_row_fixed_price()
{
	$eur = pg_market_cart_state_for(2, 'EUR', 0.03, 'end99', 'TRY');
	$fixed = function ($market_id, $product_id) {
		return (($market_id === 2) && ($product_id === 5)) ? 2500 : null;
	};

	$line = pg_market_cart_offer_row_for($eur, array('product_id' => '5', 'product_price' => '100000'), $fixed);
	pg_assert_same(2500, $line['product_price'], 'the line\'s product');

	$other = pg_market_cart_offer_row_for($eur, array('product_id' => '6', 'product_price' => '100000'), $fixed);
	pg_assert_same(3099, $other['product_price'], 'no fixed price: converted');

	$added = pg_market_cart_offer_row_for($eur, array('add_product_id' => '5', 'add_product_price' => '100000'), $fixed);
	pg_assert_same(2500, $added['add_product_price'], 'the product an action adds');

	$action = pg_market_cart_offer_row_for($eur, array('add_product_product_id' => '5', 'product_price' => '100000'), $fixed);
	pg_assert_same(2500, $action['product_price'], 'an action row with the added product as its price');

	$both = pg_market_cart_offer_row_for($eur, array('product_id' => '6', 'add_product_product_id' => '5', 'product_price' => '100000', 'add_product_price' => '100000'), $fixed);
	pg_assert_same(3099, $both['product_price'], 'the line\'s own product wins');
	pg_assert_same(2500, $both['add_product_price']);
}

// A ladder's rungs and a member's agreed prices are converted at the rate.
function test_market_cart_tiers_and_member_prices()
{
	$eur = pg_market_cart_state_for(2, 'EUR', 0.03, 'end99', 'TRY');
	$tiers = array(array('min' => 250000, 'percent' => 10), array('min' => 100000, 'percent' => 5));

	pg_assert_same(array(array('min' => 7500, 'percent' => 10), array('min' => 3000, 'percent' => 5)), pg_market_cart_tiers_for($eur, $tiers));
	pg_assert_same($tiers, pg_market_cart_tiers_for(null, $tiers));

	$member = array(12 => array('price' => 4550, 'source' => 'account'));
	pg_assert_same(array(12 => array('price' => 137, 'source' => 'account')), pg_market_cart_member_prices_for($eur, $member));
	pg_assert_same($member, pg_market_cart_member_prices_for(null, $member));
}

// The order row a visitor's market asks for: the market, the currency
// ('' for base) and base units for one unit.
function test_market_cart_target()
{
	pg_assert_same(array('market_id' => 2, 'currency' => 'EUR', 'rate' => '33.33333333'), pg_market_cart_target(2, 'EUR', '0.03', 'TRY'));
	pg_assert_same(array('market_id' => 3, 'currency' => '', 'rate' => '0.00000000'), pg_market_cart_target(3, 'TRY', 1, 'TRY'), 'a market in base');
	pg_assert_same(array('market_id' => 0, 'currency' => '', 'rate' => '0.00000000'), pg_market_cart_target(0, 'EUR', '0.03', 'TRY'), 'no market');
	pg_assert_same(0, pg_market_cart_target(2, 'EUR', 0, 'TRY')['market_id'], 'no rate: no market');
}

// The cart's writers go through the module.
function test_market_cart_wiring()
{
	$root = dirname(__DIR__) . '/pinegrap/';
	$ecommerce = file_get_contents($root . 'includes/fn/ecommerce.php');

	pg_assert_contains("\$price = pg_market_cart_price(\$product['price'], \$product['id']);", $ecommerce, 'a new line is priced in the market');
	pg_assert_contains(": pg_market_cart_price(\$order_items[\$key]['product_price'], \$order_items[\$key]['product_id']);", $ecommerce, 'the prices refresh in the market');
	pg_assert_contains("return pg_market_cart_tiers_for(pg_market_cart(), \$tiers);", $ecommerce, 'the ladder is in the cart currency');
	pg_assert_same(4, substr_count($ecommerce, 'pg_market_cart_member_prices(pg_erp_member_prices())'), 'member prices at the rate');

	foreach (array('shipping.php' => 2, 'shipping_method.php' => 1, 'get_shipping_method.php' => 2) as $file => $count) {
		pg_assert_same($count, substr_count(file_get_contents($root . $file), '$shipping_cost = pg_market_cart_amount($shipping_cost);'), $file . ': every copy of the shipping formula');
	}

	foreach (array('express_order.php' => 2, 'order_form.php' => 1, 'shopping_cart.php' => 2, 'cart_action.php' => 1, 'includes/fn/cart_posted_lines.php' => 2) as $file => $count) {
		pg_assert_same($count, substr_count(file_get_contents($root . $file), 'pg_market_cart_typed_minor('), $file . ': a typed donation');
	}

	foreach (array('get_shopping_cart.php', 'get_express_order.php', 'get_shipping_method.php', 'get_order_preview.php') as $file) {
		pg_assert_contains('pg_market_cart_display_begin()', file_get_contents($root . $file), $file . ' prints in the cart currency');
	}

	pg_assert_same(3, substr_count(file_get_contents($root . 'includes/fn/designer.php'), 'pg_market_cart_drawn(function ()'), 'the cart, express order and shipping method widgets');
	pg_assert_contains('pg_market_cart_display_begin()', file_get_contents($root . 'includes/panel/commerce.php'), 'the express order\'s method list prints in the cart currency');
	pg_assert_contains('pg_market_cart_seal(', file_get_contents($root . 'submit_order.php'), 'the order is placed at its rate');

	// A fixed-price donation from the product page is the product's price in
	// the cart's market: add_order_item() keeps a donation's amount as it is.
	$detail = file_get_contents($root . 'catalog_detail.php');
	pg_assert_contains('$donation_amount = pg_market_cart_price($price, $product_id) * $actual_quantity;', $detail, 'a product page donation is priced in the market');
	pg_assert_true(strpos($detail, 'pg_market_cart_sync();') < strpos($detail, 'pg_market_cart_price($price'), 'the cart follows the market before the donation is priced');
}

// The express order adds the "(base total) *" note and its disclaimer only
// while its amounts are converted from base: a market cart in its own
// currency is charged as printed, so the note would name the cart's figure
// as a base amount.
function test_market_cart_express_order_base_note()
{
	$source = file_get_contents(dirname(__DIR__) . '/pinegrap/get_express_order.php');

	pg_assert_same(0, substr_count($source, 'if (VISITOR_CURRENCY_CODE != BASE_CURRENCY_CODE) {'), 'no note from the visitor currency alone');
	pg_assert_same(4, substr_count($source, 'if (pg_order_display_converts()) {'), 'each total asks whether it converts');
}

// The price a cart page prints for a line before a discount is of the cart's
// currency, as the line is: a line no offer lowered prints its own price, a
// discounted one the product's price as the cart charges it, never the base
// figure under the market's symbol.
function test_market_cart_line_list_price()
{
	$eur = pg_market_cart_state_for(2, 'EUR', 0.03, 'end99', 'TRY');

	pg_assert_same(14900, pg_market_cart_line_list_for($eur, 599950, 14900, false, 14900), 'the market price of the line');
	pg_assert_same(3099, pg_market_cart_line_list_for($eur, 100000, 2789, true), 'before the discount: converted and rounded as the market does');
	pg_assert_same(14900, pg_market_cart_line_list_for($eur, 599950, 13410, true, 14900), 'before the discount: the fixed price');
	pg_assert_same(100000, pg_market_cart_line_list_for(null, 100000, 90000, true), 'no market: the product\'s price');
	pg_assert_same(80000, pg_market_cart_line_list_for(null, 100000, 80000, false), 'an agreed price is the line\'s own');
	pg_assert_same(6780, pg_market_cart_line_list_for(null, 67.8 * 100, 67.8 * 100, false), 'a figure read in major units is not cut');

	$root = dirname(__DIR__) . '/pinegrap/';

	foreach (array('get_shopping_cart.php', 'get_express_order.php', 'get_shipping_method.php', 'get_order_preview.php') as $file) {
		pg_assert_same(2, substr_count(file_get_contents($root . $file), 'prepare_price_for_output(pg_market_cart_line_list('), $file . ': both layouts');
	}
}
