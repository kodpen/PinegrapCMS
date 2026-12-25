<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for a cart whose prices hold their tax (includes/fn/cart_tax_inside.php
 * and the checkout's totals under orders.prices_include_tax): one table of
 * carts charged as before the rule existed and under it, in shops of five
 * countries, with an order discount, two rates, a recurring line, a gift card,
 * a donation, shipping and a surcharge; the price of a buyer who pays no tax;
 * a setting changed under an open cart; and the thresholds of offers, minimum
 * orders and shipping discounts, which weigh the lines as the order holds them.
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

// Carts: currency, order discount, shipping, applied gift cards, surcharge in
// percent, then the lines: unit price, pieces, the buyer's rate and what the
// line is (r: recurring from a later day, g: a gift card, d: a donation).
function cart_tax_inside_test_carts()
{
	return array(
		'Germany, one line'            => array('EUR', 0, 0, 0, 0, array(array(11900, 1, 19))),
		'Germany, 19 and 7 %, all'     => array('EUR', 1000, 499, 2000, 1.5, array(array(12900, 1, 19), array(499, 3, 7), array(5000, 1, 0, 'g'))),
		'Germany, a line for later'    => array('EUR', 500, 0, 0, 0, array(array(1190, 2, 19), array(2380, 1, 19, 'r'))),
		'United States, 8.25 %'        => array('USD', 0, 799, 0, 0, array(array(1999, 2, 8.25), array(1000, 1, 0, 'd'))),
		'United States, a discount'    => array('USD', 777, 799, 0, 2.9, array(array(1999, 2, 8.25), array(1000, 1, 0, 'd'))),
		'Japan, whole yen'             => array('JPY', 30000, 50000, 0, 0, array(array(199900, 1, 10), array(98000, 1, 8))),
		'Australia, 10 %'              => array('AUD', 0, 0, 5000, 0, array(array(1995, 2, 10), array(500, 1, 10))),
		'Türkiye, 20 and 10 %'         => array('TRY', 10000, 4990, 0, 0, array(array(549900, 1, 20), array(12345, 3, 10))),
		'A buyer who pays no tax'      => array('EUR', 1000, 499, 0, 0, array(array(10840, 1, 0), array(466, 3, 0))),
	);
}

// The cart's lines as the express order's totals read them, taxed by the rule.
function cart_tax_inside_test_lines($rows, $include, $step)
{
	$amounts = array();

	foreach ($rows as $key => $row) {
		$amounts[$key] = array('amount' => $row[0] * $row[1], 'rate' => $row[2], 'alone' => (($row[3] ?? '') === 'r'));
	}

	$taxes = $include ? pg_order_line_taxes($amounts, $step, $include) : pg_order_line_taxes($amounts, $step);
	$lines = array();

	foreach ($rows as $key => $row) {
		$kind = $row[3] ?? '';
		$lines[] = array(
			'price' => $row[0], 'quantity' => $row[1], 'tax_total' => $taxes[$key], 'tax_rate' => $row[2],
			'recurring' => ($kind === 'r'), 'recurring_start_date' => ($kind === 'r') ? '2027-06-01' : '', 'start_days' => 0,
			'gift_card' => ($kind === 'g'), 'donation' => ($kind === 'd'),
		);
	}

	return $lines;
}

function cart_tax_inside_test_totals($cart, $include, $settle = false)
{
	list($currency, $discount, $shipping, $cards, $surcharge, $rows) = $cart;

	$step = pg_currency_minor_step($currency);
	$arguments = array(cart_tax_inside_test_lines($rows, $include, $step), $discount, $shipping, array('credit' => 0, 'cards' => $cards),
		$surcharge, '2026-12-24', false, $settle, $step);

	if ($include) {
		$arguments[] = $include;
	}

	return pg_express_order_charged_totals(...$arguments);
}

// The totals each cart had before the prices could hold their tax:
// subtotal, discount, tax, shipping, gift cards, total, surcharge, total with it.
function cart_tax_inside_test_added()
{
	return array(
		'Germany, one line'          => array(11900, 0, 2261, 0, 0, 14161, 0, 14161),
		'Germany, 19 and 7 %, all'   => array(19397, 1000, 2424, 499, 2000, 19320, 290, 19610),
		'Germany, a line for later'  => array(2380, 500, 357, 0, 0, 2237, 0, 2237),
		'United States, 8.25 %'      => array(4998, 0, 330, 799, 0, 6127, 0, 6127),
		'United States, a discount'  => array(4998, 777, 266, 799, 0, 5286, 153, 5439),
		'Japan, whole yen'           => array(297900, 30000, 25100, 50000, 0, 343000, 0, 343000),
		'Australia, 10 %'            => array(4490, 0, 449, 0, 4939, 0, 0, 0),
		'Türkiye, 20 and 10 %'       => array(586935, 10000, 111746, 4990, 0, 693671, 0, 693671),
		'A buyer who pays no tax'    => array(12238, 1000, 0, 499, 0, 11737, 0, 11737),
	);
}

function test_cart_tax_inside_setting_off_changes_no_figure()
{
	foreach (cart_tax_inside_test_carts() as $name => $cart) {
		foreach (array(false, true) as $settle) {
			pg_assert_same(cart_tax_inside_test_added()[$name], array_values(cart_tax_inside_test_totals($cart, 0, $settle)), $name);
		}
	}
}

function test_cart_tax_inside_total_is_lines_less_discount_plus_fees()
{
	foreach (cart_tax_inside_test_carts() as $name => $cart) {
		$totals = cart_tax_inside_test_totals($cart, 1);
		pg_assert_same($totals['subtotal'] - $totals['discount'] + $totals['shipping'] - $totals['gift_card_discount'], $totals['total'], $name);
		pg_assert_same($totals['total'] + $totals['surcharge'], $totals['total_with_surcharge'], $name);
	}
}

function test_cart_tax_inside_tax_is_worked_out_of_the_amounts()
{
	$tax = function ($name) {
		return cart_tax_inside_test_totals(cart_tax_inside_test_carts()[$name], 1)['tax'];
	};

	// 119.00 holds 19.00.
	pg_assert_same(1900, $tax('Germany, one line'));
	// The line for later is no part of today's: 2380 - 500 at 19 %.
	pg_assert_same(300, $tax('Germany, a line for later'));
	// 3998 at 8.25 %, the donation holds none: 304.69.
	pg_assert_same(305, $tax('United States, 8.25 %'));
	// 4490 / 11.
	pg_assert_same(408, $tax('Australia, 10 %'));
	pg_assert_same(0, $tax('A buyer who pays no tax'));
	// Whole yen.
	pg_assert_same(0, $tax('Japan, whole yen') % 100);
}

function test_cart_tax_inside_gift_card_never_pays_for_a_gift_card()
{
	// 50.00 of the lines are a gift card: applied cards pay at most the rest,
	// which already holds its tax.
	$charged = array(
		array('amount' => 11900, 'rate' => 19, 'tax' => 1900, 'gift_card' => false),
		array('amount' => 5000, 'rate' => 19, 'tax' => 798, 'gift_card' => true),
	);
	pg_assert_same(5000, pg_gift_card_lines_part($charged, 0, 1, 1));
	pg_assert_same(5798, pg_gift_card_lines_part($charged, 0, 1));
}

function test_cart_tax_inside_cart_preview_takes_the_rate_out()
{
	$lines = array(
		array('price' => 11900, 'quantity' => 1, 'tax_total' => 0, 'taxable' => 1, 'tax_rate' => null),
		array('price' => 1070, 'quantity' => 2, 'tax_total' => 0, 'taxable' => 1, 'tax_rate' => '7'),
	);
	pg_assert_same(1900 + 140, pg_cart_estimate_tax($lines, 19.0, 0, '2026-12-24', false, 1, 1));
	pg_assert_same(2261 + 150, pg_cart_estimate_tax($lines, 19.0, 0, '2026-12-24'));

	// A tax stored while it was added is stale once the prices hold it.
	$lines = array(array('price' => 11900, 'quantity' => 1, 'tax_total' => 2261, 'taxable' => 1, 'tax_rate' => null, 'charged_rate' => '19.000'));
	pg_assert_same(1900, pg_cart_estimate_tax($lines, 19.0, 0, '2026-12-24', false, 1, 1));
}

function test_cart_tax_inside_rate_taken_out_of_a_line()
{
	$own = array('country' => 'DE', 'zone_rate' => 19.0, 'list_country' => '', 'date' => '2026-12-24');
	$line = array('today_rate' => 0.0, 'today_known' => true, 'taxable' => 1, 'tax_rate' => null, 'tax_class' => 'standard', 'selection_type' => 'quantity');

	pg_assert_same(19.0, pg_cart_line_untaxed_rate($line, $own));
	// The product's own rate, whatever the buyer's.
	pg_assert_same(7.0, pg_cart_line_untaxed_rate(array('tax_rate' => '7') + $line, $own));
	// A buyer who pays tax, at any rate, pays the typed price.
	pg_assert_same(0.0, pg_cart_line_untaxed_rate(array('today_rate' => 25.0) + $line, $own));
	// Nothing until the line's own address is known.
	pg_assert_same(0.0, pg_cart_line_untaxed_rate(array('today_known' => false) + $line, $own));
	// Holds no tax: not taxable, a donation, or a shop that takes none itself.
	pg_assert_same(0.0, pg_cart_line_untaxed_rate(array('taxable' => 0) + $line, $own));
	pg_assert_same(0.0, pg_cart_line_untaxed_rate(array('selection_type' => 'donation') + $line, $own));
	pg_assert_same(0.0, pg_cart_line_untaxed_rate($line, array('zone_rate' => false) + $own));
}

function test_cart_tax_inside_known_addresses()
{
	$order = array('mode' => '', 'site_country' => 'DE', 'date' => '2026-12-24', 'rates' => array(19.0));
	$norway = array('country' => 'NO', 'zone_rate' => false, 'list_country' => '');
	$line = array('ship_to_id' => 0, 'taxable' => 1, 'tax_rate' => null, 'tax_class' => 'standard');

	$known = pg_cart_line_today_rates($line, $norway, true, $order);
	pg_assert_same(0.0, $known['today_rate']);
	pg_assert_true($known['today_known']);
	pg_assert_false(pg_cart_line_today_rates($line, $norway, false, $order)['today_known']);
	pg_assert_false(pg_cart_line_today_rates($line, null, false, $order)['today_known']);
	pg_assert_true(pg_cart_line_today_rates($line, null, false, array('mode' => 'exempt') + $order)['today_known']);
}

// A cart of the session whose line 5 is sold without 19 %, line 6 as typed.
function cart_tax_inside_test_session($callback)
{
	$before = $_SESSION['ecommerce'] ?? null;
	$_SESSION['ecommerce'] = array('order_id' => 0, 'untaxed_lines' => array(0 => array(5 => array('rate' => 19.0, 'typed' => 11900))));
	$callback();
	$_SESSION['ecommerce'] = $before;
}

function test_cart_tax_inside_line_price()
{
	cart_tax_inside_test_session(function () {
		pg_assert_same(10000, pg_cart_line_price(5, 11900));
		pg_assert_same(11900, pg_cart_line_price(6, 11900));
		pg_assert_same('11900', pg_cart_line_price(6, '11900'));
	});
}

function test_cart_tax_inside_offers_weigh_the_line_as_the_order_holds_it()
{
	cart_tax_inside_test_session(function () {
		// What an offer's threshold and its percentage read of a line.
		pg_assert_same(10000, pg_cart_line_offer_row(array('id' => 5, 'product_id' => 1, 'product_price' => 11900))['product_price']);
		pg_assert_same('11900', (string) pg_cart_line_offer_row(array('id' => 6, 'product_id' => 1, 'product_price' => '11900'))['product_price']);
		pg_assert_same(10000, (int) pg_offer_restored_line_price(array('id' => 5, 'product_id' => 1, 'product_price' => 10000), array()));

		// A member's own price and the list price it is weighed against.
		$members = array(1 => array('price' => 9520, 'list' => 11900, 'terms' => array('price' => 9520, 'discount_rate' => 0)));
		pg_assert_same(8000, pg_offer_restored_line_price(array('id' => 5, 'product_id' => 1, 'product_price' => 10000), $members));
		$member = pg_cart_line_member_price(5, $members[1]);
		pg_assert_same(array(8000, 10000, 8000), array($member['price'], $member['list'], $member['terms']['price']));
		pg_assert_same($members[1], pg_cart_line_member_price(6, $members[1]));
	});
}

function test_cart_tax_inside_minimum_order_weighs_the_lines_as_the_order_holds_them()
{
	// The subtotal is the lines': with their tax for a buyer who pays it,
	// without it for one who does not; the tax is no part of either.
	$body = pg_test_function_source('get_order_subtotal');
	pg_assert_contains('SELECT price, quantity FROM order_items', $body);
	pg_assert_false(strpos($body, 'tax') !== false);
}

function test_cart_tax_inside_shipping_discount_weighs_the_offer_rows()
{
	$source = pg_test_read_source(__DIR__ . '/../pinegrap/includes/fn/ecommerce.php');
	// Every offer pass over the cart's lines, the shipping discount's by
	// recipient too, reads them through the row the line is charged by.
	pg_assert_same(4, substr_count($source, 'pg_cart_line_offer_row($row)'));
}

function test_cart_tax_inside_price_is_told_only_when_the_shop_moved_it()
{
	// The buyer became one without tax: the typed price stands.
	pg_assert_same(10000, pg_cart_line_price_was(11900, null, 11900, 10000));
	// And back.
	pg_assert_same(11900, pg_cart_line_price_was(10000, array('rate' => 19.0, 'typed' => 11900), 11900, 11900));
	// The shop's price moved under a line without tax.
	pg_assert_same(10000, pg_cart_line_price_was(10000, array('rate' => 19.0, 'typed' => 11900), 13090, 11000));
	// No tax in play: the line's price, as before.
	pg_assert_same(500, pg_cart_line_price_was(500, null, 600, 600));
}

function test_cart_tax_inside_changed_setting_is_told_to_a_cart_already_priced()
{
	$line = array(array('taxable' => 1, 'tax_total' => 0, 'selection_type' => 'quantity'));
	pg_assert_true(pg_cart_tax_rule_told(0, true, $line));
	pg_assert_true(pg_cart_tax_rule_told(1, false, $line));
	pg_assert_true(pg_cart_tax_rule_told(0, false, array(array('tax_total' => 1900) + $line[0])));
	// A new cart, and one with nothing taxed in it, move no total.
	pg_assert_false(pg_cart_tax_rule_told(0, false, $line));
	pg_assert_false(pg_cart_tax_rule_told(0, true, array(array('taxable' => 0) + $line[0])));
	pg_assert_false(pg_cart_tax_rule_told(0, true, array(array('selection_type' => 'donation') + $line[0])));
	pg_assert_false(pg_cart_tax_rule_told(0, true, array()));
}

function test_cart_tax_inside_rule_notice_is_told_once()
{
	$before = $_SESSION['ecommerce'] ?? null;
	$_SESSION['ecommerce'] = array('tax_rule_changed' => array(3 => 1));
	pg_assert_same(1, count(pg_cart_tax_rule_notices(3)));
	pg_assert_same(array(), pg_cart_tax_rule_notices(3));
	$_SESSION['ecommerce'] = $before;
}

function test_cart_tax_inside_tax_taken_out()
{
	pg_assert_same(3800, pg_cart_tax_taken_out(array(array('price' => 10000, 'quantity' => 2, 'rate' => 19.0, 'typed' => 11900))));
	// An offer made the price: the tax it would have held.
	pg_assert_same(1520, pg_cart_tax_taken_out(array(array('price' => 8000, 'quantity' => 1, 'rate' => 19.0, 'typed' => 11900))));
	pg_assert_same(1520, pg_cart_tax_taken_out(array(array('price' => 8000, 'quantity' => 1, 'rate' => 19.0, 'typed' => null))));
	pg_assert_same(0, pg_cart_tax_taken_out(array()));
}

function test_cart_tax_inside_order_keeps_the_carts_rule()
{
	// A column pg_order_complete_query() does not know stops the completion.
	$query = pg_order_complete_query(7, array('tax' => 1900, 'prices_include_tax' => 1, 'total' => 11900));
	pg_assert_contains('prices_include_tax = ?', $query['sql']);

	$source = pg_test_read_source(__DIR__ . '/../pinegrap/submit_order.php');
	pg_assert_contains("array('prices_include_tax' => \$include_tax)", $source);
	pg_assert_contains('$total = $subtotal - $discount + pg_order_tax_added($include_tax, $tax) + $shipping;', $source);
	pg_assert_false(strpos($source, 'pg_prices_include_tax(') !== false);
}

function test_cart_tax_inside_recurring_periods_are_one_figure()
{
	// The gateway is told one amount for the first and every later period:
	// the line as the cart totals it, 119.00 with 19.00 inside or 100.00 with
	// 19.00 on top.
	$line = array('price' => 11900, 'quantity' => 1);
	$inside = pg_order_line_taxes(array(array('amount' => 11900, 'rate' => 19.0)), 1, 1)[0];
	$added = pg_order_line_taxes(array(array('amount' => 10000, 'rate' => 19.0)), 1, 0)[0];
	pg_assert_same(1900, (int) $inside);
	pg_assert_same(1900, (int) $added);
	pg_assert_same(11900, $line['price'] * $line['quantity'] + pg_order_tax_added(1, $inside));
	pg_assert_same(11900, 10000 + pg_order_tax_added(0, $added));

	$source = pg_test_read_source(__DIR__ . '/../pinegrap/submit_order.php');
	pg_assert_contains('$amount = $price + pg_order_tax_added($include_tax, $tax);', $source);
	pg_assert_false(strpos($source, '$amount = $price + $tax;') !== false);
}
