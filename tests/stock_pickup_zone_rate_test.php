<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the zone rates of a pickup at a location: the method is free, so
 * it takes none of the zone's base, weight or item rates in any of the five
 * copies of the shipping rate formula.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A method naming a location takes no zone rate; any other keeps them.
function test_stock_pickup_zone_rates_zeroed_for_pickup()
{
	$rates = array(500, 120, 30, 250);

	pg_assert_same(array(0, 0, 0, 0), pg_stock_pickup_zone_rates($rates, 4), 'a pickup takes no zone rate');
	pg_assert_same(array(0, 0, 0, 0), pg_stock_pickup_zone_rates($rates, '4'), 'a location id read as text is a pickup too');
	pg_assert_same($rates, pg_stock_pickup_zone_rates($rates, 0), 'a method naming no location keeps the zone rates');
	pg_assert_same($rates, pg_stock_pickup_zone_rates($rates, null), 'no location read keeps the zone rates');
	pg_assert_same($rates, pg_stock_pickup_zone_rates($rates, -1), 'a negative id is no location');
}

// The recipient's sum as the copies work it out: zone base rate plus, per
// line, the zone weight and item rates times the quantity, plus the
// product's extra shipping cost (left as it is for a pickup).
function test_stock_pickup_zone_rates_in_the_rate_sum()
{
	$sum = function ($location_id) {
		list($base, $primary, $secondary, $item) = pg_stock_pickup_zone_rates(array(500, 100, 10, 200), $location_id);
		$lines = array(
			array('primary' => 2, 'secondary' => 3, 'quantity' => 2, 'extra' => 50),
			array('primary' => 1, 'secondary' => 0, 'quantity' => 1, 'extra' => 0),
		);
		$cost = $base;

		foreach ($lines as $line) {
			$cost += ($line['primary'] * $primary * $line['quantity']) + ($line['secondary'] * $secondary * $line['quantity']) + ($item * $line['quantity']) + ($line['extra'] * $line['quantity']);
		}

		return $cost;
	};

	pg_assert_same(500 + 400 + 60 + 400 + 100 + 100 + 200, $sum(0), 'a normal method pays the zone');
	pg_assert_same(100, $sum(3), 'a pickup pays no zone rate, only the extra shipping cost');
}

// Every copy of the formula passes its zone rates through the helper.
function test_stock_pickup_zone_rates_every_copy()
{
	$expected = array('shipping.php' => 2, 'shipping_method.php' => 1, 'get_shipping_method.php' => 2);

	foreach ($expected as $file => $count) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same($count, substr_count($source, '= pg_stock_pickup_zone_rates('), $file . ': every copy drops the zone rates of a pickup');
	}
}
