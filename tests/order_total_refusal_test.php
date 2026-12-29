<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * An order whose subtotal or total is more than orders.subtotal and
 * orders.total hold (pg_order_total_refusal()): the column would keep its top
 * figure and the receipt would show another total than the lines.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_checks.php');

function test_order_total_past_the_column_is_refused()
{
	pg_assert_same('', pg_order_total_refusal(array()));
	pg_assert_same('', pg_order_total_refusal(array(2147483647, 2147483647)), 'the top figure itself fits');
	pg_assert_true(pg_order_total_refusal(array(2147483648, 100)) !== '', 'a subtotal that gift cards pay for');
	pg_assert_true(pg_order_total_refusal(array(100, 2500000000)) !== '', 'a total with tax');
}
