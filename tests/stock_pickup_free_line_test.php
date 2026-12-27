<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a pickup of goods that cost nothing: the rule that a free line
 * travels with a paid one is about carriage, which a pickup has none of.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/checkout_source.php');

function test_stock_pickup_free_line_goes_alone_when_collected()
{
	pg_assert_true(pg_stock_pickup_free_line_alone(3, array(3)), 'collected at the place the chosen method names');
	pg_assert_true(pg_stock_pickup_free_line_alone(3, array()), 'the method is a pickup, whatever is open now');
	pg_assert_true(!pg_stock_pickup_free_line_alone(0, array(3)), 'a delivery still needs a paid line, also where a pickup is offered');
	pg_assert_true(pg_stock_pickup_free_line_alone(null, array(3)), 'no method chosen yet and a place is open: the checkout asks again');
	pg_assert_true(!pg_stock_pickup_free_line_alone(null, array()), 'no method chosen and no place to collect at');
}

function test_stock_pickup_free_line_is_asked_by_cart_and_submit()
{
	foreach (array('shopping_cart.php', 'submit_order.php') as $file) {
		$source = pg_test_checkout_source($file);
		$from = strpos($source, '/* begin: check that there are no free order items alone in a ship to */');
		$part = substr($source, $from, strpos($source, '/* end: check that there are no free order items alone in a ship to */') - $from);

		pg_assert_contains('pg_stock_pickup_free_lines_alone(', $part, $file . ' asks whether the recipient collects');
	}
}
