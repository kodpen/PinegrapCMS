<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the recurring charges' sums in the cart (get_shopping_cart.php)
 * and on Express Order (get_express_order.php): a refused submit draws the
 * payment period as it was posted, which the pages' own list may not hold.
 * Its sum was added to nothing (a PHP warning), and a custom layout printed
 * the amount without its period's name.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The classic page and the custom layout of both screens.
function test_cart_and_express_order_add_a_period_through_one_function()
{
	foreach (array('get_shopping_cart.php', 'get_express_order.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_same(2, substr_count($source, '$payment_periods = pg_order_view_period_add($payment_periods, '), $file);
		pg_assert_same(0, preg_match('/\$payment_periods\[.+\]\[\'(subtotal|tax)\'\] \+=/', $source), $file . ' adds to no missing sum');
	}
}

// The pages' list as it starts: a listed period keeps its own name, one that
// is not in it gets a row with a name, so no layout prints a bare amount.
function test_cart_period_not_listed_has_a_name_and_its_sum()
{
	$periods = array(
		'Unknown' => array('exists' => false, 'subtotal' => 0),
		'Monthly' => array('name' => 'Monthly (own word)', 'exists' => false, 'subtotal' => 0),
	);
	$periods = pg_order_view_period_add($periods, 'Monthly', 79.95, 0);
	$periods = pg_order_view_period_add($periods, 'Hourly', 25, 0);
	$periods = pg_order_view_period_add($periods, 'Hourly', 10, 0);

	pg_assert_same('Monthly (own word)', $periods['Monthly']['name']);
	pg_assert_same(79.95, $periods['Monthly']['subtotal']);
	pg_assert_same('Hourly', $periods['Hourly']['name']);
	pg_assert_same(true, $periods['Hourly']['exists']);
	pg_assert_same(35, $periods['Hourly']['subtotal']);
	pg_assert_same(false, $periods['Unknown']['exists'], 'an unused period stays unused');
}
