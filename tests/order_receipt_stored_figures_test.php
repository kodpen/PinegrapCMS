<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * The receipt page, its e-mail and plain text (get_order_receipt.php,
 * get_order_receipt_in_plain_text.php) and the order view in My Account
 * (get_view_order_screen_content.php): the tax of the recurring charges and
 * the shipping an order was charged stay after the store switched Tax or
 * Shipping off, or the rows do not add up to the total below them.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function order_receipt_stored_figures_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_order_receipt_period_tax_asks_the_order()
{
	foreach (array('get_order_receipt.php' => 2, 'get_order_receipt_in_plain_text.php' => 1) as $file => $count) {
		pg_assert_same($count, substr_count(order_receipt_stored_figures_source($file), "if (pg_order_view_period_tax_shown(ECOMMERCE_TAX, \$payment_period['tax'])) {"), $file);
	}
}

function test_order_shipping_is_shown_when_it_was_charged()
{
	$placed = array('status' => 'complete', 'shipping' => '1500');

	pg_assert_true(pg_order_view_shipping_shown(false, $placed), 'charged before Shipping was switched off');
	pg_assert_false(pg_order_view_shipping_shown(false, array('status' => 'complete', 'shipping' => '0')), 'no shipping charged');
	pg_assert_false(pg_order_view_shipping_shown(false, array('status' => 'incomplete', 'shipping' => '1500')), 'a cart follows the setting');
	pg_assert_false(pg_order_view_shipping_shown(false, array()), 'no order');
	pg_assert_true(pg_order_view_shipping_shown(true, array('status' => 'complete', 'shipping' => '0')), 'Shipping on: as before');
}

function test_order_pages_ask_the_order_for_its_shipping()
{
	foreach (array('get_order_receipt.php', 'get_order_receipt_in_plain_text.php', 'get_view_order_screen_content.php') as $file) {
		$source = order_receipt_stored_figures_source($file);

		pg_assert_same(1, substr_count($source, 'ECOMMERCE_SHIPPING'), $file . ' reads the setting in one place');
		pg_assert_same(1, preg_match('/SELECT(?:(?!FROM orders).)*\bshipping,(?:(?!FROM orders).)*FROM orders/s', $source), $file . ' reads the order\'s shipping');
		pg_assert_contains('$shipping_shown = pg_order_view_shipping_shown(ECOMMERCE_SHIPPING, $row);', $source, $file);
	}

	// The layouts' row follows the cost, not only the product as it is today.
	foreach (array('get_order_receipt.php', 'get_view_order_screen_content.php') as $file) {
		pg_assert_contains('if ($shippable_items or ($shipping > 0)) {', order_receipt_stored_figures_source($file), $file);
	}
}
