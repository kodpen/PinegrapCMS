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
