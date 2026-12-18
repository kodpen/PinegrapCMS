<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the terms an account's price list gives a product
 * (includes/erp/price_lists.php): a product just added to the list, with
 * neither a price nor a discount typed yet, sets nothing, so a discount
 * typed for it applies and the account's discount on everything else still
 * reaches it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (!defined('PG_ERP_ENTRY')) {
	define('PG_ERP_ENTRY', true);
}

require_once(PG_FUNCTIONS_DIR . '/includes/erp/price_lists.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/storefront.php');
require_once(__DIR__ . '/helpers/source_reader.php');

// A row with neither a price nor a discount is no terms of its own: the
// account's discount on everything else applies, as for a product off the
// list.
function test_erp_account_price_terms_empty_row_falls_back_to_account_discount()
{
	$known = array(
		'entries'       => array(42 => array('price' => 0, 'discount_rate' => 0.0)),
		'discount_rate' => 10.0,
	);

	pg_assert_same(array('price' => 0, 'discount_rate' => 10.0, 'source' => 'account'), erp_account_price_terms_pick($known, 42), 'the account discount');

	$none = array('entries' => $known['entries'], 'discount_rate' => 0.0);
	pg_assert_same(null, erp_account_price_terms_pick($none, 42), 'no terms at all');
}

// A discount typed for a product on the list applies to its list price.
function test_erp_account_price_terms_discount_on_listed_product_applies()
{
	$known = array(
		'entries'       => array(42 => array('price' => 0, 'discount_rate' => 15.0)),
		'discount_rate' => 5.0,
	);

	$pick = erp_storefront_price(10000, erp_account_price_terms_pick($known, 42));
	pg_assert_same(8500, $pick['price'], '15% off the list price');
	pg_assert_same('account', $pick['source'], 'priced by the account');
}

// Adding a product puts it on the list with nothing typed: before, it came
// at its list price, and a price wins over a discount on the same row, so
// the discount typed next never applied anywhere.
function test_erp_account_prices_add_types_no_price()
{
	$body = pg_test_function_source('erp_account_prices_add');

	pg_assert_contains('(int) $product_id . "\', 0, 0,', $body,'the row is added with no price and no discount');
	pg_assert_false(strpos($body, 'max(0, (int) $price)') !== false, 'the list price is not copied into the row');
}

// The account card's badge counts the products the list shows, not rows of
// products deleted since.
function test_erp_account_price_count_skips_deleted_products()
{
	pg_assert_contains('INNER JOIN products', pg_test_function_source('erp_account_price_count'), 'joined to the products');
}

// A discount read on the list uses the panel language's decimal mark, as the
// money beside it does: 12,5 next to 14,95 in Turkish, not 12.5.
function test_erp_account_rate_shown()
{
	pg_assert_same('12,5', erp_account_rate_shown(12.5, ','));
	pg_assert_same('12.5', erp_account_rate_shown('12.500', '.'));
	pg_assert_same('10', erp_account_rate_shown(10, ','));
	pg_assert_same('0,125', erp_account_rate_shown(0.125, ','));
	pg_assert_same('', erp_account_rate_shown(0, ','));
}
