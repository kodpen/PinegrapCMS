<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the counter sale's empty cart (add_order.php,
 * assets/js/add_order.js): the column headings are left out while the cart
 * holds no line.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// The empty cart is one row spanning every column, so the browser laid the
// headings out on its own widths: Qty, VAT and Amount stood elsewhere than
// over the lines and jumped across the card with the first scan. The
// headings are hidden while the cart is empty, on the page and after every
// answer that redraws the cart.
function test_add_order_empty_cart_hides_the_headings()
{
	$page = file_get_contents(dirname(__DIR__) . '/pinegrap/add_order.php');
	pg_assert_contains('<thead id="pg_sale_head"\' . (($totals[\'count\'] > 0) ? \'\' : \' hidden\') . \'>', $page, 'the page hides them for an empty cart');

	$script = file_get_contents(dirname(__DIR__) . '/pinegrap/assets/js/add_order.js');
	pg_assert_contains('el.head.hidden = (state.count === 0);', $script, 'renderCart() hides or shows them');
}
