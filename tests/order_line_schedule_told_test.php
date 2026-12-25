<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

/**
 * The payment schedule of a recurring line on the order preview, the receipts
 * and My Account's order page (pg_order_view_schedule_told()). No database.
 */

function test_order_line_schedule_told()
{
	pg_assert_true(pg_order_view_schedule_told('1', '1', '0'), 'set by the buyer, no limit');
	pg_assert_true(pg_order_view_schedule_told('1', '1', '3'), 'set by the buyer, three payments');
	pg_assert_true(pg_order_view_schedule_told('1', '0', '10'), 'fixed by the product: a school year in ten payments');
	pg_assert_false(pg_order_view_schedule_told('1', '0', '0'), 'fixed and without an end: the Frequency column says it');
	pg_assert_false(pg_order_view_schedule_told('0', '1', '10'), 'not a recurring product');
	pg_assert_false(pg_order_view_schedule_told(null, null, null), 'the product is gone');
}

function test_order_line_schedule_told_on_every_page()
{
	foreach (array('get_order_preview.php' => 2, 'get_order_receipt.php' => 2, 'get_view_order_screen_content.php' => 2, 'get_order_receipt_in_plain_text.php' => 1) as $file => $count) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_same($count, substr_count($source, 'pg_order_view_schedule_told('), $file);
	}
}

function test_order_line_period_told_before_the_order()
{
	pg_assert_same(lang('Monthly') . ' (' . lang('Number of Payments') . ': 10)', pg_order_view_period_told('Monthly', '0', '10'), 'fixed by the product');
	pg_assert_same(lang('Weekly'), pg_order_view_period_told('Weekly', '0', '0'), 'without an end');
	pg_assert_same(lang('Monthly'), pg_order_view_period_told('Monthly', '1', '10'), 'the buyer sets it: its own boxes say it');

	$row = pg_eo_item_layout_values(array('recurring' => 1, 'payment_period' => 'Monthly', 'recurring_schedule_editable_by_customer' => 0, 'product_number_of_payments' => 10));
	pg_assert_same(h(pg_order_view_period_told('Monthly', 0, 10)), $row['^^__item_recurring_period^^'], 'the Express Order widget');

	foreach (array('get_express_order.php', 'get_shopping_cart.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_same(2, substr_count($source, 'pg_order_view_period_told('), $file);
	}
}

function test_order_line_period_in_the_visitors_language()
{
	foreach (array('get_order_preview.php', 'get_order_receipt.php', 'get_view_order_screen_content.php') as $file) {
		$source = (string) pg_test_read_source(PG_FUNCTIONS_DIR . '/' . $file);

		pg_assert_same(0, preg_match('/<td[^>]*>\' \. (h\()?\$recurring_payment_period\b/', $source), $file . ': the period is printed through lang()');
	}
}
