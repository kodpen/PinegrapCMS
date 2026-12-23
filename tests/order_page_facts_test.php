<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * What the classic receipt and My Account order pages say of a placed order
 * when it is opened later (includes/fn/order_page_facts.php): the price
 * struck through beside a discounted line, a cancellation or a refund, the
 * products' receipt messages, and a receipt page opened without an order.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

if (is_file(PG_FUNCTIONS_DIR . '/includes/fn/order_page_facts.php')) {
	require_once(PG_FUNCTIONS_DIR . '/includes/fn/order_page_facts.php');
}

function order_page_facts_test_source($file)
{
	return (string) file_get_contents(PG_FUNCTIONS_DIR . '/' . $file);
}

function test_order_page_original_price_is_the_one_of_the_day()
{
	$row = array('price' => '2995', 'currency' => 'USD');

	pg_assert_same(2995, pg_order_line_original_from('complete', 3995, 2500, $row, 'USD'), 'the price of the day, not today\'s');
	pg_assert_same(null, pg_order_line_original_from('complete', 3995, 2500, array(), 'USD'), 'nothing recorded that early');
	pg_assert_same(null, pg_order_line_original_from('complete', 3995, 2500, array('price' => '2995', 'currency' => 'EUR'), 'USD'), 'recorded in another base currency');
	pg_assert_same(null, pg_order_line_original_from('complete', 3995, 2995, $row, 'USD'), 'not above the price sold at');
	pg_assert_same(null, pg_order_line_original_from('cancelled', 3995, 3200, $row, 'USD'), 'below the price sold at');
	pg_assert_same(3995, pg_order_line_original_from('incomplete', 3995.0, 2500, $row, 'USD'), 'a cart keeps today\'s price');
}

function test_order_page_original_price_reads_the_day_of_the_order()
{
	$sql = pg_order_line_original_sql(12, 1700000000);

	pg_assert_contains("product_id = '12'", $sql, 'the product');
	pg_assert_contains("changed_at <= '1700000000'", $sql, 'up to the order');
	pg_assert_contains("channel = 'web'", $sql, 'the shop\'s own price');
	pg_assert_contains("source != 'offer'", $sql, 'never the price an offer made');
	pg_assert_contains('ORDER BY changed_at DESC, id DESC', $sql, 'the newest of them');
}

function test_order_pages_strike_through_the_price_of_the_day()
{
	foreach (array('get_order_receipt.php' => 2, 'get_view_order_screen_content.php' => 2, 'get_order_receipt_in_plain_text.php' => 1) as $file => $count) {
		$source = order_page_facts_test_source($file);

		pg_assert_same($count, substr_count($source, 'pg_order_line_original('), $file);
		pg_assert_same(0, preg_match('/pg_order_line_price_output\(\$(original_product_price|item\[\'product_price\'\])/', $source), $file . ': not today\'s price');
	}
}
