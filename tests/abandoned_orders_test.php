<?php
/**
 * Pinegrap - Enterprise Website Platform
 *
 * Tests for the abandoned-order mail's reading of a cart: the general job
 * makes the mail, and the e-mail campaign job cancels it at send time, only
 * for a cart holding an active line (not saved for later) of an enabled
 * product (pg_abandoned_order_lines_sql() in includes/fn/cart_recovery.php).
 * Also the dashboard's two readings of left carts: the Orders card's cart
 * total and the Carts box's link to the Orders list.
 *
 * @author      Erdal Güral (Kodpen)
 * @link        https://kodpen.com
 * @copyright   2017–2026 Kodpen
 * @license     https://opensource.org/licenses/mit-license.html MIT License
 */

if (!defined('PG_TEST_RUNNER')) {
	exit;
}

require_once(PG_FUNCTIONS_DIR . '/includes/fn/cart_recovery.php');

// A cart whose lines were all saved for later holds nothing to come back
// for: the mail would restore an empty cart.
function test_abandoned_order_lines_sql_leaves_saved_lines_out()
{
	$sql = pg_abandoned_order_lines_sql(' AND (order_items.saved_for_later = 0)');

	pg_assert_contains('EXISTS (', $sql, 'an EXISTS condition over the order\'s lines');
	pg_assert_contains('(order_items.order_id = orders.id)', $sql, 'the lines of the order read');
	pg_assert_contains("(products.enabled = '1')", $sql, 'an enabled product');
	pg_assert_contains('AND (order_items.saved_for_later = 0)', $sql, 'a line saved for later does not count');
	pg_assert_same(false, strpos($sql, 'NOT EXISTS'), 'the condition is not negated by the helper');

	$before = pg_abandoned_order_lines_sql('');
	pg_assert_same(false, strpos($before, 'saved_for_later'), 'before the column exists, no filter');
}

// Both jobs read the cart through the helper with the active-line filter.
function test_abandoned_order_jobs_read_active_lines()
{
	$job = (string) file_get_contents(PG_FUNCTIONS_DIR . '/job.php');
	pg_assert_same(1, substr_count($job, 'pg_abandoned_order_lines_sql(pg_order_item_active_sql())'), 'the general job makes the mail only for a cart with an active line');

	$send = (string) file_get_contents(PG_FUNCTIONS_DIR . '/email_campaign_job.php');
	pg_assert_same(1, preg_match('/NOT\s+"\s*\.\s*pg_abandoned_order_lines_sql\(pg_order_item_active_sql\(\)\)/', $send), 'the send-time cancel drops the mail of a cart with no active line');
}

// The dashboard's Orders card prints each open cart's total as the Orders
// list does: one read of the page's carts, a line saved for later left out.
function test_dashboard_orders_card_cart_total_as_the_orders_list()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/widgets/widget_8.php');
	pg_assert_contains('pg_order_list_cart_totals($carts)', $source, 'the card reads the cart totals the Orders list reads');
	pg_assert_same(false, strpos($source, 'SUM(order_items.price * order_items.quantity)'), 'no per-cart sum that counts a saved line');
}

// The greeting's "N baskets left this week" opens the Orders list on that
// week's carts, not the list's default month.
function test_dashboard_greeting_baskets_link_holds_the_week()
{
	$source = (string) file_get_contents(PG_FUNCTIONS_DIR . '/includes/dashboard/brief.php');
	pg_assert_same(false, strpos($source, "'view_orders.php?reset=true&status=incomplete'"), 'no link without the week');
	pg_assert_same(1, preg_match("/greeting_carts_link = \\\$greeting_link\\(pg_dashboard_list_url\\('view_orders\\.php', array\\(\\s*'reset'\\s*=> 'true',\\s*'status' => 'incomplete',\\s*'type'\\s*=> 'any'\\), \\\$greeting_week_start, \\\$greeting_now\\)/", $source), 'the link carries the week counted');
}
