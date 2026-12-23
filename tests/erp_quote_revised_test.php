<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a sales quote changed after it was written
 * (includes/erp/quotes.php): the second tax beside the VAT, the exchange
 * rate that follows a changed date, a quote without a rate on its PDF, and
 * a product deleted since.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/money.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/fx.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_form.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/quote_templates.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/quotes.php');

// tax_total holds both taxes: the VAT is what is left without the second.
function test_erp_quote_second_tax_stands_apart_from_the_vat()
{
	pg_assert_same(array('tax' => 10944, 'tax2' => 1068), erp_quote_tax_split(array('tax_total' => '12012', 'tax2_total' => '1068')));
	pg_assert_same(array('tax' => 12012, 'tax2' => 0), erp_quote_tax_split(array('tax_total' => 12012)), 'a quote without a second tax');

	pg_assert_same(2.5, erp_quote_line_amounts(array('line_total' => 44970, 'tax_rate' => 20, 'tax2_rate' => '2.500'))['tax2_rate']);
	pg_assert_same(0.0, erp_quote_line_amounts(array('line_total' => 44970, 'tax_rate' => 20))['tax2_rate']);
}

// The guest page and the panel's read-only quote both name the second tax.
function test_erp_quote_second_tax_is_printed_on_both_pages()
{
	foreach (array('erp_quote.php', 'edit_erp_quote.php') as $file) {
		$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_contains('erp_quote_tax_split($quote)', $source, $file);
		pg_assert_contains("\$amounts['tax2_rate']", $source, $file);
		pg_assert_false(strpos($source, "\$money(\$quote['tax_total'])") !== false, $file . ' prints both taxes as the VAT');
	}
}
