<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the smallest unit of a currency in an order's total: the
 * currencies without decimals (pg_currency_decimals(),
 * pg_currency_minor_step(), pg_round_to_step()), and a market cart in such
 * a currency, whose converted amounts, prices, tax, percentages, gift cards
 * and card surcharge all come to whole units, while a cart in a currency
 * with decimals gives the figures it always did. A shop whose own currency
 * has none counts its carts in no market the same way.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// ISO 4217: the currencies without a minor unit count in whole units.
function test_currency_step_decimals()
{
	foreach (array('JPY', 'krw', ' VND ', 'CLP', 'XOF', 'XPF') as $code) {
		pg_assert_same(0, pg_currency_decimals($code), $code);
		pg_assert_same(100, pg_currency_minor_step($code), $code);
	}

	// The Icelandic króna has had no minor unit since 2007, and the rate
	// feed (pg_currency_rates_frankfurter_codes()) offers it for a market.
	pg_assert_same(0, pg_currency_decimals('ISK'), 'ISK');
	pg_assert_same(100, pg_currency_minor_step('isk'), 'ISK in lower case');

	foreach (array('TRY', 'EUR', 'USD', 'HUF', 'TWD', '', 'x') as $code) {
		pg_assert_same(2, pg_currency_decimals($code), $code);
		pg_assert_same(1, pg_currency_minor_step($code), $code);
	}
}

// Half away from zero on the remainder, never a float's last digit.
function test_currency_step_round()
{
	pg_assert_same(10800, pg_round_to_step(10750, 100), '107.50 is 108');
	pg_assert_same(10700, pg_round_to_step(10749, 100));
	pg_assert_same(9900, pg_round_to_step(9880, 100), '98.80 is 99');
	pg_assert_same(-10800, pg_round_to_step(-10750, 100), 'a negative amount by its size');
	pg_assert_same(0, pg_round_to_step(49, 100));
	pg_assert_same(10800, pg_round_to_step(10750.0, 100), 'a float of a whole number');
	pg_assert_same(10750, pg_round_to_step(10750, 1), 'a step of 1 keeps it');
}

// A yen market's cart: a 25.00 TRY shipping rate at 4.30 is 108 JPY, a
// price under the rule "none" a whole yen, a ladder rung and a member's
// price too. A euro market's cart keeps its cents.
function test_currency_step_market_conversions()
{
	$jpy = pg_market_cart_state_for(2, 'JPY', '4.30', 'none', 'TRY');
	$eur = pg_market_cart_state_for(3, 'EUR', '0.03', 'none', 'TRY');
	$base = pg_market_cart_state_for(4, 'TRY', 0, 'none', 'TRY');

	pg_assert_same(100, $jpy['step']);
	pg_assert_same(1, $eur['step']);
	pg_assert_same(1, $base['step'], 'a market in the base currency of a shop with cents');
	pg_assert_same(100, pg_market_cart_step_for($jpy));
	pg_assert_same(100, pg_market_cart_state_for(5, 'ISK', '3.40', 'none', 'TRY')['step'], 'a króna market counts whole krónur');
	pg_assert_same(1, pg_market_cart_step_for(null));

	pg_assert_same(10800, pg_market_cart_amount_for($jpy, 2500), 'shipping 25.00 TRY = 107.50 JPY -> 108');
	pg_assert_same(75, pg_market_cart_amount_for($eur, 2500), 'shipping 25.00 TRY = 0.75 EUR, as before');

	pg_assert_same(123500, pg_market_cart_price_for($jpy, 28721), '287.21 TRY = 1,235.003 JPY -> 1,235');
	pg_assert_same(123400, pg_market_cart_price_for($jpy, 28698), '287.98 TRY = 1,234.014 JPY -> 1,234');
	pg_assert_same(862, pg_market_cart_price_for($eur, 28721), 'a euro price keeps its cents');

	// A .99 ending has no meaning in whole units: the next whole yen.
	pg_assert_same(123500, pg_market_price_minor(28698, '4.30', 'end99', 100));
	pg_assert_same(123499, pg_market_price_minor(28698, '4.30', 'end99'), 'without the step, as before');

	$tiers = pg_market_cart_tiers_for($jpy, array(array('min' => 2500, 'percentage' => '5')));
	pg_assert_same(10800, $tiers[0]['min'], 'a ladder rung');

	$members = pg_market_cart_member_prices_for($jpy, array(7 => array('price' => 2500)));
	pg_assert_same(10800, $members[7]['price'], 'a member price');

	$row = pg_market_cart_offer_row_for($jpy, array('discount_order_amount' => '2500', 'product_price' => '28721'));
	pg_assert_same(10800, $row['discount_order_amount'], 'an offer amount');
	pg_assert_same(123500, $row['product_price'], 'an offer product price');
}

// 8% of a 1,235 JPY line is 98.80 JPY: 99 in the order. Lines of one rate
// share the group's whole yen out in whole yen. The euro figures stay.
function test_currency_step_tax()
{
	pg_assert_same(array(1 => 9900), pg_tax_by_rate(array(1 => array('amount' => 123500, 'rate' => 8)), 100));
	pg_assert_same(array(1 => 9880), pg_tax_by_rate(array(1 => array('amount' => 123500, 'rate' => 8))), 'two decimals, as before');

	$taxes = pg_tax_by_rate(array(
		1 => array('amount' => 33300, 'rate' => 10),
		2 => array('amount' => 33300, 'rate' => 10),
		3 => array('amount' => 33300, 'rate' => 10),
	), 100);
	pg_assert_same(10000, array_sum($taxes), '10% of 999 JPY is 99.90 -> 100');
	foreach ($taxes as $tax) {
		pg_assert_same(0, $tax % 100, 'each line holds whole yen');
	}

	pg_assert_same(array(5 => -900), pg_tax_by_rate(array(5 => array('amount' => -11200, 'rate' => 8)), 100), 'a negative line alone, -8.96 -> -9');

	$lines = array(
		1 => array('amount' => 123500, 'rate' => 8, 'tax' => 9900),
		2 => array('amount' => 50000, 'rate' => 10, 'tax' => 5000),
	);
	$tax = pg_order_charged_tax($lines, 12300, 100);
	pg_assert_same(0, $tax % 100, 'the tax after an order discount is whole');

	pg_assert_same(array(1 => 9900, 2 => 5000), pg_order_line_taxes(array(
		1 => array('amount' => 123500, 'rate' => 8),
		2 => array('amount' => 50000, 'rate' => 10, 'alone' => true),
	), 100));
}

// A percentage offer and a gift's percentage: whole yen in a yen cart,
// cents as before in any other.
function test_currency_step_offers()
{
	pg_assert_same(18500, pg_offer_order_discount_value(0, '15', array(), 123500, 100), '15% of 1,235 = 185.25 -> 185');
	pg_assert_same(18525, pg_offer_order_discount_value(0, '15', array(), 123500), 'as before');
	pg_assert_same(array(9, 18500), pg_offer_best_order_discount(array(
		array('offer_id' => 9, 'amount' => 0, 'percentage' => '15', 'tiers' => array()),
	), 123500, 100));

	pg_assert_same(105000, pg_offer_gift_price(123500, 0, '15', 100), '1,235 less 15% = 1,049.75 -> 1,050');
	pg_assert_same(104975, pg_offer_gift_price(123500, 0, '15'), 'as before');
}

// The totals the express order shows and submit_order() charges: with tax,
// a store credit balance that is not whole and the card surcharge, a yen
// cart comes to whole yen.
function test_currency_step_totals()
{
	$line = array(
		'price'                => 123500,
		'quantity'             => 1,
		'tax_total'            => 9900,
		'tax_rate'             => '8.000',
		'recurring'            => 0,
		'recurring_start_date' => '',
		'start_days'           => 0,
		'gift_card'            => 0,
	);

	$totals = pg_express_order_charged_totals(array($line), 18500, 10800, array('credit' => 12345, 'cards' => 0), '2.900', '2026-12-05', false, true, 100);
	pg_assert_same(12300, $totals['gift_card_discount'], 'the credit pays whole yen, never more than it holds');
	foreach (array('tax', 'shipping', 'gift_card_discount', 'total', 'surcharge', 'total_with_surcharge') as $key) {
		pg_assert_same(0, $totals[$key] % 100, $key . ' is whole');
	}
	pg_assert_same(10800, $totals['shipping'], 'the shipping is not lowered by a minor unit');

	$credit = pg_gift_card_applied_discount(100000, 0, 12345, 5050, 100);
	pg_assert_same(array('credit' => 12300, 'cards' => 5000, 'discount' => 17300), $credit);
	pg_assert_same(array('credit' => 12345, 'cards' => 5050, 'discount' => 17395), pg_gift_card_applied_discount(100000, 0, 12345, 5050), 'as before');

	// A lira cart gives the figures it gave.
	$try = pg_express_order_charged_totals(array(array('price' => 123450, 'tax_total' => 9876, 'tax_rate' => '8.000') + $line), 0, 0, 0, '2.900', '2026-12-05', false);
	pg_assert_same(3866, $try['surcharge'], '2.9% of 1,333.26');
	pg_assert_same(137192, $try['total_with_surcharge']);
}

// Where the cart's amounts are worked out, the cart's step is passed.
function test_currency_step_wiring()
{
	$root = PG_FUNCTIONS_DIR . '/';
	$submit = file_get_contents($root . 'submit_order.php');
	pg_assert_contains('$money_step = pg_order_money_step(', $submit);
	pg_assert_contains('pg_order_charged_tax($charged_lines, $discount, $money_step, $include_tax)', $submit);
	pg_assert_contains('pg_round_to_step(pg_percent_of($total, ECOMMERCE_SURCHARGE_PERCENTAGE), $money_step)', $submit);
	pg_assert_contains('$gift_card_balance - $credit_balance, $money_step)', $submit);

	$ecommerce = file_get_contents($root . 'includes/fn/ecommerce.php');
	pg_assert_contains('pg_order_line_taxes($lines, pg_order_money_step(', $ecommerce);
	pg_assert_same(6, substr_count($ecommerce, "_discount_percentage'], pg_market_cart_step())"), 'every gift price of the cart');
	pg_assert_same(2, substr_count($ecommerce, 'pg_market_cart_round(pg_percent_off('), 'percentage offers on shipping');
	pg_assert_same(3, substr_count($ecommerce, "['discount_product_percentage'], pg_market_cart_step())"), 'offers on lines, and a gift on such a line');

	foreach (array('shipping.php' => 2, 'shipping_method.php' => 1, 'get_shipping_method.php' => 2) as $file => $count) {
		pg_assert_same($count, substr_count(file_get_contents($root . $file), 'pg_market_cart_round(pg_percent_off('), $file);
	}

	foreach (array('get_order_preview.php', 'get_express_order.php') as $file) {
		$source = file_get_contents($root . $file);
		pg_assert_same(2, substr_count($source, 'pg_market_cart_round(pg_percent_of('), $file . ': the surcharge');
		pg_assert_same(2, substr_count($source, "\$applied_balances['cards'], pg_market_cart_step())"), $file . ': the gift cards');
	}
}

// The figures a shop whose own currency is $base works out on each path from
// the cart to the renewal, from the product's own functions in a fresh PHP
// (the base currency is a constant). Order 1 is in no market, order 2 in a
// market of the shop's own currency, order 3 in no market and kept in USD
// (the shop's former currency), order 4 in a euro market. Each line costs
// 1,999 with 10% tax beside one of 980 with 8%. Null without exec().
function pg_test_own_currency($base)
{
	static $kept = array();

	if (array_key_exists($base, $kept)) {
		return $kept[$base];
	}

	if (!function_exists('exec') || !defined('PHP_BINARY') || (PHP_BINARY === '')) {
		return $kept[$base] = null;
	}

	$root = PG_FUNCTIONS_DIR . '/includes/';
	$script = '<?php
define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');
define("BASE_CURRENCY_CODE", ' . var_export($base, true) . ');
define("VISITOR_CURRENCY_CODE", BASE_CURRENCY_CODE);
define("VISITOR_CURRENCY_EXCHANGE_RATE", 1);
define("VISITOR_MARKET_ID", 0);
define("VISITOR_MARKET_ROUNDING", "none");
$orders = array(1 => array(0, ""), 2 => array(3, ""), 3 => array(0, "USD"), 4 => array(5, "EUR"));
function db_item($sql) {
	global $orders;
	if (!preg_match("/WHERE (?:orders\\.)?id = \'(\\d+)\'/", $sql, $m) || !isset($orders[(int) $m[1]])) { return array(); }
	return array("market_id" => $orders[(int) $m[1]][0], "charged_currency" => $orders[(int) $m[1]][1], "rounding" => "none", "status" => "incomplete", "type" => "");
}
function e($value) { return addslashes((string) $value); }
function db_items($sql) { return array(); }
function db_value($sql) { return (strpos($sql, "exchange_rate") !== false) ? "0.5" : ""; }
function pg_schema_has($table, $column = null) { return $table !== "config_text"; }
';

	foreach (array('fn/tax_inside.php', 'fn/cart_tax_inside.php', 'fn/order_currency.php', 'fn/markets.php', 'fn/ecommerce.php', 'fn/market_cart.php', 'fn/market_prices.php', 'fn/markets_site.php', 'fn/product_feeds.php', 'fn/widgets_cart.php', 'fn/subscription_renewal.php') as $name) {
		$script .= 'require_once ' . var_export($root . $name, true) . ";\n";
	}

	$script .= '
$_SESSION = array("ecommerce" => array("order_id" => 1));
$lines = array(1 => array("amount" => 199900, "rate" => 10), 2 => array("amount" => 98000, "rate" => 8));
$out = array();
foreach (array(1, 2, 3, 4) as $id) { $out["step"][$id] = pg_order_money_step($id); }
$out["step"]["none"] = pg_market_cart_step(0);
$step = pg_order_money_step(1);
$out["line_taxes"] = array_values(pg_order_line_taxes($lines, $step));
$charged = $lines;
foreach ($charged as $key => $line) { $charged[$key]["tax"] = $out["line_taxes"][$key - 1]; }
$out["discount"] = pg_offer_order_discount_value(0, "15", array(), 199900, $step);
$out["discounted_tax"] = pg_order_charged_tax($charged, $out["discount"], $step);
$out["preview_surcharge"] = pg_market_cart_round(pg_percent_of(219990, 2.9));
$out["shipping_percent"] = pg_market_cart_round(pg_percent_off(78500, 15));
$out["gift"] = pg_gift_card_applied_discount(219900, 0, 12345, 5050, $step);
$row = array("price" => 199900, "quantity" => 1, "tax_total" => $out["line_taxes"][0], "tax_rate" => "10.000", "recurring" => 0, "recurring_start_date" => "", "start_days" => 0, "gift_card" => 0);
$out["express"] = pg_express_order_charged_totals(array($row), $out["discount"], 78000, array("credit" => 12345, "cards" => 0), "2.900", "2026-12-24", false, true, $step);
$out["price"] = pg_market_cart_price(1999);
$out["amount"] = pg_market_cart_amount(1999);
$out["market_price"] = pg_market_cart_price_for(pg_market_cart(2), 1999);
$out["list"] = pg_market_cart_line_list(1999, 5, 1599, true);
$out["offer"] = pg_market_cart_offer_row(array("discount_order_amount" => "1050", "product_price" => "1999", "product_id" => 5, "add_product_price" => null));
$out["tier"] = pg_market_cart_tiers_for(pg_market_cart(), array(array("min" => 1050, "percentage" => "5")));
$out["member"] = pg_market_cart_member_prices(array(7 => array("price" => 1799, "list" => 1999)));
$out["shown"] = pg_product_price_shown(5, 199900, 169915);
$out["shown_typed"] = pg_product_price_shown(5, 1999);
$out["range"] = pg_price_range_shown(array("smallest_price" => 169915, "largest_price" => 199900, "original_price" => null));
$out["donation"] = pg_market_cart_typed_minor(1050.5);
$out["carried"] = pg_market_cart_carried_amount_for(null, 105050, array("charged_currency" => ""), BASE_CURRENCY_CODE);
$out["visitor_step"] = pg_market_visitor_step();
$out["feed"] = pg_product_feed_market_prices(1999, 1549, null, null);
$market = pg_product_feed_market_for(3, array(3 => array("currency_code" => BASE_CURRENCY_CODE, "rounding" => "none")), array(), BASE_CURRENCY_CODE);
$out["market_feed"] = pg_product_feed_market_prices(1999, 1549, null, $market);
$out["renewal"] = pg_subscription_line_taxed_at(array("price" => 199900, "quantity" => 1, "tax_total" => 20000), 10, $step);
echo json_encode($out);';

	$file = tempnam(sys_get_temp_dir(), 'pgowncur');
	file_put_contents($file, $script);
	$lines = array();
	exec(escapeshellarg(PHP_BINARY) . ' -d display_errors=stderr -d error_reporting=-1 ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	unlink($file);
	$answer = json_decode((string) end($lines), true);
	pg_assert_true(($code === 0) && is_array($answer), $base . ': ' . implode("\n", array_slice($lines, 0, 8)));

	return $kept[$base] = (is_array($answer) ? $answer : null);
}

// Order 3 keeps the cents of the currency it was sold in.
function test_currency_step_own_currency_order_step()
{
	foreach (array('JPY' => 100, 'KRW' => 100, 'ISK' => 100, 'USD' => 1, 'EUR' => 1, 'TRY' => 1) as $base => $step) {
		$figures = pg_test_own_currency($base);

		if ($figures === null) {
			return;
		}

		pg_assert_same(array(1 => $step, 2 => $step, 3 => 1, 4 => 1, 'none' => $step), $figures['step'], $base . ': the smallest unit of an order');
		pg_assert_same($step, $figures['visitor_step'], $base . ': the smallest unit a page prints a market price in');
	}

	pg_assert_same(100, pg_market_cart_state_for(4, 'JPY', 0, 'none', 'JPY')['step'], 'a market in the shop\'s own yen');
	pg_assert_same(100, pg_market_cart_state_for(4, '', 0, 'none', 'JPY')['step'], 'no code is the shop\'s own');
	pg_assert_same(1, pg_market_cart_state_for(4, 'USD', '0.0067', 'none', 'JPY')['step'], 'a dollar market of a yen shop keeps its cents');
	pg_assert_same(null, pg_market_cart_own_state_for('USD'));
	pg_assert_same(null, pg_market_cart_own_state_for(''));
}

// The cart's tax, update_order_item_taxes() and submit_order().
function test_currency_step_own_currency_tax()
{
	$yen = pg_test_own_currency('JPY');

	if ($yen === null) {
		return;
	}

	pg_assert_same(array(20000, 7800), $yen['line_taxes'], '10% of 1,999 is 200, 8% of 980 is 78');
	pg_assert_same(30000, $yen['discount'], '15% of 1,999 is 300');
	pg_assert_same(0, $yen['discounted_tax'] % 100, 'the tax a discount leaves');
	require_once PG_FUNCTIONS_DIR . '/includes/payments/paypal.php';
	require_once PG_FUNCTIONS_DIR . '/includes/payments/stripe.php';

	pg_assert_same('2199', pg_payment_paypal_value(199900 + $yen['line_taxes'][0], 'JPY'), 'PayPal takes the total');
	pg_assert_same(2199, pg_payment_stripe_amount(199900 + $yen['line_taxes'][0], 'JPY'), 'Stripe charges the order\'s total');
}

// The previews (surcharge, gift cards), the express order, a percentage
// off the shipping.
function test_currency_step_own_currency_checkout()
{
	$yen = pg_test_own_currency('JPY');

	if ($yen === null) {
		return;
	}

	pg_assert_same(6400, $yen['preview_surcharge'], '2.9% of 2,199.90 is 64');
	pg_assert_same(66700, $yen['shipping_percent'], '785 less 15% is 667, not 667.25');
	pg_assert_same(array('credit' => 12300, 'cards' => 5000, 'discount' => 17300), $yen['gift'], 'never more than a card holds');

	foreach ($yen['express'] as $key => $minor) {
		pg_assert_same(0, $minor % 100, 'express order: ' . $key);
	}

	pg_assert_same(78000, $yen['express']['shipping'], 'the shipping is not lowered by a hundredth');
}

// A figure typed with a fraction: the cart, an offer, a member's price, a
// donation, the page and the feed all make the same whole yen of it.
function test_currency_step_own_currency_typed_figures()
{
	$yen = pg_test_own_currency('JPY');

	if ($yen === null) {
		return;
	}

	foreach (array('price', 'amount', 'market_price', 'list') as $key) {
		pg_assert_same(2000, $yen[$key], '19.99 typed is 20: ' . $key);
	}

	pg_assert_same(array('list' => 2000, 'price' => 2000, 'market' => false), $yen['shown_typed'], 'the page');
	pg_assert_same(array('price' => 2000, 'sale_price' => 1500), $yen['feed'], 'the feed');
	pg_assert_same($yen['feed'], $yen['market_feed'], 'the feed of a market in yen');
	pg_assert_same(array('list' => 199900, 'price' => 169900, 'market' => false), $yen['shown'], '15% off 1,999 on the page is the cart\'s 1,699');
	pg_assert_same(array('smallest_price' => 169900, 'largest_price' => 199900, 'original_price' => null), $yen['range'], 'a range of prices');
	pg_assert_same(1100, $yen['offer']['discount_order_amount'], 'an offer\'s amount');
	pg_assert_same(2000, $yen['offer']['product_price']);
	pg_assert_same(null, $yen['offer']['add_product_price']);
	pg_assert_same(1100, $yen['tier'][0]['min'], 'a ladder rung');
	pg_assert_same(array('price' => 1800, 'list' => 2000), $yen['member'][7], 'an agreed price');
	pg_assert_same(105100, $yen['donation'], 'a donation of 1,050.50');
	pg_assert_same(105100, $yen['carried'], 'a donation reordered');
	pg_assert_same(true, $yen['renewal'], 'a renewal knows the rate of a line without one');
}

// A shop in a currency with decimals: every figure as it was before.
function test_currency_step_own_currency_with_decimals()
{
	$before = json_decode('{"line_taxes":[19990,7840],"discount":29985,"discounted_tax":25029,"preview_surcharge":6380,"shipping_percent":66725,'
		. '"gift":{"credit":12345,"cards":5050,"discount":17395},'
		. '"express":{"subtotal":199900,"discount":29985,"tax":16992,"shipping":77999,"gift_card_discount":12345,"total":252561,"surcharge":7324,"total_with_surcharge":259885},'
		. '"price":1999,"amount":1999,"market_price":1999,"list":1999,'
		. '"offer":{"discount_order_amount":"1050","product_price":"1999","product_id":5,"add_product_price":null},'
		. '"tier":[{"min":1050,"percentage":"5"}],"member":{"7":{"price":1799,"list":1999}},'
		. '"shown":{"list":199900,"price":169915,"market":false},"shown_typed":{"list":1999,"price":1999,"market":false},'
		. '"range":{"smallest_price":169915,"largest_price":199900,"original_price":null},"donation":105050,"carried":105050,'
		. '"feed":{"price":1999,"sale_price":1549},"market_feed":{"price":1999,"sale_price":1549},"renewal":false}', true);

	foreach (array('USD', 'EUR', 'TRY') as $base) {
		$figures = pg_test_own_currency($base);

		if ($figures === null) {
			return;
		}

		foreach ($before as $key => $value) {
			pg_assert_same($value, $figures[$key], $base . ': ' . $key);
		}
	}
}

// The sales documents of a checkout, whose order discount takes the tax
// again: 10% of 1,699.
function test_currency_step_legal_documents()
{
	$lines = array(array('line_total' => 199900, 'tax' => 20000, 'rate' => '10.000'));
	$ship_tos = array(array('cost' => 78000));
	$seen = array('order_discount' => 30000, 'settle_rates' => true);

	$whole = pg_legal_document_cart_order(array(), $lines, $ship_tos, $seen + array('step' => 100));
	pg_assert_same(17000, $whole['tax']);
	pg_assert_same(78000, $whole['shipping']);
	pg_assert_same(264900, $whole['total']);

	$cents = pg_legal_document_cart_order(array(), $lines, $ship_tos, $seen);
	pg_assert_same(16990, $cents['tax'], 'a currency with decimals keeps its cents');
}

// The invoice of a discounted order in a currency without decimals meets the
// order: the tax and the discount of its lines are whole units, so a line
// given back alone is whole too. An order charged in hundredths before, and
// any order in a currency with decimals (three for KWD), keeps its figures.
function test_currency_step_invoice_lines()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/returns.php');

	$items = array(
		array('id' => 1, 'product_id' => 7, 'product_name' => 'Chair', 'short_description' => '', 'quantity' => 1, 'price' => 199900, 'tax_total' => 20000, 'tax_rate' => '10.000'),
		array('id' => 2, 'product_id' => 8, 'product_name' => 'Tea', 'short_description' => '', 'quantity' => 1, 'price' => 98000, 'tax_total' => 7800, 'tax_rate' => '8.000'),
	);
	$order = array('discount' => 44700, 'tax' => 23700, 'shipping' => 78800, 'surcharge' => 11700, 'charged_currency' => 'JPY', 'gift_card_redeemed' => 12300);
	$built = erp_order_lines($order, $items, false, true);

	pg_assert_same(367400, $built['totals']['grand_total'], 'the invoice is the order\'s 3,434 with its gift card of 123 and the surcharge of 117');
	pg_assert_same(12300, $built['totals']['gift_card_total']);
	pg_assert_same(array(17000, 6700, 0, 0), array_column($built['lines'], 'tax_total'));
	pg_assert_same(array(30000, 14700, 0, 0), array_column($built['lines'], 'discount_amount'));

	$lines = pg_test_currency_step_return_lines($built['lines']);
	$first = erp_return_build($lines, array(1 => 1));
	$rest = erp_return_build($lines, array(2 => 1, 3 => 1, 4 => 1));
	pg_assert_same(186900, $first['totals']['grand_total'], 'the chair given back alone');
	pg_assert_same(367400, $first['totals']['grand_total'] + $rest['totals']['grand_total'], 'the two returns are the invoice');

	$taxed = erp_order_lines($order, $items, true, true);
	pg_assert_same(367400, $taxed['totals']['grand_total'] + $taxed['totals']['charges_left'], 'with the tax inside the shipping and the surcharge');

	$before = erp_order_lines(array('tax' => 23655) + $order, $items, false, true);
	pg_assert_same(23655, $before['totals']['tax_total'], 'an order charged in hundredths');

	foreach (array('KWD', 'USD', 'EUR', 'TRY') as $code) {
		$other = erp_order_lines(array('tax' => 23655, 'charged_currency' => $code) + $order, $items, false, true);
		pg_assert_same(array(16991, 6664, 0, 0), array_column($other['lines'], 'tax_total'), $code);
		pg_assert_same(array(29995, 14705, 0, 0), array_column($other['lines'], 'discount_amount'), $code);
	}
}

// Invoice lines as a return reads them, numbered from 1, none given back.
function pg_test_currency_step_return_lines($lines)
{
	foreach ($lines as $index => $line) {
		$lines[$index] = array('id' => $index + 1, 'returned_qty' => 0, 'remaining_qty' => $line['quantity'], 'returned_tax' => 0) + $line;
	}

	return $lines;
}

// Two lines as a checkout in yen charged them: 1,999 with 10% and 980 with
// 8%, less a discount of 447, with a tax of 237.
function pg_test_currency_step_part_lines()
{
	return array(
		1 => array('price' => 199900, 'quantity' => 1, 'tax_total' => 20000, 'tax_rate' => '10.000'),
		2 => array('price' => 98000, 'quantity' => 1, 'tax_total' => 7800, 'tax_rate' => '8.000'),
	);
}

// The refund worked out from the lines that come back: whole yen that add
// up to what the goods cost, however the pieces are split over returns.
function test_currency_step_refund_of_lines()
{
	$lines = pg_test_currency_step_part_lines();
	$first = pg_return_refund_estimate($lines, array(1 => 1), 44700, 100, 23700);
	$second = pg_return_refund_estimate($lines, array(2 => 1), 44700, 100, 23700, array(1 => 1));
	pg_assert_same(186900, $first, '1,999 less 300 with a tax of 170');
	pg_assert_same(90000, $second, '980 less 147 with a tax of 67');
	pg_assert_same(276900, pg_return_refund_estimate($lines, array(1 => 1, 2 => 1), 44700, 100, 23700), 'both together');

	// 3 x 1,000 less 100 with 10%: 3,190 cannot be shared in three.
	$three = array(5 => array('price' => 100000, 'quantity' => 3, 'tax_total' => 30000, 'tax_rate' => '10.000'));
	$seen = array();
	foreach (array(0, 1, 2) as $earlier) {
		$seen[] = pg_return_refund_estimate($three, array(5 => 1), 10000, 100, 29000, array(5 => $earlier));
	}
	pg_assert_same(319000, array_sum($seen), 'three returns of a piece');
	foreach ($seen as $minor) {
		pg_assert_same(0, $minor % 100, 'whole yen');
	}

	// A line below zero comes back with the goods, whole and to the last yen.
	$credit = array(
		1 => array('price' => 100000, 'quantity' => 3, 'tax_total' => 0, 'tax_rate' => '0.000'),
		2 => array('price' => -10000, 'quantity' => 1, 'tax_total' => 0, 'tax_rate' => '0.000'),
	);
	$one = pg_return_refund_estimate($credit, array(1 => 1), 0, 100, 0);
	$two = pg_return_refund_estimate($credit, array(1 => 2), 0, 100, 0, array(1 => 1));
	pg_assert_same(96700, $one);
	pg_assert_same(290000, $one + $two);

	// An order charged in hundredths before, and every currency with
	// decimals: the figures as they were. KWD is kept in hundredths too.
	$old = array(1 => array('tax_total' => 19990) + $lines[1], 2 => array('tax_total' => 7840) + $lines[2]);
	pg_assert_same(pg_return_refund_estimate($old, array(1 => 1), 44700), pg_return_refund_estimate($old, array(1 => 1), 44700, 100, 23655), 'charged in hundredths');
	foreach (array('USD', 'EUR', 'KWD') as $code) {
		pg_assert_same(1, pg_currency_minor_step($code), $code);
		pg_assert_same(186896, pg_return_refund_estimate($old, array(1 => 1), 44700, pg_currency_minor_step($code), 23655), $code);
	}
}

// The bonus of a refund given as store credit is whole in the refund's own
// currency before the order's rate takes it to the shop's.
function test_currency_step_refund_bonus()
{
	pg_assert_same(196200, pg_credit_refund_card_amount(186900, 5, 100), '5% of 1,869 is 93.45 -> 93');
	pg_assert_same(196245, pg_credit_refund_card_amount(186900, 5), 'two decimals, as before');
	pg_assert_same(206200, pg_credit_refund_card_amount_on(196900, 186900, 5, 100), 'the gift card part earns none');
	pg_assert_same(206200, pg_credit_refund_cancel_card_amount(array('total' => 196900, 'payment' => 186900), 5, 100));

	pg_assert_same(196200, pg_credit_refund_card_base(186900, 186900, 5, 1.0, 100), 'a yen shop');
	pg_assert_same(1315, pg_credit_refund_card_base(186900, 186900, 5, 0.0067, 100), 'a yen market of a dollar shop: 1,962 yen at 0.0067 is $13.15');
	pg_assert_same(158250, pg_credit_refund_card_base(1005, 1005, 5, 150.0, 1), 'a dollar order of a yen shop: the bonus in cents');

	foreach (array('USD', 'EUR', 'KWD') as $code) {
		pg_assert_same(196245, pg_credit_refund_card_base(186900, 186900, 5, 1.0, pg_currency_minor_step($code)), $code);
	}
}

// Each line's tax in the exports: what the checkout charged, line by line.
function test_currency_step_line_charged_taxes()
{
	$lines = array(
		1 => array('amount' => 199900, 'rate' => '10.000', 'tax' => 20000),
		2 => array('amount' => 98000, 'rate' => '8.000', 'tax' => 7800),
	);
	pg_assert_same(array(1 => 17000, 2 => 6700), pg_order_line_charged_taxes($lines, 44700, 23700, 100));
	pg_assert_same(23700, pg_order_charged_tax($lines, 44700, 100), 'as the order');

	$unrated = array(1 => array('rate' => null) + $lines[1], 2 => array('rate' => null) + $lines[2]);
	$taxes = pg_order_line_charged_taxes($unrated, 44700, pg_order_charged_tax($unrated, 44700, 100), 100);
	pg_assert_same(pg_order_charged_tax($unrated, 44700, 100), array_sum($taxes), 'no rate kept');
	pg_assert_same(0, $taxes[1] % 100);

	pg_assert_same(array(1 => 17100, 2 => 6700), pg_order_line_charged_taxes($lines, 44700, 23800, 100), 'a yen of rounding goes to the lines');

	$before = array(1 => 16991, 2 => 6664);
	pg_assert_same($before, pg_order_line_charged_taxes($lines, 44700, 23655, 100), 'an order charged in hundredths');
	foreach (array('USD', 'EUR', 'KWD') as $code) {
		pg_assert_same($before, pg_order_line_charged_taxes($lines, 44700, 23655, pg_currency_minor_step($code)), $code);
	}
}

// The EU report: the lines' tax in the order's currency, then the shop's.
function test_currency_step_oss_report()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/tax_oss_report.php');
	$line = array('quantity' => 1, 'alone' => false, 'country' => 'DE', 'stored' => true, 'goods' => true, 'donation' => false);
	$lines = array(
		1 => array('amount' => 199900, 'rate' => '10.000', 'tax' => 20000) + $line,
		2 => array('amount' => 98000, 'rate' => '8.000', 'tax' => 7800) + $line,
	);
	$groups = function ($order, $lines, $base) {
		list($order, $lines) = pg_oss_order_in_base($order + array('id' => 1, 'day' => '2026-12-20', 'discount' => 44700, 'tax' => 23700), $lines, $base);
		$out = array();
		foreach (pg_oss_report_add(pg_oss_report_empty(), $order, $lines)['stored'] as $group) {
			$out[] = array($group['taxable'], $group['tax']);
		}
		return $out;
	};

	pg_assert_same(array(array(169900, 17000), array(83300, 6700)), $groups(array('charged_currency' => ''), $lines, 'JPY'), 'a yen shop');

	$market = $groups(array('charged_currency' => 'JPY', 'charged_rate' => '0.0067'), $lines, 'USD');
	pg_assert_same(array(array(1138, 114), array(559, 45)), $market, 'a yen market of a dollar shop');
	pg_assert_same((int) round(23700 * 0.0067), array_sum(array_column($market, 1)), 'the order\'s tax in dollars');

	list($order, $kept) = pg_oss_order_in_base(array('discount' => 0, 'tax' => 38000, 'day' => '2026-12-20', 'charged_currency' => ''), array(1 => array('rate' => null, 'tax' => 38000) + $lines[1]), 'JPY');
	pg_assert_same(19.0, (float) $kept[1]['rate'], '380 yen of 1,999 (379.81) is the 19% of Germany');

	foreach (array('USD', 'EUR', 'KWD') as $code) {
		pg_assert_same(array(array(169905, 16991), array(83295, 6664)), $groups(array('charged_currency' => '', 'tax' => 23655), $lines, $code), $code);
	}
}

// A subscription whose product costs another price now.
function test_currency_step_subscription_price()
{
	$item = array('price' => 199900, 'quantity' => 1, 'tax_total' => 20000, 'tax_rate' => '10.000', 'today' => array('price' => '215500', 'rate' => 10.0, 'step' => 100));
	pg_assert_same(237100, pg_subscription_price_amount($item, 215500), '2,155 and 216 of tax');
	pg_assert_same(219900, pg_subscription_price_amount($item, 199900), 'the same price is the amount charged');
	pg_assert_same(242000, pg_subscription_price_amount($item, 219955), 'a price typed 2,199.55 is 2,200 yen, as the cart charges it');

	$renewal = pg_subscription_renewal_known_figures(242000, array('today' => array('price' => '219955', 'rate' => 10.0, 'step' => 100)) + $item);
	pg_assert_same(220000, $renewal['price'], 'the renewal order\'s line');
	pg_assert_same(22000, $renewal['tax']);

	foreach (array('USD', 'EUR', 'KWD') as $code) {
		$cents = array('tax_total' => 19990, 'today' => array('price' => '215555', 'rate' => 10.0, 'step' => pg_currency_minor_step($code))) + $item;
		pg_assert_same(237111, pg_subscription_price_amount($cents, 215555), $code);
	}
}

// The price a marketplace is told and the quantity prices of a product.
function test_currency_step_shown_prices()
{
	pg_assert_same(219900, get_tax_inclusive_price(199900, 1, null, 10.0, true, 100), '1,999 and 200 of tax');
	pg_assert_same(2200, get_tax_inclusive_price(1999, 1, null, 10.0, true, 100), 'a price typed 19.99 is 20');
	pg_assert_same(2000, get_tax_inclusive_price(1999, 0, null, 10.0, true, 100), 'without tax too');
	pg_assert_same(219890, get_tax_inclusive_price(199900, 1, null, 10.0, true), 'two decimals, as before');

	$offers = array(array('quantity' => 3, 'amount' => 0, 'percentage' => '15'), array('quantity' => 6, 'amount' => 40050, 'percentage' => '0'));
	pg_assert_same(array(array('quantity' => 3, 'price' => 169900), array('quantity' => 6, 'price' => 159800)), pg_offer_quantity_break_rows($offers, 199900, 199900, 100), 'an amount of 400.50 is 401, as the cart takes it');
	pg_assert_same(array(array('quantity' => 3, 'price' => 169915), array('quantity' => 6, 'price' => 159850)), pg_offer_quantity_break_rows($offers, 199900, 199900), 'as before');
	pg_assert_same(169900, pg_offer_quantity_ceiling(199900, 199900, array(array('amount' => 0, 'percentage' => '15')), 100));
	pg_assert_same(169915, pg_offer_quantity_ceiling(199900, 199900, array(array('amount' => 0, 'percentage' => '15'))), 'as before');

	$one = array(array('amount' => 57930, 'rate' => 20, 'tax' => 11586));
	pg_assert_same(5000, pg_order_installment_charge($one, 0, array(), 5000, 100), 'a charge in whole units is taken as quoted');
}

// Shipping and the surcharge on an invoice with their tax inside.
function test_currency_step_charge_lines()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');
	$goods = array(
		array('line_total' => 199900, 'discount_amount' => 30000, 'tax_rate' => 10.0, 'tax_total' => 17000),
		array('line_total' => 98000, 'discount_amount' => 14700, 'tax_rate' => 8.0, 'tax_total' => 6700),
	);
	$charges = array('shipping' => array('Shipping', 78800), 'surcharge' => array('Surcharge', 11700));
	$built = erp_order_charge_lines($goods, $charges, true, array('shipping'), 100);

	foreach (array('shipping' => 78800, 'surcharge' => 11700) as $name => $gross) {
		$sum = 0;
		foreach ($built[$name] as $line) {
			pg_assert_same(0, $line['line_total'] % 100, $name . ': the net');
			pg_assert_same(0, $line['tax_total'] % 100, $name . ': the tax');
			pg_assert_same($line['line_total'], $line['unit_price']);
			$sum += $line['line_total'] + $line['tax_total'];
		}
		pg_assert_same($gross, $sum, $name . ' adds up to what was charged');
	}

	$before = erp_order_charge_lines($goods, $charges, true);
	foreach (array('USD', 'EUR', 'KWD') as $code) {
		pg_assert_same($before, erp_order_charge_lines($goods, $charges, true, array(), pg_currency_minor_step($code)), $code);
	}
	pg_assert_true(($before['shipping'][0]['tax_total'] % 100) !== 0, 'cents stay cents');

	// Through the order.
	$items = array(
		array('id' => 1, 'product_id' => 7, 'product_name' => 'Chair', 'short_description' => '', 'quantity' => 1, 'price' => 199900, 'tax_total' => 20000, 'tax_rate' => '10.000'),
		array('id' => 2, 'product_id' => 8, 'product_name' => 'Tea', 'short_description' => '', 'quantity' => 1, 'price' => 98000, 'tax_total' => 7800, 'tax_rate' => '8.000'),
	);
	foreach (array(0 => 27800, 44700 => 23700) as $discount => $tax) {
		$invoice = erp_order_lines(array('discount' => $discount, 'tax' => $tax, 'shipping' => 78800, 'charged_currency' => 'JPY'), $items, true);
		foreach ($invoice['lines'] as $line) {
			pg_assert_same(0, $line['tax_total'] % 100, $line['description'] . ' at a discount of ' . $discount);
		}
	}
}

// Some pieces of an invoice's line given back, then the rest.
function test_currency_step_part_return()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/returns.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');
	$line = array('id' => 1, 'product_id' => 7, 'description' => 'Chair', 'quantity' => 3, 'unit_code' => 'C62', 'unit_price' => 199900, 'line_total' => 599700,
		'discount_amount' => 44800, 'tax_rate' => '10.000', 'tax_total' => 55500, 'returned_qty' => 0, 'remaining_qty' => 3,
		'returned_tax' => 0, 'returned_line_total' => 0, 'returned_discount' => 0);

	$first = erp_return_build(array($line), array(1 => 1), 100);
	pg_assert_same(array(199900, 14900, 18500), array($first['lines'][0]['line_total'], $first['lines'][0]['discount_amount'], $first['lines'][0]['tax_total']));
	pg_assert_same(199900, $first['lines'][0]['unit_price']);

	$given = array('returned_qty' => 1, 'remaining_qty' => 2, 'returned_tax' => 18500, 'returned_line_total' => 199900, 'returned_discount' => 14900) + $line;
	pg_assert_same($first, erp_return_build(array(array('money_step' => 100) + $line), array(1 => 1)), 'the step the lines were read with');
	$rest = erp_return_build(array($given), array(1 => 2), 100);
	pg_assert_same(610400, $first['totals']['grand_total'] + $rest['totals']['grand_total'], 'the two returns are the invoice');
	pg_assert_same(0, $rest['totals']['tax_total'] % 100);

	// A refund by lines keeps the quantities alone: what the first one gave
	// is worked out again from them.
	foreach (array(1, 2) as $count) {
		$source = array('step' => 100, 'lines' => erp_order_refund_order_lines(array($line), array(array('id' => 9))));
		$one = erp_order_refund_amount($source, array(9 => $count));
		$source['lines'] = erp_order_refund_order_lines(array($line), array(array('id' => 9)), array(9 => $count), 100);
		$two = erp_order_refund_amount($source, array(9 => 3 - $count));
		pg_assert_same(610400, $one['amount'] + $two['amount'], $count . ' first');
		pg_assert_same($two['amount'], erp_order_refund_line_prices($source['lines'][0], 200, 100)[3 - $count], 'the dialog\'s figure');

		$noted = erp_order_refund_invoice_lines(array($line), array(1 => $count), 100);
		$left = erp_order_refund_amount(array('step' => 100, 'lines' => $noted), array(1 => 3 - $count));
		pg_assert_same(610400, $one['amount'] + $left['amount'], 'on an invoice, ' . $count . ' first');
	}

	// An invoice written in hundredths, and any currency with decimals.
	$old = array('tax_total' => 55490) + $line;
	pg_assert_same(erp_return_build(array($old), array(1 => 1)), erp_return_build(array($old), array(1 => 1), 100), 'an invoice in hundredths');
	foreach (array('USD', 'EUR', 'KWD') as $code) {
		$built = erp_return_build(array($old), array(1 => 1), pg_currency_minor_step($code));
		pg_assert_same(array(14933, 18497), array($built['lines'][0]['discount_amount'], $built['lines'][0]['tax_total']), $code);
	}
}

// Each caller names the currency its figures are in; none rounds money to
// two decimals of its own.
function test_currency_step_part_wiring()
{
	$root = PG_FUNCTIONS_DIR . '/includes/';
	$wanted = array(
		'fn/returns.php'            => array('$credit_rate, pg_order_money_step((int) $return[\'order_id\']))'),
		'fn/returns_kept.php'       => array('$step = pg_order_money_step($order_id);'),
		'fn/order_export.php'       => array('(int) $order[\'tax\'], pg_currency_minor_step(pg_order_amount_currency($order'),
		'fn/order_list.php'         => array("(int) \$order['tax'],\n                pg_currency_minor_step(pg_order_amount_currency(\$order"),
		'fn/ecommerce.php'          => array('pg_offer_quantity_ceiling($list_cents, $own_cents, $campaigns, $step), $step)'),
		'erp/returns.php'           => array('$lines[$index][\'money_step\'] = $step;'),
		'api/outbound/connectors/base.php' => array('pg_currency_minor_step(BASE_CURRENCY_CODE)'),
	);

	foreach ($wanted as $file => $parts) {
		$source = file_get_contents($root . $file);
		foreach ($parts as $part) {
			pg_assert_contains($part, $source, $file);
		}
	}

	foreach (array('fn/returns.php', 'fn/returns_kept.php', 'erp/return_kept.php', 'fn/store_credit_refunds.php', 'fn/subscription_renewal.php', 'fn/order_export.php', 'fn/tax_oss_report.php', 'erp/returns.php', 'erp/order_refund.php', 'erp/order_bridge.php', 'erp/money.php') as $file) {
		foreach (file($root . $file) as $number => $code) {
			// A percentage has two decimals in every currency.
			if (strpos($code, '$percent') === false) {
				pg_assert_same(0, preg_match('/\bround\(.*,\s*2\)/', $code), $file . ':' . ($number + 1) . ' rounds to two decimals: pg_round_to_step() with the currency\'s step');
			}
		}
	}
}

// A renewal split from its amount alone: no line of before comes to it, or
// today's price is not known (a subscription in another currency than the
// shop's).
function test_currency_step_renewal_split()
{
	$first = array('price' => '199900', 'quantity' => '1', 'tax_total' => '20000', 'tax_rate' => '10.000');

	$split = pg_subscription_renewal_figures(array('amount' => 237000, 'currency' => 'JPY'), array('today' => array('price' => '180000', 'rate' => 10.0, 'step' => 100)) + $first);
	pg_assert_same(array(215500, 21500, 237000), array($split['price'], $split['tax'], $split['total']), 'at today\'s rate');

	$split = pg_subscription_renewal_figures(array('amount' => 237000, 'currency' => 'JPY'), $first);
	pg_assert_same(array(215400, 21600, 237000), array($split['price'], $split['tax'], $split['total']), 'the first order\'s line moved to the amount');

	// Three pieces: the rest of a price in whole units is a discount, never tax.
	$free = array('price' => '100000', 'quantity' => '3', 'tax_total' => '0');
	$split = pg_subscription_renewal_figures(array('amount' => 200000, 'currency' => 'KRW'), $free);
	pg_assert_same(array(66700, 200100, 100, 0), array($split['price'], $split['subtotal'], $split['discount'], $split['tax']));

	// The line's own amount, and one charged in hundredths before.
	$split = pg_subscription_renewal_figures(array('amount' => 219900, 'currency' => 'JPY'), $first);
	pg_assert_same(array(199900, 20000), array($split['price'], $split['tax']));
	$old = pg_subscription_renewal_figures(array('amount' => 237045, 'currency' => 'JPY'), $first);
	pg_assert_same(215486, $old['price'], 'an amount in hundredths keeps its figures');

	foreach (array('USD', 'EUR', 'KWD', '') as $code) {
		$split = pg_subscription_renewal_figures(array('amount' => 237000, 'currency' => $code), $first);
		pg_assert_same(array(215445, 21555), array($split['price'], $split['tax']), $code);
	}
}

// The VAT taken out of an expense, or put on it.
function test_currency_step_expense_figures()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/expenses.php');
	$parts = function ($figures) {
		return array($figures['net'], $figures['tax'], $figures['total'], $figures['error']);
	};

	pg_assert_same(array(181700, 18200, 199900, ''), $parts(erp_expense_figures(199900, true, 10, null, 100)), '1,999 yen with its tax');
	pg_assert_same(array(199900, 16000, 215900, ''), $parts(erp_expense_figures(199900, false, 8, null, 100)), '1,999 yen before tax');

	// The paper's own tax stands: a Japanese till cuts the fraction off.
	pg_assert_same(array(181800, 18100, 199900, ''), $parts(erp_expense_figures(199900, true, 10, 18100, 100)));
	pg_assert_same('tax_amount', erp_expense_figures(199900, true, 10, 22000, 100)['field'], 'one the rate cannot give');
	pg_assert_contains(erp_money_out(18200, false), erp_expense_figures(199900, true, 10, 22000, 100)['error'], 'the refusal names the whole tax');

	// A figure typed in hundredths is kept as typed.
	pg_assert_same($parts(erp_expense_figures(199950, true, 10)), $parts(erp_expense_figures(199950, true, 10, null, 100)));
	pg_assert_same(array(181727, 18173, 199900, ''), $parts(erp_expense_figures(199900, true, 10, 18173, 100)));

	foreach (array('USD', 'EUR', 'KWD') as $code) {
		pg_assert_same(array(181727, 18173, 199900, ''), $parts(erp_expense_figures(199900, true, 10, null, pg_currency_minor_step($code))), $code);
		pg_assert_same(array(199900, 15992, 215892, ''), $parts(erp_expense_figures(199900, false, 8, null, pg_currency_minor_step($code))), $code);
	}

	pg_assert_contains('$data[\'tax_amount\'] : null,
            pg_currency_minor_step($currency)', file_get_contents(PG_FUNCTIONS_DIR . '/includes/erp/expenses.php'), 'the save counts in the expense\'s own currency');
}

// The expense form's preview, its script run under Node, shows what the save
// books.
function test_currency_step_expense_preview()
{
	require_once(__DIR__ . '/helpers/source_reader.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/expenses.php');
	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/add_erp_expense.php');
	pg_assert_same(1, preg_match('/\n    function keptRate\(percent\) \{.*?\n    function taxAt\(.*?\n    }\n/s', $source, $rates), 'the script has keptRate() and taxAt()');
	pg_assert_same(1, preg_match('/\n    function figures\(.*?\n    }\n/s', $source, $figures), 'the script has figures()');
	pg_assert_contains('figures(amount, included, percent, typed, smallestUnit())', $source);
	@exec('node --version 2>&1', $out, $code);

	if (($code !== 0) || empty($figures)) {
		return;
	}

	$cases = array();

	foreach (array('JPY', 'USD', 'EUR', 'KWD') as $currency) {
		foreach (array(array(199900, true, 10, null), array(199900, false, 8, null), array(199900, true, 10, 18100), array(199950, true, 10, null), array(199900, true, 10, 18173)) as $case) {
			$cases[] = array_merge($case, array(pg_currency_minor_step($currency)));
		}
	}

	$file = tempnam(sys_get_temp_dir(), 'pgexp');
	file_put_contents($file, $rates[0] . $figures[0] . 'console.log(JSON.stringify(' . json_encode($cases) . '.map(function (c) { return figures.apply(null, c); })));');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out);
	unlink($file);

	$shown = json_decode(implode('', $out), true);

	foreach ($cases as $index => $case) {
		$booked = erp_expense_figures(...$case);
		pg_assert_same(array($booked['net'], $booked['tax']), $shown[$index] ?? null, json_encode($case));
	}
}

// A repeating expense typed before tax, as the cash forecast counts it: what
// the repeat will book.
function test_currency_step_cash_forecast_expense()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/expenses.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/cash_forecast.php');
	$row = array('amount' => '199900', 'includes_tax' => '0', 'tax_rate' => '8.000');

	foreach (array('JPY' => 215900, 'krw' => 215900, 'USD' => 215892, 'EUR' => 215892, 'KWD' => 215892) as $code => $gross) {
		pg_assert_same($gross, erp_cash_forecast_expense_gross(array('currency' => $code) + $row), $code);
		pg_assert_same($gross, erp_expense_figures(199900, false, 8, null, pg_currency_minor_step($code))['total'], $code . ' as booked');
	}

	pg_assert_same(215946, erp_cash_forecast_expense_gross(array('amount' => '199950', 'currency' => 'JPY') + $row), 'an amount typed in hundredths');
	pg_assert_same(199900, erp_cash_forecast_expense_gross(array('includes_tax' => '1', 'currency' => 'JPY') + $row), 'the tax is in it');
}

// Points turned into store credit and taken back: a card in whole units of
// the shop's currency, and no more taken off it than whole units.
function test_currency_step_points()
{
	pg_assert_same(array('value' => 33300, 'points' => 999), pg_credit_points_take(1000, 3, 0, 100), '1,000 points at 3 to the yen');
	pg_assert_same(array('value' => 0, 'points' => 0), pg_credit_points_take(2, 3, 0, 100), 'under one yen');
	pg_assert_same(3, pg_credit_points_minimum(3, 0, 100), 'the fewest points that give one yen');
	pg_assert_same(303, pg_credit_points_minimum(3, 10050, 100), 'a smallest conversion of 100.50 is reached by 101 yen');
	pg_assert_same('small', pg_credit_points_check(2, 10, 3, 0, 100));

	pg_assert_same(array('points' => 0, 'short' => 999, 'value' => 33300), pg_credit_points_take_back_plan(0, 999, 3, 100), 'what the conversion gave');
	pg_assert_same(300, pg_credit_points_take_back_plan(0, 7, 3, 100)['value'], '2.33 yen is 3: rounded up, as in hundredths');
	pg_assert_same(7, pg_credit_points_of_cut(pg_credit_points_take_back_plan(0, 7, 3, 100), 300, 3));

	foreach (array(200, 3, 0.3333, 7, 10) as $rate) {
		foreach (array(13, 99, 5000) as $points) {
			$take = pg_credit_points_take($points, $rate, 0, 100);
			pg_assert_same(0, $take['value'] % 100);
			pg_assert_true(pg_credit_points_take_back_plan(0, $take['points'], $rate, 100)['value'] >= $take['value'], $rate . ', ' . $points);
		}
	}

	foreach (array('USD', 'EUR', 'KWD') as $code) {
		$step = pg_currency_minor_step($code);
		pg_assert_same(array('value' => 33333, 'points' => 1000), pg_credit_points_take(1000, 3, 0, $step), $code);
		pg_assert_same(234, pg_credit_points_take_back_plan(0, 7, 3, $step)['value'], $code);
	}

	// Each caller counts in the shop's currency; a take-back leaves a card
	// given in hundredths before in hundredths.
	$source = file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/store_credit_points.php');
	pg_assert_same(4, substr_count($source, "\$settings['smallest'], pg_shop_money_step())"));
	pg_assert_contains("pg_money_step_kept(pg_shop_money_step(), array_column(\$cards, 'balance'))", $source);
}

// A typed unit price of 19.99 or 333.33 yen: the invoice's line is whole
// yen, and so is every return of a part of it; the last one takes the rest.
function test_currency_step_return_of_typed_price()
{
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/returns.php');
	require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_manual.php');
	$typed = array(array('description' => 'Screws', 'quantity' => 7, 'unit_price' => 33333, 'tax_rate' => 10, 'discount_rate' => 5));

	$returns = function ($step, $order) use ($typed) {
		$invoice = erp_manual_lines_build($typed, $step);
		$line = array('id' => 1, 'returned_qty' => 0, 'remaining_qty' => 7.0, 'returned_line_total' => 0, 'returned_discount' => 0, 'returned_tax' => 0, 'money_step' => $step) + $invoice['lines'][0];
		$totals = array();

		foreach ($order as $count) {
			$built = erp_return_build(array($line), array(1 => $count));
			pg_assert_same('', $built['error']);
			pg_assert_same(33333, $built['lines'][0]['unit_price'], 'the price as typed');
			$totals[] = $built['totals']['grand_total'];
			$line['returned_qty'] += $count;
			$line['remaining_qty'] -= $count;
			$line['returned_line_total'] += $built['lines'][0]['line_total'];
			$line['returned_discount'] += $built['lines'][0]['discount_amount'];
			$line['returned_tax'] += $built['lines'][0]['tax_total'];
		}

		return array($invoice['totals']['grand_total'], $totals);
	};

	foreach (array('JPY', 'KRW', 'CLP') as $code) {
		foreach (array(array(1, 6), array(2, 2, 3), array(1, 1, 1, 1, 1, 1, 1)) as $order) {
			list($charged, $given) = $returns(pg_currency_minor_step($code), $order);
			pg_assert_same($charged, array_sum($given), $code . ': the returns are the invoice');
			foreach ($given as $total) {
				pg_assert_same(0, $total % 100, $code . ' ' . json_encode($given));
			}
		}
	}

	pg_assert_same(array(243800, array(34800, 209000)), $returns(100, array(1, 6)));

	foreach (array('USD', 'EUR', 'KWD') as $code) {
		pg_assert_same(array(243830, array(34833, 208997)), $returns(pg_currency_minor_step($code), array(1, 6)), $code);
	}

	// Half a piece at 1 yen is rounded once, on the exact product.
	$cheap = array('id' => 1, 'product_id' => 0, 'description' => '', 'unit_code' => 'C62', 'quantity' => 1, 'unit_price' => 101, 'line_total' => 100, 'discount_amount' => 0, 'tax_rate' => 0, 'tax_total' => 0, 'returned_qty' => 0, 'remaining_qty' => 1);
	pg_assert_same(0, erp_return_build(array($cheap), array(1 => 0.495), 100)['totals']['grand_total'], '0.49995 yen');
}

// A return's refund with a fraction: refused in a currency without decimals,
// on its screen, through the API and from the assistant. View Order asks
// pg_money_fraction_refusal() itself.
function test_currency_step_typed_refund()
{
	require_once(__DIR__ . '/helpers/php_run.php');
	$offered = pg_return_refund_estimate(array(9 => array('price' => 100050, 'quantity' => 2, 'tax_total' => 0)), array(9 => 1), 0, 100, 0);
	pg_assert_same(100050, $offered, 'a line in fractions keeps them');
	$answer = pg_test_php_run('define("PG_FUNCTIONS_DIR", $pg_dir);
		define("PG_API_ENTRY", true);
		define("BASE_CURRENCY_CODE", "USD");
		function lang($text) { return is_array($text) ? str_replace(array("{var:1}", "{var:2}"), (array) $text["vars"], $text["string"]) : $text; }
		function get_currency_name_from_code($code) { return "Japanese Yen"; }
		function pg_currency_name_and_code($name, $code) { return $name . " (" . $code . ")"; }
		function pg_return_refund_order_open($status) { return $status === "complete"; }
		function pg_return_staff_actions($status, $row = null) { return array(); }
		function pg_return_can_refund($row) { return $row["status"] === "received"; }
		function pg_return_status_label($status) { return $status; }
		function pg_return_money_text($cents, $order = null) { return (string) $cents; }
		function pg_return_refund_split($method, $amount, $remaining, $owed = 0) { return ($amount <= $remaining + $owed) ? array("payment" => $amount, "gift_card" => 0) : null; }
		require $pg_dir . "/includes/fn/order_currency.php";
		require dirname($pg_dir) . "/tests/helpers/file_alone.php";
		pg_test_file_alone($pg_dir . "/includes/api/resources/returns.php");
		$plan = function ($code, $remaining = 716400, $suggested = 100000) {
			return array("driver" => "", "remaining" => $remaining, "gift_card_owed" => 0, "suggested" => $suggested, "order" => array("charged_currency" => $code, "status" => "complete"));
		};
		$ask = function ($plan, $amount) { return pg_return_refund_fraction_refusal($plan, $amount); };
		$out = array("yen" => $ask($plan("JPY"), 120050), "whole" => $ask($plan("JPY"), 120000), "none" => $ask($plan("JPY"), 0),
			"old" => $ask($plan("JPY", 716457), 716457), "old lines" => $ask($plan("JPY", 716400, 100050), 100050));
		foreach (array("USD", "EUR", "KWD", "TRY", "") as $code) { $out["decimals"][] = $ask($plan($code), 120050); }
		foreach (array("JPY", "USD") as $code) {
			$checked = api_return_action_check(array("status" => "received"), array("action" => "refund", "amount" => 120050, "method" => "manual"), array("plan" => $plan($code)));
			$out["api"][] = array($checked["http"], $checked["field"], $checked["message"], $checked["options"]["amount"] ?? null);
		}
		// View Return offers this amount itself: one of two pieces at
		// 1,000.50 yen on an order of 2,001.
		$checked = api_return_action_check(array("status" => "received"), array("action" => "refund", "amount" => ' . $offered . ', "method" => "manual"), array("plan" => $plan("JPY", 200100, ' . $offered . ')));
		$out["offered"] = array($checked["message"], $checked["options"]["amount"] ?? null);
		echo json_encode($out);');

	if ($answer === null) {
		return;
	}

	$said = 'Amount to refund: Japanese Yen (JPY) has no decimals. Enter a whole amount.';
	pg_assert_same(array(
		'yen' => $said, 'whole' => '', 'none' => '', 'old' => '', 'old lines' => '',
		'decimals' => array('', '', '', '', ''),
		'api' => array(array(422, 'amount', $said, null), array(200, null, '', 120050)),
		'offered' => array('', 100050),
	), $answer);

	pg_assert_contains('pg_return_refund_fraction_refusal($plan, $amount)', file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/returns.php'));
	pg_assert_contains('pg_return_refund_fraction_refusal($plan, (int) round((float) $values[\'amount\']))', file_get_contents(PG_FUNCTIONS_DIR . '/includes/workspace/ai_store_kinds.php'));
}

// An exchange at the same price takes on two thirds of the tax the first
// order charged, 8,171 yen, where the rate alone gives 8,171.50 and so 8,172.
// The invoice comes to what the order charged; before, it was refused.
function test_erp_order_lines_meet_an_exchange_order_a_whole_unit_away()
{
	$item = array('product_id' => 1, 'product_name' => 'Chair', 'short_description' => 'Chair', 'quantity' => 2, 'price' => 4539700,
		'tax_total' => 907900, 'tax_rate' => 10);
	$order = array('discount' => 907900, 'tax' => 817100, 'charged_currency' => 'JPY');
	$total = function ($order, $items) {
		return array_sum(array_map(function ($line) {
			return $line['line_total'] - $line['discount_amount'] + $line['tax_total'];
		}, erp_order_lines($order, $items)['lines']));
	};

	pg_assert_same(8988600, $total($order, array($item)));
	pg_assert_same(817100, erp_order_lines($order, array($item))['lines'][0]['tax_total']);

	// Without a discount the lines' own tax is a yen off the header.
	pg_assert_same(9079400 + 907800, $total(array('discount' => 0, 'tax' => 907800) + $order, array($item)));

	// Orders that disagree with themselves are still for the caller to refuse,
	// and an order in hundredths keeps its own figures.
	pg_assert_same(false, $total(array('tax' => 800000) + $order, array($item)) === 9079400 - 907900 + 800000);
	pg_assert_same(8171500 + 817149, $total(array('tax' => 817149) + $order, array($item)));
	pg_assert_same(false, $total(array('tax' => 817100, 'charged_currency' => 'USD') + $order, array($item)) === 8988600);
}
