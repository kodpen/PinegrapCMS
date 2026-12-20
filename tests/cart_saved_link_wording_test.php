<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for two cart and checkout wordings: the saved-cart sentence does not
 * repeat the cart section's label ("Your Your cart is saved"), and the cart
 * starter's summary card is headed "Order summary" like the checkout's,
 * not with the search result's "Excerpt".
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_saved_cart_message_does_not_repeat_the_label()
{
	$text = _eo_saved_cart_message();
	pg_assert_same('This cart is saved. To return to it later, use this link:', $text);
	pg_assert_true(strpos($text, '{var:') === false, 'no placeholder left');
}

function test_saved_cart_designer_preview_uses_the_same_sentence()
{
	$src = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_true(strpos($src, "_sdT('This cart is saved. To return to it later, use this link:')") !== false, 'preview sentence');
	pg_assert_true(strpos($src, 'Your {var:1} is saved') === false, 'old sentence gone from the preview');
}

function test_cart_starter_summary_card_is_headed_order_summary()
{
	$src = file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	$at = strpos($src, "customName: _sdT('Summary Card')");
	pg_assert_true($at !== false, 'summary card found');
	$heading = substr($src, $at, 300);
	pg_assert_true(strpos($heading, "text: _sdT('Order summary')") !== false, 'heading is Order summary');
	pg_assert_true(strpos($heading, "_sdT('Excerpt')") === false, 'not Excerpt');
}
