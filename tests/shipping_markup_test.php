<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the shipping cost and time a product page's markup takes from
 * the shipping methods (includes/fn/shipping_markup.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/shipping_markup.php');

function shipping_markup_test_method($values = array())
{
	$method = array(
		'id' => 1, 'base_rate' => 500, 'variable_base_rate' => 0, 'base_rate_2' => 0, 'base_rate_2_subtotal' => 0,
		'item_rate' => 0, 'item_rate_first_item_excluded' => 0,
		'primary_weight_rate' => 0, 'primary_weight_rate_first_item_excluded' => 0,
		'secondary_weight_rate' => 0, 'secondary_weight_rate_first_item_excluded' => 0,
		'handle_days' => 1, 'base_transit_days' => 2, 'adjust_transit' => 0, 'end_of_day' => '00:00:00',
		'stock_location_id' => 0, 'realtime_rate' => 0, 'service' => '', 'label_driver' => '',
		'zones' => array(1 => shipping_markup_test_zone()),
	);

	foreach (array('mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun') as $day) {
		$method['handle_' . $day] = 1;
		$method['ship_' . $day] = 1;
	}

	return $values + $method;
}

function shipping_markup_test_zone($values = array())
{
	return $values + array('base_rate' => 0, 'item_rate' => 0, 'primary_weight_rate' => 0, 'secondary_weight_rate' => 0);
}

function shipping_markup_test_product($values = array())
{
	return $values + array('free_shipping' => 0, 'extra_shipping_cost' => 0, 'primary_weight_points' => 3,
		'secondary_weight_points' => 0, 'preparation_time' => 0, 'zones' => array(1, 2, 3));
}

function shipping_markup_test_country($zones = array(1 => array()), $states = array(), $days = 0)
{
	return array('days' => $days, 'zones' => $zones, 'states' => $states);
}

function shipping_markup_test_details($methods, $countries, $product = array(), $timed = true)
{
	return pg_shipping_markup_details($methods, $countries, shipping_markup_test_product($product), 'DE', 'EUR', 'intval', $timed);
}

function test_shipping_markup_cost()
{
	$zone = shipping_markup_test_zone();
	$product = shipping_markup_test_product();

	pg_assert_same(500, pg_shipping_markup_cost(shipping_markup_test_method(), $zone, $product), 'flat');
	pg_assert_same(0, pg_shipping_markup_cost(shipping_markup_test_method(array('base_rate' => 0)), $zone, $product), 'free');
	pg_assert_same(1000, pg_shipping_markup_cost(
		shipping_markup_test_method(array('item_rate' => 100)),
		shipping_markup_test_zone(array('base_rate' => 200, 'item_rate' => 50)),
		shipping_markup_test_product(array('extra_shipping_cost' => 150))
	), 'every fixed part of one piece');
	pg_assert_same(500, pg_shipping_markup_cost(shipping_markup_test_method(array('item_rate' => 100, 'item_rate_first_item_excluded' => 1)), $zone, $product), 'the first item is free');

	// The checkout charges the base rates of a free shipping product too.
	pg_assert_same(700, pg_shipping_markup_cost(
		shipping_markup_test_method(array('item_rate' => 100, 'primary_weight_rate' => 10)),
		shipping_markup_test_zone(array('base_rate' => 200)),
		shipping_markup_test_product(array('free_shipping' => 1, 'extra_shipping_cost' => 150))
	), 'a product that ships free');
}

function test_shipping_markup_cost_not_certain()
{
	$zone = shipping_markup_test_zone();
	$product = shipping_markup_test_product();
	$weighed = shipping_markup_test_method(array('primary_weight_rate' => 10));
	$banded = array('variable_base_rate' => 1, 'base_rate_2_subtotal' => 5000);

	pg_assert_same(null, pg_shipping_markup_cost($weighed, $zone, $product), 'by weight');
	pg_assert_same(null, pg_shipping_markup_cost(shipping_markup_test_method(), shipping_markup_test_zone(array('primary_weight_rate' => 10)), $product), "by the zone's weight rate");
	pg_assert_same(500, pg_shipping_markup_cost($weighed, $zone, shipping_markup_test_product(array('primary_weight_points' => 0))), 'a product with no weight points');
	pg_assert_same(500, pg_shipping_markup_cost($weighed + array(), $zone, shipping_markup_test_product(array('primary_weight_points' => '0', 'secondary_weight_points' => 4))), 'the other weight has no rate');
	pg_assert_same(null, pg_shipping_markup_cost(shipping_markup_test_method($banded), $zone, $product), "by the cart's subtotal");
	pg_assert_same(500, pg_shipping_markup_cost(shipping_markup_test_method(array('base_rate_2_subtotal' => 0) + $banded), $zone, $product), 'no second band');
}

function test_shipping_markup_method_fixed()
{
	pg_assert_true(pg_shipping_markup_method_fixed(shipping_markup_test_method()), 'own rates');
	pg_assert_false(pg_shipping_markup_method_fixed(shipping_markup_test_method(array('stock_location_id' => 4))), 'pickup');
	pg_assert_false(pg_shipping_markup_method_fixed(shipping_markup_test_method(array('realtime_rate' => 1, 'service' => 'ups_ground'))), 'real-time');
	pg_assert_false(pg_shipping_markup_method_fixed(shipping_markup_test_method(array('realtime_rate' => 1, 'label_driver' => 'x'))), 'a label service asked');
	pg_assert_true(pg_shipping_markup_method_fixed(shipping_markup_test_method(array('service' => 'ups_ground'))), 'the service only names it');
}

function test_shipping_markup_time()
{
	$days = function ($number) {
		return array('@type' => 'QuantitativeValue', 'minValue' => $number, 'maxValue' => $number, 'unitCode' => 'DAY');
	};

	pg_assert_same(array('@type' => 'ShippingDeliveryTime', 'handlingTime' => $days(1), 'transitTime' => $days(2)), pg_shipping_markup_time(shipping_markup_test_method(), 0, 5), 'both parts, the country not asked');

	$time = pg_shipping_markup_time(shipping_markup_test_method(array('adjust_transit' => 1, 'handle_sat' => 0, 'handle_sun' => 0)), 3, 5);
	pg_assert_same($days(4), $time['handlingTime'], "the product's preparation is handling");
	pg_assert_same($days(7), $time['transitTime'], "the country's days are transit");
	pg_assert_same(5, count($time['businessDays']['dayOfWeek']), 'the handling days are named');

	$none = array('handle_days' => 0, 'base_transit_days' => 0);
	pg_assert_same(null, pg_shipping_markup_time(shipping_markup_test_method($none), 0, 0), 'no days: no time');
	pg_assert_same(array('@type', 'handlingTime'), array_keys(pg_shipping_markup_time(shipping_markup_test_method($none), 2, 0)), 'only the preparation is known');
	pg_assert_same(array('@type', 'transitTime'), array_keys(pg_shipping_markup_time(shipping_markup_test_method(array('handle_days' => 0)), 0, 0)), 'only the transit is known');
	pg_assert_same($days(0), pg_shipping_markup_time(shipping_markup_test_method($none + array('end_of_day' => '15:00:00')), 0, 0)['handlingTime'], 'an End of Day Time says same day');
	pg_assert_same(null, pg_shipping_markup_time(array_merge(shipping_markup_test_method(), array_fill_keys(array('ship_mon', 'ship_tue', 'ship_wed', 'ship_thu', 'ship_fri', 'ship_sat', 'ship_sun'), 0)), 0, 0), 'never sent: no time');
}

function test_shipping_markup_details_shape()
{
	$details = shipping_markup_test_details(array(shipping_markup_test_method()), array('DE' => shipping_markup_test_country()));

	pg_assert_same(1, count($details), 'one method, one country');
	pg_assert_same(array('@type' => 'MonetaryAmount', 'value' => '5.00', 'currency' => 'EUR'), $details[0]['shippingRate'], 'the rate');
	pg_assert_same(array('@type' => 'DefinedRegion', 'addressCountry' => 'DE'), $details[0]['shippingDestination'], 'the whole country');
	pg_assert_true(isset($details[0]['deliveryTime']), 'with its time');

	$late = shipping_markup_test_details(array(shipping_markup_test_method()), array('DE' => shipping_markup_test_country()), array(), false);
	pg_assert_same(array('@type', 'shippingRate', 'shippingDestination'), array_keys($late[0]), 'goods not here yet: no time');

	pg_assert_same(array(), shipping_markup_test_details(array(shipping_markup_test_method(array('primary_weight_rate' => 10))), array('DE' => shipping_markup_test_country())), 'no certain cost: no block');
	pg_assert_same(array(), shipping_markup_test_details(array(shipping_markup_test_method()), array('DE' => shipping_markup_test_country()), array('zones' => array(9))), 'a zone the product may not go to');
}

function test_shipping_markup_details_order_and_cap()
{
	$methods = array(
		shipping_markup_test_method(array('zones' => array(1 => shipping_markup_test_zone(), 2 => shipping_markup_test_zone(array('base_rate' => 300))))),
		shipping_markup_test_method(array('id' => 2, 'base_rate' => 100, 'zones' => array(2 => shipping_markup_test_zone()))),
		shipping_markup_test_method(array('id' => 3, 'base_rate' => 900)),
	);
	$told = array();

	foreach (shipping_markup_test_details($methods, array('AT' => shipping_markup_test_country(array(2 => array())), 'DE' => shipping_markup_test_country())) as $detail) {
		$told[] = $detail['shippingDestination']['addressCountry'] . ' ' . $detail['shippingRate']['value'];
	}

	pg_assert_same(array('DE 5.00', 'DE 9.00', 'AT 1.00', 'AT 8.00'), $told, "two zones: the shop's country first, then the cheapest");

	$world = array();

	foreach (range('A', 'Z') as $letter) {
		$world['X' . $letter] = shipping_markup_test_country();
	}

	$world['DE'] = shipping_markup_test_country();
	$details = shipping_markup_test_details(array(shipping_markup_test_method()), $world);
	pg_assert_same(PG_SHIPPING_MARKUP_MOST, count($details), 'a zone of the whole world is cut');
	pg_assert_same('DE', $details[0]['shippingDestination']['addressCountry'], "the shop's country is kept");

	pg_assert_same(1, count(shipping_markup_test_details(array(shipping_markup_test_method(), shipping_markup_test_method(array('id' => 2))), array('DE' => shipping_markup_test_country()))), 'two methods that say the same');
}

function test_shipping_markup_places_by_state()
{
	$costs = function ($zone_id) {
		return array(1 => 500, 2 => 800, 3 => 500)[$zone_id];
	};
	$states = array(11 => 'NY', 12 => 'CA');
	$whole = array(array('cost' => 500, 'regions' => array()));

	pg_assert_same($whole, pg_shipping_markup_places('US', shipping_markup_test_country(array(1 => array()), $states), array(1), $costs), 'the whole country');
	pg_assert_same($whole, pg_shipping_markup_places('US', shipping_markup_test_country(array(1 => array(), 3 => array(11)), $states), array(1, 3), $costs), 'the same cost in the named state');

	$apart = shipping_markup_test_country(array(1 => array(), 2 => array(11, 12)), $states);
	pg_assert_same(array(array('cost' => 800, 'regions' => array('CA', 'NY'))), pg_shipping_markup_places('US', $apart, array(1, 2), $costs), 'another cost by state: the named states alone');
	pg_assert_same(array(), pg_shipping_markup_places('CA', $apart, array(1, 2), $costs), 'nothing where Google reads no states');

	// A zone that names a state takes it from the whole-country zone, also
	// when the method does not serve it.
	pg_assert_same(array(), pg_shipping_markup_places('US', $apart, array(1), $costs), 'not the whole country');
}
