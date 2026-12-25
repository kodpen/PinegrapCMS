<?php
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
