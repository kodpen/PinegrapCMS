<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the price per kilo, litre, metre or piece beside a price of the
 * shop window (includes/fn/unit_price.php): that it follows the price it
 * stands under (an offer, a customer's price, a market, another currency),
 * which variant a group's card speaks for, what a list costs, and what the
 * script of the classic product page does with it.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Draws the prices of a shop; what is left out is a shop in its own currency
// with a jar of 250 g at 89.90.
function unit_price_test_shop($shop = array())
{
	$shop += array('upgraded' => true, 'tax' => false, 'base' => 'USD', 'currency' => 'USD', 'rate' => 1, 'market' => 0,
		'products' => array(1 => unit_price_test_jar(8990)), 'offers' => new stdClass(), 'members' => new stdClass(), 'market_offers' => array(),
		'fixed' => array(), 'groups' => array(), 'below' => array());
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/unit_price_shop_run.php') . ' ' . escapeshellarg(json_encode($shop, JSON_FORCE_OBJECT)) . ' 2>&1');
	$answer = json_decode($output, true);

	pg_assert_true(is_array($answer), $output);

	return $answer;
}

function unit_price_test_jar($price, $amount = '250.0000', $unit = 'g', $more = array())
{
	return array('price' => $price, 'content_amount' => $amount, 'content_unit' => $unit) + $more;
}

// The line stands beside the price paid, before "Tax included", and a pick
// list has none.
function test_unit_price_beside_a_product_price()
{
	$shown = unit_price_test_shop(array('tax' => true, 'products' => array(
		1 => unit_price_test_jar(8990),
		2 => unit_price_test_jar(12950, '0.7500', 'l'),
		3 => array('price' => 5000),
		4 => unit_price_test_jar(5000, '1.0000', 'kg'),
		5 => unit_price_test_jar(5000, '500.0000', 'g', array('gift_card' => 1)),
		6 => unit_price_test_jar(5000, '500.0000', 'g', array('selection_type' => 'donation')),
		7 => unit_price_test_jar(1200, '6.0000', 'piece'),
	)));
	$expected = array(1 => '$359.60 / kg', 2 => '$172.67 / l', 3 => '', 4 => '', 5 => '', 6 => '', 7 => '$2.00 / piece');

	pg_assert_same($expected, $shown['html']);
	pg_assert_same($expected, $shown['js'], 'what the classic script is given');
	pg_assert_same(array_fill_keys(array_keys($expected), ''), $shown['plain'], 'a pick list holds no markup');
}

// 89.90 reduced to 71.92: the price per kilo is that of the reduced price.
function test_unit_price_follows_the_price_shown()
{
	$shown = unit_price_test_shop(array('offers' => array(1 => 7192)));
	pg_assert_same('$287.68 / kg', $shown['html'][1], 'an offer');
	pg_assert_same('$287.68 / kg', $shown['js'][1], 'an offer, in the script');

	$shown = unit_price_test_shop(array('offers' => array(1 => 7191.6)));
	pg_assert_same('$287.68 / kg', $shown['html'][1], 'from the figure printed, not the one before rounding');

	$market = array('market' => 2, 'currency' => 'EUR', 'rate' => 0.9);
	pg_assert_same('$323.64 / kg', unit_price_test_shop($market)['html'][1], 'a market: 80.91');
	pg_assert_same('$400.00 / kg', unit_price_test_shop($market + array('fixed' => array(1 => 10000)))['html'][1], 'its fixed price');
	pg_assert_same('$320.00 / kg', unit_price_test_shop($market + array('fixed' => array(1 => 10000), 'market_offers' => array(1 => array(array('amount' => 0, 'percentage' => 20, 'end_date' => '2030-01-31')))))['html'][1], 'its fixed price reduced');

	pg_assert_same('$323.64 / kg', unit_price_test_shop(array('currency' => 'EUR', 'rate' => 0.9))['html'][1], 'a currency the visitor picked');
	pg_assert_same('$54,000 / kg', unit_price_test_shop(array('currency' => 'JPY', 'rate' => 150.17))['html'][1], '13,500 yen, a whole figure');
}

// The card speaks for the variant whose price it shows.
function test_unit_price_of_a_group()
{
	$shown = unit_price_test_shop(array(
		'products' => array(
			1 => unit_price_test_jar(8990),
			2 => unit_price_test_jar(16990, '500.0000'),
			3 => unit_price_test_jar(8990, '0.2500', 'kg'),
			4 => unit_price_test_jar(8990, '300.0000'),
			5 => array('price' => 8990),
			6 => unit_price_test_jar(4000, '100.0000'),
		),
		'groups' => array(10 => array(1, 2), 11 => array(1, 2, 3), 12 => array(1, 4), 13 => array(1, 5), 14 => array(5, 2), 15 => array(6)),
		'below' => array(20 => array(array('id' => 10), array('id' => 15)), 21 => array(array('id' => 10), array('id' => 12))),
	));
	$select = array_column($shown['groups'], 'select');

	pg_assert_same(array('$359.60 / kg', '$359.60 / kg', '', '', '', '$400.00 / kg', '$400.00 / kg', ''), $select,
		'the cheapest, two with the same content, two with different ones, one without, the cheapest without, a single one, a group below, a mixed group below');
	pg_assert_same($select, array_column($shown['groups'], 'box'), 'the box of a classic list');
	pg_assert_same(array_fill(0, 8, ''), array_column($shown['groups'], 'browse'), 'a category is no product');
}

// An offer makes the bigger jar the cheapest one.
function test_unit_price_of_a_group_under_an_offer()
{
	$products = array(1 => unit_price_test_jar(8990), 2 => unit_price_test_jar(16990, '500.0000'));
	$shown = unit_price_test_shop(array('products' => $products, 'offers' => array(2 => 8000), 'groups' => array(10 => array(1, 2))));
	pg_assert_same('$160.00 / kg', $shown['groups'][10]['select']);

	// Fixed prices turn the order round in the market.
	$shown = unit_price_test_shop(array('products' => $products, 'market' => 2, 'currency' => 'EUR', 'rate' => 0.9, 'fixed' => array(1 => 9000, 2 => 7000), 'groups' => array(10 => array(1, 2))));
	pg_assert_same('$140.00 / kg', $shown['groups'][10]['select']);
}

// A list asks once for all of its products, and not at all before the upgrade.
function test_unit_price_one_read_a_list()
{
	$list = array('products' => array_fill(1, 40, unit_price_test_jar(8990)), 'groups' => array(10 => range(1, 40)));

	pg_assert_same(1, unit_price_test_shop($list)['queries']);
	$before = unit_price_test_shop(array('upgraded' => false) + $list);
	pg_assert_same(array(0, ''), array($before['queries'], $before['html'][1]));
}

// The cards of the designed catalog take the figures they were folded from.
function test_unit_price_of_the_lowest_among_prices()
{
	pg_assert_same(null, pg_unit_price_lowest(null, null, 'x'));
	$lowest = pg_unit_price_lowest(null, 500, 'a');
	pg_assert_same(array('price' => 500, 'text' => 'a'), $lowest);
	pg_assert_same($lowest, pg_unit_price_lowest($lowest, 600, 'b'), 'a dearer one');
	pg_assert_same($lowest, pg_unit_price_lowest($lowest, 500, 'a'), 'the same beside it');
	pg_assert_same(array('price' => 500, 'text' => ''), pg_unit_price_lowest($lowest, 500, 'b'), 'another content');
	pg_assert_same(array('price' => 500, 'text' => ''), pg_unit_price_lowest(pg_unit_price_lowest($lowest, 500, 'b'), 500, 'a'), 'it stays unsaid');
	pg_assert_same(array('price' => 400, 'text' => 'c'), pg_unit_price_lowest(pg_unit_price_lowest($lowest, 500, 'b'), 400, 'c'), 'a cheaper one speaks alone');
}

// Every place that draws a price writes the line.
function test_unit_price_places()
{
	$root = PG_FUNCTIONS_DIR . '/';

	foreach (array(
		'includes/fn/widgets_catalog.php' => 6,
		'includes/fn/widgets_wishlist.php' => 1,
		'includes/panel/commerce.php' => 1,
		'includes/fn/market_prices.php' => 1,
		'includes/fn/markets_site.php' => 1,
	) as $file => $times) {
		$code = (string) file_get_contents($root . $file);
		pg_assert_same($times, preg_match_all('/pg_unit_price_(html|markup)\((\$|\(int\))/', $code), $file);
	}

	foreach (array('get_catalog.php' => 4, 'get_search_results.php' => 2) as $file => $times) {
		pg_assert_same($times, preg_match_all("/pg_tax_note_range_box\([^;]*\['display_type'\]\);/", (string) file_get_contents($root . $file)), $file);
	}
}

// An order form, classic and designed, reads its products' contents together
// before it prints the first price.
function test_unit_price_order_form_reads_together()
{
	foreach (array('/get_order_form.php', '/includes/fn/widgets_order_form.php') as $file) {
		$code = (string) file_get_contents(PG_FUNCTIONS_DIR . $file);
		$read = strpos($code, 'pg_market_prices_read($products);');

		pg_assert_true(($read !== false) && ($read < strpos($code, 'pg_product_price_output(')), $file);
	}
}

// "Products bought together" as a list: its price is plain text.
function test_unit_price_in_the_related_list()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/widgets_lists_product.php');
	$item = array('id' => 5, 'price_formatted' => '&#8378;89.90', 'unit_price' => '&#8378;359.60 / kg', 'tax_note' => true);

	pg_assert_same('₺89.90 (₺359.60 / kg) ' . lang('Tax included'), pg_sw_list_product_related_rows(array($item))[0]['__related_price']);
	pg_assert_same('₺89.90 ' . lang('Tax included'), pg_sw_list_product_related_rows(array(array('unit_price' => '') + $item))[0]['__related_price']);
}

// The script of the classic product page, both of its copies: the line of the
// cheapest variant that matches, from the server, before "Tax included".
function test_unit_price_in_the_attribute_script()
{
	foreach (array('frontend.src.js', 'frontend.min.js') as $file) {
		$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same(true, strpos($code, 'unit_price_note') !== false, $file);
	}

	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/frontend.src.js');
	pg_assert_contains('output_price += unit_price_note + tax_note;', $source);
}
