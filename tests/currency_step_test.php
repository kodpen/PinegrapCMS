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
	pg_assert_contains('pg_order_charged_tax($charged_lines, $discount, $money_step)', $submit);
	pg_assert_contains('pg_round_to_step(pg_percent_of($total, ECOMMERCE_SURCHARGE_PERCENTAGE), $money_step)', $submit);
	pg_assert_contains('$gift_card_balance - $credit_balance, $money_step)', $submit);

	$ecommerce = file_get_contents($root . 'includes/fn/ecommerce.php');
	pg_assert_contains('pg_order_line_taxes($lines, pg_order_money_step(', $ecommerce);
	pg_assert_same(6, substr_count($ecommerce, "_discount_percentage'], pg_market_cart_step())"), 'every gift price of the cart');
	pg_assert_same(4, substr_count($ecommerce, 'pg_market_cart_round(pg_percent_off('), 'percentage offers on lines and shipping');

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

	foreach (array('fn/order_currency.php', 'fn/markets.php', 'fn/ecommerce.php', 'fn/market_cart.php', 'fn/market_prices.php', 'fn/markets_site.php', 'fn/product_feeds.php', 'fn/widgets_cart.php', 'fn/subscription_renewal.php') as $name) {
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
