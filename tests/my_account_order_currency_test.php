<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the order totals of the classic My Account screen
 * (get_my_account.php): a market's order is kept in the currency it was
 * charged in, so its total is printed in that currency
 * (pg_order_total_html() in includes/fn/order_currency.php).
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

// A EUR order of 50.00 on a lira store read "₺50,00": the total carries the
// order's own currency, the code after the figure when the store lists no
// symbol, and a base order prints as prepare_amount() always wrote it.
function test_my_account_order_total_in_the_order_currency()
{
	$order = array('total' => '50.00', 'charged_currency' => 'EUR');

	pg_assert_same(pg_format_money(50, '€'), pg_order_total_html($order, pg_order_money_parts('EUR', 'TRY', '&#8378;', array('EUR' => '€'))), 'the EUR symbol');
	pg_assert_same(pg_format_money(50, '', ' EUR'), pg_order_total_html($order, pg_order_money_parts('EUR', 'TRY', '&#8378;', array())), 'no symbol listed: the code after the figure');
	pg_assert_same(prepare_amount('50.00'), pg_order_total_html(array('total' => '50.00', 'charged_currency' => ''), pg_order_money_parts('', 'TRY', BASE_CURRENCY_SYMBOL, array())), 'a base order as before');
	pg_assert_same(prepare_amount('50.00'), pg_order_total_html(array('total' => '50.00')), 'a site before the currency columns: as before');
}

// Both order lists of the screen read the order's currency and print the
// total through it, never with the base symbol alone.
function test_my_account_order_lists_read_the_order_currency()
{
	$screen = (string) file_get_contents(PG_FUNCTIONS_DIR . '/get_my_account.php');

	pg_assert_contains('$charged_sql = pg_order_charged_ready() ?', $screen, 'the currency column is probed before it is read');
	pg_assert_same(2, substr_count($screen, '(total / 100) AS total" . $charged_sql . "'), 'complete and cancelled orders read it');
	pg_assert_same(2, substr_count($screen, "\$order['total_info'] = pg_order_total_html(\$order);"), 'both lists print the total in it');
	pg_assert_false(strpos($screen, "prepare_amount(\$order['total'])") !== false, 'no order total is printed in the base currency alone');
}
