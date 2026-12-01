<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the classic shopping cart's save (shopping_cart.php). A shopper
 * who lowered a line's quantity there kept the File Upload answers and files
 * of the units the line no longer holds, and they went into the order; the
 * designer cart's save (cart_action.php) drops them, as every quantity the
 * cart itself lowers does (pg_pfu_quantity_lowered()).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The quantity update is followed by the drop of the units above it.
function test_classic_cart_lowered_quantity_drops_unit_files()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/shopping_cart.php');

	$update = strpos($source, '$query = "UPDATE order_items SET quantity = ? WHERE id = ?";');
	pg_assert_true($update !== false, 'quantity update found');

	$drop = strpos($source, "pg_pfu_quantity_lowered(\$order_item['id'], \$order_item['quantity'], \$posted_quantity);", $update);
	$shipping = strpos($source, 'update_shipping_cost_for_ship_to($ship_to_id);', $update);

	pg_assert_true($drop !== false, 'files of the units above the new quantity dropped');
	pg_assert_true($drop < $shipping, 'dropped with the quantity update');
}
