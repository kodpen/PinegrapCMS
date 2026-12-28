<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests that a "was" price of a shop whose currency has no decimals is
 * printed in the whole units the shop charges: the price struck beside a
 * placed order's line, the reference price, what a set saves and the price
 * of a product named in a collection or an event.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_facts.php');

// What a shop with the base currency $base answers; the currency is a
// constant of the request, so each shop is a process of its own.
function struck_price_test_shop($base, $symbol)
{
	$code = 'define("BASE_CURRENCY_CODE", ' . var_export($base, true) . '); define("BASE_CURRENCY_SYMBOL", ' . var_export($symbol, true) . ');'
		. 'define("VISITOR_CURRENCY_CODE", BASE_CURRENCY_CODE); define("VISITOR_CURRENCY_SYMBOL", BASE_CURRENCY_SYMBOL);'
		. 'define("VISITOR_CURRENCY_CODE_FOR_OUTPUT", ""); define("VISITOR_CURRENCY_EXCHANGE_RATE", 1); define("VISITOR_MARKET_ID", 0);'
		. 'require ' . var_export(PG_FUNCTIONS_DIR . '/functions.php', true) . '; pg_widget_load("catalog");'
		. '$items = array(1 => array("price" => 674910), 2 => array("price" => 674910), 3 => array("price" => 359600));'
		. '$references = array(1 => array("price" => 674940, "kind" => "manual", "days" => 0), 2 => array("price" => 674910, "kind" => "lowest", "days" => 30), 3 => array("price" => 399550, "kind" => "manual", "days" => 0));'
		. '$parts = array(array("product_id" => 45, "quantity" => 2, "price" => 3995), array("product_id" => 46, "quantity" => 1, "price" => 5000));'
		. '$out = array("references" => array_map(function ($one) { return $one["price"]; }, pg_price_reference_as_charged($references, $items)),'
		. ' "saving" => _pg_catalog_bundle_values(true, $parts, 10000, BASE_CURRENCY_SYMBOL, array(45 => 3595))["__bundle_saving_formatted"],'
		. ' "collection" => pg_coll_ref_product_fields(array("id" => 0, "name" => "A", "price" => 674910), "", "")["price"],'
		. ' "event" => pg_sw_entity_value(array("product_price", "money"), array("product_price" => 674910)));'
		. 'echo "\n" . json_encode($out);';
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($code) . ' 2>&1', $lines);
	$answer = json_decode((string) end($lines), true);
	pg_assert_true(is_array($answer), $base . ': ' . implode("\n", array_slice($lines, 0, 8)));

	return $answer;
}

function test_struck_price_of_an_order_line_is_whole_in_yen()
{
	$row = array('price' => '674910', 'currency' => 'JPY');

	pg_assert_same(674900, pg_order_line_original_from('complete', 674910, 539900, $row, 'JPY'), 'a set 10% below its parts');
	pg_assert_same(4000, pg_order_line_original_from('complete', 3995, 3600, array('price' => '3995'), 'JPY'), 'a volume price');
	pg_assert_same(null, pg_order_line_original_from('complete', 674910, 674900, $row, 'JPY'), 'both are 6,749: nothing to strike');
	pg_assert_same(674900, pg_order_line_original_from('incomplete', 674910, 539900, array(), 'JPY'), 'a cart');
	pg_assert_same(674910, pg_order_line_original_from('complete', 674910, 539928, $row, 'JPY'), 'an order charged in fractions keeps both as they were');
	pg_assert_same(674910, pg_order_line_original_from('complete', 1, 539900, array('price' => '674910', 'currency' => 'USD'), 'USD'), 'cents stay');
	pg_assert_same(674910, pg_order_line_original_from('complete', 1, 539900, array('price' => '674910', 'currency' => 'KWD'), 'KWD'), 'three decimals stay');
}

function test_struck_price_references_are_whole_in_yen()
{
	$shop = struck_price_test_shop('JPY', '¥');

	pg_assert_same(array(2 => 674900, 3 => 399600), $shop['references'], 'a usual price no higher than the price shown is left out, a lowest price stays');
	pg_assert_same('¥22', $shop['saving'], '2 x 36 + 50 less 100');
	pg_assert_same('¥6,749', $shop['collection']);
	pg_assert_same('¥6,749', $shop['event']);
}

function test_struck_price_references_of_other_currencies_stay()
{
	$shop = struck_price_test_shop('USD', '$');

	pg_assert_same(array(1 => 674940, 2 => 674910, 3 => 399550), $shop['references']);
	pg_assert_same('$21.90', $shop['saving'], '2 x 35.95 + 50 less 100');
	pg_assert_same('$6,749.10', $shop['collection']);
	pg_assert_same('$6,749.10', $shop['event']);
}

// In a market the references are converted from the base figures, which a
// rounding would move.
function test_struck_price_reference_page_rounds_outside_a_market()
{
	pg_assert_contains('return pg_price_reference_as_charged(pg_price_reference_page_base($items, $now), $items);', pg_test_function_source('pg_price_reference_page'));
}
