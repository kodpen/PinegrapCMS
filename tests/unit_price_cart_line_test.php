<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the price per kilo, litre, metre or piece on a line of the cart
 * and of the express order, and for the designer's bindings `__unit_price`
 * and `__content`: the price it follows, the currency of the order, the
 * queries of a long cart, and that a design which places the unit price
 * itself does not show it under the price as well.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// Draws a cart's lines (line => product id) at their prices; what is left out
// is a cart in the shop's currency with one jar of 250 g at 89.90.
function unit_price_cart_test_cart($cart = array())
{
	$cart += array('upgraded' => true, 'market' => 0, 'currency' => 'USD', 'symbol' => '$', 'rate' => 1, 'kept' => null,
		'lines' => array(31 => 1), 'prices' => array(31 => 8990),
		'products' => array(1 => array('content_amount' => '250.0000', 'content_unit' => 'g')));
	$output = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/helpers/unit_price_cart_run.php') . ' ' . escapeshellarg(json_encode($cart, JSON_FORCE_OBJECT)) . ' 2>&1');
	$answer = json_decode($output, true);

	pg_assert_true(is_array($answer), $output);

	return $answer;
}

// The unit price is that of the line's own price: two lines of one product,
// one of them reduced, have two. A gift card, a donation, a product without a
// content and one deleted from the shop have none.
function test_unit_price_cart_follows_the_line()
{
	$shown = unit_price_cart_test_cart(array(
		'lines' => array(31 => 1, 32 => 1, 33 => 2, 34 => 3, 35 => 4, 36 => 99),
		'prices' => array(31 => 8990, 32 => 7192, 33 => 5000, 34 => 5000, 35 => 5000, 36 => 5000),
		'products' => array(
			1 => array('content_amount' => '250.0000', 'content_unit' => 'g'),
			2 => array(),
			3 => array('content_amount' => '500.0000', 'content_unit' => 'g', 'gift_card' => 1),
			4 => array('content_amount' => '500.0000', 'content_unit' => 'g', 'selection_type' => 'donation'),
		)));

	pg_assert_same(array(31 => '$359.60 / kg', 32 => '$287.68 / kg', 33 => '', 34 => '', 35 => '', 36 => ''), $shown['html']);
	pg_assert_same($shown['html'], $shown['text']);
	pg_assert_same(array('__unit_price' => '$359.60 / kg', '__content' => 'Content: 250 g'), $shown['tokens'][31]);

	foreach (array(33, 34, 35, 36) as $line) {
		pg_assert_same(array('__unit_price' => '', '__content' => ''), $shown['tokens'][$line], 'line ' . $line);
	}
}

// A classic cart hands over its price as a decimal times a hundred.
function test_unit_price_cart_rounds_the_figure_it_is_given()
{
	pg_assert_same('$79.96 / kg', unit_price_cart_test_cart(array('prices' => array(31 => 19.99 * 100)))['html'][31]);
	pg_assert_same('$79.96 / kg', unit_price_cart_test_cart(array('market' => 2, 'prices' => array(31 => 19.99 * 100)))['html'][31], 'in a market');
}

// An order kept in a currency of its own is printed in it, whatever the
// visitor picked; any other in the currency picked.
function test_unit_price_cart_currency()
{
	$euro = array('code' => 'EUR', 'symbol' => '€', 'suffix' => '', 'rate' => 1);

	pg_assert_same('€359.60 / kg', unit_price_cart_test_cart(array('kept' => $euro))['html'][31]);
	pg_assert_same('€359.60 / kg', unit_price_cart_test_cart(array('kept' => $euro, 'currency' => 'JPY', 'symbol' => '¥', 'rate' => 150.17))['html'][31], 'not rounded to whole yen');
	pg_assert_same('¥54,000 / kg', unit_price_cart_test_cart(array('currency' => 'JPY', 'symbol' => '¥', 'rate' => 150.17))['html'][31]);

	$lira = unit_price_cart_test_cart(array('currency' => 'TRY', 'symbol' => '&#8378;'));
	pg_assert_same('&#8378;359.60 / kg', $lira['html'][31]);
	pg_assert_same('₺359.60 / kg', $lira['text'][31], 'plain text holds the sign, not its entity');
}

// Fifty lines, one of a product that is gone, cost one query.
function test_unit_price_cart_reads_once()
{
	$cart = array('lines' => array(), 'prices' => array(), 'products' => array());

	for ($i = 1; $i <= 50; $i++) {
		$cart['lines'][$i] = $i;
		$cart['prices'][$i] = 1000 + $i;

		if ($i < 50) {
			$cart['products'][$i] = ($i % 2) ? array('content_amount' => '500.0000', 'content_unit' => 'ml') : array();
		}
	}

	$shown = unit_price_cart_test_cart($cart);
	pg_assert_same(1, $shown['queries']);
	pg_assert_same('$20.02 / l', $shown['html'][1]);

	$shown = unit_price_cart_test_cart(array('upgraded' => false) + $cart);
	pg_assert_same(0, $shown['queries'], 'before the upgrade there is no column to read');
	pg_assert_same('', implode('', $shown['html']));
}

// A design that shows the unit price itself takes it out of the prices; one
// that only names it in an attribute does not show it, and keeps it there.
function test_unit_price_stands_once()
{
	$line = pg_unit_price_markup('$359.60 / kg');
	$values = array('__price_formatted' => '$89.90' . $line . '<small>Tax included</small>', '__price_range' => '$89.90' . $line, '__name' => 'Honey');

	pg_assert_same(array('__price_formatted' => '$89.90<small>Tax included</small>', '__price_range' => '$89.90', '__name' => 'Honey'),
		pg_unit_price_once('<div>^^__price_formatted^^</div><p data-pg-bind="text:unit_price">^^__unit_price^^</p>', $values));

	foreach (array('<div>^^__price_formatted^^</div>', '<div title="^^__unit_price^^">^^__price_formatted^^</div>', '<i>^^__unit_price_other^^</i>') as $design) {
		pg_assert_same($values, pg_unit_price_once($design, $values), $design);
	}

	pg_assert_same(array(), pg_unit_price_once('^^__unit_price^^', array()));
}

// The plain-text cart lists write it in brackets after the price.
function test_unit_price_in_the_cart_lists()
{
	$item = array('item_id' => 1, 'name' => 'Honey', 'unit_price' => '&#8378;89.90', 'unit_price_note' => '&#8378;359.60 / kg', 'unit_tax_note' => 'x', 'line_total' => '&#8378;89.90');

	pg_assert_same('₺89.90 (₺359.60 / kg) ' . lang('Tax included'), pg_sw_list_cart_rows(array($item))['cart.items'][0][0]['__item_price']);
	pg_assert_same('₺89.90 ' . lang('Tax included'), pg_sw_list_cart_rows(array(array('unit_price_note' => '') + $item))['cart.items'][0][0]['__item_price']);
}

// Every place of a line's price writes it, before "Tax included".
function test_unit_price_cart_places()
{
	foreach (array('get_shopping_cart.php' => 2, 'get_express_order.php' => 2, 'includes/fn/widgets_cart.php' => 1, 'includes/fn/widgets_express_order.php' => 2) as $file => $times) {
		$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
		pg_assert_same($times, substr_count($code, 'pg_unit_price_cart_html('), $file);
		pg_assert_true(strpos($code, 'pg_unit_price_cart_html(') < strpos($code, 'pg_tax_note_cart_html('), $file);
	}

	foreach (array('cart_held.php', 'widgets_lists_cart.php', 'widgets_lists_checkout.php') as $file) {
		pg_assert_contains('pg_unit_price_products(', (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file), $file);
	}
}

// Every widget of the shop window that offers the bindings answers them.
function test_unit_price_binding_places()
{
	foreach (array('widgets_catalog.php' => 3, 'widgets_wishlist.php' => 1, 'widgets_order_form.php' => 1) as $file => $times) {
		$code = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/' . $file);
		pg_assert_same($times, substr_count($code, 'pg_unit_price_tokens('), $file);
		pg_assert_contains('pg_unit_price_once(', $code, $file);
	}

	$script = (string) file_get_contents(PG_FUNCTIONS_DIR . '/assets/js/style_designer.src.js');
	pg_assert_same(4, preg_match_all("/\['__unit_price', +_sdT\('Unit price \(e\.g\. per kg\)'\)\]/", $script));
	pg_assert_same(4, preg_match_all("/\['__content', +_sdT\('Content \(e\.g\. 250 g\)'\)\]/", $script));
}
