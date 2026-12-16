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

	$returns = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/returns.php');
	$text = pg_test_return_refund_currency_body($returns, 'function pg_return_money_text(');
	pg_assert_contains("return pg_order_money(\$order, (int) \$cents);", $text, 'a given order is named in its currency');
}

// The mail, the screen and the log lines pass the order; credit stays base.
function test_return_refund_texts_pass_the_order()
{
	$returns = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/returns.php');

	$context = pg_test_return_refund_currency_body($returns, 'function pg_return_mail_context(');
	pg_assert_contains("(pg_order_charged_ready() ? ', charged_currency' : '')", $context, 'the mail context reads the currency');

	$mail = pg_test_return_refund_currency_body($returns, 'function pg_return_send_refund_mail(');
	pg_assert_contains("pg_return_money_text(\$amount, \$context['currency'])", $mail, 'the customer mail names the order currency');
	pg_assert_contains("pg_return_money_text(\$credit)", $mail, 'the store credit stays in base');

	$refund = pg_test_return_refund_currency_body($returns, 'function pg_return_refund(');
	pg_assert_contains("'amount_text' => pg_return_money_text(\$amount, \$plan['order'])", $refund, 'the result carries the text');
	pg_assert_contains("\$plan['order']['order_number'], pg_return_money_text(\$amount, \$plan['order']));", $refund, 'the log line');
	pg_assert_true(strpos($refund, 'BASE_CURRENCY_SYMBOL') === false, 'no base symbol in the refund');

	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/view_return.php');
	pg_assert_true(strpos($screen, 'BASE_CURRENCY_SYMBOL') === false, 'View Return writes no base symbol');
	pg_assert_same(4, substr_count($screen, "\$refunded['amount_text']"), 'the four refund notices');
	pg_assert_contains("pg_return_money_text((int) \$cents, \$refund_plan['order'])", $screen, 'the refund card');
	pg_assert_contains("pg_return_money_text((int) \$return['refund_amount'], \$order ? \$order : null)", $screen, 'the refunded row');
}
