<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the Applied Offers list of the shopping cart widget of pages
 * built with the visual editor. Of the order discounts a cart qualifies for,
 * apply_offers_to_cart() keeps the one that takes the most off
 * (pg_offer_best_order_discount(), kept in orders.discount_offer_id), but the
 * list named every order discount whose rule was met: a cart over both a
 * 10% and a 15% threshold listed both while the total carried one.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_cart_widget_lists_only_the_order_discount_applied()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_cart.php');

	$branch = strpos($source, "if (\$_pg_at === 'discount order') {");
	pg_assert_true($branch !== false, 'order discount branch found');

	$winner = strpos($source, 'if ($_pg_aid !== $_pg_doi) {', $branch);
	$listed = strpos($source, '$_pg_has_applicable = true;', $branch);

	pg_assert_true($winner !== false && $winner < $listed, 'an order discount other than the applied one is not listed');
}
