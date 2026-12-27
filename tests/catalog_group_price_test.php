<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the price of a product group's card in the catalog listing
 * (pg_catalog_group_card_price() in includes/fn/widgets_catalog.php): the
 * range its products sell at, and a price before the discount only where one
 * is true of every product in it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A category with one product on sale gave that product's old price beside
// the range of all of them.
function test_catalog_group_price_of_a_mixed_group_has_no_original()
{
	pg_assert_same(
		array('min' => 4750, 'max' => 8500, 'count' => 3, 'discounted' => true, 'original' => 0),
		pg_catalog_group_card_price(array(1 => 9500, 2 => 8500, 3 => 6000), array(1 => 4750.0)));
	// One price now, two before: neither is the group's.
	pg_assert_same(0, pg_catalog_group_card_price(array(1 => 9500, 2 => 9000), array(1 => 4500, 2 => 4500))['original']);
	// One price before, two now.
	pg_assert_same(0, pg_catalog_group_card_price(array(1 => 9500, 2 => 9500), array(1 => 4500))['original']);
}

// Variants of one price, all on sale: the price before is every variant's.
function test_catalog_group_price_of_equal_variants_keeps_the_original()
{
	pg_assert_same(
		array('min' => 8008, 'max' => 8008, 'count' => 2, 'discounted' => true, 'original' => 10010),
		pg_catalog_group_card_price(array(1 => 10010, 2 => 10010), array(1 => 8008, 2 => 8008)));
	pg_assert_same(10010, pg_catalog_group_card_price(array(1 => 10010), array(1 => 8008))['original'], 'one product');
}

function test_catalog_group_price_without_an_offer()
{
	pg_assert_same(
		array('min' => 6000, 'max' => 8500, 'count' => 2, 'discounted' => false, 'original' => 0),
		pg_catalog_group_card_price(array(2 => 8500, 3 => 6000), array(9 => 100)));
	pg_assert_same(null, pg_catalog_group_card_price(array(), array()), 'no priced product');
}

// A bundle of ¥19 and ¥49 less 10% is stored as 61.20: the card's range is in
// the whole units the product's own page sells it at. The base currency is a
// constant, so each shop is a PHP process of its own.
function test_catalog_group_price_in_a_currency_without_decimals()
{
	foreach (array('JPY' => array(1900, 6100, 8000), 'USD' => array(1900, 6120, 7995)) as $base => $expected) {
		$code = 'define("BASE_CURRENCY_CODE", "' . $base . '"); define("VISITOR_CURRENCY_CODE", "' . $base . '");'
			. 'require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . ';'
			. 'pg_widget_load("catalog");'
			. '$own = pg_catalog_own_prices(array(7 => array(1 => 1900, 2 => 6120)), array(3 => 7995.0));'
			. '$folded = pg_catalog_group_card_price($own["prices"][7], $own["offers"]);'
			. 'echo json_encode(array($folded["min"], $folded["max"], (int) $own["offers"][3]));';
		$out = array();
		exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1', $out);
		pg_assert_same(json_encode($expected), implode('', $out), $base);
	}
}
