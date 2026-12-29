<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the tax rate an invoice, quote or purchase line starts with when
 * its product is not taxable (includes/erp/products.php): the checkout and
 * the counter sale charge no tax on it, so the line starts at 0%.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/products.php');

function test_erp_product_line_rate_of_an_untaxed_product_is_zero()
{
	// The rate is the product's, so a change of account does not re-rate the line.
	$none = array('rate' => 0.0, 'source' => 'product');

	pg_assert_same($none, erp_product_line_rate(array('taxable' => '0', 'tax_rate' => null), 0), 'a deposit without a rate of its own');
	pg_assert_same($none, erp_product_line_rate(array('taxable' => '0', 'tax_rate' => null), 7), 'the same for an account');
	pg_assert_same($none, erp_product_line_rate(array('taxable' => '0', 'tax_rate' => '18.000'), 7), 'a rate kept from the time it was taxed');
}

function test_erp_product_line_rate_of_a_taxed_product_stays()
{
	pg_assert_same(array('rate' => 18.0, 'source' => 'product'), erp_product_line_rate(array('taxable' => '1', 'tax_rate' => '18.000'), 7), 'its own rate');
	pg_assert_same(array('rate' => 18.0, 'source' => 'product'), erp_product_line_rate(array('tax_rate' => '18.000'), 7), 'a row read without the column');
}

// Every reader of the rate gets its row from these two.
function test_erp_product_rows_carry_whether_they_are_taxed()
{
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/products.php');

	foreach (array('erp_product_columns', 'erp_product_rate_rows') as $name) {
		$start = strpos($source, 'function ' . $name . '(');
		pg_assert_true(strpos(substr($source, $start, strpos($source, "\n}", $start) - $start), 'taxable') !== false, $name . '() reads products.taxable');
	}
}
