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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/document.php');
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

// Where the stored rate came from is kept with the form: erp_quotes has no
// column for it.
function test_erp_quote_rate_origin_from_the_stored_form()
{
	$quote = array('currency' => 'EUR', 'exchange_rate' => '1.20000000', 'issue_date' => '2026-12-20', 'form_data' => json_encode(array(
		'currency' => 'EUR', 'exchange_rate' => 1.2, 'exchange_rate_date' => '2026-12-18', 'exchange_rate_source' => 'frankfurter')));

	pg_assert_same(array('exchange_rate_source' => 'frankfurter', 'exchange_rate_date' => '2026-12-18'), erp_quote_rate_origin($quote));

	$unknown = array('exchange_rate_source' => '', 'exchange_rate_date' => '2026-12-20');
	pg_assert_same($unknown, erp_quote_rate_origin(array('exchange_rate' => '1.30000000') + $quote), 'the form names another rate');
	pg_assert_same($unknown, erp_quote_rate_origin(array('currency' => 'GBP') + $quote), 'the form names another currency');
	pg_assert_same($unknown, erp_quote_rate_origin(array('form_data' => null) + $quote), 'no form');
	pg_assert_same($unknown, erp_quote_rate_origin(array('form_data' => '{"currency":["EUR"],"exchange_rate":[1.2]}') + $quote), 'a form that cannot be read');
}

// A quote moved to another day takes that day's recorded rate, as a draft
// does; one typed by hand stays.
function test_erp_quote_rate_follows_a_changed_date()
{
	$quote = array('currency' => 'EUR', 'exchange_rate' => '1.20000000', 'issue_date' => '2026-12-20', 'form_data' => json_encode(array(
		'currency' => 'EUR', 'exchange_rate' => 1.2, 'exchange_rate_date' => '2026-12-18', 'exchange_rate_source' => 'frankfurter')));
	$recorded = array('rate' => 1.05, 'rate_date' => '2026-11-20', 'source' => 'frankfurter');

	$pick = erp_invoice_form_rate(1.2, $recorded, '2026-11-20', erp_quote_rate_origin($quote) + $quote, 'EUR');
	pg_assert_same(1.05, $pick['rate']);
	pg_assert_same('frankfurter', $pick['source']);

	$quote['form_data'] = str_replace('frankfurter', 'manual', $quote['form_data']);
	$pick = erp_invoice_form_rate(1.2, $recorded, '2026-11-20', erp_quote_rate_origin($quote) + $quote, 'EUR');
	pg_assert_same(1.2, $pick['rate']);

	pg_assert_contains('erp_quote_rate_origin($quote) + $quote', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/quotes.php'), 'erp_quote() reads it');
	pg_assert_contains("'exchange_rate_date' => (string) (\$quote['exchange_rate_date'] ??", (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/quotes.php'), 'the PDF names the day of the rate');
}

// A document without a rate prints neither the rate nor a total worked out
// with it: the PDF read "0.0000" and "$0.00".
function test_erp_document_without_a_rate_prints_none()
{
	pg_assert_true(erp_document_rate_shown('EUR', '1.20000000', 'USD'));
	pg_assert_false(erp_document_rate_shown('EUR', '0.00000000', 'USD'), 'no rate is known');
	pg_assert_false(erp_document_rate_shown('USD', '1.00000000', 'USD'), 'the home currency');

	pg_assert_contains('$is_foreign = erp_document_rate_shown(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/document.php'));
}

// A product deleted since the quote was written is let go, on a copy and on
// the invoice draft; the line keeps its words and its price.
function test_erp_quote_lines_let_a_deleted_product_go()
{
	$lines = array(
		array('product_id' => 70, 'description' => 'Chair', 'unit_price' => 13990),
		array('product_id' => 0, 'description' => 'Assembly', 'unit_price' => 8000),
		array('product_id' => 71, 'description' => 'Desk', 'unit_price' => 5000),
	);
	$known = erp_quote_template_lines_known($lines, array(71));

	pg_assert_same(1, $known['dropped']);
	pg_assert_same(array(0, 0, 71), array_column($known['lines'], 'product_id'));
	pg_assert_same($lines[0]['unit_price'], $known['lines'][0]['unit_price']);

	$copy = (string) file_get_contents(PG_FUNCTIONS_DIR . '/add_erp_quote.php');
	pg_assert_contains('$known = erp_quote_lines_known(erp_quote_lines($source));', $copy);

	$quotes = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/quotes.php');
	pg_assert_contains("\$data['lines'] = erp_on_behalf_as_stored(erp_quote_lines_known(erp_quote_lines(\$quote))['lines']);", $quotes);
}
