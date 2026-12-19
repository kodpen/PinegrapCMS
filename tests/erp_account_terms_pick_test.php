<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source pins for how the ERP line editor applies an account's terms when a
 * product is picked: a discount the terms put in a line's discount box is
 * taken back out when another product is picked on that line, unless it was
 * changed by hand since. A line drawn from a saved draft or quote carries
 * the same mark when its discount is the account terms' for its product, and
 * the hint gives the list price in the money format.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_form.php');

function test_erp_account_terms_discount_left_by_previous_pick_is_cleared()
{
	$source = (string) file_get_contents(dirname(__DIR__) . '/pinegrap/assets/js/erp_invoice_editor.js');
	$fill = substr($source, strpos($source, 'function fillFromProduct('));
	$fill = substr($fill, 0, strpos($fill, 'function showThumb('));

	// The discount the terms wrote is remembered on the line ...
	pg_assert_contains('row.dataset.erpTermsDiscount = ', $fill);
	// ... and cleared on the next pick only while the box still holds it.
	pg_assert_contains('discount.value.trim() === row.dataset.erpTermsDiscount', $fill);
	pg_assert_true(
		strpos($fill, 'discount.value.trim() === row.dataset.erpTermsDiscount') < strpos($fill, 'terms.discount_rate > 0'),
		'the old discount is cleared before the new terms are applied'
	);
}

function test_erp_saved_line_discount_marked_only_when_it_is_the_terms()
{
	$discount = array('price' => 0, 'discount_rate' => 12.5, 'source' => 'product');

	pg_assert_same('12.5', erp_invoice_form_terms_discount('12.5', $discount), 'the terms discount is marked');
	pg_assert_same('12.5', erp_invoice_form_terms_discount('12.500', $discount), 'the same rate written with zeros');
	pg_assert_same('', erp_invoice_form_terms_discount('10', $discount), 'a discount typed by hand is not marked');
	pg_assert_same('', erp_invoice_form_terms_discount('', $discount), 'no discount, no mark');
	pg_assert_same('', erp_invoice_form_terms_discount('12.5', null), 'no terms, no mark');
	pg_assert_same('', erp_invoice_form_terms_discount('12.5', array('price' => 45000, 'discount_rate' => 12.5, 'source' => 'product')), 'an own price puts no discount in the box');
	pg_assert_same('7', erp_invoice_form_terms_discount('7', array('price' => 0, 'discount_rate' => 7.0, 'source' => 'account')), 'the account-wide discount is marked too');
}

function test_erp_saved_line_row_carries_the_terms_mark()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/invoice_form.php');
	$row = substr($source, strpos($source, 'function erp_invoice_form_line_row('));

	pg_assert_contains('data-erp-terms-discount="', $row);
	pg_assert_contains("erp_invoice_form_terms_discount(", substr($source, strpos($source, 'function erp_invoice_form_cards(')));
}

function test_erp_account_price_hint_shows_the_list_price_as_money()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/erp_invoice_editor.js');

	pg_assert_contains('fill(texts.accountPrice, formatMoney(product.price, baseCurrency))', $source);
	pg_assert_false(strpos($source, 'fill(texts.accountPrice, formatPrice(') !== false, 'the input box format is not used in the hint');
}
