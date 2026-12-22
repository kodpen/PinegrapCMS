<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the language of the cart and checkout pages: the saved-cart link
 * starts at the directory of the language the page is drawn in
 * (_eo_saved_cart_path()), and the card's expiry box shows the short form of
 * month and year in that language.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_saved_cart_path_keeps_the_language()
{
	pg_assert_same('/cart', _eo_saved_cart_path('cart', '/cart', '/', '/'), 'the source language');
	pg_assert_same('/fr/cart', _eo_saved_cart_path('cart', '/fr/cart?x=1', '/', '/fr/'), 'a translated page');
	pg_assert_same('/shop/fr/cart', _eo_saved_cart_path('cart', '/shop/fr/cart', '/shop/', '/shop/fr/'), 'a site in a folder');
}

function test_saved_cart_path_from_the_request_address()
{
	pg_assert_same('/cart', _eo_saved_cart_path('', '/cart?r=ABC', '/', '/'), 'without the query');
	pg_assert_same('/fr/cart', _eo_saved_cart_path('', '/fr/cart?r=ABC', '/', '/fr/'), 'the language once');
	pg_assert_same('/shop/cart', _eo_saved_cart_path('', '/shop/cart', '/shop/', '/shop/'), 'the folder once');
	pg_assert_same('/fr/cart', _eo_saved_cart_path('', '/cart', '/', '/fr/'), 'the language added');
	pg_assert_same('/fr/', _eo_saved_cart_path('', '/fr', '/', '/fr/'), 'the language\'s home');
	pg_assert_same('/', _eo_saved_cart_path('', '', '/', '/'), 'no address');
}

function test_card_expiry_box_is_in_the_language_of_the_page()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/widgets_express_order.php');
	pg_assert_same(0, preg_match('~AA ?/ ?YY~', $source), 'no fixed Turkish form');
	pg_assert_contains('pgExp.setAttribute(\'placeholder\', {$_eo_label_exp_format});', $source, 'the script');
	pg_assert_contains("lang('MM/YY')", $source);
	foreach (array('tr' => 'AA/YY', 'de' => 'MM/JJ', 'fr' => 'MM/AA', 'es' => 'MM/AA') as $language => $form) {
		$words = json_decode(file_get_contents(PG_FUNCTIONS_DIR . '/includes/local/' . $language . '/m.json'), true);
		pg_assert_same($form, $words['MM/YY'], $language);
	}
}
