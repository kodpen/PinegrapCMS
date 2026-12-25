<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a building firm's papers: what a quote says is left to bill when
 * the invoice withholds a part of the VAT, whom a quote and a purchase order
 * are e-mailed to, and the width of the customer's quote page.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/bootstrap.php');

function erp_building_firm_quote($fields = array())
{
	return array_merge(array('status' => 'invoiced', 'valid_until' => '2099-01-01', 'currency' => 'TRY',
		'grand_total' => '12000000', 'withholding_total' => '0', 'invoice_status' => 'issued', 'invoice_currency' => 'TRY',
		'invoice_grand_total' => '11200000', 'invoice_withholding_total' => '800000'), $fields);
}

// The VAT the buyer pays to the tax office is billed all the same.
function test_building_firm_withheld_vat_is_not_left_to_bill()
{
	pg_assert_same(0, erp_quote_left_unbilled(erp_building_firm_quote()));
	pg_assert_same(6000000, erp_quote_left_unbilled(erp_building_firm_quote(array('invoice_grand_total' => '5600000', 'invoice_withholding_total' => '400000'))));
}

// The other way round: a quote that withholds, an invoice that does not.
function test_building_firm_part_left_is_named_beside_a_withholding_quote()
{
	pg_assert_same(800000, erp_quote_left_unbilled(erp_building_firm_quote(array('grand_total' => '11200000', 'withholding_total' => '800000',
		'invoice_grand_total' => '11200000', 'invoice_withholding_total' => '0'))));
}

function test_building_firm_quote_reads_the_invoice_withholding()
{
	pg_assert_contains('i.withholding_total AS invoice_withholding_total', file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/quotes.php'));
}

// The Invoice e-mail address takes invoices. A quote is signed and an order
// is confirmed by the firm itself.
function test_building_firm_quote_and_order_go_to_the_account_address()
{
	$both = array('account_email' => 'head@school.example', 'invoice_email' => 'accounts@school.example');

	pg_assert_same('head@school.example', erp_account_mail_address($both));
	pg_assert_same('accounts@school.example', erp_account_mail_address(array('account_email' => ' ') + $both));
	pg_assert_same('', erp_account_mail_address(array()));

	foreach (array('quotes', 'purchase_orders') as $file) {
		pg_assert_contains("'to' => erp_account_mail_address(", file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/' . $file . '.php'), $file);
	}
}

function test_building_firm_quote_page_is_wide_enough_for_its_lines()
{
	$css = file_get_contents(PG_FUNCTIONS_DIR . '/assets/css/cart_quote.css');

	pg_assert_contains('class="pg-cart-quote-card pg-cart-quote-wide"', file_get_contents(PG_FUNCTIONS_DIR . '/erp_quote.php'));
	pg_assert_true(preg_match('/\.pg-cart-quote-wide\s*\{\s*max-width:\s*60rem;/', $css) === 1);
	pg_assert_true(strpos($css, '@media screen and (max-width: 819.98px)') !== false);
}
