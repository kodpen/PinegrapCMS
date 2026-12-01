<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the checks the shopping cart and express order widgets of pages
 * built with the visual editor run before drawing the cart. They ran only the
 * stock check: a product's minimum and maximum quantity (check_quantity())
 * and a calendar event's places (check_reservations()) were left to the
 * submit, so the cart showed and totalled 50 of a product limited to 5, and
 * the payment step sent the visitor back with a notice. The legacy cart and
 * express order pages run all three, in this order.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Each widget runs the quantity, stock and reservation checks, in the
// legacy order, before the prices are brought up to date.
function test_cart_widgets_run_quantity_and_reservation_checks()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_cart.php');

	foreach (array('_render_system_widget_shopping_cart' => '_pg_cart_form_lf', '_render_system_widget_express_order' => '_eo_lf') as $function => $form) {
		$start = strpos($source, 'function ' . $function . '(');
		pg_assert_true($start !== false, $function . ': found');

		$quantity = strpos($source, 'check_quantity($' . $form . ');', $start);
		$inventory = strpos($source, 'check_inventory($' . $form . ');', $start);
		$reservations = strpos($source, 'check_reservations($' . $form . ');', $start);
		$prices = strpos($source, 'update_order_item_prices();', $start);

		pg_assert_true($quantity !== false && $quantity < $inventory, $function . ': quantity checked before the stock');
		pg_assert_true($reservations !== false && $inventory < $reservations, $function . ': reservations checked after the stock');
		pg_assert_true($reservations < $prices, $function . ': checks run before the prices');
	}
}
