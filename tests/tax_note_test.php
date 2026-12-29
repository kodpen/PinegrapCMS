<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for "Tax included" beside a price of the shop window
 * (includes/fn/tax_note.php): which products get it in shops of several
 * countries, that a list costs one read, that with the setting off a page is
 * drawn as before, and which places write it and which must not (feeds,
 * structured data, a pick list).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(__DIR__ . '/helpers/source_reader.php');

// Draws the prices of a shop; what is left out is a German shop with the setting on.
function tax_note_test_shop($shop)
{
	$shop += array('include' => true, 'cart' => 1, 'tax' => true, 'currency' => 'EUR', 'rate' => 19, 'products' => array(1 => array()));
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/tax_note_run.php') . ' ' . escapeshellarg(json_encode($shop)) . ' 2>&1');
	$answer = json_decode($output, true);

	pg_assert_true(is_array($answer), $output);

	return $answer;
}

// A product holds a tax when the shop's own rate for it is above 0.
function test_tax_note_which_products()
{
	$products = array(1 => array(), 2 => array('tax_rate' => '7.000'), 3 => array('tax_rate' => '0.000'), 4 => array('taxable' => 0), 5 => array('selection_type' => 'donation'));
	$with_own = array(1 => true, 2 => true, 3 => false, 4 => false, 5 => false);
	$none = array_fill_keys(array_keys($products), false);

	foreach (array(
		'Germany, 19 %'                    => array(array('rate' => 19), $with_own),
		'Türkiye, 20 %'                    => array(array('rate' => 20, 'currency' => 'TRY'), $with_own),
		'Japan, 10 %, whole yen'           => array(array('rate' => 10, 'currency' => 'JPY'), $with_own),
		'Australia, 10 %'                  => array(array('rate' => 10, 'currency' => 'AUD'), $with_own),
		'United States, own state in no zone' => array(array('rate' => false, 'currency' => 'USD'), $none),
		'a zone of 0 %'                    => array(array('rate' => 0), $none),
		'a shop that charges no tax'       => array(array('tax' => false), $none),
	) as $name => $case) {
		$shown = tax_note_test_shop($case[0] + array('products' => $products));

		pg_assert_same($case[1], $shown['html'], $name);
		pg_assert_same($none, $shown['plain'], $name . ': a pick list holds no markup');
		pg_assert_same(in_array(true, $case[1], true), $shown['group'], $name . ': a group with one that holds it');
		pg_assert_same(false, $shown['group none'], $name . ': a group with none');
	}
}

// Off, nothing is written and no product is read for it.
function test_tax_note_setting_off()
{
	$shown = tax_note_test_shop(array('include' => false, 'cart' => 0, 'products' => array(1 => array(), 2 => array())));

	pg_assert_same(array(1 => false, 2 => false), $shown['html']);
	pg_assert_same(array(false, false, 'Price'), array($shown['group'], $shown['cart line'], $shown['label']));
	pg_assert_same(array('setting' => 1, 'products' => 0), $shown['queries']);
}

// A list reads its products once, whatever it prints.
function test_tax_note_one_read()
{
	$shown = tax_note_test_shop(array('products' => array_fill(1, 40, array())));

	pg_assert_same(array('setting' => 1, 'products' => 1), $shown['queries']);
}

// A cart follows its own mark; the line of a buyer who pays no tax stands at
// the price without it.
function test_tax_note_cart_lines()
{
	$shown = tax_note_test_shop(array());
	pg_assert_same(array(true, false, 'Price (with tax)'), array($shown['cart line'], $shown['cart line of a buyer who pays no tax'], $shown['label']));

	$shown = tax_note_test_shop(array('cart' => 0));
	pg_assert_same(false, $shown['cart line'], 'a cart still priced with the tax on top');
	pg_assert_same('Price', tax_note_test_shop(array('tax' => false))['label'], 'a shop that charges no tax');
}

// The note goes in at the end of a classic list's box, never into an empty one.
function test_tax_note_range_box()
{
	$range = array('non_donation_products_exist' => true, 'holds_tax' => true);
	$box = '<div class="price"><span>1 - 2</span></div>';

	pg_assert_same('<div class="price"><span>1 - 2</span>' . pg_tax_note_markup(true) . '</div>', pg_tax_note_range_box($box, $range));
	pg_assert_same($box, pg_tax_note_range_box($box, array('holds_tax' => false) + $range));
	pg_assert_same('', pg_tax_note_range_box('', $range));
}

// The places that draw a price write the note; a feed and the structured data
// send the stored figure and know nothing of it.
function test_tax_note_places()
{
	$root = PG_FUNCTIONS_DIR . '/';

	foreach (array('get_catalog.php' => 4, 'get_search_results.php' => 2) as $file => $times) {
		pg_assert_same($times, substr_count((string) file_get_contents($root . $file), 'pg_tax_note_range_box('), $file);
	}

	foreach (array('get_shopping_cart.php', 'get_express_order.php', 'includes/fn/widgets_cart.php', 'includes/fn/widgets_express_order.php') as $file) {
		pg_assert_contains('pg_tax_note_cart_html(', (string) file_get_contents($root . $file), $file);
	}

	foreach (array('_civ_price_shown($original_price_cents, $price_cents, $currency_symbol)) . $_civ_tax_note', "empty(\$it['tax_note'])") as $code) {
		pg_assert_contains($code, file_get_contents($root . 'includes/fn/widgets_catalog.php') . file_get_contents($root . 'includes/fn/widgets_lists_product.php'));
	}

	pg_assert_contains('p.price_tax_note', (string) file_get_contents($root . 'assets/js/pg_civ_variants.js'), 'a variant picked keeps the note');

	$widgets = str_replace("\r\n", "\n", (string) file_get_contents($root . 'includes/fn/widgets.php'));
	$group = substr($widgets, strpos($widgets, 'function _pg_sw_search_group_price('), 1200);
	pg_assert_true(strpos($group, 'pg_tax_note_range_html($range)') < strpos($group, 'pg_price_range_shown($range)'), 'a group in the Search widget, read before the range is drawn');
	pg_assert_same(2, substr_count($group, '. $tax_note;'), 'on a reduced price and on any other');

	foreach (array('includes/fn/product_feeds.php', 'includes/fn/seo.php') as $file) {
		pg_assert_same(false, strpos((string) file_get_contents($root . $file), 'tax_note'), $file);
	}
}

// The API names the shop's rule on a product and the order's own on an order.
function test_tax_note_api_fields()
{
	$root = PG_FUNCTIONS_DIR . '/includes/api/resources/';
	$products = (string) file_get_contents($root . 'products.php');
	$orders = (string) file_get_contents($root . 'orders.php');

	pg_assert_contains("'prices_include_tax' => pg_tax_note_setting()", $products);
	pg_assert_contains("'prices_include_tax' => 'boolean',", $products);
	pg_assert_contains("((int)\$row['prices_include_tax'] === 1) : null", $orders);
	pg_assert_contains("return array('type', 'prices_include_tax',", $orders);
	pg_assert_contains("'prices_include_tax' => 'boolean?',", $orders);
}
