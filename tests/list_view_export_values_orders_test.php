<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests the typed export values of the All Orders list: an amount is a
 * number only while every order of the list is kept in the base currency
 * (pg_order_list_one_currency()), and it is the figure the cell shows
 * (pg_order_list_amount_minor()); the screen gives the order's moment.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

function test_list_view_export_values_orders_one_currency()
{
	pg_assert_true(pg_order_list_one_currency(array(), 'TRY'), 'no order');
	pg_assert_true(pg_order_list_one_currency(array(array('id' => 1), array('id' => 2, 'charged_currency' => '')), 'TRY'), 'orders read without the column, or kept in the base');
	pg_assert_true(pg_order_list_one_currency(array(array('charged_currency' => 'TRY'), array('charged_currency' => 'try')), 'TRY'), 'the base currency by its code');
	pg_assert_false(pg_order_list_one_currency(array(array('charged_currency' => 'TRY'), array('charged_currency' => 'EUR')), 'TRY'), 'one order in euros keeps the column text');
}

function test_list_view_export_values_orders_amount_is_the_shown_figure()
{
	pg_assert_same(3995, pg_order_list_amount_minor('complete', '3995', 5000), 'a complete order: its total');
	pg_assert_same(12550, pg_order_list_amount_minor('incomplete', 0, 12550), 'an incomplete order shows its cart total');
	pg_assert_same(0, pg_order_list_amount_minor('incomplete', 0, null), 'no cart total known');
	pg_assert_same(0, pg_order_list_amount_minor('cancelled', 0, 5000), 'a cancelled order keeps its own total');
}

function test_list_view_export_values_orders_screen_gives_the_values()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/fn/order_page_list.php');

	pg_assert_contains("!db_value(pg_order_page_list_other_currency_sql(\$from, \$where, \$base))", $source, 'the currency rule over every order of the list, not over one batch');
	pg_assert_contains("'datetime', (int) \$row['order_date']", $source, 'the order date is the order\'s moment');
	pg_assert_contains("pg_list_cell_export(\$cells['total'], 'money', \$amount)", $source, 'the total is the shown figure');
	pg_assert_contains("\$amount = pg_order_list_amount_minor(", $source);
	pg_assert_contains("pg_list_cell_export(\$cells['profit'], 'money', (int) \$context['profits'][", $source, 'the profit, counted in the base currency');
}
