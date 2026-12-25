<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the legacy page cart region (<cart></cart> in
 * includes/fn/cart_header_late.php): the item count leaves out the lines saved for later,
 * so a cart holding only saved lines shows no cart region.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The count query of the cart region appends the active-line filter.
function test_legacy_cart_region_counts_active_lines_only()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/cart_header_late.php');
	pg_assert_true((bool) preg_match('/"SELECT SUM\(quantity\) FROM order_items WHERE order_id = \?" \. pg_order_item_active_sql\(\)/', $source), 'saved-for-later lines are not counted');
}
