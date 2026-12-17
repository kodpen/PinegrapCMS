<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the checkout's shipping rate: update_shipping_cost_for_ship_to()
 * (shipping.php) prices a stored recipient. A recipient left with no line in
 * the cart (every line saved for later) is charged nothing; before, it kept
 * its method's and zone's base rates and the order total charged them. The
 * function needs a database, so its wiring is pinned on the source.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The body of a function of a file, up to the next top-level function.
function _shipping_rates_hunt_function($file, $name)
{
	$src = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
	$start = strpos($src, 'function ' . $name . '(');
	pg_assert_true($start !== false, $name . ' is found');
	$end = strpos($src, "\nfunction ", $start + 1);
	return substr($src, $start, ($end === false) ? null : $end - $start);
}

// A recipient whose lines are all saved for later ships nothing: its cost is
// written as 0 before any rate is added, and a failed count is no empty cart.
function test_shipping_recipient_without_cart_lines_is_charged_nothing()
{
	$body = _shipping_rates_hunt_function('shipping.php', 'update_shipping_cost_for_ship_to');
	$count = strpos($body, 'SELECT COUNT(*)');
	$zero = strpos($body, "shipping_cost = '0'");
	$base = strpos($body, 'get_shipping_method_base_rate(');

	pg_assert_true($count !== false, 'the recipient\'s cart lines are counted');
	pg_assert_true($zero !== false, 'a recipient with none is written 0');
	pg_assert_true(($base !== false) && ($zero < $base), 'before the base rate is added');
	pg_assert_contains('pg_order_item_active_sql()', substr($body, $count, 400), 'a saved line is not counted');
	pg_assert_contains("=== '0'", substr($body, $count, 600), 'only a count of 0 empties the cost');
}
