<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the smallest unit of a currency without decimals (yen, won,
 * Chilean peso) in the gift card part of an order, the installment charge,
 * store credit given for an order, an offer's typed amount and an ERP
 * document written by hand. A currency with decimals keeps its figures.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/withholding.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/products.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/invoice_manual.php');

// The currencies whose figures stay as they were: 1 is the step of each.
function pg_whole_units_left_decimal_codes()
{
	return array('EUR', 'USD', 'TRY', 'KWD');
}

// What $code answers in a PHP process of its own with $currency as the
// shop's currency, a constant one process defines once.
function pg_whole_units_left_in_shop($currency, $code)
{
	$file = (string) tempnam(sys_get_temp_dir(), 'pgunit');
	$fn = PG_FUNCTIONS_DIR . '/includes/fn/';
	$head = "<?php\nerror_reporting(E_ALL); ini_set('display_errors', '1');\n"
		. 'define("PG_API_ENTRY", true); define("PG_FUNCTIONS_DIR", ' . var_export(PG_FUNCTIONS_DIR, true) . ');'
		. 'define("BASE_CURRENCY_CODE", ' . var_export($currency, true) . ');'
		. 'function pg_percent_of($a, $p) { return (int) round($a * $p / 100); }';

	foreach (array('order_currency.php', 'store_credit_refunds.php') as $name) {
		$head .= 'require ' . var_export($fn . $name, true) . ';';
	}

	file_put_contents($file, $head . $code);
	$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($file) . ' 2>&1');
	unlink($file);

	return json_decode($out, true) ?? $out;
}

// 1,999 yen of gift card at 10% and 980 yen of tea at 8%, 447 yen off: the
// gift card line comes to 1,699 yen and 170 of tax.
function test_whole_units_left_gift_card_part()
{
	$lines = array(
		1 => array('amount' => 199900, 'rate' => '10.000', 'tax' => 20000, 'gift_card' => true),
		2 => array('amount' => 98000, 'rate' => '8.000', 'tax' => 7800),
	);
	pg_assert_same(186900, pg_gift_card_lines_part($lines, 44700, 100));

	$other = array(1 => array('gift_card' => false) + $lines[1], 2 => array('gift_card' => true) + $lines[2]);
	pg_assert_same(297900 - 44700 + pg_order_charged_tax($lines, 44700, 100),
		pg_gift_card_lines_part($lines, 44700, 100) + pg_gift_card_lines_part($other, 44700, 100), 'the two parts are the goods');

	// Charged in hundredths before, and every currency with decimals.
	$cents = array(1 => array('tax' => 19990) + $lines[1], 2 => array('tax' => 7840) + $lines[2]);
	pg_assert_same(186896, pg_gift_card_lines_part($cents, 44700));
	pg_assert_same(186896, pg_gift_card_lines_part($cents, 44700, 100), 'an order in hundredths');
	foreach (pg_whole_units_left_decimal_codes() as $code) {
		pg_assert_same(1, pg_currency_minor_step($code), $code);
		pg_assert_same(186896, pg_gift_card_lines_part($lines, 44700, pg_currency_minor_step($code)), $code);
	}
}

// What the cart shows is what the order charges: one card of 5,000 yen on
// that cart pays the tea and leaves the gift card line.
function test_whole_units_left_cart_and_charge_agree()
{
	$line = array('quantity' => 1, 'recurring' => 0, 'recurring_start_date' => '', 'start_days' => 0, 'donation' => false);
	$totals = pg_express_order_charged_totals(array(
		array('price' => 199900, 'tax_total' => 20000, 'tax_rate' => '10.000', 'gift_card' => true) + $line,
		array('price' => 98000, 'tax_total' => 7800, 'tax_rate' => '8.000', 'gift_card' => false) + $line,
	), 44700, 0, array('credit' => 0, 'cards' => 500000), 0, '2026-12-24', false, false, 100);

	pg_assert_same(186900, $totals['total'], 'the gift card line is left to pay');
	pg_assert_same(90000, $totals['gift_card_discount']);

	$submit = pg_test_read_source(PG_FUNCTIONS_DIR . '/submit_order.php');
	pg_assert_contains('pg_gift_card_lines_part($charged_lines, $discount, $money_step, $include_tax)', $submit);
	$widgets = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/widgets_cart.php');
	pg_assert_contains("pg_gift_card_lines_part(\$charged['charged'], \$charged['discount'], \$step, \$include)", $widgets);
	pg_assert_contains('pg_gift_card_lines_part($charged, $discount, $step, $include)', $widgets);
	pg_assert_contains('pg_gift_card_lines_part(pg_order_discount_order_lines($lines, $order_id), $discount, pg_order_money_step($order_id), pg_order_include_tax($order_id))', $widgets);
}

// The bank's charge on an order in whole units is taken as quoted; a kuruş
// less is a lira order's.
function test_whole_units_left_installment_charge()
{
	$one = array(array('amount' => 480000, 'rate' => 20, 'tax' => 96000));
	pg_assert_same(3700, pg_order_installment_charge($one, 0, array(), 3700, 100));
	pg_assert_contains("\$installment_charge,\n                                pg_currency_minor_step(\$settings['currency']),",
		str_replace("\r", '', pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/payments/iyzico.php')), 'the driver names the order\'s currency');

	$lines = array(array('amount' => 3995, 'rate' => 20, 'tax' => 799));
	foreach (pg_whole_units_left_decimal_codes() as $code) {
		pg_assert_same(pg_order_installment_charge($lines, 0, array('shipping' => 998), 205),
			pg_order_installment_charge($lines, 0, array('shipping' => 998), 205, pg_currency_minor_step($code)), $code);
	}
}

// 1,869 yen of a yen market in a dollar shop with a bonus of 5%: 93 yen, not
// 93.45. Every place that names the card before it is written gives the
// order's step, as the cancellation does.
function test_whole_units_left_credit_of_a_market_order()
{
	pg_assert_same(1315, pg_credit_refund_card_base(186900, 186900, 5, 0.0067, 100));
	pg_assert_same(1401, pg_credit_refund_card_base(199000, 199000, 5, 0.0067, 100), 'a bonus of 99.5 yen is 100: a cent more than in hundredths');
	pg_assert_same(1400, pg_credit_refund_card_base(199000, 199000, 5, 0.0067, 1));

	foreach (array(
		'/view_order.php' => 2,
		'/includes/fn/store_credit_refunds.php' => 1,
		'/includes/fn/returns.php' => 1,
		'/includes/api/resources/order_payment_refund.php' => 1,
	) as $file => $count) {
		preg_match_all('/pg_credit_refund_(?:card_base|issue)\((?:[^()]|\((?:[^()]|\([^()]*\))*\))*\)/', pg_test_read_source(PG_FUNCTIONS_DIR . $file), $calls);
		$found = 0;
		foreach ($calls[0] as $call) {
			if ((strpos($call, '$bonus_base') === false) && (substr($call, -2) !== '()')) {
				pg_assert_contains('pg_order_money_step(', $call, $file);
				$found++;
			}
		}
		pg_assert_same($count, $found, $file);
	}
}

// $10.05 at 150.5 in a yen shop is 1,512.53 yen: the card holds 1,513. In a
// shop with decimals it goes up to the hundredth, as before.
function test_whole_units_left_card_of_another_currency()
{
	pg_assert_same(151300, pg_order_card_to_base(1005, 150.5, 100));
	pg_assert_same(150500, pg_order_card_to_base(1000, 150.5, 100), 'a whole figure stays');
	pg_assert_same(151253, pg_order_card_to_base(1005, 150.5));
	pg_assert_same(186896, pg_order_card_to_base(186896, 1.0, 100), 'the shop\'s own currency is not converted');
	pg_assert_same(null, pg_order_card_to_base(1005, null, 100));

	$ask = 'echo json_encode(array(pg_credit_refund_card_base(1005, 1005, 0, 150.5, 1), pg_credit_refund_card_base(1005, 1005, 5, 150.5, 1),'
		. 'pg_order_card_amount_in_base(1005, array("charged_currency" => "USD", "charged_rate" => "150.50000000"))));';
	pg_assert_same(array(151300, 158800, 151300), pg_whole_units_left_in_shop('JPY', $ask));
	foreach (pg_whole_units_left_decimal_codes() as $code) {
		$currency = ($code === 'USD') ? 'GBP' : $code;
		pg_assert_same(array(151253, 158778, 151253), pg_whole_units_left_in_shop($currency, $ask), $currency);
	}
}

// A card is never worth less than the refund it was given for: spent on an
// order at the same rate it pays that amount again, and it holds less than
// one unit of the shop's currency more. What an order asks of a card is what
// a refund of it gives back.
function test_whole_units_left_card_read_back()
{
	foreach (array(150.5, 163.27, 0.0093, 1.0843, 97.3, 4210.7) as $rate) {
		for ($amount = 1; $amount < 400000; $amount += 1237) {
			$card = pg_order_card_to_base($amount, $rate, 100);
			$name = $amount . ' at ' . $rate;
			pg_assert_same(0, $card % 100, $name);
			pg_assert_true($card >= $amount * $rate - 1e-4, $name . ': not less than the refund');
			pg_assert_true($card - $amount * $rate < 100, $name . ': less than a unit over');
			pg_assert_true(pg_order_card_from_base($card, $rate) >= $amount, $name . ': pays it again');
			if ($rate >= 100) {
				pg_assert_same($amount, pg_order_card_from_base($card, $rate), $name . ': and no cent more');
			}

			$take = pg_order_card_take($amount, $card, $rate, 100);
			pg_assert_same(array('order' => $amount, 'base' => $card), $take, $name . ': the whole card');
			pg_assert_same($amount, pg_order_card_given($take, $card, $rate), $name);

			$rich = pg_order_card_take($amount, $card + 5000000, $rate, 100);
			pg_assert_same($card, $rich['base'], $name . ': what is taken is what a refund gives back');
		}
	}

	pg_assert_same(array('order' => 1004, 'base' => 151253), pg_order_card_take(1004, 151253, 150.6, 100), 'a card that holds hundredths gives no more than it holds');
}

// 400.50 typed in a yen shop is 401 yen everywhere the offer is shown or
// charged; never more than the price.
function test_whole_units_left_typed_amount_off()
{
	pg_assert_same(159800, pg_offer_product_discount_price(199900, 40050, 0, 100));
	pg_assert_same(169900, pg_offer_product_discount_price(199900, 0, '15', 100));
	pg_assert_same(0, pg_offer_product_discount_price(30000, 40050, 0, 100), 'never more than the price');

	$cart = pg_market_cart_offer_row_for(pg_market_cart_own_state_for('JPY'), array('product_price' => 199900, 'discount_product_amount' => 40050));
	pg_assert_same(159800, pg_offer_product_discount_price($cart['product_price'], $cart['discount_product_amount'], 0, 100), 'the cart');
	$offer = array(array('quantity' => 6, 'amount' => 40050, 'percentage' => '0'));
	pg_assert_same(159800, pg_offer_quantity_break_rows($offer, 199900, 199900, 100)[0]['price'], 'the quantity price');
	pg_assert_same(159800, pg_offer_quantity_ceiling(199900, 199900, $offer, 100), 'the price of one');

	foreach (pg_whole_units_left_decimal_codes() as $code) {
		$step = pg_currency_minor_step($code);
		pg_assert_same(159850, pg_offer_product_discount_price(199900, 40050, 0, $step), $code);
		pg_assert_same(169915, pg_offer_product_discount_price(199900, 0, '15', $step), $code);
		pg_assert_same(159850, pg_offer_quantity_break_rows($offer, 199900, 199900, $step)[0]['price'], $code);
	}

	// The cart, the choice of the best offer and the product pages take it.
	$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/ecommerce.php');
	pg_assert_same(7, substr_count($source, 'pg_offer_product_discount_price('), 'one rule, six callers');
	pg_assert_same(0, preg_match('/- \$offer_action\[\'discount_product_amount\'\]/', $source));
}

function pg_whole_units_left_lines()
{
	$line = array('quantity' => 1, 'description' => 'Tea', 'unit_price' => 199900, 'tax_rate' => 8);

	return array(
		array($line),
		array($line, array('quantity' => 3, 'unit_price' => 1999, 'tax_rate' => 10) + $line),
		array(array('discount_rate' => 7.5) + $line, array('offer_id' => 4, 'offer_discount_rate' => 20.06, 'discount_rate' => 3) + $line),
		array(array('quantity' => 0.385) + $line, array('quantity' => 7, 'unit_price' => 33300) + $line, array('unit_price' => 98000, 'tax_rate' => 10) + $line),
		array(array('tax_rate' => 20, 'withholding_code' => '624') + $line, array('tax_rate' => 20, 'unit_price' => 77700) + $line),
	);
}

// 1,999 yen at 8% carries 160 yen of VAT. Every figure is whole, and the
// lines add up to the document.
function test_whole_units_left_typed_document()
{
	$built = erp_manual_lines_build(pg_whole_units_left_lines()[0], 100);
	pg_assert_same(16000, $built['totals']['tax_total']);
	pg_assert_same(215900, $built['totals']['grand_total']);

	foreach (pg_whole_units_left_lines() as $case => $lines) {
		$built = erp_manual_lines_build($lines, 100);
		pg_assert_same('', $built['error']);
		$sums = array('line_total' => 0, 'discount_amount' => 0, 'tax_total' => 0, 'withholding_amount' => 0);
		foreach ($built['lines'] as $line) {
			foreach (array_keys($sums) as $field) {
				pg_assert_same(0, $line[$field] % 100, 'case ' . $case . ', ' . $field);
				$sums[$field] += $line[$field];
			}
		}
		$totals = $built['totals'];
		pg_assert_same(array_values($sums), array($totals['subtotal'], $totals['discount_total'], $totals['tax_total'], $totals['withholding_total']), 'case ' . $case);
		pg_assert_same($totals['grand_total'], $sums['line_total'] - $sums['discount_amount'] + $sums['tax_total'] - $sums['withholding_amount'], 'case ' . $case);
		// Issuing works the stored lines out again and comes to the same.
		pg_assert_same($totals, erp_manual_lines_build($built['lines'], 100)['totals'], 'case ' . $case . ' at issue');

		foreach (pg_whole_units_left_decimal_codes() as $code) {
			pg_assert_same(erp_manual_lines_build($lines), erp_manual_lines_build($lines, pg_currency_minor_step($code)), $code);
		}
	}

	$cents = erp_manual_lines_build(pg_whole_units_left_lines()[0]);
	pg_assert_same(array(15992, 215892), array($cents['totals']['tax_total'], $cents['totals']['grand_total']), 'two decimals, as before');
}

// Every place that builds a typed document's money names its currency; the
// Workspace proposal reads the refusal alone.
function test_whole_units_left_document_callers()
{
	foreach (array('invoice_manual.php' => 2, 'quotes.php' => 1, 'purchase_orders.php' => 1, 'api_documents.php' => 2, 'invoice_recurring.php' => 1, 'edoc/inbox.php' => 1) as $file => $count) {
		$source = pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/' . $file);
		pg_assert_same($count, preg_match_all('/= (?:\$moved \? )?erp_manual_lines_build\([^;]*, (?:pg_currency_minor_step\(|\$step)/', $source), $file);
	}
}

// The editor shows what will be saved: its own functions under Node.
function test_whole_units_left_editor_preview()
{
	$source = str_replace("\r", '', (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/erp_invoice_editor.js'));
	pg_assert_contains('rateTaxes(figures, currentStep())', $source);
	$js = '';
	foreach (array('decimalUnits', 'quantityRound', 'roundHalfAway', 'roundToStep', 'multiplyUnits', 'applyRate', 'priceLineTotal', 'allocate', 'rateKey', 'rateTaxes', 'lineAmounts') as $name) {
		pg_assert_same(1, preg_match('/\n    function ' . $name . '\(.*?\n    }\n/s', $source, $match), $name);
		$js .= $match[0];
	}

	$out = array();
	$code = 1;
	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return;
	}

	$cases = array();
	$expected = array();
	foreach (pg_whole_units_left_lines() as $lines) {
		foreach (array(100, 1) as $step) {
			$built = erp_manual_lines_build($lines, $step);
			$cases[] = array('step' => $step, 'lines' => $built['lines']);
			$expected[] = array($built['totals']['subtotal'], $built['totals']['discount_total'], $built['totals']['tax_total'], $built['totals']['withholding_total']);
		}
	}

	$file = (string) tempnam(sys_get_temp_dir(), 'pgedit');
	file_put_contents($file, $js . 'var cases = ' . json_encode($cases) . ";\n"
		. 'console.log(JSON.stringify(cases.map(function (c) { var s = [0, 0, 0, 0];'
		. 'var f = c.lines.map(function (l) { var a = lineAmounts(String(l.unit_price / 100), quantityRound(l.quantity), l.offer_discount_rate, l.discount_rate, c.step);'
		. 's[0] += a.total; s[1] += a.discount; return { net: a.total - a.discount, taxRate: l.tax_rate, tax2Rate: 0, withholdingRate: l.withholding_rate }; });'
		. 'rateTaxes(f, c.step).forEach(function (t) { s[2] += t.vat; s[3] += t.withholding; }); return s; })));');
	$out = array();
	exec('node ' . escapeshellarg($file) . ' 2>&1', $out);
	unlink($file);
	pg_assert_same($expected, json_decode(implode("\n", $out), true) ?? $out);
}
