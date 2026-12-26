<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the currency a return's refund is named in: a market's order is
 * refunded in the currency it was charged in, so the refund mail, the View
 * Return screen and the log lines name that currency, never the base symbol;
 * store credit stays in base.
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

function pg_test_return_refund_currency_body($source, $start)
{
	$at = strpos($source, $start);

	return ($at === false) ? '' : substr($source, $at, strpos($source, "\n}\n", $at) - $at);
}

// With the order's row the amount is written as the order's screens write it
// (pg_order_money(); an order in another currency reads its symbol from the
// database, so a base order is the one run here).
function test_return_refund_money_text_names_the_order_currency()
{
	$order = array('charged_currency' => '');

	pg_assert_same(pg_order_money($order, 5000), pg_return_money_text(5000, $order), 'the order\'s own currency');
	pg_assert_same(pg_return_money_text(5000), pg_return_money_text(5000, $order), 'a base order reads as before');

	$returns = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/returns.php');
	$text = pg_test_return_refund_currency_body($returns, 'function pg_return_money_text(');
	pg_assert_contains("return pg_order_money(\$order, (int) \$cents);", $text, 'a given order is named in its currency');
}

// The mail, the screen and the log lines pass the order; credit stays base.
function test_return_refund_texts_pass_the_order()
{
	$returns = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/returns.php');

	$context = pg_test_return_refund_currency_body($returns, 'function pg_return_mail_context(');
	pg_assert_contains("(pg_order_charged_ready() ? ', charged_currency' : '')", $context, 'the mail context reads the currency');

	$mail = pg_test_return_refund_currency_body($returns, 'function pg_return_send_refund_mail(');
	pg_assert_contains("pg_return_money_text(\$amount, \$context['currency'])", $mail, 'the customer mail names the order currency');
	pg_assert_contains("pg_return_money_text(\$credit)", $mail, 'the store credit stays in base');

	$refund = pg_test_return_refund_currency_body($returns, 'function pg_return_refund_book(');
	pg_assert_contains("'amount_text' => pg_return_money_text(\$amount, \$plan['order'])", $refund, 'the result carries the text');
	pg_assert_contains("\$plan['order']['order_number'], pg_return_money_text(\$amount, \$plan['order']));", $refund, 'the log line');
	pg_assert_true(strpos($refund, 'BASE_CURRENCY_SYMBOL') === false, 'no base symbol in the refund');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_return.php');
	pg_assert_true(strpos($screen, 'BASE_CURRENCY_SYMBOL') === false, 'View Return writes no base symbol');
	pg_assert_same(5, substr_count($screen, "\$refunded['amount_text']"), 'the five refund notices');
	pg_assert_contains("pg_return_money_text((int) \$cents, \$refund_plan['order'])", $screen, 'the refund card');
	pg_assert_contains("pg_return_money_text((int) \$return['refund_amount'], \$order ? \$order : null)", $screen, 'the refunded row');
}

// The two lines of a refund that failed, run beside a pg_order_money() that
// needs no database: the real one reads a foreign symbol from currencies.
function pg_test_return_refund_currency_run($call)
{
	static $loaded = false;

	if (!$loaded) {
		$loaded = true;
		$returns = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/returns.php');
		$code = 'namespace PgTestReturnRefundCurrency;'
			. ' function pg_order_money($order, $cents) { return pg_format_number($cents / 100, 2) . \' \' . $order[\'charged_currency\']; }';

		foreach (array('pg_return_money_text', 'pg_return_refund_unclear_lines', 'pg_return_refund_refused_line') as $name) {
			$code .= "\n" . pg_test_return_refund_currency_body($returns, 'function ' . $name . '(') . "\n}\n";
		}

		eval($code);
	}

	return call_user_func_array('PgTestReturnRefundCurrency\\' . $call[0], array_slice($call, 1));
}

// A refund of 50.00 EUR the service left unclear or refused read as 50.00
// under the base symbol, in the sentence that sends a person to look for it.
function test_return_refund_failed_lines_name_the_order_currency()
{
	$order = array('order_number' => '77000001', 'charged_currency' => 'EUR');
	$amount = pg_format_number(50, 2) . ' EUR';

	$lines = pg_test_return_refund_currency_run(array('pg_return_refund_unclear_lines', 5, $order, 5000, 'PayPal', 'timed out'));
	pg_assert_contains($amount, $lines['log'], 'the log line of an unclear refund');
	pg_assert_contains($amount, $lines['error'], 'the sentence on the screen');
	pg_assert_contains('77000001', $lines['log'], 'and the order');

	$refused = pg_test_return_refund_currency_run(array('pg_return_refund_refused_line', 5, $order, 5000, 'PayPal', 'no'));
	pg_assert_contains($amount, $refused, 'the log line of a refused refund');
	pg_assert_contains('77000001', $refused, 'and the order');

	$returns = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/returns.php');
	$refund = pg_test_return_refund_currency_body($returns, 'function pg_return_refund(');
	pg_assert_contains("pg_return_refund_unclear_lines(\$return['id'], \$plan['order'], \$amount,", $refund, 'the order goes to the unclear lines');
	pg_assert_contains("pg_return_refund_refused_line(\$return['id'], \$plan['order'], \$amount,", $refund, 'and to the refused line');
}

// A cancelled order's refund given as store credit: the refund in the order's
// currency, the credit in base. View Return's line price is the order's too.
function test_return_refund_screens_name_the_order_currency()
{
	$order_screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_order.php');
	pg_assert_same(2, substr_count($order_screen, "pg_return_money_text(\$refund_credit['amount'], \$refund_row), pg_return_money_text(\$refund_credit['credit'])"), 'both store credit notices');
	pg_assert_same(0, substr_count($order_screen, "pg_return_money_text(\$refund_credit['amount'])"), 'none under the base symbol');
	pg_assert_contains("\"SELECT id, order_number, refund_status\" . (pg_order_charged_ready() ? ', charged_currency' : '') . \" FROM orders", $order_screen, 'the row holds the currency');

	$screen = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/view_return.php');
	pg_assert_contains("h(pg_return_money_text(\$line['price'], \$order ? \$order : null))", $screen, 'the line price');
	pg_assert_true(strpos($screen, 'prepare_amount(') === false, 'View Return prints no amount under the base symbol alone');
}

// The plan's order is a cut-down row: without the currency in it every
// amount named with it read as base money, though the row was passed on.
function test_return_refund_plan_keeps_the_order_currency()
{
	$returns = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/includes/fn/returns.php');
	$plan = pg_test_return_refund_currency_body($returns, 'function pg_return_refund_plan(');

	pg_assert_contains("'charged_currency' => isset(\$order['charged_currency']) ? (string) \$order['charged_currency'] : ''", $plan, 'the order of the plan');
}
