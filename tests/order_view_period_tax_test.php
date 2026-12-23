<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The Recurring Charges of an order in My Account
 * (get_view_order_screen_content.php): an order charged tax keeps its tax
 * row and its total after the store switched Tax off, as the order's own tax
 * row above it does.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_order_view_period_tax_is_shown_when_it_was_charged()
{
	pg_assert_true(pg_order_view_period_tax_shown(false, 3.6), 'charged before Tax was switched off');
	pg_assert_false(pg_order_view_period_tax_shown(false, 0), 'no tax, no row');
	pg_assert_true(pg_order_view_period_tax_shown(true, 0), 'Tax on: the row as before');
	pg_assert_false(pg_order_view_period_tax_shown(false, -1.2), 'a negative tax is shown as none');
}

function test_order_view_page_asks_it_in_both_layouts()
{
	$page = file_get_contents(PG_FUNCTIONS_DIR . '/get_view_order_screen_content.php');

	pg_assert_same(2, substr_count($page, "if (pg_order_view_period_tax_shown(ECOMMERCE_TAX, \$payment_period['tax'])) {"));
}

// A recurring product saved without a payment period: its line named no key of
// the list, and PHP warned "Undefined array key" for the subtotal and the tax.
function test_order_view_period_add_takes_a_period_that_is_not_listed()
{
	$listed = array('Monthly' => array('name' => 'Monthly', 'exists' => false, 'subtotal' => 0, 'tax' => 0));
	$warned = array();

	set_error_handler(function ($level, $message) use (&$warned) {
		$warned[] = $message;

		return true;
	});
	$periods = pg_order_view_period_add($listed, '', 10.5, 2.1);
	$periods = pg_order_view_period_add($periods, '', 4.5, 0.9);
	$periods = pg_order_view_period_add($periods, 'Monthly', 7, 1);
	restore_error_handler();

	pg_assert_same(array(), $warned);
	pg_assert_same(array('Monthly', ''), array_keys($periods));
	pg_assert_same(true, $periods['']['exists']);
	pg_assert_same('', $periods['']['name']);
	pg_assert_same(15.0, $periods['']['subtotal']);
	pg_assert_same(3.0, $periods['']['tax']);
	pg_assert_same(7, $periods['Monthly']['subtotal']);

	$page = file_get_contents(PG_FUNCTIONS_DIR . '/get_view_order_screen_content.php');
	pg_assert_same(2, substr_count($page, '$payment_periods = pg_order_view_period_add('), 'both layouts');
}
