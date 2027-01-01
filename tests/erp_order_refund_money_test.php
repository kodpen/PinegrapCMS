<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the money and names of the order screen's card refund by lines
 * (erp_order_refund_dialog(), includes/erp/order_refund.php): the figures
 * the server writes and the ones its script writes follow the panel
 * language's separators, and each line's quantity box is named after the
 * line.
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
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_bridge.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/returns.php');
require_once(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');

// The dialog of an order without an invoice: two lines, 84.00 on the card.
function erp_order_refund_money_dialog($currency_code = '')
{
	if (!defined('BASE_CURRENCY_SYMBOL')) {
		define('BASE_CURRENCY_SYMBOL', '$');
	}

	$items = array();
	foreach (array(array('Blue mug', 2, 5000), array('Red plate', 1, 123450)) as $index => $entry) {
		$items[] = array(
			'id' => 300 + $index,
			'product_id' => 30 + $index,
			'product_name' => $entry[0],
			'short_description' => '',
			'quantity' => $entry[1],
			'price' => $entry[2],
			'tax_total' => 0,
			'tax_rate' => '0.000',
			'product_tax_rate' => '0.000',
		);
	}
	$order = array('order_date' => strtotime('2026-10-21'), 'discount' => 0, 'tax' => 0, 'shipping' => 0,
		'surcharge' => 0, 'installment_charges' => 0, 'gift_card_discount' => 0, 'total' => 133450);
	$built = erp_order_lines($order, $items);
	$source = array('source' => 'order', 'invoice_id' => 0, 'invoice_number' => '',
		'lines' => erp_order_refund_order_lines($built['lines'], $items));

	return erp_order_refund_dialog($source, 7, 0, 123456, $currency_code);
}

// The figures the server writes: the cap and the starting total through
// erp_money_out(), never number_format(..., '.', ','), which wrote 1,234.56
// on a Turkish panel, read there as 1.23456.
function test_erp_order_refund_money_server_figures_follow_the_panel_language()
{
	$html = erp_order_refund_money_dialog();

	pg_assert_contains(': ' . h(erp_money_out(123456)) . '</div>', $html);
	pg_assert_contains('<span id="payment_refund_total">' . h(erp_money_out(0)) . '</span>', $html);

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');
	pg_assert_true(strpos($source, "number_format(\$refund_uncovered / 100, 2, '.', ',')") === false, 'refunded-earlier figure through erp_money_out()');
	pg_assert_true(strpos($source, "BASE_CURRENCY_SYMBOL . '0.00'") === false, 'starting total through erp_money_out()');
}

// The script is given the panel language's separators and writes its line
// amounts and total with them: 1.234,50 on a Turkish panel.
function test_erp_order_refund_money_script_uses_the_panel_separators()
{
	$html = erp_order_refund_money_dialog();

	pg_assert_contains('var separators = ' . json_encode(erp_number_separators(), JSON_HEX_TAG | JSON_HEX_AMP) . ';', $html);
	pg_assert_true(strpos($html, '.replace(/\B(?=(\d{3})+(?!\d))/g, ",")') === false, 'no comma written by hand');

	pg_assert_true((bool) preg_match('/var money = function \(kurus\) \{.*?\n\s*\};/s', $html, $match), 'money() found');

	@exec('node --version 2>&1', $out, $code);
	if ($code !== 0) {
		return;
	}

	$panel = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/assets/js/backend.src.js');
	pg_assert_true((bool) preg_match('/window\.pgMoneyPlaced = (function .*?\n\});?/s', $panel, $placed), 'pgMoneyPlaced() found');
	$script = 'var pgMoneyPlaced = ' . $placed[1] . '; var sign = "-¤1"; var marks = {"symbol":"₺","suffix":""}; var separators = {"decimal":",","thousands":"."};' . "\n" . $match[0] . "\n"
		. 'console.log(JSON.stringify([money(123450), money(0), money(-1500), money(12345678901)]));';
	$file = tempnam(sys_get_temp_dir(), 'pgref') . '.js';
	file_put_contents($file, $script);
	$lines = array();
	@exec('node ' . escapeshellarg($file) . ' 2>&1', $lines, $code);
	@unlink($file);

	pg_assert_same(array("\u{20BA}1.234,50", "\u{20BA}0,00", "-\u{20BA}15,00", "\u{20BA}123.456.789,01"), json_decode(implode('', $lines), true));
}

// Each line's quantity box carries the line's name: every box was
// "Quantity to refund", and a screen reader could not tell them apart.
function test_erp_order_refund_money_quantity_boxes_are_named_per_line()
{
	$html = erp_order_refund_money_dialog();

	pg_assert_contains('aria-label="' . h(lang(array('string' => 'Quantity to refund: {var:1}', 'vars' => 'Blue mug'))) . '"', $html);
	pg_assert_contains('aria-label="' . h(lang(array('string' => 'Quantity to refund: {var:1}', 'vars' => 'Red plate'))) . '"', $html);
	pg_assert_true(strpos($html, 'aria-label="' . h(lang('Quantity to refund')) . '"') === false, 'no box with the bare name');
}

// An order charged in another currency: its lines, its invoice and the card
// are in that currency, and so are the dialog's figures and its script's.
// Every figure carried the home symbol, so a refund of an order charged in
// euros read as the same figure in the home currency. The currency's marks
// come from the currencies table, so here the home one stands in for it.
function test_erp_order_refund_money_in_the_order_currency()
{
	$code = defined('BASE_CURRENCY_CODE') ? (string) BASE_CURRENCY_CODE : '';
	$html = erp_order_refund_money_dialog($code);

	pg_assert_contains('var marks = ' . json_encode(erp_currency_marks($code), JSON_HEX_TAG | JSON_HEX_AMP) . ';', $html);
	pg_assert_true(strpos($html, 'var symbol = ') === false, 'no home symbol given to the script');
	pg_assert_contains('pgMoneyPlaced(sign, figure, marks.symbol, marks.suffix, kurus < 0);', $html);
	pg_assert_contains('figure += separators.decimal + parts[1] + (marks.decimals === 3 ? "0" : "");', $html);

	$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/erp/order_refund.php');
	pg_assert_true(strpos($source, 'h(erp_money_out(') === false, 'every figure in the order currency');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order.php');
	pg_assert_contains('$refunded_amount_cents, $refund_remaining_cents, $charged_code, false, pg_return_erp_hand_off($user));', $screen);
}

// The script runs inside the dialog's body, before its footer: the Refund
// button it looked up at load was never there, so it was never held, not
// with nothing chosen nor on a choice the server refused. It is looked up
// when it is held, and a refusal prints its reason in place of the
// card-cap note.
function test_erp_order_refund_money_holds_the_button_and_says_why()
{
	$html = erp_order_refund_money_dialog();

	pg_assert_same(1, substr_count($html, 'var submit = '), 'the button looked up in one place');
	pg_assert_true((bool) preg_match('/var button = function \(value\) \{\s*return document\.querySelector/', $html), 'looked up when asked for');
	pg_assert_true((bool) preg_match('/var hold = function \(held, recordHeld\) \{\s*var submit = button\("refund"\);/', $html), 'when held');
	pg_assert_contains('document.addEventListener("DOMContentLoaded", refresh);', $html);
	pg_assert_contains('hold(total <= 0);', $html);
	pg_assert_contains('id="payment_refund_refused" role="alert"', $html);
	pg_assert_true((bool) preg_match('/answer\.status === "error".*?refused\.textContent = answer\.message;.*?payment_refund_capped"\)\.classList\.add\("d-none"\);.*?hold\(true\);/s', $html), 'a refusal says why and holds the button');
}
