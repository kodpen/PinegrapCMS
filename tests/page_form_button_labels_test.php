<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the button labels of the page form (includes/forms/page_form.php):
 * a label left empty stays empty, and its box names the words the site prints,
 * in the site's language and not in the panel's.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/forms/page_form.php');

function test_page_form_button_label_words()
{
	$source = pg_tr_source_language();
	$site = pg_site_lang(function () { return lang('Update Cart'); });

	// The panel in another language than the site.
	pg_tr_hold_language(($source === 'de') ? 'en' : 'de', function () use ($site) {
		pg_assert_same($site, pg_page_form_button_label_shown('update'), 'the site\'s language');
	});

	pg_assert_same(pg_site_lang(function () { return lang(array('string' => 'Update {var:1}', 'vars' => 'Basket & Co')); }), pg_page_form_button_label_shown('update', 'Basket & Co'), 'the page\'s own word for the cart');
	pg_assert_same(pg_site_lang(function () { return lang('Checkout'); }), pg_page_form_button_label_shown('checkout'));
	pg_assert_same(pg_site_lang(function () { return lang('Continue'); }), pg_page_form_button_label_shown('add'));
	pg_assert_same(pg_site_lang(function () { return lang('Sign Up'); }), pg_page_form_button_label_shown('sign_up'));
}

// Neither an opened page nor a new one is handed a label to store.
function test_page_form_button_labels_are_not_filled_in()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/forms/page_form.php');
	pg_assert_same(0, preg_match("/_properties\\['\\w+_button_label'\\] = '/", $source), 'no fixed label');

	foreach (array('express_order_update', 'order_form_add', 'shopping_cart_update', 'shopping_cart_checkout', 'affiliate_sign_up_form_submit', 'catalog_detail_add') as $box) {
		pg_assert_same(1, preg_match('/id="' . $box . '_button_label"[^\n]*placeholder="\' \. h\(pg_page_form_button_label_shown\(/', $source), $box . ': the box names the words');
	}

	foreach (pg_page_form_new_page_properties() as $type => $properties) {
		foreach (array_keys($properties) as $name) {
			pg_assert_false(substr($name, -13) === '_button_label', $type . ': ' . $name);
		}
	}
}
