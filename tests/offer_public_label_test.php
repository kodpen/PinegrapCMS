<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for pg_offer_public_label() in includes/fn/ecommerce.php and its
 * readers: an offer saved without a message is named by its code, not by an
 * empty bullet, an empty claim box or empty brackets.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_offer_public_label_order_preview_lines()
{
	$html = _pg_op_offers_html(array(array('code' => 'SPRING', 'description' => ''), array('code' => 'X1', 'description' => '10% off')));
	pg_assert_contains('<li>SPRING</li>', $html, 'no message: the code');
	pg_assert_contains('<li>10% off</li>', $html, 'a message is kept');
}

// The claim box and the "valid, but" notice read their offers from the
// database, so the source is read.
function test_offer_public_label_cart_box_and_notice()
{
	$cart = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_cart.php');
	pg_assert_contains('$label = pg_offer_public_label($offer);', $cart, 'the claim box');
	$notice = file_get_contents(PG_FUNCTIONS_DIR . '/shopping_cart.php');
	pg_assert_contains("\$offer['description'] = pg_offer_public_label(\$offer);", $notice, 'the notice');
	pg_assert_same(1, preg_match('/offers\.code,\s+offers\.description,/', $notice), 'the notice reads the code too');
}
