<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The methods offered to a recipient whose lines share no served zone
 * (includes/fn/shipping_forced_methods.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_FUNCTIONS_DIR')) {
	define('PG_FUNCTIONS_DIR', dirname(__DIR__) . '/pinegrap');
}

require_once dirname(__DIR__) . '/pinegrap/includes/fn/shipping_forced_methods.php';

// A line without a method leaves nothing to offer, whatever the order of the lines.
function test_shipping_forced_methods_a_line_without_a_method_leaves_nothing_to_offer()
{
	$served = array('shipping_methods' => array('5'), 'largest_transit' => 0);
	$unserved = array('shipping_methods' => array(), 'largest_transit' => 0);

	pg_assert_same(array('shipping_methods' => array(), 'unserved' => 1), pg_forced_shipping_methods(array($served, $unserved)));
	pg_assert_same(array('shipping_methods' => array(), 'unserved' => 0), pg_forced_shipping_methods(array($unserved, $served)));
	pg_assert_same(array('shipping_methods' => array(), 'unserved' => 1), pg_forced_shipping_methods(array($served, array('product_id' => 7))));
}

// Lines that each have a method are sent by those of the fastest line.
function test_shipping_forced_methods_lines_with_methods_are_sent_by_the_fastest_line()
{
	$slow = array('shipping_methods' => array('5', '6'), 'largest_transit' => '10');
	$fast = array('shipping_methods' => array('7'), 'largest_transit' => '9');

	pg_assert_same(array('shipping_methods' => array('7'), 'unserved' => null), pg_forced_shipping_methods(array($slow, $fast)));
	pg_assert_same(array('shipping_methods' => array('7'), 'unserved' => null), pg_forced_shipping_methods(array($fast, $slow)));
	pg_assert_same(array('shipping_methods' => array(), 'unserved' => null), pg_forced_shipping_methods(array()));
}

// Every place that forces a method asks the one function, and says which line has none.
function test_shipping_forced_methods_every_place_asks_the_one_function()
{
	foreach (array('shipping.php' => 1, 'get_shipping_method.php' => 2, 'shipping_address_and_arrival.php' => 1) as $file => $times) {
		$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/' . $file);

		pg_assert_same($times, substr_count($source, '= pg_forced_shipping_methods('), $file);
		pg_assert_same(0, substr_count($source, 'smallest_transit_for_order_items'), $file);
	}

	pg_assert_same(2, substr_count((string) file_get_contents(dirname(__DIR__) . '/pinegrap/get_shipping_method.php'), 'h(pg_forced_shipping_unserved_text('));
	pg_assert_same(1, substr_count((string) file_get_contents(dirname(__DIR__) . '/pinegrap/shipping.php'), "'code' => 'line_without_method'"));
}
