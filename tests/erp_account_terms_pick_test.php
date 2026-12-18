<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Source pins for how the ERP line editor applies an account's terms when a
 * product is picked: a discount the terms put in a line's discount box is
 * taken back out when another product is picked on that line, unless it was
 * changed by hand since.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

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
