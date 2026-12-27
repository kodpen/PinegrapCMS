<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the total of the shopping cart widget of pages built with the
 * visual editor. The total is held at zero when the discount is larger than
 * what the cart charges (a discount kept in the session from before the cart
 * shrank, or a Preview that does not run the offers), but the token printed
 * the sum again whenever it was zero, so the cart showed "-₺5,00".
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_cart_widget_total_token_prints_the_held_total()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_cart.php');

	pg_assert_contains("'total' => max(0, \$subtotal + pg_order_tax_added(\$include, \$tax) + \$shipping - \$discount),", $source, 'total held at zero');
	pg_assert_contains("\$total_cents       = \$_pg_cart_totals['total'];", $source, 'and taken from there');
	pg_assert_contains("'__cart_total'                 => \$fmt_money(\$total_cents),", $source, 'token prints the held total');
}
