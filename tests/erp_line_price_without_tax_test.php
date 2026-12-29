<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the price an ERP sales line starts with in a shop whose prices
 * include their tax: a line's unit price is without tax, so the tax the price
 * holds is taken out (erp_storefront_line_product(), includes/erp/storefront.php)
 * and the line comes to what the shop charges.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/products.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/storefront.php');
require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_inside.php');

function erp_line_without_tax_product($price, $held, $terms = null, $offer = null)
{
	return array('id' => 7, 'price' => $price, 'price_tax_rate' => $held, 'price_step' => 1, 'account_terms' => $terms, 'offer' => $offer);
}

function test_erp_line_without_tax_comes_to_the_shop_price()
{
	foreach (array(array(129000, 7.0, 120561), array(8900, 7.0, 8318), array(14999, 19.0, 12604), array(99, 19.0, 83)) as $case) {
		$line = erp_storefront_line_figures(erp_storefront_line_product(erp_line_without_tax_product($case[0], $case[1])));

		pg_assert_same($case[2], $line['unit_price']);
		pg_assert_same($case[0], $line['unit_price'] + erp_apply_rate($line['unit_price'], $case[1]), 'with its tax');
	}

	pg_assert_same(3900, erp_storefront_line_product(erp_line_without_tax_product(3900, 0.0))['price'], 'a price that holds none');
	pg_assert_same(300, erp_storefront_line_product(array('price_step' => 100) + erp_line_without_tax_product(330, 10.0))['price'], 'whole units of a currency without decimals');
}

function test_erp_line_without_tax_the_accounts_own_terms()
{
	// Weighed as the shop holds them: 119.00 is no advantage over 110.00,
	// though it is less than that price once its tax is out.
	$own = array('price' => 11900, 'discount_rate' => 0.0);
	$line = erp_storefront_line_product(erp_line_without_tax_product(13000, 19.0, $own));
	pg_assert_same(10000, $line['account_terms']['price']);
	pg_assert_same(10000, erp_storefront_line_figures($line)['unit_price']);

	$line = erp_storefront_line_product(erp_line_without_tax_product(11000, 19.0, $own));
	pg_assert_same(null, $line['account_terms']);
	pg_assert_same(9244, $line['price']);

	// A discount and a campaign are shares of the price without tax.
	$line = erp_storefront_line_figures(erp_storefront_line_product(erp_line_without_tax_product(11900, 19.0, array('price' => 0, 'discount_rate' => 10.0))));
	pg_assert_same(10000, $line['unit_price']);
	pg_assert_same(10.0, $line['discount_rate']);
	$line = erp_storefront_line_figures(erp_storefront_line_product(erp_line_without_tax_product(11900, 19.0, null, array('id' => 4, 'rate' => 25.0))));
	pg_assert_same(10000, $line['unit_price']);
	pg_assert_same(25.0, $line['offer_discount_rate']);
}

function test_erp_line_without_tax_an_own_price_finer_than_a_hundredth()
{
	$terms = array('price' => 9, 'price_fine' => 85000, 'discount_rate' => 0.0);
	$line = erp_storefront_line_product(erp_line_without_tax_product(50, 19.0, $terms));

	pg_assert_same('0.0714', $line['account_terms']['price_exact']);
	pg_assert_same(71400, erp_storefront_line_figures($line)['unit_price_fine']);

	// 0.119 holds 0.019: what is left is no finer than a hundredth.
	$terms = array('price' => 12, 'price_fine' => 119000, 'discount_rate' => 0.0);
	$line = erp_storefront_line_product(erp_line_without_tax_product(50, 19.0, $terms));
	pg_assert_same(false, isset($line['account_terms']['price_exact']));
	pg_assert_same(10, erp_storefront_line_figures($line)['unit_price']);
}

function test_erp_line_without_tax_which_rate_the_price_holds()
{
	$rate = function ($value, $source) {
		return array('rate' => $value, 'source' => $source);
	};

	pg_assert_same(0.0, erp_product_price_tax_rate(false, $rate(19.0, 'zone'), 19.0), 'the tax goes on top');
	pg_assert_same(7.0, erp_product_price_tax_rate(true, $rate(7.0, 'product'), 19.0));
	pg_assert_same(25.0, erp_product_price_tax_rate(true, $rate(25.0, 'zone'), 19.0), "another country's buyer pays the typed price");
	pg_assert_same(19.0, erp_product_price_tax_rate(true, $rate(0.0, 'zone'), 19.0), 'a buyer who pays no tax');
	pg_assert_same(0.0, erp_product_price_tax_rate(true, $rate(0.0, 'zone'), false), 'a shop without a rate');
	pg_assert_same(0.0, erp_product_price_tax_rate(true, $rate(0.0, 'product'), 19.0), 'a product sold without tax');
}

function test_erp_line_without_tax_the_product_says_its_rate()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/products.php');
	$from = strpos($source, 'function erp_product_for_line(');
	$body = substr($source, $from, strpos($source, "\n}\n", $from) - $from);

	pg_assert_contains("'price_tax_rate' => \$held", $body);
	pg_assert_contains('pg_prices_include_tax()', $body);
}
